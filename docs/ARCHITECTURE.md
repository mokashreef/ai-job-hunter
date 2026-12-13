# Architecture

AI Job Hunter is a small custom MVC application. There is no framework, no container and no runtime dependency. The whole request lifecycle fits in a few files that are easy to audit on shared hosting.

## Request lifecycle

```
public/index.php
  ├─ app/bootstrap.php
  │    ├─ error handling + timezone + session
  │    ├─ helpers.php (__() e() url() csrf_field() …)
  │    ├─ Config::load(config/config.php)
  │    └─ Database::configure()
  ├─ install guard: uninstalled → redirect to /install (except /install, /health)
  ├─ security headers + maintenance check
  ├─ Router::dispatch()
  │    ├─ global CSRF check for POST/PUT/PATCH/DELETE
  │    ├─ middleware: installed → guest | auth | admin
  │    ├─ Controller method
  │    │    ├─ Request parsing + Validator
  │    │    ├─ authorization (ownership)
  │    │    ├─ Service call
  │    │    └─ View::render() or redirect()
  │    └─ error page with the right status code
  └─ response
```

`public/cron.php` and `bin/cron.php` bypass the router: they validate `cron.secret`, acquire a database lock and call `CronRunner`.

## Directory map

```
app/
  bootstrap.php        autoloader, config, database, session, error handlers
  helpers.php          translation, escaping, URLs, CSRF, formatting, auth helpers
  routes.php           every route and middleware group
  Core/
    Config, Database, Schema, Router, Middleware, Request, Validator
    Session, Csrf, Auth, Crypto, RateLimiter, Queue, Logger, Audit
    View, Lang, Mailer, Http
  Http/Controllers/
    Home, Page, Install, Auth, Password, Dashboard, Profile, Job,
    Resume, Application, Notification, Settings, Locale, Admin
  Services/
    JobIngestionService, JobVerificationService, SourceRegistry
    MatchingEngine, MatchService, EligibilityAnalyzer
    ProfileService, ApplicationService, AutoApplyService
    NotificationService, ResumeParser, ResumeDocumentService
    CronRunner, SystemService, AccountService, InstallerService
    AiContentService
    AI/        ProviderInterface, OpenAiCompatibleProvider, AiManager
    Documents/ PdfWriter, DocxWriter
    JobSources/ JobSourceInterface, AbstractAdapter, six adapters
  Support/
    Countries, Skills, JobTypes, Text
  Views/
    layouts/ (public, auth, app, admin, install)
    home, pages, jobs, auth, app, admin, install, errors
bin/cron.php
config/config.example.php
database/schema.mysql.sql, seed.sql
lang/en.php, ar.php
public/ (index.php, .htaccess, assets/, favicons)
storage/ (logs, cache, private, tmp — outside the document root)
tests/run.php, tests/fixtures/
```

## Core responsibilities

| Class | Responsibility |
| --- | --- |
| `Config` | Load and read configuration; `markInstalled()` reloads after install. |
| `Database` | PDO singleton for MySQL/SQLite, prepared-statement helpers (`first`, `select`, `value`, `insert`, `update`, `count`). |
| `Schema` | Executes the MySQL schema; converts it to SQLite for tests and local evaluation. |
| `Router` | Route registration with `{param}` patterns, groups, middleware, dispatch and 404/405 handling. |
| `Middleware` | `installed`, `guest`, `auth`, `admin` guards. |
| `Request` | Input access, method, path, IP, user agent, JSON body. |
| `Validator` | Rule-based field validation plus password policy and sanitisation. |
| `Session` | Secure cookie configuration, flash messages, rotation. |
| `Csrf` | Per-session token, `check()`, meta tag for AJAX. |
| `Auth` | Login attempts, password verify/rehash, session versioning, revocation. |
| `Crypto` | AES-256-GCM for AI keys; HMAC for tokens. |
| `RateLimiter` | Database-backed fixed windows for auth and sensitive actions. |
| `Queue` | Reserve/complete/fail database queue with stale recovery and backoff. |
| `Logger` | Daily JSON-lines logs in `storage/logs`. |
| `Audit` | Security and admin action log rows. |
| `View` | Layout + template rendering with shared data. |
| `Lang` | Locale loading, translation with parameter interpolation, RTL flag. |
| `Mailer` | SMTP (TLS/SSL), `mail()`, and `log` transports; `isConfigured()` gate. |
| `Http` | cURL wrapper with timeouts, TLS verification, CA bundle discovery and user agent. |

