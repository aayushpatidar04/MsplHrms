# Security

## Do this first: the KPI software

The current KPI website has weaknesses that should be closed today, not at cut-over.

1. **Anyone can take over any account.** `otp-generation` returns the code in its answer, and `save-password` changes the password for any e-mail address without checking.
2. **Administrative links work without signing in**, including deleting a user and changing a role, branch or department.
3. **Live passwords were in the source zip** (`.env`: database and Gmail), and `APP_DEBUG` is on, which shows internals on errors.

Take the site offline or restrict it to your office network, change the database and Gmail passwords, set `APP_DEBUG=false`, and look for unexpected users or role changes. None of this code was carried into HRMS.

## What HRMS does

| Area | Protection |
|---|---|
| Sign-in | Bcrypt, rate limits, same answer for unknown user and wrong password, e-mailed reset link, two-step sign-in required for privileged roles |
| Sessions | Encrypted, secure cookies; a mobile token per device that expires and can be revoked |
| Access | Permission and data scope checked on the server for every request; nobody approves their own request |
| Sensitive data | Bank account, IFSC, PAN, UAN, PF and ESIC numbers encrypted; Aadhaar is not stored; salary, bank and similar fields need their own permission |
| Files | Private storage, random names, type and size checks, access checked on each download |
| History | Audit log of changes and of who opened sensitive records; the application cannot edit it |
| Incoming calls | HMAC signature or device key; replays rejected |
| Notifications | No confidential details in push or e-mail text |

## Your part

- `.env`, `/etc/mspl-hrms` and backups: readable only by the application user.
- Only ports 443 and 22 open. MariaDB, Redis and Reverb listen on localhost.
- Give each person the smallest role. Review Users & access and Data access scopes every quarter.
- Use the **temporary permission** record for short-term access. It ends by itself.
- When someone leaves, completing the exit disables their login and phones.
- Update monthly: `composer audit`, `npm audit`, operating system.
- Uploaded files are checked by type, not scanned for viruses. Add ClamAV if outsiders send you files.
- Have an independent penetration test before go-live. None has been done.

## If something goes wrong

Disable the login under Users & access (sessions and phones end at once). If the server may be affected, change every value in `.env` except `APP_KEY`; changing `APP_KEY` makes encrypted data unreadable unless the old one is kept in `APP_PREVIOUS_KEYS`. Then read the audit log. Personal data breaches may have to be reported under the Digital Personal Data Protection Act: ask your legal adviser.
