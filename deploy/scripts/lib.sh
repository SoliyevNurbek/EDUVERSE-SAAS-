#!/usr/bin/env bash
# EDUVERSE deploy skriptlari uchun umumiy funksiyalar. To'g'ridan-to'g'ri ishga tushirilmaydi.
# shellcheck disable=SC2034  # o'zgaruvchilar chaqiruvchi skriptlarda ishlatiladi

CONFIG_FILE="${EDUVERSE_CONFIG:-/etc/eduverse/deploy.conf}"

log() { printf '[%s] %s\n' "$(date '+%F %T')" "$*"; }
die() { log "XATO: $*" >&2; exit 1; }

require_root() {
    [[ $EUID -eq 0 ]] || die "bu skript root sifatida ishga tushiriladi (sudo $0 ...)"
}

load_config() {
    [[ -r "$CONFIG_FILE" ]] || die "$CONFIG_FILE topilmadi — avval provision.sh ni ishga tushiring"
    # shellcheck source=/dev/null
    source "$CONFIG_FILE"
    : "${DOMAIN:?}" "${APP_DIR:?}" "${APP_USER:?}" "${PHP_VERSION:?}" "${REPO_URL:?}"
    KEEP_RELEASES="${KEEP_RELEASES:-5}"
    BACKUP_RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
    PHP_BIN="/usr/bin/php${PHP_VERSION}"
    PHP_FPM_SERVICE="php${PHP_VERSION}-fpm"
    PHP_FPM_SOCK="/run/php/php${PHP_VERSION}-fpm-eduverse.sock"
    SHARED="$APP_DIR/shared"
    RELEASES="$APP_DIR/releases"
    CURRENT="$APP_DIR/current"
    REPO_MIRROR="$APP_DIR/repo.git"
}

# Buyruqni ilova foydalanuvchisi nomidan ishga tushiradi (root'dan chaqirilganda).
as_app() {
    if [[ "$(id -un)" == "$APP_USER" ]]; then
        "$@"
    else
        sudo -H -u "$APP_USER" -- "$@"
    fi
}

artisan() {
    local release="$1"; shift
    as_app "$PHP_BIN" "$release/backend/artisan" "$@"
}

# Shablondagi {{KALIT}} belgilarini almashtiradi: render manba manzil [KALIT=qiymat ...]
render() {
    local src="$1" dest="$2"; shift 2
    local content
    # bash 5.2+: almashtirish matnidagi `&` topilgan matnga aylanmasin.
    shopt -u patsub_replacement 2>/dev/null || true
    content="$(<"$src")"
    local pair key value
    for pair in "DOMAIN=$DOMAIN" "APP_DIR=$APP_DIR" "APP_USER=$APP_USER" \
                "PHP_VERSION=$PHP_VERSION" "PHP_FPM_SOCK=$PHP_FPM_SOCK" "$@"; do
        key="${pair%%=*}"
        value="${pair#*=}"
        content="${content//\{\{$key\}\}/$value}"
    done
    if grep -q '{{[A-Z_]*}}' <<<"$content"; then
        die "$src: to'ldirilmagan belgi qoldi: $(grep -o '{{[A-Z_]*}}' <<<"$content" | sort -u | tr '\n' ' ')"
    fi
    printf '%s\n' "$content" > "$dest"
}

# .env faylidan qiymat o'qiydi (qo'shtirnoqlarsiz): env_get FAYL KALIT
env_get() {
    local file="$1" key="$2" line
    line="$(grep -E "^${key}=" "$file" | tail -n1 || true)"
    line="${line#*=}"
    line="${line%\"}"; line="${line#\"}"
    line="${line%\'}"; line="${line#\'}"
    printf '%s' "$line"
}

current_release() {
    [[ -L "$CURRENT" ]] && readlink -f "$CURRENT" || true
}

# `current` symlinkini atomik almashtiradi.
switch_current() {
    local target="$1"
    ln -sfn "$target" "$APP_DIR/.current.tmp"
    mv -Tf "$APP_DIR/.current.tmp" "$CURRENT"
}

reload_services() {
    systemctl reload "$PHP_FPM_SERVICE"   # opcache tozalanadi (validate_timestamps=0)
    supervisorctl reread >/dev/null
    supervisorctl update >/dev/null
    # Birinchi deploygacha `current` yo'q edi — workerlar FATAL holatida qolgan bo'lishi mumkin.
    supervisorctl start 'eduverse-worker:*' >/dev/null 2>&1 || true
    supervisorctl start eduverse-video >/dev/null 2>&1 || true
    artisan "$CURRENT" queue:restart >/dev/null   # workerlar joriy ishni tugatib, yangi kod bilan qaytadi
}

# Server ichidan HTTPS orqali tekshiradi (DNS'ga bog'liq emas).
health_check() {
    local tries=5 i
    for ((i = 1; i <= tries; i++)); do
        if curl -fsS --max-time 10 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/up" >/dev/null \
            && curl -fsS --max-time 10 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/" | grep -q '<div id="root">'; then
            return 0
        fi
        sleep 2
    done
    return 1
}
