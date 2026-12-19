# Changelog

All notable changes to AI Job Hunter are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- **Continuous integration** — a GitHub Actions workflow validates `composer.json`, lints every PHP file and runs the full test suite on PHP 8.3 and 8.4 for pushes to `main` and pull requests, with a CI badge in the README and weekly Dependabot updates for the actions it uses.
- **Maintenance CLI** — `tools/status.php` (read-only environment, mail, cron-secret state, admins, AI providers and queue sizes without printing secrets), `tools/reset-admin-password.php` (rotates an admin password from the shell and signs out its sessions) and `tools/configure.php` (writes SMTP settings and `app.env` into `config.php` after a real AUTH handshake, with a timestamped backup).
- **Arabic resume parsing** — section detection now recognises Arabic headings for summary, experience, education, skills, projects, certifications, languages and awards, so Arabic CVs populate summary, experience, education and skills instead of returning empty sections.

### Changed

- **Database** — transient MySQL connection failures (driver codes 2002/2006/2013, `operation not permitted`, too many connections, server gone away) are retried with a short backoff instead of failing the request, and a failed connect no longer leaves a cached handle.

### Fixed

- **Job refresh** — a listing that is renamed on the source now gets a fresh fingerprint, so a different posting that reuses the old title can no longer be matched to the renamed row and overwrite it; if the new fingerprint is already taken, the refresh keeps the stored one instead of failing.
- **DOCX resumes** — generated packages now include a real `word/numbering.xml` part (with its content type and relationship) so experience bullets render as bullets in Word instead of plain paragraphs, the invalid inline `w:numbering` element is gone from `styles.xml`, right-to-left documents default to right alignment unless a block asks otherwise, and any Arabic content anywhere in the resume marks the DOCX as RTL.
- **Salary parsing** — ranges that write the unit only once (`$80-100k`, `80k-100`, `€50k–€70k`) now keep both bounds instead of dropping the bare number, so the stored minimum is no longer the same as the maximum.

## [1.0.0] — 2026-12-13

First public release.

### Added

- **Installer** — browser wizard with requirement checks, database connection test, schema import, seed data, config generation, first admin creation and a lock file. `/install` redirects away after installation.
- **Accounts** — registration, login, logout, email verification, password reset, session records, session-version invalidation, “sign out other devices”, account data export and account deletion.
- **Career profile** — headline, contact details, country of residence, work countries, work types, contract types, years of experience, salary expectation, remote preference, skills, languages, experience, education, projects and certifications.
- **Resume tools** — import from TXT, DOCX and text-based PDF, automatic field extraction, resume library, CV generation to PDF and DOCX, Arabic-aware DOCX fallback.
- **Job discovery** — adapters for Remotive, Arbeitnow, Himalayas, Remote OK and public Greenhouse boards. Lever adapter shipped disabled. Fingerprint and URL normalisation deduplication, closed-job verification, source attribution.
- **Matching** — deterministic 0–100 score across nine weighted categories (skills 30, eligibility 20, experience 15, seniority 10, job type 6, education 5, language 5, remote 5, salary 4) with strengths, gaps, disqualifiers and a full breakdown.
- **Eligibility analysis** — worldwide, regional (MENA, EU/EEA, Africa, LATAM, APAC, GCC), country-restricted and onsite logic. `unknown` when the listing lacks evidence; profile-missing country also yields `unknown`.
- **Application packages** — per-job CV, cover letter and TXT export from profile facts, stored privately, downloadable only by the owner.
- **Applications** — tracker with statuses (`saved`, `preparing`, `ready`, `submitted`, `confirmed`, `interview`, `offer`, `rejected`, `withdrawn`, `closed`, `requires_action`), notes, follow-up dates, submission evidence and per-application logs.
- **Auto-apply** — opt-in, capped per day, score-thresholded, company/source/type/salary filters. Sends only email applications with a real employer address and a working SMTP/mail driver. Everything else becomes an assisted package with a stated reason. Never repeats an application.
- **Email delivery** — SMTP (TLS/SSL), PHP `mail()` and a development `log` driver. The log driver never reports a message as delivered.
- **Optional AI** — per-user OpenAI-compatible provider (OpenAI, Groq, OpenRouter, Together, Ollama, custom), encrypted API key, explicit consent, connection test, local deterministic engine fallback, output validated against the profile and rejected when it invents skills or contains placeholders.
- **Notifications** — in-app notifications for strong matches, prepared packages, application events and digests.
- **Admin** — dashboard, users, jobs, sources, applications, AI providers, queue, failed jobs, cron log, audit log and settings.
- **Cron** — CLI and secret HTTP entry points with database locks, task-level results, queue retries and retention maintenance.
- **Bilingual UI** — Arabic (RTL) and English (LTR) with key parity enforced by tests; light, dark and system themes.
- **Security** — prepared statements, CSRF on all unsafe methods, output escaping, rate limiting, private uploads, security headers, encrypted AI keys, audit logging.
- **Docs and tests** — README, installation, deployment, database, API, cron, privacy, security, contributing, architecture, AI, sources and auto-apply documents; 39 automated tests covering success and failure paths.

### Known limitations

- Automatic submission exists only for email applications. Public job APIs are read-only and there is no portal automation.
- PDF export supports Latin scripts only; Arabic and other scripts use DOCX.
- Scanned PDFs are rejected (no OCR).
- Cloud AI is optional and requires the user's own provider key.
- Lever is disabled because its only public test board is fictional.

[1.0.0]: https://github.com/mokashreef/ai-job-hunter/releases/tag/v1.0.0
