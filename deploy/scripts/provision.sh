#!/usr/bin/env bash
# EDUVERSE — toza Ubuntu 24.04 serverni bir marta tayyorlash (qayta ishga tushirish xavfsiz).
#
#   sudo DOMAIN=eduverse.uz CERTBOT_EMAIL=admin@eduverse.uz \
#        REPO_URL=git@github.com:ORG/EDUVERSE-SAAS-.git bash provision.sh
#
# Nima qiladi: paketlar (nginx, PHP 8.4, MySQL 8, Node 24, supervisor, certbot), ilova foydalanuvchisi,
# /var/www/eduverse/{releases,shared,backups}, MySQL baza+foydalanuvchi, shared/.env (APP_KEY va parollar
# avtomatik), php-fpm pool, Let's Encrypt sertifikati, nginx, supervisor, cron, logrotate, ufw.
# Kod bu yerda deploy QILINMAYDI — oxirida deploy.sh ni ishga tushiring.
set -Eeuo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DEPLOY_DIR="$(dirname "$HERE")"
# shellcheck source=lib.sh
source "$HERE/lib.sh"
require_root

: "${DOMAIN:?masalan DOMAIN=eduverse.uz}"
: "${CERTBOT_EMAIL:?masalan CERTBOT_EMAIL=admin@eduverse.uz (sertifikat ogohlantirishlari uchun)}"
: "${REPO_URL:?masalan REPO_URL=git@github.com:ORG/EDUVERSE-SAAS-.git}"
APP_USER="${APP_USER:-eduverse}"
APP_DIR="${APP_DIR:-/var/www/eduverse}"
PHP_VERSION="${PHP_VERSION:-8.4}"
NODE_MAJOR="${NODE_MAJOR:-24}"
DB_NAME="${DB_NAME:-eduverse}"
DB_USER="${DB_USER:-eduverse}"
SKIP_CERTBOT="${SKIP_CERTBOT:-0}"   # 1 — sertifikat allaqachon bor yoki DNS hali yo'naltirilmagan

source /etc/os-release
[[ "${ID:-}" == "ubuntu" ]] || die "faqat Ubuntu qo'llab-quvvatlanadi (topildi: ${ID:-?})"
[[ "${VERSION_ID:-}" == "24.04" ]] || log "OGOHLANTIRISH: Ubuntu 24.04 da sinalgan, sizda ${VERSION_ID:-?}"

# ---------- 1. Konfiguratsiya fayli ----------
mkdir -p /etc/eduverse
if [[ ! -f "$CONFIG_FILE" ]]; then
    cat > "$CONFIG_FILE" <<EOF
# EDUVERSE deploy sozlamalari (provision.sh yaratgan). deploy/rollback/backup skriptlari shuni o'qiydi.
DOMAIN="$DOMAIN"
APP_DIR="$APP_DIR"
APP_USER="$APP_USER"
PHP_VERSION="$PHP_VERSION"
REPO_URL="$REPO_URL"
DEFAULT_REF="main"
KEEP_RELEASES=5
BACKUP_RETENTION_DAYS=14
# Ixtiyoriy: zaxira nusxalarni boshqa joyga ko'chirish (rclone remote nomi, masalan "b2:eduverse-backups")
BACKUP_RCLONE_REMOTE=""
EOF
    chmod 644 "$CONFIG_FILE"
fi
load_config

# ---------- 2. Paketlar ----------
log "Paketlar o'rnatilmoqda"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -yq software-properties-common ca-certificates curl gnupg git unzip ufw
if ! apt-cache policy | grep -q 'ondrej/php'; then
    add-apt-repository -y ppa:ondrej/php   # Ubuntu 24.04 da standart PHP 8.3; loyiha 8.4 da sinalgan
    apt-get update -q
fi
apt-get install -yq nginx mysql-server supervisor certbot ffmpeg \
    "php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-xml" \
    "php${PHP_VERSION}-curl" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-intl" \
    "php${PHP_VERSION}-bcmath" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-opcache"

if ! command -v node >/dev/null || [[ "$(node -v | cut -d. -f1 | tr -d v)" != "$NODE_MAJOR" ]]; then
    log "Node.js ${NODE_MAJOR} o'rnatilmoqda (NodeSource)"
    install -d -m 0755 /etc/apt/keyrings
    curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor --yes -o /etc/apt/keyrings/nodesource.gpg
    echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_${NODE_MAJOR}.x nodistro main" > /etc/apt/sources.list.d/nodesource.list
    apt-get update -q
    apt-get install -yq nodejs
