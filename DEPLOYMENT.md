# Deployment

This is the production checklist for AI Job Hunter. It assumes PHP shared hosting with MySQL and cron.

## 1. Pre-flight

- [ ] PHP 8.3+, extensions `pdo_mysql`, `curl`, `json`, `mbstring`, `openssl`, `zip`
- [ ] MySQL 5.7+/MariaDB 10.3+, empty database created
- [ ] HTTPS certificate active
- [ ] Document root points to `public/` (or the alternative layout in [INSTALLATION.md](INSTALLATION.md))
- [ ] `storage/` writable, not web-accessible
- [ ] `config/` writable for install, then read-only

## 2. Upload without local state

Do not upload:

```
config/config.php
storage/installed.lock
storage/database.sqlite
storage/logs/*
storage/cache/*
storage/private/*
storage/tmp/*
```

A clean checkout contains only `.gitkeep` placeholders in those directories. Run the installer on the server; never reuse a local config file.

## 3. Installer and hardening

1. Run `/install` and complete it.
2. Delete/disable any temporary debug settings (`app.debug=false`, `app.env=production`).
3. Set permissions:
   ```bash
   chmod 750 config
   chmod 640 config/config.php
   chmod -R 775 storage
   ```
4. Confirm `/install` redirects away and direct `/config/config.php` and `/storage/` requests return 403/404.
5. Confirm `/health` returns JSON and no secrets.

## 4. Cron

Use the CLI when SSH/cron supports it; otherwise use the secret HTTP endpoint:

```cron
*/20 * * * * /usr/bin/php /home/account/ai-job-hunter/bin/cron.php --task=all >/dev/null 2>&1
```

or:

```
https://your-domain.example/cron.php?secret=YOUR_CRON_SECRET
```

Recommended schedule and task notes are in [CRON.md](CRON.md). The runner uses database locks, so overlapping runs are safe and the second run becomes a no-op.

## 5. Mail deliverability

Automatic email applications are only as good as your sending domain.

- Use a mailbox/domain you control for `mail.from_email`.
- Publish SPF, DKIM and DMARC records for that domain.
- Use TLS (port 587) or SSL (465).
- Send a test through the admin/account settings before enabling auto-submit.
- Start with `mode = assisted` and review generated packages before switching to automatic submission.
- Respect the daily cap (default 5). The app enforces it, but your provider's limits still apply.

If SMTP is not configured, the app refuses to mark anything as submitted and routes applications to `requires_action`.

## 6. Job ingestion

- Run each source once from **Admin → Job sources** and read the result counters.
- Public APIs are rate-limited by their operators. Keep the cron interval at 20–60 minutes; do not hammer them.
- Sources are read-only. Attribution and links to the original listing are preserved in the UI.
- Lever ships disabled because its only open test board is fictional. Do not enable it in production unless you have a real board you are entitled to use.
- If your host has no CA bundle, upload a current `cacert.pem` to `storage/` (the HTTP client picks it up) or set `CURL_CA_BUNDLE`. Never turn off certificate verification.

## 7. Backups

Back up:

- the MySQL database (all 34 tables),
- `config/config.php`,
- `storage/private/` (user CVs and generated documents).

Do not back up logs unless required for an incident. Restore order: database → config → private storage → files.

A simple daily dump:

```bash
mysqldump --single-transaction -u USER -p DBNAME | gzip > /backups/aiih-$(date +%F).sql.gz
```

## 8. Updates

1. Put the site in maintenance mode (**Admin → Settings**) or accept brief downtime.
2. Back up database and config.
3. Upload the new files, keeping `config/config.php` and `storage/`.
4. If the schema changed, apply the migration notes in [CHANGELOG.md](CHANGELOG.md).
5. Clear `storage/cache/*`.
6. Run `php tests/run.php` on a staging copy when possible.
7. Smoke-test: sign in, dashboard, jobs, matches, one package generation, admin, `/health`, cron.

## 9. Monitoring

- `/health` — application version, installed state, database reachability.
- **Admin → Cron** — last runs, status, processed counts, errors.
- **Admin → Queue** — pending and failed jobs.
- `storage/logs/app-YYYY-MM-DD.log` — structured JSON lines.
- Watch for repeated `Job source failed` or `AI completion failed` entries.

## 10. Scaling notes

The app is deliberately worker-free. Everything runs inside web requests or cron. If traffic grows:

- increase the cron frequency rather than adding workers,
- cap ingestion pages per source,
- lower job retention (default 60 days),
- put the database on the same host/region,
- keep `storage/` on local disk; private documents are streamed through PHP, not served by the web server.

No Redis, queue daemon or external service is required.

## 11. Maintenance commands

Run these from the application root with the PHP CLI:

```bash
php tools/status.php                             # environment, mail and cron state, admins, AI keys, queue sizes
php tools/reset-admin-password.php               # rotate every active admin password, printed once
php tools/reset-admin-password.php --email=you@example.com
php tools/configure.php show                     # current mail settings, password shown only as set/empty
php tools/configure.php smtp --user=no-reply@example.com --pass=SECRET --env=production
```

`configure.php` performs a real SMTP AUTH handshake before writing, keeps a timestamped `config.php.bak-*` next to the file and never echoes the password. `reset-admin-password.php` bumps `sessions_version`, so every existing login for that account is signed out. Both refuse to run through a web request.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
