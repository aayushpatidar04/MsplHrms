# MSPL HRMS

One HR system for Mahavir Sys Power Pvt. Ltd., with the KPI software built in. Web application, REST API and mobile app share one database, one login and one approval engine.

| Part | Built with |
|---|---|
| Server | Laravel 13, PHP 8.3, MariaDB 10.11+ or MySQL 8, Redis, Horizon, Reverb |
| Web | Vue 3, TypeScript, Inertia, Tailwind, shadcn-vue |
| Mobile | Flutter (Android and iOS) in `mobile/` |

## Try it on your computer

You need PHP 8.3 (redis, pdo_mysql, intl, gd, zip, pcntl), Composer, Node 22, MariaDB and Redis.

```bash
composer install
npm ci
cp .env.example .env          # set APP_ENV=local, APP_DEBUG=true, APP_URL=http://127.0.0.1:8000, SESSION_SECURE_COOKIE=false,
                              # HRMS_TWO_FACTOR_REQUIRED=false, the DB_ values, any REVERB_APP_ID/KEY/SECRET,
                              # REVERB_HOST=127.0.0.1, REVERB_PORT=8080, REVERB_SCHEME=http, REVERB_ALLOWED_ORIGINS=127.0.0.1
php artisan key:generate
php artisan migrate --seed --seeder=MasterSeeder
HRMS_DEMO_PASSWORD='choose-one' php artisan db:seed --class=DemoSeeder     # fictional people, never in production
npm run build
php artisan serve &  php artisan horizon &  php artisan reverb:start &
```

Demo logins: `admin`, `management`, `hr`, `finance`, `payroll`, `head`, `manager`, `executive`, `servicehead`, `engineer`, `it`, all `@example.com`.

## Where to read next

| You want to | Read |
|---|---|
| Install on a server, or upgrade | [INSTALLATION](docs/INSTALLATION.md), [DEPLOYMENT](docs/DEPLOYMENT.md) |
| Bring the KPI software across | [ADMIN_MANUAL](docs/ADMIN_MANUAL.md#moving-from-the-kpi-software) |
| Set up HR policies and payroll | [ADMIN_MANUAL](docs/ADMIN_MANUAL.md), [PAYROLL_CONFIGURATION](docs/PAYROLL_CONFIGURATION.md) |
| Build the mobile app | [FLUTTER_SETUP](docs/FLUTTER_SETUP.md), [FIREBASE_SETUP](docs/FIREBASE_SETUP.md) |
| Connect SAP, CRM, STMS, PEMS, biometric | [INTEGRATION_GUIDE](docs/INTEGRATION_GUIDE.md) |
| Understand or extend the code | [ARCHITECTURE](docs/ARCHITECTURE.md), [DATABASE_SCHEMA](docs/DATABASE_SCHEMA.md), [API_DOCUMENTATION](docs/API_DOCUMENTATION.md) |
| Know what was and was not tested | [TEST_REPORT](docs/TEST_REPORT.md), [KNOWN_LIMITATIONS](docs/KNOWN_LIMITATIONS.md) |

## Folders

```
app/Domain      business rules, one folder per area (Attendance, Kpi, Leave, Payroll, Workflow, ...)
app/Http        web pages and API controllers
config/hrms*.php  modules, roles, permissions, records and workflows
database        migrations and seeders
resources/js    web application
mobile          Flutter application
deploy, docker, scripts   server configuration, containers, deploy/backup/restore
docs            manuals and reference
tests           unit, feature, concurrency, browser and load tests
```
