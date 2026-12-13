# Database

AI Job Hunter uses MySQL/MariaDB with `utf8mb4`. The authoritative schema is [`database/schema.mysql.sql`](database/schema.mysql.sql); seed data is in [`database/seed.sql`](database/seed.sql). The installer imports both.

The test runner converts the same schema to SQLite so the production table definitions are exercised locally. MySQL-only syntax (`ENUM`, `ENGINE`, `AUTO_INCREMENT`, `JSON`) is converted at test time; the application never relies on database-specific functions such as `JSON_EXTRACT` or `NOW()` in queries.

## Tables (34)

### Accounts and sessions

| Table | Purpose |
| --- | --- |
| `users` | Name, email, password hash, role (`user`/`admin`), status, email verification, `sessions_version` for global invalidation. |
| `email_verifications` | Single-use hashed verification tokens with expiry. |
| `password_resets` | Single-use hashed reset tokens with expiry. |
| `user_sessions` | Per-session records (hashed session id, IP, user agent, last seen). |
| `user_settings` | Locale, theme, timezone, notification preferences, auto-apply settings payload. |
| `auto_apply_settings` | Explicit auto-apply configuration (mode, thresholds, caps, exclusions). |

### Career profile

| Table | Purpose |
| --- | --- |
| `user_profiles` | One row per user: headline, contact, country, work countries, years, salary expectation, remote preference, work/contract types. |
| `user_experiences` | Work history. |
| `user_education` | Degrees and institutions. |
| `user_skills` | Skill name, category, level, years. |
| `user_languages` | Language and CEFR proficiency. |
| `user_projects` | Portfolio projects. |
| `user_certifications` | Certifications and licences. |
| `user_resumes` | Imported/generated resume metadata and stored file paths. |

### Jobs and matching

| Table | Purpose |
| --- | --- |
| `job_sources` | Source registry: slug, adapter, base URL, enabled flag, JSON config, last run status. |
| `jobs` | Canonical job row: title, company, description, location, country, remote mode, salary, skills JSON, original/application URL, method (`email`/`api`/`external`), application email, status, fingerprint, eligibility JSON. |
| `job_skills` | Normalised skill index per job. |
| `job_match_results` | One row per user+job: score, breakdown JSON, strengths, eligibility snapshot, computed timestamp. |
| `job_filters` | Saved search/filter definitions. |

Uniqueness: `jobs.fingerprint` (sha-256 of normalised company+title+location). `job_match_results` is unique on `(user_id, job_id)`. `jobs` is indexed on status, source, published date, remote mode, company and `(source_id, external_id)`.

### Applications

| Table | Purpose |
| --- | --- |
| `applications` | One row per user+job: status, match score, method, cover letter, answers, submission evidence, failure reason, notes, follow-up date. |
| `application_documents` | Private generated files (CV/cover letter, pdf/docx/txt). |
| `application_logs` | Append-only submit/status/confirm events with response snippets. |
| `application_answers` | Drafted answers to employer questions, with source and review flag. |
| `email_queue` | Outbound messages queued for the cron mail worker. |

`applications` is unique on `(user_id, job_id)`, which is the hard guarantee that the same job is never applied to twice.

### AI, operations and security

| Table | Purpose |
| --- | --- |
| `ai_providers` | Built-in provider catalogue (local, OpenAI, Groq, OpenRouter, Together, Ollama, custom). |
| `user_ai_settings` | Per-user provider, endpoint, model, encrypted API key, consent flag, last test. |
| `notifications` | In-app notifications. |
| `cron_logs` | Task name, status, processed count, message, timestamps. |
| `queue_jobs` | Database queue with availability, reservation and attempt counters. |
| `failed_jobs` | Jobs that exhausted attempts. |
| `audit_logs` | Security-relevant actions (logins, admin changes, submissions). |
| `rate_limits` | Hashed rate-limit keys, attempt counts, window start. |
| `system_settings` | Site-wide settings (name, registration, verification, maintenance, retention, daily cap). |
| `task_locks` | Named locks so cron tasks and source runs cannot overlap. |

## Relationships

- Deleting a user cascades to profile rows, sessions, applications, notifications, AI settings and resumes.
- Deleting a job cascades to job skills, match results, applications and their documents/logs.
- `jobs.source_id` is `ON DELETE SET NULL`; a job can outlive a removed source.
- `applications.resume_id` is `ON DELETE SET NULL`; a deleted resume does not delete the application.

Foreign keys are enforced in MySQL. The SQLite test path enables `PRAGMA foreign_keys`.

## Retention

`job_retention_days` (default 60) controls maintenance:

- expired jobs are marked `expired`,
- old inactive jobs are deleted after the retention window,
- their match results and non-application skills are removed by cascade.

Applications and their private documents are never deleted by retention. Users can delete their account explicitly, which removes everything via cascade and private storage cleanup.

## JSON columns

JSON is stored as text-encoded structures:

- `jobs.required_skills` / `tags` — arrays of strings,
- `jobs.eligibility_json` — `{restriction_names:[…], scope:…}` when the source provides restrictions,
- `job_match_results.breakdown_json` — `{breakdown:[…], strengths:[…], eligibility:{…}}`,
- profile `work_types`, `contract_types`, `work_countries` — arrays,
- `applications.answers_json` — drafted answers.

The application always encodes and decodes in PHP, so behaviour is identical on MySQL and SQLite.

## Migrations

Version 1.0.0 ships a single baseline schema. For future changes:

1. add a numbered SQL file under `database/migrations/`,
2. keep the baseline `schema.mysql.sql` updated for new installs,
3. note the change in [CHANGELOG.md](CHANGELOG.md),
4. test the upgrade path on SQLite and MySQL before release.

There is no migration table in 1.0.0; upgrades are applied manually and recorded in the changelog.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
