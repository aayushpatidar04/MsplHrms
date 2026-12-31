# Installation

These steps are for one Ubuntu 24.04 server. The KPI software runs on shared hosting; HRMS cannot, because it needs Redis and permanently running background services. Start with 4 cores, 8 GB RAM and 100 GB disk.

## 1. Packages

```bash
sudo apt update
sudo apt install -y nginx mariadb-server redis-server unzip git composer \
  php8.3-{fpm,cli,mysql,redis,mbstring,intl,gd,zip,xml,curl,bcmath}
# Node 22: from nodejs.org or the NodeSource repository
```

## 2. Database

```sql
CREATE DATABASE mspl_hrms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'mspl_hrms'@'localhost' IDENTIFIED BY '<long random password>';
GRANT ALL ON mspl_hrms.* TO 'mspl_hrms'@'localhost';
-- only until the KPI cut-over is finished:
GRANT ALL ON kpi_staging.* TO 'mspl_hrms'@'localhost';
```

Copy `deploy/mysql/mspl-hrms.cnf` to `/etc/mysql/mariadb.conf.d/` and `deploy/redis/mspl-hrms.conf` settings into the Redis configuration, then restart both.

## 3. Application

```bash
sudo useradd -r -m -d /var/www/mspl-hrms -s /bin/bash hrms      # match the paths and user in deploy/
# unpack the source into /var/www/mspl-hrms, owned by that user
cp .env.example .env && chmod 600 .env
composer install --no-dev
php artisan key:generate
```

Fill in `.env`: address, database, Redis, mail, and the three `REVERB_APP_` values (any random strings). Keep a copy of `APP_KEY` in your password safe: bank and statutory numbers cannot be read without it.

## 4. Web server and services

Copy the files from `deploy/nginx`, `deploy/php` and `deploy/systemd` (or `deploy/supervisor`) and change the domain and paths at the top. Get a certificate, for example with certbot. Then:

```bash
sudo nginx -t && sudo systemctl reload nginx php8.3-fpm
sudo systemctl daemon-reload
sudo systemctl enable mspl-hrms-horizon mspl-hrms-reverb mspl-hrms-scheduler.timer
```

## 5. First deployment

```bash
SKIP_BACKUP=1 scripts/deploy.sh
sudo systemctl start mspl-hrms-horizon mspl-hrms-reverb mspl-hrms-scheduler.timer
php artisan hrms:admin you@yourcompany.com     # asks for a password
php artisan hrms:health
```

On the first run the final health check reports Horizon and Reverb as stopped until you start them.

Sign in, set up two-step sign-in, then open Administration > Set-up guide. It lists what is still missing.

## Docker instead

Fill in `.env`, then `docker compose up -d --build` and:

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --class=MasterSeeder --force
docker compose exec app php artisan hrms:admin you@yourcompany.com
```

Put an HTTPS proxy in front of port 8000.