fi

if ! command -v composer >/dev/null; then
    log "Composer o'rnatilmoqda (imzo tekshiriladi)"
    tmp="$(mktemp -d)"
    expected="$(curl -fsSL https://composer.github.io/installer.sig)"
    curl -fsSL https://getcomposer.org/installer -o "$tmp/composer-setup.php"
    actual="$("$PHP_BIN" -r "echo hash_file('sha384', '$tmp/composer-setup.php');")"
    [[ "$expected" == "$actual" ]] || die "Composer o'rnatuvchisi imzosi mos kelmadi"
    "$PHP_BIN" "$tmp/composer-setup.php" --quiet --install-dir=/usr/local/bin --filename=composer
    rm -rf "$tmp"
fi

# ---------- 3. Foydalanuvchi va papkalar ----------
id "$APP_USER" >/dev/null 2>&1 || useradd --system --create-home --home-dir "/home/$APP_USER" --shell /bin/bash "$APP_USER"

install -d -o "$APP_USER" -g "$APP_USER" -m 0755 "$APP_DIR" "$RELEASES" "$SHARED"
install -d -o "$APP_USER" -g "$APP_USER" -m 0700 "$APP_DIR/backups"
for d in storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions \
         storage/framework/views storage/logs; do
    install -d -o "$APP_USER" -g "$APP_USER" -m 0775 "$SHARED/$d"
done
install -d -o "$APP_USER" -g "$APP_USER" -m 0755 /var/log/eduverse
install -d -m 0755 /var/www/letsencrypt
# nginx (www-data) faqat releases/*/frontend ni o'qiydi; storage/ ga kira olmaydi.
chmod 0750 "$SHARED/storage"

