# Security

## Reporting a vulnerability

Please report privately:

- Email: through the contact channels on [code-elta6ur.net](https://code-elta6ur.net)
- GitHub: open a private security advisory at [github.com/mokashreef](https://github.com/mokashreef)

Do not open a public issue for an unfixed vulnerability. Include the affected version, steps to reproduce, impact and any suggested fix. You will receive an acknowledgement and a remediation timeline. Please allow reasonable time before disclosure.

## Supported versions

| Version | Supported |
| --- | --- |
| 1.0.x | Yes |
| < 1.0 | No |

## Security model

AI Job Hunter is a self-hosted PHP application. The operator is responsible for the host, TLS, database, SMTP account, backups and OS patching. The application is responsible for authentication, authorization, input handling, output escaping, CSRF, rate limiting, private file access and honest application behaviour.

### Implemented controls

| Area | Control |
| --- | --- |
| Passwords | `password_hash` / `password_verify`, automatic rehash, minimum 10 characters with a letter and a digit. |
| Sessions | HttpOnly, SameSite=Lax, Secure on HTTPS, regenerated on login, per-session records, `sessions_version` invalidation, “sign out other devices”. |
| CSRF | Per-session token; enforced globally for every unsafe HTTP method before controllers run; rotated on login. |
| SQL injection | PDO prepared statements and bound parameters everywhere. No user input is interpolated into SQL. |
| XSS | All dynamic output passes through `e()` (htmlspecialchars, UTF-8, ENT_QUOTES). Rich job text is sanitised before display. |
| Authorization | Route middleware (`auth`, `admin`, `guest`, `installed`) plus per-record ownership checks on applications, documents, resumes and profile children. Object IDs are never trusted alone. |
| File uploads | Extension and MIME checks, 5 MB default cap, random stored names, private storage outside the web root, streamed downloads with authorization. |
| Rate limiting | Login, registration, password reset, verification resend, resume import and AI tests, backed by `rate_limits`. |
| Secrets | `config/config.php` is gitignored; AI keys encrypted at rest; cron secret compared with `hash_equals`; no secrets in logs or HTML. |
| Error handling | Production hides stack traces and shows a generic error page; details go to `storage/logs/`. |
| Headers | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS production. |
| Audit | Admin changes, application submissions/confirmations and security events are recorded in `audit_logs`. |
| Installer | Locks after completion; `/install` redirects away; all non-install routes redirect to the installer before installation. |
| Email honesty | Automatic submission is refused unless SMTP/mail is configured and a real employer email exists; “confirmed” is only set by the candidate. |

### Deliberate non-goals

- No WAF, IDS or malware scanning; use the host's tooling.
- No multi-tenant isolation beyond one installation per database.
- No encryption of the whole database; only AI keys are encrypted at rest.
- No anti-automation on registration beyond rate limiting.
- No security guarantee for third-party job content. Listings are untrusted input and are rendered defensively, but they can still contain misleading claims.

## Operator checklist

- [ ] PHP 8.3+ and all extensions current
- [ ] HTTPS enabled, HTTP redirects to HTTPS
- [ ] Document root points to `public/`
- [ ] `config/config.php` not web-accessible, `chmod 640`
- [ ] `storage/` not web-accessible, writable by PHP only
- [ ] A unique 64-character `app.key`
- [ ] A unique cron secret (not `CHANGE_ME_CRON_SECRET`)
- [ ] Strong admin password, email verification on
- [ ] SMTP with SPF/DKIM/DMARC if email applications are enabled
- [ ] Debug off in production
- [ ] Database backups tested (restore, not just dump)
- [ ] Review `audit_logs` and failed-login rate limits periodically
- [ ] Remove the installer lock only for a deliberate reinstall

## Threat notes

**Stolen session.** SameSite=Lax limits cross-site form abuse; HttpOnly prevents script access; revocation bumps `sessions_version` and deletes session records. Users can sign out other devices from settings.

**Malicious job content.** Descriptions are sanitised and escaped. External links open in a new tab with `rel="noopener noreferrer"`. Application emails are validated before use. The app never executes content from a listing.

**SSRF via source URLs.** Adapters use fixed, code-defined endpoints. User-supplied URLs are only stored/displayed, never fetched server-side except job verification, which restricts requests to the stored source URL and uses normal HTTPS validation.

**AI prompt injection.** Job descriptions are untrusted input. Cloud output is treated as untrusted text, length-checked, skill-checked against the candidate profile and rejected to the local engine when it contains unknown skills or placeholders. AI output cannot change scores or application state.

**Application spam.** Auto-apply is opt-in, capped per day, requires a score threshold, excludes companies/sources, and never repeats an application. There is no mass-blast feature.

**Secret leakage.** `config/` and `storage/` are outside the document root; `.htaccess` denies them as a second layer. Never commit `config/config.php`. If a key leaks, rotate `app.key` (this invalidates encrypted AI keys) and the cron secret.

## Dependency posture

No Composer runtime packages, JavaScript frameworks, CDNs or third-party asset pipelines are required. The page loads only local CSS/JS and system fonts. This reduces supply-chain risk; it does not eliminate the need to keep PHP itself patched.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
