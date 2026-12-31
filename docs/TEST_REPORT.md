# Test report

Version 1.0.0, 28 December 2026. Test machine: Ubuntu 24.04, 2 processor cores, PHP 8.3.6, MariaDB 10.11, Redis, Nginx 1.24, Chromium.

## Passed

| Check | Result |
|---|---|
| Unit and feature tests (`php artisan test`) | 98 passed, 11,419 assertions |
| Concurrency tests, separate processes | 2 passed: two leave requests cannot overdraw a balance, one approval pressed twice counts once, parallel punches make one record |
| Web unit tests (`npm test`) | 7 passed |
| TypeScript and code style | No errors |
| Browser tests over HTTPS on a production installation (`npm run test:e2e`) | 8 passed, including one that opens every screen and every form and fails on any script error |
| First installation and upgrade from the delivered archive with `scripts/deploy.sh` | Completed, all health checks green |
| Encrypted backup, restored into another database | Row counts equal |
| Import of the supplied KPI database, run twice | 89 people, 948 monthly sheets, 25,868 daily entries. The second run added nothing |
| KPI line scores against the old database | 4,681 of 4,714 equal (99.3%) |
| KPI ratings since July 2025 against the old database | 604 of 610 equal |
| PHP packages from the lock file, clean installation | Completed |

## Failed

None open. Found and fixed during testing: an error on the Users & access screen, a task field that was not saved, live updates that depended on the server reaching its own public address, old code served after an upgrade, and a sign-in limit that could have blocked a whole office.

## Measured

| Measurement | Result |
|---|---|
| API, 10 parallel users | 166 requests per second; slowest average 79 ms, 95% within 109 ms |
| API, 40 parallel users | 158 requests per second; 95% within 380 ms |
| Payroll for 1,000 fictional employees | 10.3 seconds |
| Attendance calculation for one day, 1,000 employees | 3.1 seconds |
| Management dashboard for 1,000 employees, not cached | 61 ms |
| Check-in appearing on the manager's open screen | 3.3 seconds including location, on a development server |

Load generator and server shared the same two cores. The API figures used a small demonstration database. They are not proof for 5,000 employees.

## Not run

| Item | Why |
|---|---|
| Flutter: analyze, unit, widget and integration tests, any build | Flutter could not be installed. Only a syntax check of all 39 Dart files (0 errors) and a comparison of API calls with the server's routes and answers were possible |
| Push on real phones, APNs | No Firebase project or Apple account |
| E-mail delivery | No mail server. Messages were checked in tests only |
| Biometric device, SAP B1, OneHash CRM, STMS, PEMS | No device or API documentation |
| Docker images, CI workflow | No Docker or GitHub runner |
| `composer audit` | The package site was not reachable. `npm audit` reports 0 problems in packages used in production and 5 moderate ones in development tools |
| KPI proof files | The files were not in the supplied archive. Copying was tried with two sample files, and links between entries and files are covered by a test |
| Load with 5,000 employees, penetration test, screen readers, Safari and Firefox | Not available here |

## Run them yourself

```bash
php artisan test                       # needs the database hrms_test and Redis
php artisan test tests/Concurrency
npm test && npm run types:check
HRMS_DEMO_PASSWORD=... npm run test:e2e
node tests/load/load.mjs https://test.example.com <password> 20 30
```