# ---------- 4. Kod manbasi (bare mirror) ----------
if [[ "$REPO_URL" =~ ^(ssh://)?git@([^:/]+) ]]; then
    GIT_HOST="${BASH_REMATCH[2]}"
    SSH_DIR="/home/$APP_USER/.ssh"
    as_app mkdir -p "$SSH_DIR"
    chmod 0700 "$SSH_DIR"
    # Birinchi ulanishda host key so'rovi skriptni to'xtatib qo'ymasin.
    if ! as_app ssh-keygen -F "$GIT_HOST" -f "$SSH_DIR/known_hosts" >/dev/null 2>&1; then
        ssh-keyscan -t ed25519,rsa "$GIT_HOST" 2>/dev/null | as_app tee -a "$SSH_DIR/known_hosts" >/dev/null
    fi
    if [[ ! -f "$SSH_DIR/id_ed25519" ]]; then
        as_app ssh-keygen -q -t ed25519 -N "" -C "eduverse-deploy@$(hostname)" -f "$SSH_DIR/id_ed25519"
    fi
fi

if [[ ! -d "$REPO_MIRROR" ]]; then
    log "Repozitoriya klonlanmoqda: $REPO_URL"
    if ! as_app git clone --mirror "$REPO_URL" "$REPO_MIRROR"; then
        if [[ -n "${SSH_DIR:-}" ]]; then
            log "Repo private bo'lsa, quyidagi kalitni GitHub → Settings → Deploy keys ga qo'shing (faqat o'qish, write YO'Q):"
            cat "$SSH_DIR/id_ed25519.pub"
        fi
        die "klonlab bo'lmadi — kalitni qo'shib yoki REPO_URL ni tuzatib, skriptni qayta ishga tushiring"
    fi
fi

# ---------- 5. MySQL ----------
ENV_FILE="$SHARED/.env"
if [[ ! -f "$ENV_FILE" ]]; then
    log "MySQL baza va foydalanuvchi yaratilmoqda"
    DB_PASSWORD="$(openssl rand -base64 33 | tr -d '/+=' | cut -c1-32)"
    mysql --protocol=socket -uroot <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
-- mysqldump --single-transaction uchun
GRANT PROCESS ON *.* TO '${DB_USER}'@'localhost';
FLUSH PRIVILEGES;
SQL

    log "shared/.env yaratilmoqda"
    APP_KEY="base64:$(openssl rand -base64 32)"
    WEBHOOK_SECRET="$(openssl rand -hex 32)"
    render "$DEPLOY_DIR/env.production.example" "$ENV_FILE" \
        "APP_KEY=$APP_KEY" "DB_NAME=$DB_NAME" "DB_USER=$DB_USER" "DB_PASSWORD=$DB_PASSWORD" \
        "TELEGRAM_WEBHOOK_SECRET=$WEBHOOK_SECRET"
    chown "$APP_USER:$APP_USER" "$ENV_FILE"
    chmod 0600 "$ENV_FILE"
else
    log "shared/.env allaqachon bor — tegilmadi"
fi

# ---------- 6. PHP-FPM ----------
render "$DEPLOY_DIR/php/eduverse-pool.conf" "/etc/php/$PHP_VERSION/fpm/pool.d/eduverse.conf"
systemctl enable --now "$PHP_FPM_SERVICE"
systemctl restart "$PHP_FPM_SERVICE"

# ---------- 7. Nginx + TLS ----------
install -d /etc/nginx/snippets
for f in eduverse-php.conf eduverse-headers.conf eduverse-ssl.conf; do
    render "$DEPLOY_DIR/nginx/snippets/$f" "/etc/nginx/snippets/$f"
done
rm -f /etc/nginx/sites-enabled/default

CERT="/etc/letsencrypt/live/$DOMAIN/fullchain.pem"
if [[ ! -f "$CERT" && "$SKIP_CERTBOT" != "1" ]]; then
    log "Let's Encrypt sertifikati olinmoqda ($DOMAIN, www.$DOMAIN) — DNS A yozuvlari shu serverga yo'naltirilgan bo'lishi kerak"
    cat > /etc/nginx/sites-available/eduverse-acme <<EOF
server {
    listen 80;
    listen [::]:80;
    server_name $DOMAIN www.$DOMAIN;
    location ^~ /.well-known/acme-challenge/ { root /var/www/letsencrypt; }
    location / { return 404; }
}
EOF
    ln -sfn /etc/nginx/sites-available/eduverse-acme /etc/nginx/sites-enabled/eduverse-acme
    nginx -t && systemctl reload nginx
    certbot certonly --webroot -w /var/www/letsencrypt -d "$DOMAIN" -d "www.$DOMAIN" \
        --email "$CERTBOT_EMAIL" --agree-tos --no-eff-email --non-interactive
    rm -f /etc/nginx/sites-enabled/eduverse-acme /etc/nginx/sites-available/eduverse-acme
fi

if [[ -f "$CERT" ]]; then
    render "$DEPLOY_DIR/nginx/eduverse.conf" /etc/nginx/sites-available/eduverse
    ln -sfn /etc/nginx/sites-available/eduverse /etc/nginx/sites-enabled/eduverse
    nginx -t
    systemctl reload nginx
    # Sertifikat yangilanganda nginx qayta o'qiydi (certbot.timer avtomatik yangilaydi).
    install -d /etc/letsencrypt/renewal-hooks/deploy
    printf '#!/bin/sh\nsystemctl reload nginx\n' > /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
    chmod 0755 /etc/letsencrypt/renewal-hooks/deploy/reload-nginx.sh
else
    log "OGOHLANTIRISH: sertifikat yo'q — nginx sayt konfiguratsiyasi o'rnatilmadi. DNS tayyor bo'lgach skriptni qayta ishga tushiring."
fi

# ---------- 8. Supervisor, cron, logrotate ----------
render "$DEPLOY_DIR/supervisor/eduverse-worker.conf" /etc/supervisor/conf.d/eduverse-worker.conf
systemctl enable --now supervisor
# Birinchi deploydan oldin `current` yo'q — workerlar deploy.sh dan keyin ishga tushadi.
render "$DEPLOY_DIR/cron/eduverse" /etc/cron.d/eduverse
chmod 0644 /etc/cron.d/eduverse
render "$DEPLOY_DIR/logrotate/eduverse" /etc/logrotate.d/eduverse

# deploy.sh / rollback.sh ishlatadigan nusxa (release ichidagisi har deployda yangilanadi).
install -d /opt/eduverse
cp -f "$HERE"/*.sh /opt/eduverse/
chmod 0755 /opt/eduverse/*.sh

# ---------- 9. Firewall ----------
ufw allow OpenSSH >/dev/null
ufw allow 'Nginx Full' >/dev/null
ufw --force enable >/dev/null

log "Tayyor. Keyingi qadamlar:"
log "  1) $ENV_FILE dagi '...' qiymatlarni to'ldiring (SMTP, GOOGLE_CLIENT_ID, TELEGRAM_BOT_TOKEN/USERNAME)"
log "  2) sudo /opt/eduverse/deploy.sh main"
log "  3) Platforma boti bo'lsa: sudo -u $APP_USER $PHP_BIN $CURRENT/backend/artisan telegram:webhook"
