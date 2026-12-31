# API documentation

56 operations. The full contract is `openapi.json` (open it in Swagger Editor or Postman); `MSPL-HRMS.postman_collection.json` is ready to import.

## Basics

- Base address: `https://your-server/api/v1`
- Sign in with `POST /auth/login` and send `Authorization: Bearer <token>`. Users with two-step sign-in also send `code`.
- Success: `{"success": true, "data": ..., "meta": {"page", "per_page", "total"}}`
- Failure: `{"success": false, "error": {"code", "message", "fields"}, "request_id"}`
- Lists accept `q`, `filter[column]`, `filter[date][from]`, `sort` (`-` for descending), `page` and `per_page` (10 to 100).
- Send `Idempotency-Key` on every POST that may be retried. A repeat returns the first answer with `Idempotent-Replay: true`.
- Limit: 180 requests a minute per user (`API_RATE_LIMIT`).
- Money and decimals are strings, so no precision is lost.

## Every module through one pattern

`/resources/{resource}` lists, creates, reads and updates any of the 138 record types with the same permissions and rules as the screens. `GET /resources` tells you which ones you may use, and `GET /resources/{resource}/form` returns the fields you may fill.

## Machine endpoints

**Biometric devices**: `POST /biometric/punches` with headers `X-Device-Serial` and `X-Device-Key` and body `{"punches": [{"user_id": "17", "time": "2027-01-06 09:28:00", "type": "in"}]}`. `type` is optional. Resending is safe.

**Webhooks**: `POST /integrations/{code}/webhook` with `X-Timestamp` (Unix seconds, within five minutes) and `X-Signature` = hex HMAC-SHA256 of `timestamp + "." + body` using the secret from Connections.

## Operations

| Method | Path |
|---|---|
| POST | `/auth/login` |
| POST | `/auth/forgot-password` |
| POST | `/integrations/{code}/webhook` |
| POST | `/biometric/punches` |
| POST | `/auth/logout` |
| GET | `/me` |
| GET | `/dashboard` |
| POST | `/devices/register` |
| DELETE | `/devices/{id}` |
| POST | `/attendance/{direction}` |
| GET | `/attendance/history` |
| GET | `/leave/balance` |
| POST | `/attendance/regularizations` |
| GET | `/attendance/regularizations` |
| POST | `/attendance/outdoor-duties` |
| GET | `/attendance/outdoor-duties` |
| POST | `/leave/requests` |
| GET | `/leave/requests` |
| POST | `/loans` |
| GET | `/loans` |
| POST | `/assets/requests` |
| GET | `/assets/requests` |
| POST | `/resignations` |
| GET | `/resignations` |
| GET | `/approvals/pending` |
| POST | `/approvals/{task}/{action}` |
| GET | `/notifications` |
| PATCH | `/notifications/{id}/read` |
| POST | `/notifications/read-all` |
| GET | `/payroll/payslips` |
| GET | `/payroll/payslips/{id}` |
| GET | `/kpi/my-performance` |
| POST | `/kpi/entries` |
| GET | `/kpi/review` |
| POST | `/kpi/review` |
| POST | `/expenses` |
| GET | `/expenses` |
| GET | `/incentives` |
| GET | `/tasks` |
| GET | `/announcements` |
| GET | `/helpdesk/tickets` |
| GET | `/documents` |
| GET | `/assets` |
| GET | `/trainings` |
| GET | `/team/attendance` |
| GET | `/team/performance` |
| GET | `/resources` |
| GET | `/lookup/{table}` |
| GET | `/resources/{resource}` |
| POST | `/resources/{resource}` |
| GET | `/resources/{resource}/form` |
| GET | `/resources/{resource}/{id}` |
| PUT | `/resources/{resource}/{id}` |
| POST | `/resources/{resource}/{id}/submit` |
| POST | `/resources/{resource}/{id}/withdraw` |
| POST | `/resources/{resource}/{id}/actions/{action}` |
