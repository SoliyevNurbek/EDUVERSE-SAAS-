# EDUVERSE — Deployment Guide

> **Scope:** Initial deployment approach | **Status:** Draft only; snippets are untested and must not be used as a production runbook

---

## 1. Environments

| Environment | Host | Purpose |
|---|---|---|
| Local Dev | Windows 10 + OpenServer | Development & testing |
| Staging | Ubuntu LTS (optional) | Pre-production validation |
| Production | Ubuntu LTS (release to be selected) | Live serving |

---

## 2. Local Development Setup (Windows + OpenServer)

### Prerequisites

| Tool | Version Available | Notes |
|---|---|---|
| PHP | 8.3.30 and 8.4.19 binaries present | CLI runs by absolute path; PHP is not on current PATH; web SAPI not checked |
| MySQL | 8.0.45 and 8.4.8 clients present | No server running during audit; choose a supported server target |
| Nginx | 1.29.5 binary present | Not running during audit |
| Node.js | 24.14.0 | In system PATH |
| npm | 11.9.0 | In system PATH |
| Git | 2.52.0.windows.1 | In system PATH |
| Composer | Wrapper present | Not usable in audit: referenced `composer.phar` could not be opened |

The current C: and D: drives had about 9.1 GiB and 22.1 GiB free, respectively, at audit time. Keep video assets and large generated artifacts in object storage or another approved location.

> **Status:** The monorepo and local frontend/backend scaffolds now exist. These snippets describe local scaffold startup only; they are not a production runbook. Do not run EDUVERSE migrations until the schema is approved.

### Local Backend Setup

```powershell
# 1. Set PHP in PATH for this session
$env:PATH = "D:\OSPanel\modules\PHP-8.3;" + $env:PATH

# 2. Use the existing backend scaffold
Set-Location D:\OSPanel\home\EDUVERSE-SAAS-\eduverse-backend
composer install

# 3. Configure .env
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate

# 4. Start the Laravel development server
php artisan serve --port=8000

# Do not run application migrations before schema approval.
# Future queue workers run in a separate terminal after those workflows exist:
# php artisan queue:work --queue=default,notifications,payments
```

### Local Frontend Setup

```powershell
Set-Location D:\OSPanel\home\EDUVERSE-SAAS-\eduverse-frontend
npm ci
npm run dev
```

### OpenServer Virtual Host Configuration

