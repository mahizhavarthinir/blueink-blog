# BlueInk Blog — Render Environment Variables Reference

Configure these variables in the **Render Dashboard** (for **both** the `blueink-blog` Web Service and the `blueink-publish-scheduled` Cron Job).  
**Never commit real passwords, secrets, or `.env` files to Git.**

---

## 1. Required Variables

| Variable Name | Set In | Example / Guidance | Secret? |
|---|---|---|---|
| `APP_ENV` | `render.yaml` / Dashboard | `production` | No |
| `APP_URL` | Dashboard (`sync: false`) | `https://<your-service>.onrender.com` (no trailing slash) | No |
| `DB_HOST` | Dashboard (`sync: false`) | AWS RDS endpoint hostname (`<db>.<id>.ap-south-1.rds.amazonaws.com`) | Yes (treat as private) |
| `DB_PORT` | `render.yaml` / Dashboard | `3306` | No |
| `DB_NAME` | Dashboard (`sync: false`) | Target MariaDB database name (e.g., `blog_platform`) | No |
| `DB_USER` | Dashboard (`sync: false`) | Dedicated least-privilege app DB user (not the RDS master user if avoidable) | Yes |
| `DB_PASS` | Dashboard (`sync: false`) | Strong randomly generated password | **YES** |
| `DB_SSL_CA` | `render.yaml` / Dashboard | `/etc/ssl/certs/aws-rds-global-bundle.pem` (bundled in `Dockerfile`) | No |
| `DB_SSL_VERIFY` | `render.yaml` / Dashboard | `1` (strict TLS certificate verification enabled) | No |
| `PORT` | **Auto-injected by Render** | Usually `10000` (do not override unless needed) | No |

---

## 2. Recommended Variables

| Variable Name | Default in Blueprint | Purpose |
|---|---|---|
| `TZ` | `Asia/Kolkata` | Sets container OS timezone (PHP logs, timestamps). |
| `DB_TIMEZONE` | `+05:30` | Executes `SET time_zone = :tz` on each PDO connection so `NOW()`, `CURDATE()`, and `scheduled_at` comparisons align with IST. *(Use `+00:00` if you prefer UTC everywhere.)* |
| `DB_CHARSET` | `utf8mb4` (code default) | Explicitly sets PDO DSN charset. |

---

## 3. Optional Variables (Future SMTP / Newsletter Delivery)

*Not currently wired into outbound email sending; reserved for when PHPMailer/SMTP is added:*

| Variable Name | Purpose | Secret? |
|---|---|---|
| `SMTP_HOST` | SMTP relay hostname | No |
| `SMTP_PORT` | Usually `587` (STARTTLS) or `465` (SMTPS) | No |
| `SMTP_USER` | SMTP account username | Yes |
| `SMTP_PASS` | SMTP password / API key | **YES** |
| `SMTP_FROM` | Verified sender email address | No |
| `SMTP_ENCRYPTION` | `tls` or `ssl` | No |

---

## 4. Local XAMPP Behavior (No Env Vars Required)

When these environment variables are **unset** (default Windows XAMPP), BlueInk automatically falls back to:
- `DB_HOST=localhost`
- `DB_PORT=3306`
- `DB_NAME=blog_platform`
- `DB_USER=root`
- `DB_PASS=` *(empty)*
- `DB_CHARSET=utf8mb4`
- `DB_SSL_CA=` *(disabled locally)*
- `DB_TIMEZONE=` *(unchanged locally)*
- `APP_URL=http://localhost/blog_platform`
