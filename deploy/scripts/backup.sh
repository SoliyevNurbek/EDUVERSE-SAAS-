#!/usr/bin/env bash
# EDUVERSE — zaxira nusxa (ilova foydalanuvchisi yoki root):
#   backup.sh                      # MySQL + yuklangan fayllar (cron, har kuni); videolar — faqat rclone (inkremental)
#   backup.sh --db-only --tag X    # faqat MySQL (deploy.sh migratsiyadan oldin)
#
# Natija: $APP_DIR/backups/<vaqt>[-tag]-db.sql.gz va ...-files.tar.gz (600 huquq).
# Parol buyruq satrida ko'rinmaydi (vaqtinchalik --defaults-extra-file).
# Muddati o'tganlari (BACKUP_RETENTION_DAYS) o'chiriladi; BACKUP_RCLONE_REMOTE bo'lsa nusxa tashqariga ko'chiriladi.
# Tiklash sinovidan o'tmagan zaxira — zaxira emas: DEPLOYMENT.md "Zaxira" bo'limiga qarang.
set -Eeuo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib.sh
source "$HERE/lib.sh"
load_config

DB_ONLY=0
TAG=""
while [[ $# -gt 0 ]]; do
    case "$1" in
        --db-only) DB_ONLY=1; shift ;;
        --tag) TAG="-${2//[^A-Za-z0-9._-]/}"; shift 2 ;;
        *) die "noma'lum argument: $1" ;;
    esac
done

if [[ "$(id -un)" != "$APP_USER" ]]; then
    [[ $EUID -eq 0 ]] || die "$APP_USER yoki root sifatida ishga tushiring"
    args=()
    [[ "$DB_ONLY" == "1" ]] && args+=(--db-only)
    [[ -n "$TAG" ]] && args+=(--tag "${TAG#-}")
    exec sudo -H -u "$APP_USER" -- bash "$0" "${args[@]}"
fi

umask 077
ENV_FILE="$SHARED/.env"
DEST="$APP_DIR/backups"
STAMP="$(date +%Y%m%d-%H%M%S)$TAG"

DB_HOST="$(env_get "$ENV_FILE" DB_HOST)"
DB_PORT="$(env_get "$ENV_FILE" DB_PORT)"
DB_NAME="$(env_get "$ENV_FILE" DB_DATABASE)"
DB_USER="$(env_get "$ENV_FILE" DB_USERNAME)"
DB_PASS="$(env_get "$ENV_FILE" DB_PASSWORD)"

CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword="%s"\n' "${DB_HOST:-127.0.0.1}" "${DB_PORT:-3306}" "$DB_USER" "$DB_PASS" > "$CNF"

DB_FILE="$DEST/$STAMP-db.sql.gz"
log "MySQL → $DB_FILE"
mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --routines --triggers \
    --no-tablespaces --set-gtid-purged=OFF "$DB_NAME" | gzip -6 > "$DB_FILE.partial"
gzip -t "$DB_FILE.partial"
mv "$DB_FILE.partial" "$DB_FILE"

if [[ "$DB_ONLY" != "1" ]]; then
    FILES="$DEST/$STAMP-files.tar.gz"
    log "Yuklangan fayllar (cheklar) → $FILES"
    # Videolar kunlik arxivga kirmaydi: gigabaytlab, allaqachon siqilgan. Ular pastda inkremental sinxronlanadi.
    tar -czf "$FILES.partial" -C "$SHARED/storage/app"         --exclude=private/videos --exclude=private/video-uploads private public
    mv "$FILES.partial" "$FILES"
fi

if [[ -n "${BACKUP_RCLONE_REMOTE:-}" ]]; then
    if command -v rclone >/dev/null; then
        log "Tashqi nusxa → $BACKUP_RCLONE_REMOTE"
        rclone copy "$DEST" "$BACKUP_RCLONE_REMOTE" --include "$STAMP-*"
        # Tayyor HLS videolar: faqat yangi/o'zgarganlari ko'chiriladi (o'chirilgani tashqarida qoladi — tasodifdan himoya).
        if [[ "$DB_ONLY" != "1" && -d "$SHARED/storage/app/private/videos" ]]; then
            rclone copy "$SHARED/storage/app/private/videos" "$BACKUP_RCLONE_REMOTE/videos"
        fi
    else
        log "OGOHLANTIRISH: BACKUP_RCLONE_REMOTE berilgan, lekin rclone o'rnatilmagan"
    fi
fi

# Faqat o'zimiz yaratgan fayllar nomi bo'yicha, faqat shu papkada.
find "$DEST" -maxdepth 1 -type f \( -name '*-db.sql.gz' -o -name '*-files.tar.gz' -o -name '*.partial' \) \
    -mtime +"$BACKUP_RETENTION_DAYS" -delete

log "Zaxira tayyor: $STAMP"