```nginx
# D:\OSPanel\config\Nginx\vhosts\eduverse.conf
server {
    listen 80;
    server_name eduverse.local *.eduverse.local;
    root D:/OSPanel/home/eduverse-backend/public;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass php-8.3;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

Add to Windows hosts file (`C:\Windows\System32\drivers\etc\hosts`):
```
127.0.0.1  eduverse.local
127.0.0.1  test-tenant.eduverse.local
```

---

## 3. Production Deployment (Ubuntu 24.04 + Nginx)

Barcha fayllar `deploy/` papkasida. Skriptlar sintaksisi, shablonlar va nginx konfiguratsiyasi CI'da
(`deploy-config` job: shellcheck + `nginx:1.24` da `nginx -t`) tekshiriladi. Release yig'ish
(`composer --no-dev`, frontend build, migrate, keshlar, doctor) va nginx marshrutlari lokalda haqiqiy
release ustida sinalgan. To'liq `provision.sh` hali haqiqiy Ubuntu serverda ishga tushirilmagan —
birinchi o'rnatishni staging serverda qiling.

### Topologiya

```
https://eduverse.uz ─ nginx ─┬─ /             → releases/<vaqt>/frontend   (React SPA, index.html fallback)
                             ├─ /assets/*     → 1 yil kesh (Vite xeshlangan fayllar)
                             ├─ /api/*, /up   → php-fpm (pool `eduverse`) → backend/public/index.php
                             └─ www., http:// → 301 https://eduverse.uz
```

Bitta domen bo'lgani uchun CORS kerak emas; Telegram/Click/Payme webhooklari `https://eduverse.uz/api/v1/webhooks/...`.

```
/var/www/eduverse/
├── repo.git               # bare mirror (deploy key bilan, faqat o'qish)
├── releases/20261126…/    # backend/ frontend/ deploy/ REVISION   (oxirgi 5 tasi saqlanadi)
├── current -> releases/…  # atomik symlink
├── shared/.env            # 600, egasi `eduverse`
├── shared/storage/        # loglar, sessiyalar, to'lov cheklari (app/private)
└── backups/               # 700
/etc/eduverse/deploy.conf  # DOMAIN, APP_DIR, REPO_URL, KEEP_RELEASES, BACKUP_*
/opt/eduverse/*.sh         # deploy/rollback skriptlari (har deployda yangilanadi)
```

| Fayl | O'rnatiladigan joy |
|---|---|
| `deploy/nginx/eduverse.conf` + `snippets/` | `/etc/nginx/sites-available/eduverse`, `/etc/nginx/snippets/` |
| `deploy/php/eduverse-pool.conf` | `/etc/php/8.4/fpm/pool.d/eduverse.conf` (opcache `validate_timestamps=0`) |
| `deploy/supervisor/eduverse-worker.conf` | `/etc/supervisor/conf.d/` — 2 ta `queue:work` (default) + 1 ta `eduverse-video` (video navbati, timeout 2 soat) |
| `deploy/cron/eduverse` | `/etc/cron.d/eduverse` — `schedule:run` har daqiqa, zaxira 03:30 |
| `deploy/logrotate/eduverse` | `/etc/logrotate.d/eduverse` — 14 kun |
| `deploy/env.production.example` | `shared/.env` shabloni |

### Birinchi o'rnatish

1. Server: Ubuntu 24.04, boshlanish uchun 2 vCPU / 4 GB RAM / 40 GB SSD (yuklama testidan keyin aniqlanadi).
2. DNS: `eduverse.uz` va `www.eduverse.uz` A/AAAA yozuvlari shu serverga.
3. Repo private bo'lsa: `REPO_URL` ni SSH ko'rinishida bering (`git@github.com:...`). Provision `eduverse` foydalanuvchisi uchun
   ed25519 kalit yaratadi va klonlash muvaffaqiyatsiz bo'lsa public kalitni ekranga chiqaradi — uni GitHub → Settings →
   Deploy keys ga **faqat o'qish** huquqi bilan qo'shing va skriptni qayta ishga tushiring.
4. Provision (qayta ishga tushirish xavfsiz):
   ```bash
   git clone https://github.com/ORG/EDUVERSE-SAAS-.git /tmp/eduverse && cd /tmp/eduverse
   sudo DOMAIN=eduverse.uz CERTBOT_EMAIL=admin@eduverse.uz \
        REPO_URL=git@github.com:ORG/EDUVERSE-SAAS-.git bash deploy/scripts/provision.sh
   ```
   O'rnatiladi: nginx, PHP 8.4 (ondrej PPA), MySQL 8, Node 24, supervisor, certbot; `eduverse` foydalanuvchisi;
   MySQL baza+foydalanuvchi (tasodifiy parol); `shared/.env` (APP_KEY, DB paroli, TELEGRAM_WEBHOOK_SECRET avtomatik);
   Let's Encrypt (webroot), nginx, php-fpm pool, supervisor, cron, logrotate, ufw (22, 80, 443).
   DNS hali tayyor bo'lmasa: `SKIP_CERTBOT=1`, keyin qayta ishga tushiring.
5. `sudo -u eduverse nano /var/www/eduverse/shared/.env` — SMTP, `GOOGLE_CLIENT_ID`, `TELEGRAM_BOT_TOKEN/USERNAME`.
   Google Cloud'da Authorized JavaScript origin: `https://eduverse.uz`.
6. `sudo /opt/eduverse/deploy.sh main`
7. Platforma boti: `sudo -u eduverse php8.4 /var/www/eduverse/current/backend/artisan telegram:webhook`
8. Tekshiruv: `sudo -u eduverse php8.4 /var/www/eduverse/current/backend/artisan eduverse:doctor` — FAIL bo'lmasligi kerak.

### Production `.env`

To'liq shablon — `deploy/env.production.example`. Majburiy: `APP_ENV=production`, `APP_DEBUG=false`,
`APP_URL`/`FRONTEND_URL` https, `AUTH_EXPOSE_CODES=false`, `QUEUE_CONNECTION=database`, `MAIL_MAILER=smtp`,
`SESSION_SECURE_COOKIE=true`. `eduverse:doctor` xavfli sozlamada FAIL qaytaradi va deploy to'xtaydi.

---

## 4. Deployment Procedure

```bash
sudo /opt/eduverse/deploy.sh            # DEFAULT_REF (main)
sudo /opt/eduverse/deploy.sh v1.2.0     # tag yoki commit
```

`deploy.sh` (log: `/var/log/eduverse/deploy.log`; bir vaqtda faqat bitta deploy — `flock`):

1. `repo.git` yangilanadi, ref aniq commitga aylantiriladi, `git archive` → `releases/<vaqt>/` (`REVISION` fayli).
2. `composer install --no-dev --optimize-autoloader`; frontend `npm ci && npm run build` → `frontend/`.
3. `shared/.env` va `shared/storage` ulanadi; `eduverse:doctor` — FAIL bo'lsa to'xtaydi.
4. MySQL zaxira (`backups/<vaqt>-pre-<sha>-db.sql.gz`), keyin `migrate --force`.
5. `config:cache`, `route:cache`, `event:cache`, `view:cache`; `current` atomik almashtiriladi.
6. php-fpm reload (opcache), `supervisorctl update`, `queue:restart`; health check (`/up` va bosh sahifa, server ichidan HTTPS).
   Muvaffaqiyatsiz bo'lsa — avtomatik oldingi releasega qaytadi.
7. Eski releaselar tozalanadi (oxirgi `KEEP_RELEASES`).

1–5-qadamlarda xato bo'lsa `current` o'zgarmaydi va yarim release o'chiriladi.

**Migratsiya qoidasi (expand/contract):** migratsiya swapdan oldin ishlaydi — bir necha soniya eski kod yangi
sxema bilan ishlaydi. Shuning uchun bitta releaseda faqat qo'shuvchi o'zgarish (yangi jadval/ustun — nullable yoki default bilan).
Ustunni o'chirish yoki nomini o'zgartirish — kod undan foydalanishni to'xtatgan keyingi releaseda. Avtomatik qaytish migratsiyani bekor qilmaydi.

Frontend hozir serverda yig'iladi (oddiylik uchun). Keyinroq: CI'da artefakt yig'ib, serverga faqat tayyor arxivni yuborish.

---

## 5. Rollback Procedure

```bash
sudo /opt/eduverse/rollback.sh                    # bittasi oldingi release
sudo /opt/eduverse/rollback.sh 20261126120000     # aniq release
```

Kodni qaytaradi (symlink, php-fpm reload, workerlar qayta, health check). Ma'lumotlar bazasi qaytarilmaydi.

Bazani tiklash kerak bo'lsa (faqat aniq zarurat va tasdiq bilan):
1. Saytni to'xtating: `sudo -u eduverse php8.4 /var/www/eduverse/current/backend/artisan down`.
2. Qaysi zaxira ekanini aniqlang (`ls -l /var/www/eduverse/backups`) va undan keyin yozilgan ma'lumot yo'qolishini baholang
   (ayniqsa to'lovlar — Click/Payme kabinetidagi holat bilan solishtiring).
3. Avval alohida bazaga tiklab tekshiring, keyin: `gunzip -c <fayl>-db.sql.gz | mysql eduverse`.
4. `artisan up`, navbat va to'lovlarni solishtiring, hodisani yozib qo'ying.

---

## 6. SSL Certificate

`provision.sh` Let's Encrypt sertifikatini webroot usuli bilan oladi (`eduverse.uz`, `www.eduverse.uz`).
`certbot.timer` avtomatik yangilaydi, yangilangach nginx qayta o'qiydi (`renewal-hooks/deploy/reload-nginx.sh`).
Tekshirish: `sudo certbot renew --dry-run`. Markazlar uchun subdomenlar (`*.eduverse.uz`) kerak bo'lganda — DNS challenge bilan wildcard.

---

## 7. Backup Strategy

- `deploy/scripts/backup.sh` har kuni 03:30 (cron): `mysqldump --single-transaction` + `storage/app` (to'lov cheklari) →
  `/var/www/eduverse/backups/`, 600 huquq, `BACKUP_RETENTION_DAYS` (14) kun saqlanadi. Parol buyruq satrida ko'rinmaydi.
- Har deploydan oldin qo'shimcha DB zaxira (`--db-only --tag pre-<sha>`).
- **Bitta serverdagi zaxira — to'liq zaxira emas.** `deploy.conf` da `BACKUP_RCLONE_REMOTE` (masalan Backblaze B2 / S3) ni sozlang va `rclone` o'rnating. Shaxsiy videolar (`storage/app/private/videos`) kunlik `tar` ga kirmaydi — ular faqat shu rclone orqali inkremental nusxalanadi, ya'ni rclone sozlanmasa videolarning zaxirasi yo'q.
- Oyiga bir marta alohida bazaga tiklash sinovi: `gunzip -c ...-db.sql.gz | mysql eduverse_restore_test`, asosiy jadvallardagi yozuvlar sonini solishtiring va natijani yozib boring.
- RPO hozir ≤ 24 soat (kunlik zaxira). Kamroq kerak bo'lsa — MySQL binlog yoki boshqariladigan DB.

---

## 8. Monitoring

| Tool | Purpose | Setup |
|---|---|---|
| Nginx access logs | Request traffic | Built-in |
| Laravel Telescope | Debug (dev only) | `composer require laravel/telescope` |
| Laravel log | App errors | `/storage/logs/laravel.log` |
| Supervisor logs | Worker health | `/var/log/eduverse/` |
| MySQL slow query log | DB performance | `slow_query_log = ON` in my.cnf |
| Uptime monitoring | Site availability | UptimeRobot (free tier) |
