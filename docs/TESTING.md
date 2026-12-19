# Testing

AI Job Hunter ships a self-contained test runner with no PHPUnit dependency, so the suite runs on the same shared hosting PHP that runs the app.

```bash
php tests/run.php
php tests/run.php --filter=eligibility
php tests/run.php --filter=AI
```

Requirements: PHP 8.2+, `pdo_sqlite`, `zip`, `mbstring`. The runner creates a temporary SQLite database in the system temp directory, builds the **real MySQL schema** through the dialect converter, seeds it, runs the tests, then removes the database.

## Why SQLite

The production target is MySQL, but the schema, queries, constraints and services are the same. `Schema::migrateSqlite()` converts `ENUM`, `ENGINE`, `AUTO_INCREMENT` and `JSON` so the production table definitions are exercised. The application code never uses MySQL-only functions (`NOW()`, `JSON_EXTRACT`, `INSERT IGNORE`) at runtime, which keeps both engines working.

This is a test/evaluation path, not a production option. The installer only offers SQLite when `AIJH_ALLOW_SQLITE_INSTALL=1` is explicitly set.

## Latest result

```
AI Job Hunter — test suite
PHP 8.2.33 · SQLite 3.53.2

Passed: 44   Failed: 0   Skipped: 0
```

## Coverage

### Data layer and security primitives

| Test | What it proves |
| --- | --- |
| schema builds 34 tables and seeds sources/providers | The full production schema materialises, with 6 sources and 7 AI providers. |
| prepared statements neutralise SQL injection in inputs | A `DROP TABLE` payload is stored as text; the table survives. |
| validator enforces required, email and length rules | Required, email, min/max and nullable behave correctly. |
| password policy requires 10+ chars with a letter and a digit | Weak passwords are rejected. |
| sanitizeString trims control bytes and caps length | Control characters removed, length enforced. |
| CSRF token round-trip accepts only the session token | 64-char token; wrong and missing tokens fail. |

### Eligibility

| Test | What it proves |
| --- | --- |
| worldwide remote role is eligible | “Work from anywhere” → `eligible`, `worldwide = true`. |
| US-only restriction is ineligible for a Palestine-based candidate | Restriction parsing and exclusion. |
| MENA restriction accepts the candidate country | Regional scopes work. |
| no restriction data on a remote role stays unknown | No guessing: `unknown`. |
| onsite role in another country is ineligible | Location + onsite logic. |
| missing profile country yields unknown, never eligible | The profile reason is recorded, status stays `unknown`. |

### Matching

| Test | What it proves |
| --- | --- |
| matching returns an explainable 9-category breakdown | Nine rows with key/label/max/detail; score equals the earned total; strengths present; matched skills correct. |
| matching caps ineligible roles at 35 | Disqualification cap and explanation. |
| matching never exceeds 92 when eligibility is unknown | Uncertainty cap. |

### Ingestion and sources

| Test | What it proves |
| --- | --- |
| fingerprints deduplicate case and punctuation variants | `Acme, Inc.` matches `ACME INC`. |
| tracking parameters are stripped from job URLs | `utm_*` removed, meaningful params kept. |
| re-ingesting the same job updates instead of duplicating | `inserted` then `updated`, one row. |
| re-ingesting a renamed job rotates its fingerprint instead of hijacking another listing | A renamed row gets the new fingerprint; a later listing with the old title inserts as a separate job. |
| all six source adapters implement the interface and validate jobs | Registry completeness and invalid-URL rejection. |
| Greenhouse refuses to run without configured boards | Clear `SourceException` instead of silent empty results. |

### Resume and documents

