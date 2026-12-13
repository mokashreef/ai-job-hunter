# Contributing

AI Job Hunter is part of the Code Elta6ur ecosystem. Contributions are welcome if they respect the project's two hard rules: **no invented job or candidate data**, and **no false claim of an application being sent**.

## Before you start

- Read [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md), [docs/SOURCES.md](docs/SOURCES.md) and [docs/AUTO_APPLY.md](docs/AUTO_APPLY.md).
- Check existing issues and the changelog before building a duplicate.
- For a new job source, confirm its terms permit automated access and confirm the API actually returns live jobs. Include the verification in the pull request description.
- For anything touching auto-apply, email or AI, describe the failure path and how the UI stays honest.

## Development setup

Requirements: PHP 8.2+ locally (8.3+ in production), `pdo_mysql` and `pdo_sqlite`, `curl`, `mbstring`, `openssl`, `zip`.

Run the app locally:

```bash
php -S 127.0.0.1:8000 -t public
```

The installer requires MySQL. For UI work without MySQL, SQLite can be enabled for local evaluation only:

```bash
AIJH_ALLOW_SQLITE_INSTALL=1 php -S 127.0.0.1:8000 -t public
```

Run tests:

```bash
php tests/run.php
php tests/run.php --filter=matching
```

Run a single task:

```bash
php bin/cron.php --task=maintenance
```

## Coding standards

- PHP 8.2-compatible syntax, `declare(strict_types=1)` in every PHP file.
- PSR-4 under `App\`; one class per file; `final` by default for services and controllers.
- Typed parameters and returns; arrays documented with `@return` shapes where non-obvious.
- No runtime Composer packages. `composer.json` exists for metadata and optional tooling only.
- No Node build step. CSS and JS are hand-written in `public/assets/`.
- Prepared statements only. Never interpolate user input into SQL.
- Escape every dynamic value in views with `e()`.
- Keep business logic in `app/Services`; controllers validate, authorize, call a service and redirect or render.
- Add translation keys to **both** `lang/en.php` and `lang/ar.php`. The test suite enforces key parity.
- Use CSS logical properties (`margin-inline-start`, `padding-inline-end`, `inset-inline-start`) so RTL works without duplicate rules.
- Do not add purple-gradient “AI” styling. The palette is teal/emerald with amber accents.
- Keep the memory footprint and query count sane; this runs on shared hosting.

## Honesty rules (non-negotiable)

1. A job must come from a real, permitted source and link back to the original listing.
2. Eligibility must be `unknown` when evidence is insufficient. Never assume a remote job is worldwide.
3. Matching scores must stay deterministic and explainable. AI must not change a score.
4. Generated text may only rephrase facts present in the candidate's profile. New skills, employers, degrees or metrics are bugs.
5. An application is `submitted` only after a real SMTP/mail acceptance. `confirmed` is set by the candidate, not the app.
6. The same user+job application must never be sent twice. The unique constraint and status guard enforce this.
7. If a path is manual, say it is manual and why.

## Tests

Add or update tests in `tests/run.php`. Cover:

- the success path,
- the failure path (invalid input, missing config, closed job, provider error),
- and any security-relevant boundary (ownership, CSRF, rate limit, dedupe).

The current suite is a self-contained runner with no PHPUnit dependency. Fixtures live in `tests/fixtures/`.

## Pull request checklist

- [ ] Tests pass locally (`php tests/run.php`)
- [ ] `php -l` clean on changed PHP files
- [ ] New language keys added to both files
- [ ] No secrets, `config/config.php`, `storage` artifacts or generated documents committed
- [ ] Public behaviour documented (README or relevant doc)
- [ ] Changelog entry added for user-visible changes
- [ ] Source/adapter changes include a live verification note and terms link

## Commit style

Use short imperative subjects, for example:

```
Add Himalayas location restrictions to eligibility
Fix DOCX RTL paragraph alignment
Reject AI output containing unknown skills
```

Group unrelated changes into separate commits. Do not rewrite history of shared branches without coordination.

## License

By contributing, you agree that your work is licensed under the project's MIT license.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
