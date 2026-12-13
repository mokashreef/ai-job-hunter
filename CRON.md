# Cron and background work

AI Job Hunter has no daemon and no always-on worker. Everything that must happen on a schedule runs in short cron requests, protected by database locks.

## Entry points

### CLI (preferred)

```bash
php bin/cron.php                 # run all tasks
php bin/cron.php --task=sources  # run one task
php bin/cron.php --list          # list task names
```

Exit codes: `0` all good, `1` one or more tasks failed. Output is human-readable:

```
[ok] maintenance  processed=0 housekeeping complete
Done in 0.05s. Tasks: 1, failed: 0.
```

### HTTP (when CLI cron is unavailable)

```
https://your-domain.example/cron.php?secret=YOUR_CRON_SECRET
https://your-domain.example/cron.php?secret=YOUR_CRON_SECRET&task=sources
```

The secret is `cron.secret` in `config/config.php`. It can also be sent as the `X-Cron-Secret` header. Wrong or missing secret returns `403`. The endpoint returns JSON so uptime monitors can assert on `{"ok":true}`. Set a long enough `max_execution_time` (the script raises it to 20 minutes) and call tasks individually if your host limits HTTP runtime.

## Tasks

| Task | What it does | Guardrails |
| --- | --- | --- |
| `sources` | Runs up to 3 due sources that have not run in the last 15 minutes. | Source-level errors are caught and logged; partial inserts are kept. |
| `verify` | Re-checks up to 8 older jobs against their original source. | Marks `closed` only with evidence; inconclusive results are left `unknown`. |
| `matches` | Recomputes stale matches for up to 15 users. | Deterministic; no AI required. |
| `emails` | Sends pending messages from `email_queue`. | If the mail driver is `log`, queued mail is left untouched. |
| `queue` | Processes up to 15 database queue jobs (`application.generate`, notifications, etc.). | Reservation + attempts + backoff; exhausted jobs go to `failed_jobs`. |
| `autoapply` | Runs auto-apply for up to 3 opted-in users. | Only email method, only score threshold, only within daily cap, never repeats an application. |
| `digest` | Creates "new strong matches" notifications for the last 24 hours. | At most one digest notification per user per ~20 hours. |
| `maintenance` | Expires old jobs, applies retention, cleans tokens, sessions, rate limits, logs and finished queue rows. | Retention defaults to 60 days; applications are never removed. |
| `all` | Runs every task in order. | A single named lock prevents overlapping `all` runs. |

## Suggested schedule

Most shared hosts allow only 5-minute granularity. A good default:

```cron
*/20 * * * * /usr/bin/php /home/account/ai-job-hunter/bin/cron.php --task=all >/dev/null 2>&1
```

Or split heavy and light work:

```cron
*/20 * * * * php bin/cron.php --task=sources
*/30 * * * * php bin/cron.php --task=verify
*/30 * * * * php bin/cron.php --task=matches
*/10 * * * * php bin/cron.php --task=queue
*/10 * * * * php bin/cron.php --task=emails
0 * * * *    php bin/cron.php --task=autoapply
0 7 * * *    php bin/cron.php --task=digest
30 3 * * *   php bin/cron.php --task=maintenance
```

Do not run `sources` more often than every 10–15 minutes: public APIs are shared infrastructure and rate limits are real. The task also applies its own 15-minute cooldown per source.

## Locking and overlap

- Each task acquires a `task_locks` row. If a lock is held, the run returns `locked` and exits successfully.
- Queue reservations are atomic: a second worker cannot take the same row.
- Sources use a per-source cooldown and `last_run_at`.
- Running cron twice concurrently is safe; the second invocation becomes a no-op.

## Queue behaviour

`queue_jobs` stores `type`, JSON `payload`, `available_at`, `reserved_at`, `attempts`, `max_attempts` (default 3).

- Failed attempts are released with exponential backoff (30 s, 60 s, 120 s … capped at 15 minutes).
- After max attempts the row moves to `failed_jobs` with the error.
- Admins can retry failed jobs from **Admin → Queue**.
- Stale reservations older than 15 minutes are reclaimable, so a crashed request does not strand work.

## Manual runs

Admins can run any task from **Admin → Cron** and any enabled source from **Admin → Job sources**. These run synchronously inside the admin request (with extended time limits) and report counters or the real error message. Use them for setup and debugging, not as a substitute for cron.

## Monitoring checklist

- **Admin → Cron**: last status, processed count, message.
- **Admin → Queue**: pending count and failed jobs.
- `/health`: application and database state.
- `storage/logs/app-*.log`: structured `Job source failed`, `Cron task failed`, `AI completion failed` entries.
- Check that `sources` actually inserts jobs after adding a new source; a source can be "completed" with `+0` if the provider returns nothing.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
