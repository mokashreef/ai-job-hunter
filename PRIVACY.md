# Privacy

AI Job Hunter is self-hosted. The organisation or person running an installation is the data controller for that instance. This document describes what the software stores and how it behaves; a deployment may add its own policy and must publish it.

## Data stored

| Data | Why | Where |
| --- | --- | --- |
| Account: name, email, password hash, role, status | Sign-in and administration | `users` |
| Sessions: hashed session id, IP, user agent, last seen | Security and “sign out other devices” | `user_sessions` |
| Career profile: contact details, country, work countries, headline, summary, experience, education, skills, languages, projects, certifications, salary expectation | Matching and document generation | `user_profiles` and related tables |
| Resumes and generated CVs | Import, tailoring, attachments | `user_resumes`, `storage/private/` |
| Applications: job, status, cover letter, answers, evidence, notes, follow-up date | Tracking and audit | `applications`, `application_logs`, `application_documents` |
| AI settings: provider, endpoint, model, encrypted key, consent | Optional cloud AI | `user_ai_settings` |
| Preferences: locale, theme, notifications, auto-apply rules | Personalisation and safe automation | `user_settings`, `auto_apply_settings` |
| Operational logs: IP, path, errors, source runs | Security and debugging | `storage/logs/`, `audit_logs`, `cron_logs` |
| Cookies: session, locale, theme | Required and functional | Browser |

Passwords are hashed with `password_hash` (bcrypt/Argon). AI API keys are encrypted with AES-256-GCM using the installation key from `config/config.php` and are never displayed back in full.

## Cookies

| Cookie | Type | Purpose |
| --- | --- | --- |
| `aiih_session` | Required | Authenticated session, HttpOnly, SameSite=Lax, Secure on HTTPS. |
| `aiih_locale` | Functional | Remembers Arabic/English for one year. |
| `aiih_theme` | Functional | Remembers light/dark/system for one year. |

No advertising, analytics, tracking pixels or third-party embeds are included.

## Third parties

- **Job sources**: the server calls public job APIs (Remotive, Arbeitnow, Himalayas, Remote OK, Greenhouse). No user data is sent; requests contain a descriptive user agent and the URL of the source.
- **Cloud AI (optional)**: disabled by default. If a user enables a provider, provides a key and ticks explicit consent, the selected profile and job text are sent to that provider's API. Users can switch back to the local engine at any time, which sends nothing.
- **Email**: application and notification messages are sent through the SMTP server configured by the operator. The operator's mail provider receives recipient, subject, body and attachments.
- **Hosting**: the hosting provider technically processes all stored data.

No data is sold, and the software contains no third-party telemetry.

## Retention

- Jobs: expired after their expiry date; inactive jobs removed after `job_retention_days` (default 60).
- Logs: application logs rotate daily and are cleaned by maintenance; audit entries are retained for security.
- Rate-limit rows: cleaned after 24 hours.
- Unused/expired verification and reset tokens: cleaned after 7 days.
- Accounts and applications: kept until the user deletes them.
- Deleted accounts: profile, applications, documents, notifications and AI settings are removed via cascade; private files are deleted by the account service.

## User rights

The application provides:

- **Export**: `/settings/export` (account, profile, applications and related data as JSON) and `/profile/export`.
- **Account deletion**: `/settings/delete`, requiring the password and explicit confirmation. This removes the account and private files.
- **Session revocation**: `/settings/sessions/revoke` signs out other devices.
- **AI opt-out**: the local engine is the default and can be restored at any time.
- **Language and theme control**: no dark patterns.

Operators must respond to access, correction and erasure requests that fall outside the in-app tools, and must comply with local law (for example GDPR or applicable regional rules).

## Security-related logging

Failed logins, admin actions, application submissions and source failures are logged with timestamps and, where relevant, IP addresses. This is used for abuse prevention and debugging. Do not add sensitive profile content to log messages.

## Children

The platform is intended for job seekers of working age. It is not directed at children and does not knowingly collect their data.

## Changes

Material changes to data handling must be recorded in [CHANGELOG.md](CHANGELOG.md). Operators should update their published policy when they upgrade.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