## Services

| Service | Responsibility |
| --- | --- |
| `JobIngestionService` | Runs due sources, validates jobs, saves with fingerprint dedupe, updates existing rows, records source runs. |
| `JobVerificationService` | Re-checks listings; only closes a job with evidence (404/410 or explicit closed markers); 401/403/429/5xx are inconclusive. |
| `SourceRegistry` | Maps adapter class names and slugs to instances. |
| `EligibilityAnalyzer` | Normalises restrictions, regions and locations into `eligible`, `ineligible` or `unknown` with reasons and source labels. |
| `MatchingEngine` | Deterministic scoring, breakdown, strengths, gaps, disqualifiers and eligibility caps. |
| `MatchService` | Persists match results, recomputes stale results, serves top matches. |
| `ProfileService` | Reads the profile bundle, normalises skills, completeness checks. |
| `ApplicationService` | Creates applications, generates document packages, submits by email with guards, records evidence, statuses, notes, deletion. |
| `AutoApplyService` | Conservative worker over top matches: filters, caps, package generation, optional email submission. |
| `ResumeParser` | Extracts text from TXT/DOCX/PDF and infers structured fields. |
| `ResumeDocumentService` | Chooses PDF vs DOCX and renders the CV structure. |
| `AiContentService` | Builds prompts from facts, calls the provider, validates output, falls back to the local engine. |
| `NotificationService` | In-app notifications with deduplication windows. |
| `CronRunner` | Task registry, locking, results, per-task logging. |
| `AccountService` | Data export, account deletion and private-file cleanup. |
| `InstallerService` | Requirement checks, DB test, schema install, config write, admin creation, lock. |
| `SystemService` | Settings, health data, maintenance checks. |

## Data flow: discovery to application

```
source API → adapter → normalised job array
           → fingerprint dedupe/upsert (jobs)
           → eligibility snapshot (eligibility_json)
           → match on demand / cron (job_match_results)
           → job card (score, strengths, gaps, eligibility)
           → save job → application row + package (CV, letter)
           → optional email submit (SMTP) → evidence + status
           → candidate confirms receipt → interview/offer tracking
```

## Design decisions

- **No worker.** Shared hosting has no daemons. Cron requests plus database locks are enough for this workload.
- **No runtime packages.** The app must run from an uploaded ZIP. PHP-only dependency-free PDF and DOCX writers.
- **Deterministic core.** Matching and eligibility never call an API. AI is a wording layer, not a decision layer.
- **Honest states over optimistic ones.** `unknown`, `requires_action` and `skipped` exist so the UI never invents certainty.
- **Private by default.** Uploads and generated documents live outside the web root and are streamed through authorized controllers.
- **One job, one application.** A unique `(user_id, job_id)` index plus a status guard makes duplicate submissions impossible.

## Extension points

- **New job source**: implement `JobSourceInterface` (or extend `AbstractAdapter`), register it in `SourceRegistry`, add a seed row, document the terms.
- **New AI provider**: a different wire format needs a `ProviderInterface` implementation; the manager already handles selection, consent, encryption and fallback.
- **New document format**: add a writer under `Services/Documents` and extend `ResumeDocumentService`.

See [docs/AI.md](AI.md), [docs/SOURCES.md](SOURCES.md) and [docs/AUTO_APPLY.md](AUTO_APPLY.md) for the detail.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