| Test | What it proves |
| --- | --- |
| resume text parser extracts contact details, skills and sections | Name, email, LinkedIn, skills (PHP, PostgreSQL), summary, section detection. |
| resume parser recognises Arabic section headings | Arabic summary, experience, education, skills and languages headings populate the matching fields. |
| resume file extraction accepts TXT and rejects empty files | Format handling and `empty_file` error. |
| PDF writer produces a valid dependency-free PDF and refuses Arabic | `%PDF` header, `%%EOF`, Latin accepted, Arabic rejected by `supports()`. |
| DOCX writer preserves Arabic Unicode in a real ZIP package | Valid ZIP, Arabic text in `word/document.xml`, `w:rtl` present. |
| DOCX writer emits real bullet numbering and honours RTL alignment defaults | `numbering.xml` plus content type and relationship, `numPr` in document, no `w:numbering` in styles, right alignment by default for RTL and RTL detected from any Arabic content. |
| Arabic resumes prefer DOCX while Latin resumes keep PDF | Format selection logic. |

### Queue, auth and mail

| Test | What it proves |
| --- | --- |
| queue reserve, complete and stale recovery behave atomically | No double hand-out; stale reservations reclaimed; attempts increment. |
| queue moves a job to failed_jobs after max attempts | Exhaustion path. |
| auth rejects wrong passwords and keeps sessions valid after revoking others | Login failure, successful login, session survival, stale session-version rejection. |
| rate limiter blocks the third attempt in a fixed window | Threshold and retry-after. |
| log mail driver records messages without claiming network delivery | `ok = true`, driver `log`, explicit “No message was sent”, log file exists. |

### Application and auto-apply honesty

| Test | What it proves |
| --- | --- |
| application submission never repeats a submitted application | `already_submitted` guard. |
| closed jobs are blocked with requires_action evidence | Status becomes `requires_action`, reason `job_closed`. |
| API, manual, missing-email and unconfigured-mail paths are honest | `api_not_supported`, `manual_required`, `missing_employer_email`, `email_not_configured`. |
| auto-apply stops at the daily cap | No preparation or submission after the cap. |

### AI

| Test | What it proves |
| --- | --- |
| local AI writes a factual cover letter with no invented skills | Local engine used by default; name and company present; no Kubernetes. |
| mock AI provider output is used when it passes validation | Mock provider via `setProviderOverride`, engine attributed to `ai` and the provider slug. |
| AI output containing an invented skill is rejected to the local engine | `Kubernetes` triggers `ai.output_rejected` and a local fallback. |
| cloud AI failure falls back to the local engine with the real error | Error preserved as `connection refused`. |

### Branding and localisation

| Test | What it proves |
| --- | --- |
| branding and bilingual language files are present and in parity | `en` and `ar` have identical key counts; brand keys exist; developer and ecosystem names present. |

## Manual end-to-end verification

Beyond unit-level tests, the application was exercised end to end on a local dev server with SQLite:

1. Installer: requirement check, database step, run, lock, redirects.
2. Registration, login, logout, password reset request, email verification flow.
3. Profile save with six skills; resume TXT import extracting six skills.
4. Job list, filters, job detail, match explanation.
5. Save job → package generation (PDF + DOCX + TXT + cover letter) → confirm → status `interview` → notes.
6. Notifications list and read state.
7. Settings: account, password, preferences, AI connection test, auto-apply.
8. Resume library and downloads.
9. Admin: dashboard, users, jobs, sources, applications, cron run, settings, AI providers, queue, audit.
10. Cron: CLI `bin/cron.php --task=maintenance` and HTTP `/cron.php?secret=…` (correct JSON; wrong secret `403`).
11. Live ingestion from five sources: 1,555 canonical jobs.
12. `php -l` clean across every PHP file.

## Adding tests

- Put the test in `tests/run.php` inside the appropriate section.
- Use the provided helpers: `test()`, `assertTrue`, `assertFalse`, `assertSame`, `assertContains`, `assertNotContains`, `assertGreater`, `assertLessOrEqual`, `fail`.
- Always cover the failure path as well as the success path.
- Never call a real network or AI provider in a test. Use `AiManager::setProviderOverride()` and fixtures.
- Fixtures live in `tests/fixtures/`.

```bash
php tools/lint.php      # syntax check every PHP file
php tests/run.php       # full suite
```

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
