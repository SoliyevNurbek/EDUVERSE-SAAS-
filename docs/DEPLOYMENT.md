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

## 3. Production Deployment (Ubuntu LTS; release TBD)

Select an Ubuntu LTS release and matching supported PHP/MySQL packages after the backend framework and provider requirements are known. The package-install commands and Nginx configuration below are illustrative and have not been tested on a production host.

### Server Requirements

| Resource | Minimum | Recommended |
|---|---|---|
| CPU / RAM / disk | To be sized from workload and load tests | Not yet determined |
| OS | Supported Ubuntu LTS release | Select before implementation |
| PHP / MySQL / Nginx | Versions compatible with the supported Laravel release | Pin and test one target matrix in CI/staging |

### Initial Server Setup

```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install required packages
sudo apt install -y nginx mysql-server php8.3-fpm php8.3-mysql \
  php8.3-xml php8.3-curl php8.3-mbstring php8.3-zip php8.3-redis \
  php8.3-gd php8.3-intl php8.3-sodium php8.3-bcmath \
  redis-server supervisor certbot python3-certbot-nginx \
  git curl unzip ffmpeg

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Install Node.js (via nvm)
curl -o- https://raw.githubusercontent.com/nvm-sh/nvm/v0.39.7/install.sh | bash
nvm install 24
nvm use 24
```

### Production Nginx Config

```nginx
server {
    listen 80;
    server_name eduverse.uz *.eduverse.uz;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name eduverse.uz *.eduverse.uz;

    ssl_certificate /etc/letsencrypt/live/eduverse.uz/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/eduverse.uz/privkey.pem;

    root /var/www/eduverse-backend/public;
    index index.php;

    client_max_body_size 150M;

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains";

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~* \.(jpg|jpeg|png|gif|ico|css|js|woff2)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
}
```

### Supervisor Config (Queue Workers)

```ini
; /etc/supervisor/conf.d/eduverse-workers.conf

[program:eduverse-worker-default]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/eduverse-backend/artisan queue:work --queue=default --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/log/eduverse/worker-default.log

; Hozir barcha ishlar (Telegram, email) `default` navbatida. Alohida navbat (notifications,
; payments, video-processing) faqat kodda `->onQueue(...)` qo'shilgandan keyin ochiladi.
```

### Production `.env` (minimum)

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.eduverse.uz          # https — markaz botlari avtomatik webhook rejimida ishlaydi
FRONTEND_URL=https://eduverse.uz
AUTH_EXPOSE_CODES=false
QUEUE_CONNECTION=database                # yoki redis
MAIL_MAILER=smtp                         # MAIL_HOST / MAIL_PORT / MAIL_USERNAME / MAIL_PASSWORD
MAIL_FROM_ADDRESS=noreply@eduverse.uz
GOOGLE_CLIENT_ID=...apps.googleusercontent.com   # Authorized JS origin: https://eduverse.uz
TELEGRAM_BOT_TOKEN=...                   # platforma boti (markaz botlari kabinetdan ulanadi)
TELEGRAM_BOT_USERNAME=...
TELEGRAM_WEBHOOK_SECRET=...              # tasodifiy 32+ belgi
```

Deploydan oldin va keyin: `php artisan eduverse:doctor`. U xavfli sozlama (FAIL) bo'lsa 1 qaytaradi
va deploy to'xtatilishi kerak. Platforma boti webhooki: `php artisan telegram:webhook`.

### Laravel Scheduler (Cron)

```bash
# crontab -e (www-data user)
* * * * * cd /var/www/eduverse-backend && php artisan schedule:run >> /dev/null 2>&1
```

---

## 4. Deployment Procedure (required gates)

This sequence is a future runbook outline, not an executable production script:

1. Review the release, dependency lockfiles, migration plan, feature flags, and rollback compatibility.
2. Verify a recent encrypted backup and a successful restore test; record the backup identifier before any schema change.
3. Build immutable backend/frontend release artifacts in CI; do not build from an unreviewed working tree on the production server.
4. Deploy the new release to a separate release directory and validate configuration, health checks, and `nginx -t`.
5. Apply only reviewed, backward-compatible expand/contract migrations. Any destructive migration requires a verified backup and explicit approval.
6. Switch traffic using an atomic release-pointer strategy, run smoke checks, and monitor errors, queues, and payment/webhook processing.
7. Restart workers in a controlled manner and verify queue health; retain the previous release until rollback is no longer needed.

Use least-privilege deployment credentials, never place secrets in Git or command history, and do not claim zero downtime until the actual deployment topology and schema migration strategy have been tested.

---

## 5. Rollback Procedure

1. Pause or disable the affected feature/traffic path if continued operation risks data integrity.
2. Identify the last known-good immutable release and confirm its compatibility with the current database schema.
3. Switch traffic back to that release using the approved release mechanism; restart/reload only the affected services and verify health.
4. If data restoration is required, stop and obtain explicit approval after verifying the exact backup, restore point, and impact. Never restore an unverified backup or automatically reverse a migration that may have accepted new writes.
5. Reconcile queued jobs, payment provider state, and ledger entries before reopening traffic; record the incident and follow-up actions.

---

## 6. SSL Certificate

```bash
# Wildcard cert for *.eduverse.uz (requires DNS challenge)
sudo certbot certonly --manual --preferred-challenges dns \
  -d eduverse.uz -d *.eduverse.uz

# Auto-renewal (already handled by certbot timer, verify with:)
sudo certbot renew --dry-run
```

---

## 7. Backup Strategy

- Define RPO/RTO, encryption, key custody, off-site retention, and legal retention before production.
- Back up MySQL consistently using a least-privilege backup account; capture required uploaded-file/object-storage metadata and application configuration separately.
- Monitor backup completion and integrity. A backup is not verified until an isolated restore test succeeds and is recorded.
- Restrict restore/delete permissions; retention cleanup must be narrowly scoped, reviewed, and tested against legal holds.
- Keep secrets out of backup logs and command-line arguments; protect backups at rest and in transit.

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
