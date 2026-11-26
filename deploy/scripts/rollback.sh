#!/usr/bin/env bash
# EDUVERSE — oldingi releasega qaytish (root sifatida):
#   sudo /opt/eduverse/rollback.sh            # bittasi oldingi release
#   sudo /opt/eduverse/rollback.sh 20261126120000
#
# Faqat KODni qaytaradi. Migratsiyalar bekor qilinmaydi (yangi yozuvlar yo'qolishi mumkin).
# Ma'lumotni tiklash kerak bo'lsa — DEPLOYMENT.md "Rollback" bo'limi, qo'lda va tasdiq bilan.
set -Eeuo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=lib.sh
source "$HERE/lib.sh"
require_root
load_config

exec > >(tee -a /var/log/eduverse/deploy.log) 2>&1
exec 9>/run/eduverse-deploy.lock
flock -n 9 || die "deploy ishlayapti — tugashini kuting"

CURRENT_REL="$(current_release)"

if [[ $# -ge 1 ]]; then
    TARGET="$RELEASES/$1"
else
    TARGET=""
    while IFS= read -r name; do
        if [[ "$RELEASES/$name" != "$CURRENT_REL" && "$RELEASES/$name" < "$CURRENT_REL" ]]; then
            TARGET="$RELEASES/$name"
            break
        fi
    done < <(find "$RELEASES" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -r)
fi

[[ -n "$TARGET" && -d "$TARGET" ]] || die "qaytish uchun release topilmadi. Mavjudlari: $(ls "$RELEASES" | tr '\n' ' ')"
[[ -f "$TARGET/frontend/index.html" && -f "$TARGET/backend/artisan" ]] || die "$TARGET to'liq release emas"
[[ "$TARGET" != "$CURRENT_REL" ]] || die "$TARGET allaqachon joriy"

log "Rollback: $CURRENT_REL → $TARGET ($(cat "$TARGET/REVISION" 2>/dev/null || echo '?'))"
switch_current "$TARGET"
reload_services
if health_check; then
    log "ROLLBACK MUVAFFAQIYATLI"
else
    die "rollbackdan keyin ham health check o'tmadi — loglarni tekshiring: $SHARED/storage/logs, /var/log/nginx/eduverse.error.log"
fi
