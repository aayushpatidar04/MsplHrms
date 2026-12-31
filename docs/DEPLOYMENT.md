# Deployment, upgrade and rollback

## Upgrade

```bash
cd /var/www/mspl-hrms
# put the new source in place, keeping .env and storage/
scripts/deploy.sh
```

The script stops on the first problem. It checks `.env`, installs packages, builds the web application, takes an encrypted backup, switches on maintenance mode, migrates, refreshes caches, restarts Horizon and Reverb, and checks health. It never drops or resets the database. Take a copy of the old source folder first: rollback needs it.

## Rollback

1. `php artisan down`
2. Put the previous source folder back, keeping `.env` and `storage/`.
3. If the failed release changed the database, restore the backup the script took: `scripts/restore.sh <file> mspl_hrms`. Everything entered since that backup is lost, so decide quickly.
4. `composer install --no-dev && npm ci && npm run build && php artisan optimize && php artisan up`
5. `php artisan hrms:health`

## What must be running

| Service | Purpose | If it stops |
|---|---|---|
| Nginx, PHP-FPM | Web and API | Site is down |
| MariaDB, Redis | Data, sessions, queues | Site is down |
| Horizon | Notifications, imports, reports, payroll | Work waits and continues later |
| Reverb | Live updates | Pages still work; they refresh on reload |
| Scheduler timer | Attendance at 05:30, reminders, escalations, leave credit, backup | Those stop |

`GET /up` answers 200 while the application is running. `php artisan hrms:health` checks every service and exits 1 on a problem: call both from your monitoring. Horizon's own screen is at `/horizon` for system administrators.

## Several servers

Point all servers at the same database and Redis, put `storage/app` on shared storage, and run the scheduler everywhere: each job still runs once. Reverb needs `REVERB_SCALING_ENABLED=true` with more than one Reverb server.

## CI

`.github/workflows/ci.yml` runs style, tests, types, web build, and Flutter analysis and tests. It has not been executed yet: the first push will show whether it needs changes.
