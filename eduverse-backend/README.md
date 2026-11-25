# EDUVERSE backend

Independent Laravel API backend for the EDUVERSE education marketplace. The
project is intended to evolve as a modular monolith; `app/Modules` is currently
an architectural placeholder, not a set of implemented business domains.

## Requirements

- PHP 8.3+
- Composer
- MySQL for the approved application schema

## Local development

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
php artisan serve --port=8000
```

Run the starter test suite with:

```powershell
php artisan test
```

Do not run application migrations yet. The initial domain schema, tenant
isolation rules, security design, and API contract are still being reconciled.
The framework's generated SQLite file and starter tables are local scaffold
artifacts only; they are not the approved EDUVERSE database.

The frontend is maintained separately in `eduverse-frontend`. Backend setup
does not install or build the frontend.

## License and repository security

The project is intended to be private. `LICENSE` covers only original
EDUVERSE-specific materials; Laravel scaffolding, third-party packages, assets,
and other upstream material retain their respective licenses. `.env`, Composer
dependencies, and local SQLite databases are excluded by `.gitignore`.
Dependabot is configured to check Composer dependencies weekly.
