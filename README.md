# AI Job Hunter · صيّاد الوظائف الذكي

**A free, self-hosted job discovery and application workspace built with plain
PHP and MySQL for ordinary shared hosting. Arabic (RTL) and English (LTR).**

It collects real jobs from public APIs and feeds, explains how well each one
fits your profile, prepares honest application documents, and tracks what you
sent. Free forever: no subscriptions, payments, premium tiers or usage
limits — your only costs are hosting and, optionally, your own AI provider.

## What it does

- **Discovery** — live listings from Remotive, Arbeitnow, Himalayas, Remote OK
  and public Greenhouse boards; every job links back to its original source.
- **Explainable matching** — a deterministic 0–100 score across nine weighted
  categories; every point is traceable to a rule, with strengths, gaps and
  disqualifiers spelled out.
- **Evidence-based eligibility** — employer restrictions ("US only", "MENA",
  "Worldwide") are read from the listing; when evidence is missing it says
  **Eligibility unknown** instead of guessing a remote job is worldwide.
- **Fact-only documents** — tailored CV (PDF + DOCX + TXT) and cover letter
  assembled from your profile; optional AI output is validated against the
  profile and rejected when it invents skills or experience.
- **Email-first auto-apply** — real SMTP applications only where an employer
  application email exists, behind consent, caps, score thresholds and an
  audit trail; everything else becomes an assisted package with a clear reason.
- **Tracking & admin** — status pipeline, notes, follow-ups, submission
  evidence; sources, ingestion, users, queue, cron logs and audit log.

## Tech stack

Plain PHP 8.2+ (8.3+ recommended) + MySQL 5.7+/MariaDB 10.3+, Apache/LiteSpeed
with `mod_rewrite`. **Zero runtime dependencies** — no Composer packages, no
Node, no build step, no Redis or always-on worker. Hardened by default: CSRF
tokens, per-IP rate limiting, hashed session tokens, AES-256-GCM encryption
for AI keys, role checks, and an installer that locks itself.

## Quick start

1. Upload the project so `public/` is the web root.
2. Create an empty MySQL database and user.
3. Open `https://your-domain.example/install` and follow the wizard.
4. Sign in, complete your career profile, open **Matches**.
5. Configure cron (see [CRON.md](CRON.md)).

Manual installation: [INSTALLATION.md](INSTALLATION.md) ·
Deployment: [DEPLOYMENT.md](DEPLOYMENT.md) · API: [API.md](API.md)

## Author

Built by **mohammad abu kashreef**, founder of Code Elta6ur
(https://mohammad.code-elta6ur.com/).

## License

MIT — see [LICENSE](LICENSE).
