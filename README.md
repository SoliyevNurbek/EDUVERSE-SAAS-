# EDUVERSE SaaS

EDUVERSE is a multi-tenant education marketplace. This repository brings the
architecture documentation and the first frontend/backend scaffolds together.

## Repository layout

- `docs/` — architecture, database, security, and API specifications.
- `eduverse-frontend/` — React, TypeScript, Vite, Tailwind CSS, and shadcn/ui.
- `eduverse-backend/` — Laravel 13 modular-monolith scaffold.

The application folders are scaffolds: role workspaces are placeholders, the
API is not connected, and production business logic and EDUVERSE database
migrations are not implemented. Review the design documents before enabling
application migrations.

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

Run checks from each app directory with `npm run build`, `npm run lint`, and
`php artisan test`. Do not run EDUVERSE migrations until the schema is approved.

## Privacy and licensing

Keep the GitHub repository private. Never commit `.env` files, credentials,
local databases, dependencies, or build output. `LICENSE` reserves rights in
original EDUVERSE materials for Nurbek Soliyev; third-party scaffolds, assets,
and packages remain under their respective upstream licenses.
