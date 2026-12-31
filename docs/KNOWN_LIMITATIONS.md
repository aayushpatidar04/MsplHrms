# Known limitations

## Not finished or not proven

- **Mobile app has never been compiled or run.** See `FLUTTER_SETUP.md`. No APK, AAB or iOS build exists.
- **Push notifications** were tested only against a simulated Firebase.
- **Docker images and the CI workflow** have not been built or run.
- **SAP B1, OneHash CRM, STMS, PEMS**: no adapter, because no API documentation was supplied. Webhook and Excel import work.
- **Biometric endpoint** has not been tried with a real device.
- **Performance** was measured on a small test machine only, not with 5,000 people. The two-second target for live updates was not reached there: 3.3 seconds, including finding the location.
- No independent security test and no screen-reader test has been done.

## By design

- KPI entries are approved day by day in Review entries, not through the approval engine.
- English only.
- Files are checked by type but not scanned for viruses.
- On mobile: some actions that need several fields, notification choices and two-step set-up open on the web.
- An offline punch needs the manager's verification. If your policy requires a selfie, an offline punch is refused when it is sent, so allow people to request a correction instead.

## Payroll

See "Not calculated" in `PAYROLL_CONFIGURATION.md`.

## KPI history

- 33 of 4,714 line scores differ from the old database. In those the old system had used an earlier formula or had not refreshed the score.
- Closed months keep the rating people were given, even where today's formula would give another. This affects mainly months before July 2025.
- 138 old KPI rows belong to deleted users and are not imported. 264 duplicate rows are merged.
- Entries never approved in months older than three months stay visible as pending, but do not count and cannot be approved.
