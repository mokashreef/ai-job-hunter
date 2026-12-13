# Job sources

AI Job Hunter only ingests jobs from sources whose public APIs or feeds permit automated access. Every job keeps its original URL, and the UI links back to the source. No job is invented, and no source is scraped from HTML.

## Source catalogue

| Slug | Adapter | Endpoint | Enabled by default | Application method |
| --- | --- | --- | --- | --- |
| `remotive` | `RemotiveAdapter` | `https://remotive.com/api/remote-jobs?limit=100` | Yes | External (link to original) |
| `arbeitnow` | `ArbeitnowAdapter` | `https://www.arbeitnow.com/api/job-board-api` | Yes | External |
| `himalayas` | `HimalayasAdapter` | `https://himalayas.app/jobs/api?limit=100` | Yes | External |
| `remoteok` | `RemoteOkAdapter` | `https://remoteok.com/api` | Yes | External or email |
| `greenhouse` | `GreenhouseAdapter` | `https://boards-api.greenhouse.io/v1/boards/{board}/jobs?content=true` | Yes | External or email |
| `lever` | `LeverAdapter` | `https://api.lever.co/v0/postings/{company}?mode=json` | **No** | External or email |

All endpoints are read-only. None of them accepts an application submission. That is why the product treats them as discovery sources, not submission channels.

## Terms and attribution

| Source | Notes |
| --- | --- |
| Remotive | Public API for job distribution; requires attribution and a link back to the original listing. Do not strip the source. |
| Arbeitnow | Public job board API intended for developers; keep the original URL. |
| Himalayas | Public jobs API; includes structured location restrictions. Keep attribution. |
| Remote OK | Public API that requires attribution and a link back. The feed also returns a legal notice element as the first array item; the adapter skips it. |
| Greenhouse | Public job board API for each company board. Only public boards are used. Do not present jobs as your own. |
| Lever | Public postings API. The only publicly documented test board (`leverdemo`) returns fictional jobs, so the adapter ships **disabled** with an empty company list. Enabling it against demo data would violate the “real jobs only” rule. |

Terms can change. Before enabling a new source or a new company board in production, read the provider's current terms and confirm automated access is allowed.

## What each adapter maps

Every adapter returns the same normalised array:

```php
[
  'external_id', 'title', 'company', 'company_logo', 'description',
  'requirements', 'location', 'location_scope', 'country', 'is_remote',
  'employment_type', 'experience_level', 'salary_min', 'salary_max',
  'salary_currency', 'required_skills', 'tags', 'original_url',
  'application_url', 'application_method', 'application_email',
  'eligibility_json', 'published_at', 'expires_at',
]
```

`AbstractAdapter` handles the shared work: HTML cleaning, title/company limits, requirement extraction, remote detection, country detection, restriction payloads and validation.

### Source-specific behaviour

- **Remotive** — category and tags become skills; `candidate_required_location` becomes `location_scope` and feeds eligibility; salary text is parsed when numeric; publication date is kept.
- **Arbeitnow** — `remote` flag plus location text determine remote mode; tags become skills; the apply URL stays the original listing.
- **Himalayas** — `locationRestrictions` and `timezoneRestrictions` are stored as evidence, which gives eligibility its highest confidence. Multi-country restrictions are kept as a scope rather than guessed into one country.
- **Remote OK** — the first element is a legal notice and is skipped; `apply_url` is preferred when present; location text with words like “only”, “based”, “worldwide” becomes an eligibility restriction.
- **Greenhouse** — five public boards are seeded (`gitlab`, `figma`, `discord`, `airtable`, `stripe`). Content is HTML and is cleaned before storage. Location names are mapped to ISO countries where possible.
- **Lever** — implemented and tested against the interface, but disabled and unconfigured in seed data.

## Deduplication

`JobIngestionService::fingerprint()` hashes:

```
normalised company | normalised title | normalised location
```

Normalisation lowercases, removes punctuation and collapses whitespace, so `Acme, Inc. — Senior PHP Developer` and `ACME INC senior php developer` collide. `normalizeUrl()` strips tracking parameters (`utm_*`, `ref`, `fbclid`, …) while keeping meaningful query values.

On save:

- a matching fingerprint updates the existing row (title, description, salary, status, last seen),
- otherwise a new row is inserted,
- a job whose `expires_at` is in the past is written as `expired`, not `active`.

The result is one canonical row per real job even when several sources carry it. The first source that finds a job owns the row; updates refresh it.

## Verification and closure

`JobVerificationService::verifyBatch()` re-requests older active jobs:

| Response | Action |
| --- | --- |
| `404`, `410`, explicit “no longer accepting” / “position closed” markers | job marked `closed` |
| `200` with normal content | `last_verified_at` refreshed |
| `401`, `403`, `429`, `5xx`, timeout, DNS error | inconclusive — job stays active, attempt recorded |
| `200` but ambiguous | stays active |

It never closes a job because a request failed. That is the difference between “we could not verify” and “the employer closed it”.

## Ingestion run

Adapters are executed by:

- **Admin → Job sources → Run** (synchronous, for setup),
- the `sources` cron task (up to 3 due sources, 15-minute per-source cooldown).

Each run records `last_run_at`, `last_status`, counters and any error in `job_sources` and `cron_logs`. Per-source errors are isolated: one failing source does not abort the others.

## Verified live run (local evidence)

A full ingest on 2026-12-13 with the seeded configuration produced:

| Source | Inserted | Notes |
| --- | --- | --- |
| Remotive | +12 | small current batch |
| Arbeitnow | +291 | 1 page |
| Himalayas | +20 | limit 100 |
| Remote OK | +100 | legal notice skipped |
| Greenhouse | +759 | 5 boards, ~388 additional after dedupe |
| Lever | 0 | disabled by design |
| **Total** | **1,555 canonical jobs** | after fingerprint dedupe |

Of those, **6** exposed a legitimate employer application email (for example `jobs@mitremedia.com`, `hr@rubrik.com`). That is the honest size of the automatic email path: it exists, but it is rare. Everything else is an assisted application.

## Adding a source

1. Confirm terms permit automated access and that the feed returns live jobs.
2. Implement `JobSourceInterface` or extend `AbstractAdapter`.
3. Register the class in `SourceRegistry` (`ADAPTERS` and `SLUGS`).
4. Add a `job_sources` seed row with `enabled = 0` until verified.
5. Document the endpoint, terms and application method in this file and in [API.md](../API.md).
6. Add a test for validation and mapping in `tests/run.php`.
7. Verify a real run and record the counters in the pull request.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
