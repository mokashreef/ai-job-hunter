# AI Job Hunter · صيّاد الوظائف الذكي

[![CI](https://github.com/mokashreef/ai-job-hunter/actions/workflows/ci.yml/badge.svg)](https://github.com/mokashreef/ai-job-hunter/actions/workflows/ci.yml)

A free, self-hosted job discovery and application workspace built with plain PHP and MySQL for shared hosting. It collects real jobs from public APIs and feeds, explains how well each one fits your profile, prepares honest application documents, and tracks what you sent.

Developed by **Mohammad Abu Khashreef** as part of the **Code Elta6ur** ecosystem.

- Website: [code-elta6ur.net](https://code-elta6ur.net) · [code-elta6ur.com](https://code-elta6ur.com)
- GitHub: [github.com/mokashreef](https://github.com/mokashreef)
- Live reference deployment: [aijob.code-elta6ur.net](https://aijob.code-elta6ur.net)
- License: MIT

---

## What it does

| Area | Behaviour |
| --- | --- |
| Job discovery | Pulls live listings from Remotive, Arbeitnow, Himalayas, Remote OK and public Greenhouse boards. Every job links back to its original source. |
| Matching | A deterministic 0–100 score across nine weighted categories. Every point is explained: strengths, gaps, disqualifiers and work-eligibility evidence. |
| Eligibility | Detects employer restrictions ("US only", "MENA", "Worldwide") and says **Eligibility unknown** when the listing does not contain enough evidence. It never guesses that a remote job is open worldwide. |
| Application packages | Generates a tailored CV (PDF + DOCX + TXT) and a cover letter from facts already in your profile. Nothing is invented. |
| Auto-apply | Sends real email applications through SMTP only when an employer application email exists. Everything else becomes an assisted package with a clear reason. |
| Tracking | Status pipeline, notes, follow-up dates, submission evidence and private document copies. |
| AI (optional) | Works fully without AI. A user can connect their own OpenAI-compatible provider; output is validated against the profile and rejected to the local engine when it invents skills. |
| Languages | Arabic (RTL) and English (LTR), light and dark themes. |
| Admin | Sources, ingestion, users, jobs, applications, AI providers, queue, cron logs, audit log and settings. |
| Installer | Browser wizard checks requirements, creates the schema, writes config, creates the first admin and locks itself. |

**Free forever.** There are no subscriptions, payments, premium tiers, credit systems or artificial usage limits in the product. Your only costs are your hosting and, if you choose to use cloud AI, your own provider bill.

---

## Technical highlights

- **Zero runtime dependencies** — no Composer packages, no Node, no build step. Plain PHP 8.2+ compatible code that runs on ordinary shared hosting.
- **Deterministic matching** — nine weighted categories produce the 0–100 score; every number is traceable to a rule, never to an opaque model call.
- **Evidence-based eligibility** — employer restrictions are read from the listing text and reported as `eligible` / `ineligible` / `unknown`. The engine refuses to assume a remote job is worldwide.
- **Fact-only documents** — CVs and cover letters are assembled from data already stored in the profile; the AI layer's output is validated and discarded when it invents skills or experience.
- **Email-first auto-apply** — submission happens only through SMTP with a real employer address, behind consent, caps, score thresholds and a per-application audit trail.
- **Hardened by default** — CSRF tokens on every mutating route, per-IP rate limiting in the database, hashed session tokens, AES-256-GCM encryption for AI keys, role checks, audit log, and an installer that locks itself.
- **Bilingual UI** — full Arabic (RTL) and English (LTR) with key parity enforced by the test suite.

---

## Requirements

- PHP **8.3+** (tested locally on 8.2.33 — the code stays 8.2-compatible)
- Extensions: `pdo_mysql`, `curl`, `json`, `mbstring`, `openssl`, `zip`
- MySQL 5.7+ or MariaDB 10.3+
- Apache or LiteSpeed with `mod_rewrite` (shared hosting is the target)
- HTTPS recommended
- No Composer packages, Node, Python, Redis, Docker or always-on worker required

---

## Quick start

1. Upload the project so that `public/` is the web root (or point the domain at `public/`).
2. Create an empty MySQL database and user.
3. Open `https://your-domain.example/install` in a browser.
4. Follow the wizard: requirements → database → site/admin/mail → run.
5. Sign in, complete your career profile, then open **Matches**.
6. Configure cron (see [CRON.md](CRON.md)).

If you cannot change the document root, upload the contents of `public/` into `public_html/` and keep the rest of the project one level above it. The shipped `.htaccess` files protect the application and storage directories.

Manual installation is documented in [INSTALLATION.md](INSTALLATION.md).

---

## Database setup

1. Create an empty database and a dedicated user in your hosting panel (MySQL 5.7+ / MariaDB 10.3+).
2. Grant that user rights on the database only.
3. Give the installer the host `localhost` on shared hosting (the MySQL socket); `127.0.0.1` is often rejected by the same host.
4. The installer imports `database/schema.mysql.sql` — 34 tables, foreign keys and UTF-8 (`utf8mb4`) collation.
5. For a manual install, copy `config/config.example.php` to `config/config.php`, fill in `db.*`, then run the schema import yourself.

The generated `config/config.php` is ignored by Git and must never be committed.

---

## Cron setup

The queue, job ingestion, verification, matching, digests and email dispatch run from one entry point:

```bash
# every 20 minutes — CLI is preferred (no secret in the URL)
*/20 * * * * /usr/bin/php /path/to/project/bin/cron.php --task=all
```

For hosts that only offer HTTP cron jobs, use the secret printed to `config/config.php` (`cron.secret`):

```
https://your-domain.example/cron.php?secret=YOUR_CRON_SECRET
```

Wrong or missing secret returns `403`. Locks prevent two runs from overlapping. Full task list: [CRON.md](CRON.md).

---

## SMTP setup

Email is **disabled by default** (`mail_driver = log`): verification and reset links are written to `storage/logs/mail.log` and nothing is sent. Real delivery requires:

1. Working SMTP credentials (host, port, username, password, encryption).
2. `mail.driver = smtp` in `config/config.php`.
3. `app.env = production` so the UI stops showing development links.

Until then, the application must not be described as sending email — and it does not pretend to.

---

## Optional AI setup

The product works fully without AI. If you want AI-assisted wording:

- Open **Settings → AI**, pick an OpenAI-compatible provider (or a local endpoint), paste your **own** API key, give explicit consent to share profile data, then run the connection test.
- Keys are encrypted with AES-256-GCM and never rendered back in full.
- If the provider fails or returns invented facts, the app falls back to the deterministic local engine.

---

## Assisted vs automatic applications

- **Assisted (default)** — the app prepares the CV, cover letter and answers, then asks you to apply on the original site and confirm it. Nothing leaves your server.
- **Automatic** — available only when the posting contains a real employer email address, SMTP works, consent is given, the match score passes your threshold and the daily cap allows it.

There is **no** portal auto-fill or browser automation, and automatic submission does **not** work for jobs that only accept applications on their own website. In a live ingest of ~1,555 jobs only 6 exposed an employer email, so the honest expectation is: assisted for almost everything, automatic for a small email-based minority.

---

## Tests

```bash
php tests/run.php
php tests/run.php --filter=eligibility
```

The suite builds the real schema through a SQLite dialect converter and covers matching, eligibility, deduplication, resume parsing, PDF/DOCX generation, queues, authentication, rate limiting, mail behaviour, application guards, auto-apply caps, AI fallback and rejection of invented AI output. Latest local run: **41 passed, 0 failed**. GitHub Actions runs `composer validate`, the PHP linter and this suite on PHP 8.3 and 8.4 for every push to `main` and every pull request.

Details: [docs/TESTING.md](docs/TESTING.md).

---

## Project structure

```
app/
  Core/            bootstrap-level services (config, DB, router, auth, mail, queue…)
  Http/Controllers HTTP controllers
  Services/        matching, eligibility, ingestion, applications, AI, documents
    AI/            provider interface + OpenAI-compatible client + local engine
    Documents/     dependency-free PDF and DOCX writers
    JobSources/    one adapter per permitted public source
  Support/         countries, skills, job types, text helpers
  Views/           layouts, pages, auth, app, admin, installer
bin/cron.php       CLI cron entry point
config/            config.example.php (committed), config.php (generated, ignored)
database/          MySQL schema + seed data
docs/              architecture, AI, sources, auto-apply and testing notes
lang/              en.php and ar.php (key parity enforced by tests)
public/            front controller, assets, /cron.php HTTP entry
storage/           logs, cache, private uploads, temp (never public)
tests/             test runner and fixtures
```

---

## Job sources

| Source | Adapter | Status | Application method |
| --- | --- | --- | --- |
| Remotive | `RemotiveAdapter` | Enabled | Original listing (external) |
| Arbeitnow | `ArbeitnowAdapter` | Enabled | Original listing (external) |
| Himalayas | `HimalayasAdapter` | Enabled | Original listing (external) |
| Remote OK | `RemoteOkAdapter` | Enabled | Original listing (external) |
| Greenhouse public boards | `GreenhouseAdapter` | Enabled | Original listing (external) |
| Lever public postings | `LeverAdapter` | **Disabled** — only the `leverdemo` board is public test data, i.e. fictional jobs | External |

Public job APIs are read-only. They are used to discover and verify jobs, not to submit applications. Real automatic submission is email-based and requires a legitimate application email in the posting plus working SMTP. See [docs/SOURCES.md](docs/SOURCES.md) and [docs/AUTO_APPLY.md](docs/AUTO_APPLY.md).

---

## Honest limitations

- Automatic submission exists **only** for email applications with an employer-provided address. On a live test ingest of 1,555 jobs, 6 exposed such an address.
- No portal auto-fill or browser automation. Portals without a public application API stay manual.
- PDF export uses core Latin fonts; Arabic and other scripts are exported as DOCX, where Unicode is preserved.
- Resume import reads text-based PDFs, DOCX and TXT. Scanned PDFs need OCR and are rejected with a clear message.
- Cloud AI is optional and uses the user's own key. Without a key everything still works with the local engine.
- Lever is shipped disabled; enabling it against the public demo board would import fictional jobs.
- The local verification environment had PHP 8.2 and no MySQL server. Production targets PHP 8.3+ and MySQL; the schema is exercised in tests through SQLite conversion.

---

## Documentation

- [INSTALLATION.md](INSTALLATION.md) — hosting setup and the installer
- [DEPLOYMENT.md](DEPLOYMENT.md) — production checklist, HTTPS, cron, backups
- [DATABASE.md](DATABASE.md) — tables, relationships, retention
- [API.md](API.md) — internal HTTP endpoints and source APIs
- [CRON.md](CRON.md) — scheduled tasks and queue
- [PRIVACY.md](PRIVACY.md) — data handling and user rights
- [SECURITY.md](SECURITY.md) — threat model and reporting
- [CONTRIBUTING.md](CONTRIBUTING.md) — coding and review rules
- [CHANGELOG.md](CHANGELOG.md) — release history
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — request lifecycle and services
- [docs/AI.md](docs/AI.md) — optional AI layer and validation
- [docs/SOURCES.md](docs/SOURCES.md) — source terms and adapter rules
- [docs/AUTO_APPLY.md](docs/AUTO_APPLY.md) — exact auto-apply decision table
- [docs/TESTING.md](docs/TESTING.md) — test coverage and evidence
- [docs/FINAL_REPORT_AR.md](docs/FINAL_REPORT_AR.md) — تقرير التسليم النهائي بالعربية
- [docs/DEPLOYMENT_AR_2026-12-13.md](docs/DEPLOYMENT_AR_2026-12-13.md) — تقرير النشر الفعلي على Hostinger (منقّح من الأسرار)

---

## Branding

- Developed by **Mohammad Abu Khashreef**
- Part of the **Code Elta6ur** ecosystem
- © Code Elta6ur — [code-elta6ur.net](https://code-elta6ur.net) · [code-elta6ur.com](https://code-elta6ur.com) · [github.com/mokashreef](https://github.com/mokashreef)

## License

MIT — see [LICENSE](LICENSE).
