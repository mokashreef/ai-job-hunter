# Auto-apply

Auto-apply is the most sensitive feature in the product, so it is deliberately narrow. The application never claims that an employer received something unless a real mail server accepted the message, and it never submits the same application twice.

## The three modes

| Mode | What happens |
| --- | --- |
| `assisted` (default) | The platform prepares the tailored CV and cover letter for strong matches and notifies the candidate. The candidate reviews and submits. |
| `automatic` | The platform prepares packages and — only when every safety condition is met — sends email applications itself. |
| Disabled | Nothing runs for that user. |

Automatic sending additionally requires the user's `auto_submit` flag to be on. Mode alone is not enough.

## Decision table

For each candidate, in order:

| Check | If it fails |
| --- | --- |
| `auto_apply_settings.enabled = 1` and user `status = active` | user skipped entirely |
| Daily cap not reached (`max_per_day`, default 5, max 50) | worker returns immediately for that user |
| Match score ≥ `min_match_score` (default 75) | job skipped |
| Eligibility is not `ineligible` | skipped |
| Employment type in `allowed_job_types` (if set) | skipped |
| Company not in `excluded_companies` | skipped |
| Source not in `excluded_sources` | skipped |
| Top salary ≥ `min_salary` (when the job publishes a salary) | skipped |
| `only_verified_remote` satisfied (remote + `last_verified_at`) | skipped |
| No application already exists for this user+job | silently skipped (never re-prepared, never repeated) |
| At most 3 jobs processed per user per run | loop stops |
| Package generation succeeds | counted as `skipped`, no submission |

Then, for the prepared application:

```
canAutoSend = mode == "automatic"
           && auto_submit == 1
           && job.application_method == "email"
           && Mailer::isConfigured()
           && Mailer::driver() != "log"
```

- **`canAutoSend` true** → `ApplicationService::submit(..., automatic: true)`.
  - SMTP/mail accepted → status `submitted`, `submitted_at` set, evidence stored, audit row written, summary `submitted++`.
  - Transport rejected → status `requires_action`, reason stored, notification created. No false success.
- **`canAutoSend` false** → the package stays ready and a notification links to the application. The summary reports `prepared`, not `submitted`.

## Submission guards

`ApplicationService::submit()` refuses, with an honest reason, when:

| Guard | Error | Result |
| --- | --- | --- |
| Application not owned by the user | `not_found` | nothing changes |
| Status already final (`submitted`, `confirmed`, `interview`, `offer`, `rejected`, `withdrawn`) | `already_submitted` | no second send |
| Job row missing | `job_missing` | no send |
| Job `closed` or `expired` | `job_closed` | status `requires_action` |
| Method is `api` | `api_not_supported` | `requires_action` — no official endpoint is configured |
| Method is anything other than `email` | `manual_required` | `requires_action` |
| No valid employer email | `missing_employer_email` | `requires_action` |
| Mail driver is `log` or unconfigured | `email_not_configured` | `requires_action` |
| No CV attachment generated | `cv_missing` | `requires_action` |
| SMTP/mail returns failure | `send_failed` | status `requires_action`, real error preserved |

`requires_action` is a first-class status. The tracker shows the reason in plain language and links to the original listing so the candidate can apply manually.

## What is never done

- **No browser automation.** No Puppeteer/Playwright, no headless Chrome, no portal scraping. Those tools cannot run on shared hosting and violate most portal terms.
- **No API submission.** Public job APIs (Remotive, Arbeitnow, Himalayas, Remote OK, Greenhouse, Lever) are read-only. There is no “apply” endpoint. The UI says so.
- **No auto-confirmation.** `confirmed` means the candidate told us the employer received it. The app cannot set it from a send result.
- **No second attempt.** The unique `(user_id, job_id)` index and the status guard both block it.
- **No mass blasting.** Hard cap per user per day, three jobs per run, one email per job, opt-in only.
- **No log-driver success.** With the `log` mail driver, the message is written to `storage/logs/mail.log` and the application is never marked `submitted`.

## Email content

The message is plain and factual:

- subject: role title + candidate name,
- body: the generated cover letter (reviewed for skills against the profile),
- attachments: the tailored CV as PDF, or DOCX when the content contains Arabic or another non-Latin script,
- reply-to: the candidate's profile email,
- from: the configured `mail.from_email` for the installation.

No tracking pixels, no fake urgency, no invented experience. If the local engine wrote the letter, it is labelled as generated from the profile; the candidate can regenerate or edit before sending.

## Daily cap

The cap counts applications with status `submitted`, `confirmed`, `interview` or `offer` and a `submitted_at`/`updated_at` timestamp from today (UTC). The worker subtracts that from `max_per_day`. The cap is per user, not global, so one user cannot consume the installation's reputation.

Hosting providers also rate-limit outbound mail. Keep the cap low (3–5), use a domain with SPF/DKIM/DMARC, and monitor bounce handling at the mailbox provider.

## Candidate controls

In **Settings → Auto-apply** the user sets:

- enabled, mode, auto-submit,
- minimum score,
- maximum per day,
- generate CV / cover letter toggles,
- allowed job types,
- excluded companies and sources (one per line),
- minimum salary,
- only verified remote.

Every change is audited. Turning auto-submit on shows a confirmation explaining exactly what will be sent and what will not.

## Testing

`tests/run.php` covers:

- the daily cap stops preparation and submission,
- `already_submitted`, `job_closed`, `api_not_supported`, `manual_required`, `missing_employer_email` and `email_not_configured` all return the correct error,
- `requires_action` is persisted with the real reason,
- the `log` mail driver never produces `submitted`.

```bash
php tests/run.php --filter=application
php tests/run.php --filter=auto-apply
```

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
