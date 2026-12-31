# Integrations

OneHash CRM, STMS, SAP Business One and PEMS are listed under Administration > Connections but switched off. No API documentation was supplied, so no endpoints were guessed. There are three ways to bring data in.

## 1. Webhook: the other system sends (works now)

`POST /api/v1/integrations/{code}/webhook` with code `onehash_crm`, `stms`, `sap_b1` or `pems`.

Set a webhook secret and enable the connection first. Headers: `X-Timestamp` (Unix seconds, within five minutes) and `X-Signature`, the hex HMAC-SHA256 of `timestamp + "." + body`.

```bash
BODY='{"records":[{"type":"sales_invoice","id":"INV-1","employee":"SP12","date":"2027-01-05","data":{"scheme":"SALES","revenue":"250000","gross_margin":"40000","collected":"250000","customer":"Example Ltd"}}]}'
TS=$(date +%s); SIG=$(printf '%s.%s' "$TS" "$BODY" | openssl dgst -sha256 -hmac "$SECRET" | awk '{print $NF}')
curl -X POST https://hrms.example.com/api/v1/integrations/sap_b1/webhook -H "Content-Type: application/json" -H "X-Timestamp: $TS" -H "X-Signature: $SIG" --data "$BODY"
```

Up to 500 records per call. Sending the same `type` and `id` again updates the record. `employee` is the person's number in the other system: match it once under Integration data mapping. A `sales_invoice` that names an incentive scheme becomes an incentive transaction. Other types are kept in the `integration_records` table and are not shown or used until you decide how.

## 2. Biometric devices (works now, not tried with a real device)

`POST /api/v1/biometric/punches` with `X-Device-Serial` and `X-Device-Key`.

```json
{"punches": [{"user_id": "17", "time": "2027-01-05 09:28:11", "type": "in"}]}
```

Create the device under Biometric devices, use **Issue device key** (shown once), and match device user IDs under Biometric user mapping. Times are in the branch's time zone. Without `type`, punches alternate in and out. Resending is safe. The answer lists user IDs nobody has matched yet. Most device brands need their own middleware to send this format; ask the vendor.

## 3. Adapter: HRMS fetches (needs their API documentation)

1. Write a class implementing `App\Domain\Integrations\Adapter`. `pull()` returns changed records and a cursor.
2. Add it to `IntegrationManager::ADAPTERS`.
3. Enter credentials and a schedule under Connections. Credentials are stored encrypted.

Errors, retries and logs are handled for you, and one system failing does not affect the others.

## Needed from the vendors

API documentation, a test account, how changes since a given time are requested, rate limits, and how each identifies an employee.
