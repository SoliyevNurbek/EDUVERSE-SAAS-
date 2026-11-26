# EDUVERSE SaaS

EDUVERSE is a multi-tenant education marketplace. This repository brings the
architecture documentation and the first frontend/backend scaffolds together.

## Repository layout

- `docs/` — architecture, database, security, and API specifications.
- `eduverse-frontend/` — React, TypeScript, Vite, Tailwind CSS, and shadcn/ui.
- `eduverse-backend/` — Laravel 13 modular-monolith scaffold.

Current state (MVP): OTP login, marketplace, course studio with YouTube lessons,
enrollment, manual payment confirmation, student progress, parent portal,
center/platform admin and Telegram linking work end to end; the React app talks
to the `/api/v1` backend through the Vite proxy. Click/Payme, WebAuthn, private
HLS video and the other modules in `docs/` are not implemented yet. See
`PROGRESS.md` for the live status.

Demo data: `php artisan migrate --seed`, then sign in with `+998900000001` …
`+998900000006` (platform admin, center admin, teacher, student, parent,
independent teacher). With `OTP_EXPOSE_CODE=true` in a local `.env` the OTP
code is shown on screen.

## Local development

Frontend:

```powershell
Set-Location .\eduverse-frontend
npm install
npm run dev
```

Backend (PHP 8.3+, Composer, and MySQL 8.4 from OpenServer at host `mysql-8.4`; create the `eduverse` database first):

```powershell
Set-Location .\eduverse-backend
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
php artisan migrate
php artisan serve --port=8000
```

Background workers. Without them, Telegram notifications stay queued and are never sent.
Email codes are sent immediately and do not need a worker.
Run each in its own terminal from `eduverse-backend`:

```powershell
php artisan queue:work --tries=3   # sends queued Telegram messages
php artisan schedule:work          # lesson reminders every 5 min, timetable extension nightly
php artisan telegram:poll          # local only: center bots receive /start without an HTTPS webhook
```

In production, use one cron entry (`* * * * * php artisan schedule:run`) and a
supervised `queue:work`. Set an `https://` `APP_URL` so center bots use webhooks
and `telegram:poll` is not needed.

Run checks from each app directory with `npm run build`, `npm run lint`, and
`php artisan test`. PHP is not on PATH under OpenServer; call it as
`D:\OSPanel\modules\PHP-8.4\php.exe` or open the OpenServer console.

## Privacy and licensing

Keep the GitHub repository private. Never commit `.env` files, credentials,
local databases, dependencies, or build output. `LICENSE` reserves rights in
original EDUVERSE materials for Nurbek Soliyev; third-party scaffolds, assets,
and packages remain under their respective upstream licenses.
