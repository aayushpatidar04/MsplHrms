# Backup and restore

A backup is one encrypted file with the database and all private files (documents, receipts, KPI proofs).

## Set up

```bash
sudo mkdir -p /etc/mspl-hrms /var/backups/mspl-hrms
openssl rand -base64 48 | sudo tee /etc/mspl-hrms/backup.key
sudo chown -R hrms /etc/mspl-hrms /var/backups/mspl-hrms && sudo chmod 600 /etc/mspl-hrms/backup.key
```

Set `BACKUP_ENABLED=true` in `.env`. The scheduler then runs it daily at 01:30 and removes copies older than `BACKUP_KEEP_DAYS`.

**Keep `backup.key` and `APP_KEY` somewhere other than this server.** Without the first a backup cannot be opened; without the second the bank and statutory numbers inside it cannot be read. Copy the backup folder to another location every day: a copy on the same server does not protect you from losing the server.

## Restore

```bash
scripts/restore.sh /var/backups/mspl-hrms/hrms-YYYYMMDD-HHMMSS.tar.enc mspl_hrms_check      # into a separate database
scripts/restore.sh <file> mspl_hrms --with-files                                           # over the live one: asks first
```

Rehearse the first form every three months and write down how long it took. That time is your real recovery time.
