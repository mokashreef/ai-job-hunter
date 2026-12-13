# HTTP API

AI Job Hunter 1.0.0 does **not** ship a public REST API. The application is server-rendered HTML; state-changing requests are form posts protected by CSRF tokens. There is no token-based developer API, no webhook receiver and no mobile client contract.

This document describes the HTTP surface that exists, so integrators and operators know what is safe to call.

## Conventions

- All HTML routes require a session cookie (`aiih_session`, HttpOnly, SameSite=Lax).
- Every `POST` requires the CSRF token from the page (`_token`) or the `X-CSRF-Token` header for AJAX. Requests without it are rejected before the controller runs.
- Authenticated routes redirect guests to `/login`.
- Admin routes require `role = admin`.
- Errors render the shared error page with the correct status code (403/404/419/422/429/500).
- Responses are HTML unless noted as JSON.

## JSON endpoints

### `GET /health`

Exempt from the installer redirect. Always returns JSON:

```json
{
  "ok": true,
  "app": "AI Job Hunter",
  "version": "1.0.0",
  "installed": true
}
```

Use it for uptime checks. It exposes no credentials or user data.

### `GET /notifications/recent` (authenticated)

Returns the signed-in user's recent notifications as JSON for the header bell. Unread counts and timestamps only.

### `GET|POST /cron.php?secret=…`

Secret-authenticated scheduler endpoint. Returns JSON:

```json
{
  "ok": true,
  "elapsed": 0.09,
  "task": "maintenance",
  "results": {
    "maintenance": { "ok": true, "processed": 0, "message": "housekeeping complete" }
  }
}
```

- Missing/wrong secret → `403` with `{"ok":false,"error":"forbidden"}`.
- Not installed → `503`.
- A task failure → `500` with the task results.
- Optional `task=` accepts `maintenance`, `sources`, `verify`, `matches`, `emails`, `queue`, `autoapply`, `digest`, or `all`.
- The secret can also be sent as `X-Cron-Secret`.

See [CRON.md](CRON.md).

## HTML route map

### Installer (only before installation)

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/install` | Requirements + database step |
| POST | `/install/database` | Test and store database settings |
| POST | `/install/run` | Create schema, config, admin; lock installer |
| GET | `/install/finish` | Completion screen (redirects to login) |

### Public

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/` | Landing page, latest jobs |
| GET | `/jobs` | Search and filters (`q`, `remote`, `type`, `level`, `country`, `source`, `page`) |
| GET | `/jobs/{id}` | Job detail with match explanation |
| GET | `/about`, `/faq`, `/privacy`, `/terms` | Static pages |
| GET | `/locale/{en\|ar}?redirect=…` | Switch language |
| GET | `/health` | JSON health check |

### Authentication

| Method | Path | Purpose |
| --- | --- | --- |
| GET/POST | `/login` | Sign in (throttled 10 / 15 min) |
| GET/POST | `/register` | Register (throttled 6 / hour) |
| GET/POST | `/password/request` | Request reset link |
| GET | `/password/reset/{token}` | Reset form |
| POST | `/password/reset` | Set a new password |
| GET | `/account/verify/{token}` | Verify email |
| GET | `/account/verify` | Verification notice |
| POST | `/account/verify/resend` | Resend verification |

### Authenticated

| Method | Path | Purpose |
| --- | --- | --- |
| POST | `/logout` | End session |
| GET | `/dashboard`, `/onboarding` | Workspace home |
| GET/POST | `/profile` | Edit career profile |
| GET/POST | `/profile/import` | Import PDF/DOCX/TXT resume |
| GET | `/profile/export` | Download profile data (JSON) |
| POST | `/profile/{section}` | Create/update/delete experience, education, skill, language, project, certification |
| GET | `/resumes` | Resume library |
| POST | `/resumes/generate` | Generate CV from profile |
| GET | `/resumes/{id}/download/{pdf\|docx}` | Download CV |
| GET | `/matches` | Scored jobs (`min_score`, `remote`, `page`) |
| POST | `/jobs/{id}/save` | Add to tracker (generates a package) |
| POST | `/jobs/{id}/hide` | Hide from recommendations |
| GET | `/applications` | Tracker list |
| GET | `/applications/{id}` | Application workspace |
| POST | `/applications/{id}/generate` | Regenerate documents |
| POST | `/applications/{id}/submit` | Attempt submission (email only) |
| POST | `/applications/{id}/confirm` | Mark candidate-confirmed |
| POST | `/applications/{id}/status` | Update pipeline status |
| POST | `/applications/{id}/notes` | Notes + follow-up date |
| POST | `/applications/{id}/delete` | Delete application + private files |
| GET | `/applications/{id}/documents/{documentId}` |Download private document |
| GET | `/applications/{id}/cover-letter` | Download cover letter text |
| GET | `/notifications` | Notification list |
| POST | `/notifications/{id}/read`, `/notifications/read-all` | Mark read |
| GET | `/settings` | Account, preferences, AI, auto-apply |
| POST | `/settings/{account\|password\|preferences\|ai\|autoapply\|sessions/revoke\|delete}` | Update settings |
| POST | `/settings/ai/test` | Test AI connection (throttled) |
| GET | `/settings/export` | Export account data |

### Admin (`/admin`)

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/admin` | Dashboard metrics |
| GET | `/admin/users` | User list |
| POST | `/admin/users/{id}/{status\|role\|sessions}` | Moderate users |
| GET | `/admin/jobs` | Job moderation |
| POST | `/admin/jobs/{id}/{status\|delete}` | Close/delete jobs |
| GET | `/admin/sources` | Source status |
| POST | `/admin/sources/{id}/{run\|toggle}` | Run or enable/disable source |
| GET | `/admin/applications` | Application overview |
| GET | `/admin/cron` | Cron log |
| POST | `/admin/cron/run` | Run a task synchronously |
| GET/POST | `/admin/settings` | Site settings |
| GET | `/admin/audit` | Audit log |
| GET | `/admin/ai` | Provider catalogue |
| POST | `/admin/ai/{id}/toggle` | Enable/disable provider |
| GET | `/admin/queue` | Queue and failed jobs |
| POST | `/admin/queue/retry-failed/{id}` | Retry a failed job |

## External job APIs used

These are read-only and called server-side by adapters. No user credentials are sent.

| Source | Endpoint | Notes |
| --- | --- | --- |
| Remotive | `https://remotive.com/api/remote-jobs` | Attribution and link to original required. |
| Arbeitnow | `https://www.arbeitnow.com/api/job-board-api` | Paginated JSON feed. |
| Himalayas | `https://himalayas.app/jobs/api` | Includes location restrictions where provided. |
| Remote OK | `https://remoteok.com/api` | Attribution and link back required. |
| Greenhouse | `https://boards-api.greenhouse.io/v1/boards/{board}/jobs?content=true` | Public job board API per company. |
| Lever | `https://api.lever.co/v0/postings/{company}?mode=json` | Adapter shipped disabled; public demo data is fictional. |

Operator terms can change. Review [docs/SOURCES.md](docs/SOURCES.md) before enabling a source in production.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
