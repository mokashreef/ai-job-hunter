# Installation

AI Job Hunter targets ordinary PHP shared hosting. You do not need SSH, Composer, Node, Docker or a background worker.

## 1. What you need

- PHP 8.3 or newer (`8.2` works but is not the supported target)
- Extensions: `pdo_mysql`, `curl`, `json`, `mbstring`, `openssl`, `zip`
- MySQL 5.7+ / MariaDB 10.3+
- Apache 2.4+ or LiteSpeed with `mod_rewrite` and `AllowOverride All`
- An empty database and a database user with full rights on it
- HTTPS (strongly recommended; session cookies are marked `Secure` automatically when HTTPS is detected)

Check PHP:

```bash
php -v
php -m | grep -E 'pdo_mysql|curl|mbstring|openssl|zip'
```

## 2. Upload

Recommended layout — the domain document root points at `public/`:

```
/home/account/ai-job-hunter/        ← application (not reachable over HTTP)
  app/ bin/ config/ database/ docs/ lang/ storage/ tests/
  public/                           ← document root
```

Two common shared-hosting variants:

**A. You can change the document root**
Point the domain/subdomain to `/home/account/ai-job-hunter/public`.

**B. You cannot change it (cPanel `public_html`)**
Upload the *contents* of `public/` into `public_html/`, and upload the rest of the project to `/home/account/ai-job-hunter/`. Then edit `public_html/index.php` and `public_html/cron.php` so the `require` path points to the real `app/bootstrap.php` location. Keep `config/`, `storage/`, `database/` outside the web root.

Never expose `config/config.php`, `storage/` or `database/` directly. The shipped `.htaccess` files deny direct access, but a correct document root is the real protection.

## 3. Permissions

The web user must be able to write:

```bash
chmod -R 775 storage
chmod 775 config
```

`storage/` holds logs, cache, private resumes and generated documents. It must not be web-accessible. `config/` must be readable by PHP and ideally not writable after installation (`chmod 750 config; chmod 640 config/config.php`).

## 4. Run the installer

Open:

```
https://your-domain.example/install
```

The wizard has four steps:

1. **Requirements** — PHP version, extensions, writability of `config/` and `storage/`.
2. **Database** — host, port, database, user, password. On shared hosting use `localhost` (or `127.0.0.1`); the installer tests the connection before continuing.
3. **Site, admin and mail** — site URL, site name, admin name/email/password, and email delivery:
   - `smtp` — recommended. Host, port (587 for TLS, 465 for SSL), username, password, encryption, From address.
   - `mail` — PHP `mail()`; depends on the host's mail configuration.
   - `log` — development only. Messages are written to `storage/logs/mail.log`, and the UI never claims an application was sent.
4. **Run** — creates all tables, seeds built-in sources and AI providers, writes `config/config.php`, creates the first admin, writes `storage/installed.lock`, then redirects to the sign-in page.

After installation `/install` redirects to the dashboard and cannot run again unless you deliberately remove both `config/config.php` and `storage/installed.lock` (and drop the tables).

## 5. First login

1. Sign in with the admin account created in step 3.
2. Complete **Profile**: name, country of residence, work countries, years of experience, skills, languages, education, experience.
3. Open **Admin → Job sources** and run each enabled source once. Ingestion happens synchronously and can take a minute per source.
4. Open **Matches** to see scored jobs.
5. Configure **Admin → Settings** (registration, verification, retention, daily application cap).
6. Set up cron — [CRON.md](CRON.md).

The profile country matters: without it the matcher reports `Eligibility unknown` instead of guessing.

## 6. Email verification

If "email verification required" is on (default), new users must verify. With SMTP configured the email is sent normally. With the `log` driver the verification link is shown on screen only in non-production mode; in production it is not shown, so configure SMTP before opening registration.

## 7. Troubleshooting

| Symptom | Fix |
| --- | --- |
| `/install` redirects to dashboard | An installation already exists. Remove `storage/installed.lock` and `config/config.php` to reinstall (this does not drop tables). |
| Blank page / 500 | Set `app.debug` to `true` temporarily in `config/config.php`, check `storage/logs/app-*.log` and the hosting PHP error log. |
| CSS/JS missing | The site URL in config must match the real scheme/host. Clear cookies and retry. |
| Database connection refused | Shared hosts usually use `localhost`; some use `127.0.0.1`. Ensure the database user is attached to the database. |
| Ingestion fails with an SSL error | The host has no CA bundle. Upload a `cacert.pem` into `storage/` or set `CURL_CA_BUNDLE`; the HTTP client uses it automatically. Never disable TLS verification. |
| Cron does nothing | Check the secret in `config/config.php` (`cron.secret`) and the cron URL. Call it manually and read the JSON. |
| Session logs out immediately | HTTPS detection behind a proxy may need `X-Forwarded-Proto`; otherwise verify the site URL and cookie domain. |

## 8. Manual installation (without the wizard)

1. Create the database and import `database/schema.mysql.sql`, then `database/seed.sql`.
2. Copy `config/config.example.php` to `config/config.php` and fill in app URL, key (64 random characters), DB, mail and cron secret.
3. Create an admin row with a password hash:
   ```bash
   php -r "echo password_hash('YourStrongPass!2026', PASSWORD_DEFAULT), PHP_EOL;"
   ```
   Insert into `users` with `role='admin'`, `status='active'`, `email_verified_at=NOW()`.
4. Create `storage/installed.lock` containing the installation timestamp.
5. Sign in and continue from section 5.

## 9. Uninstalling

Remove the files, drop the database, and delete `config/config.php`, `storage/installed.lock`, `storage/database.sqlite` (if used) and everything inside `storage/private`, `storage/logs` and `storage/cache`.

---

Developed by Mohammad Abu Khashreef · Part of the Code Elta6ur ecosystem · © Code Elta6ur
