#!/usr/bin/env bash
# EDUVERSE — yangi release chiqarish (root sifatida):  sudo /opt/eduverse/deploy.sh [git-ref]
#
# Tartib (har qadam xato bersa to'xtaydi, `current` o'zgarmaydi):
#   1. kodni repo mirror'dan aniq commit bo'yicha yangi releases/<vaqt> papkasiga chiqarish
#   2. composer --no-dev, frontend `npm ci && npm run build`
#   3. shared .env/storage ulash, `eduverse:doctor` (FAIL bo'lsa to'xtaydi)
#   4. MySQL zaxira nusxasi → `migrate --force`
#   5. config/route/event/view kesh, `current` symlinkini atomik almashtirish
#   6. php-fpm reload, workerlar qayta, health check — muvaffaqiyatsiz bo'lsa avtomatik oldingi releasega qaytadi
#   7. eski releaselarni tozalash (oxirgi KEEP_RELEASES ta qoladi)
#
# Migratsiyalar swapdan OLDIN bajariladi: bir necha soniya eski kod yangi sxemada ishlaydi.
# Shuning uchun migratsiyalar faqat "kengaytiruvchi" (ustun qo'shish) bo'lishi kerak; ustun o'chirish
# keyingi releasega qoldiriladi. Avtomatik qaytishda migratsiyalar bekor QILINMAYDI.
set -Eeuo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib.sh
source "$HERE/lib.sh"
require_root
load_config

REF="${1:-${DEFAULT_REF:-main}}"
SKIP_BACKUP="${SKIP_BACKUP:-0}"

exec > >(tee -a /var/log/eduverse/deploy.log) 2>&1
exec 9>/run/eduverse-deploy.lock
flock -n 9 || die "boshqa deploy ishlayapti"

PREVIOUS="$(current_release)"
RELEASE="$RELEASES/$(date +%Y%m%d%H%M%S)"
SWITCHED=0

# `die` (exit) ham, kutilmagan xato (set -e) ham shu yerga keladi.
on_exit() {
    local code=$?
    [[ $code -eq 0 ]] && return 0
    if [[ "$SWITCHED" == "1" && -n "$PREVIOUS" && -d "$PREVIOUS" ]]; then
        log "Xato — oldingi releasega qaytilmoqda: $PREVIOUS"
        switch_current "$PREVIOUS"
        reload_services || true
    fi
    if [[ "$SWITCHED" == "0" && -d "$RELEASE" ]]; then
        rm -rf "$RELEASE"
    fi
    log "DEPLOY MUVAFFAQIYATSIZ (kod $code)"
}
trap on_exit EXIT

# ---------- 1. Kod ----------
log "Repo yangilanmoqda"
as_app git -C "$REPO_MIRROR" remote update --prune >/dev/null
SHA="$(as_app git -C "$REPO_MIRROR" rev-parse --verify "${REF}^{commit}")" || die "ref topilmadi: $REF"
log "Release: $RELEASE ($REF → ${SHA:0:12})"

as_app mkdir -p "$RELEASE/src"
as_app bash -c "git -C '$REPO_MIRROR' archive '$SHA' | tar -x -C '$RELEASE/src'"
as_app mv "$RELEASE/src/eduverse-backend" "$RELEASE/backend"
as_app mv "$RELEASE/src/deploy" "$RELEASE/deploy"
printf '%s\n' "$SHA" | as_app tee "$RELEASE/REVISION" >/dev/null

# ---------- 2. Build ----------
log "Composer (production)"
as_app bash -c "cd '$RELEASE/backend' && composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress"

log "Frontend build"
as_app bash -c "cd '$RELEASE/src/eduverse-frontend' && npm ci --no-audit --no-fund && npm run build"
as_app mv "$RELEASE/src/eduverse-frontend/dist" "$RELEASE/frontend"
rm -rf "$RELEASE/src"

# ---------- 3. Shared fayllar va tekshiruv ----------
rm -rf "$RELEASE/backend/storage"
as_app ln -s "$SHARED/storage" "$RELEASE/backend/storage"
as_app ln -sf "$SHARED/.env" "$RELEASE/backend/.env"
as_app mkdir -p "$RELEASE/backend/bootstrap/cache"

log "eduverse:doctor"
artisan "$RELEASE" eduverse:doctor

# ---------- 4. Zaxira va migratsiya ----------
if [[ "$SKIP_BACKUP" != "1" ]]; then
    log "Migratsiyadan oldingi zaxira"
    as_app bash "$RELEASE/deploy/scripts/backup.sh" --db-only --tag "pre-${SHA:0:12}"
fi
log "Migratsiyalar"
artisan "$RELEASE" migrate --force --no-interaction

# ---------- 5. Kesh va almashtirish ----------
artisan "$RELEASE" config:cache
artisan "$RELEASE" route:cache
artisan "$RELEASE" event:cache
artisan "$RELEASE" view:cache

log "current → $RELEASE"
SWITCHED=1
switch_current "$RELEASE"

# ---------- 6. Xizmatlar va tekshiruv ----------
reload_services
health_check || die "health check o'tmadi (https://$DOMAIN/up yoki bosh sahifa)"
SWITCHED=2   # muvaffaqiyatli — bundan keyingi xatoda release qaytarilmaydi

# Skriptlarning o'zi ham yangilanadi.
cp -f "$RELEASE/deploy/scripts/"*.sh /opt/eduverse/
chmod 0755 /opt/eduverse/*.sh

# ---------- 7. Tozalash ----------
mapfile -t OLD < <(find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -r | tail -n +"$((KEEP_RELEASES + 1))")
for name in "${OLD[@]}"; do
    [[ "$RELEASES/$name" == "$(current_release)" ]] && continue
    rm -rf "${RELEASES:?}/$name"
done

log "DEPLOY MUVAFFAQIYATLI: ${SHA:0:12} ($REF)"
