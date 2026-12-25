# BlueInk Blog — Render Deployment Requirements & Architecture

**Prepared:** 2026-12-25  
**Current Stack:** PHP `8.4.29`, MariaDB `10.11.20`, PDO (`pdo_mysql`), Apache `2.4` (`.htaccess` + `mod_rewrite`), Vanilla JS/CSS  
**Deployment Status:** **NOT deployed yet** — local verification complete. Review items below before starting deployment.

---

## 1. Critical Architectural Finding: Database Compatibility

**Render's managed database service is PostgreSQL — NOT MySQL/MariaDB.**

BlueInk Blog relies on MySQL/MariaDB-specific SQL and driver features across 13+ queries:
- `pdo_mysql` driver
- `INSERT IGNORE`, `ON DUPLICATE KEY UPDATE`, `VALUES(...)`
- `CURDATE()`, `FROM_UNIXTIME()`, `FOR UPDATE`
- Null-safe equality `<=>`
- `LIMIT :limit OFFSET :offset` with bound PDO ints
- `LIKE ... ESCAPE '!'`
- Schema uses `InnoDB`, `AUTO_INCREMENT`, `ENUM`, `TINYINT`, `utf8mb4`

**Recommendation:** Keep the existing MariaDB/MySQL code intact and connect Render to an **external managed MySQL/MariaDB database** (examples: **Aiven for MySQL**, **TiDB Cloud Serverless**, **Railway MySQL**, **AWS RDS / DigitalOcean Managed MySQL**). Do **not** switch to Render Postgres unless you explicitly plan a full SQL rewrite.

---

## 2. Recommended Render Deployment Architecture

```text
Internet (HTTPS)
   │
   ▼
Render Web Service (Docker: php:8.4-apache + mod_rewrite + pdo_mysql + mbstring + fileinfo + dom)
   ├── Root .htaccess & uploads/.htaccess enforced (AllowOverride All)
   ├── Reads DB/URL/timezone config from Render Environment Variables
   ├── Respects HTTP_X_FORWARDED_PROTO for Secure session cookies
   │
   ├──► External Managed MySQL / MariaDB (TLS required in production)
   │       Imported: database.sql -> migrations/001 -> migrations/002
   │
   ├──► Persistent File Storage
   │       Option A (Simple): Render Persistent Disk mounted at /var/www/html/uploads
   │       Option B (Scalable): S3-compatible storage (Cloudflare R2 / AWS S3)
   │
   ├──► Render Cron Job (runs `php /var/www/html/scripts/publish_scheduled.php` every 5 min)
   │
   └──► External SMTP Service (Resend / Brevo / SendGrid / Gmail App Password)
           (Optional until newsletter campaigns / transactional emails are enabled)
```

---

## 3. Compatibility Audit Checklist (Current Code vs Render)

| # | Area | Current State | Required Before Render Deploy |
|---|---|---|---|
| 1 | **PHP runtime** | PHP `8.4.29` (Render has no native PHP runtime) | Add a **`Dockerfile`** using `php:8.4-apache` (plus optional `render.yaml`). |
| 2 | **PHP extensions** | Needs `pdo`, `pdo_mysql`, `mbstring`, `fileinfo`, `dom`, `libxml`, `xml`, `json`, `openssl`, `session`, `filter`, `hash` (`gd` is **not** required) | Install `pdo_mysql`, `mbstring`, `fileinfo`, `dom`/`xml` in `Dockerfile`. |
| 3 | **Database driver & SQL** | MySQL/MariaDB only (`pdo_mysql`, 18 tables, 23 FKs) | Provision external managed MySQL/MariaDB (SSL/TLS enabled). |
| 4 | **Database config (`config/db.php`)** | Hardcoded `localhost`, `blog_platform`, `root`, `''` — does **not** use `getenv()` | Update `config/db.php` to read `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, and optional `DB_SSL_CA` via `getenv()` (falling back to XAMPP defaults locally). |
| 5 | **SQL schema import** | **`database.sql` creates only 6 tables!** The other 12 tables and role/status/SEO columns are in `migrations/001_essential_upgrades.sql` and `migrations/002_ultimate_upgrade.sql` | Import **in exact order**: `database.sql` → `migrations/001_essential_upgrades.sql` → `migrations/002_ultimate_upgrade.sql` (or export a clean schema dump from MariaDB). |
| 6 | **Base URL / Canonical URLs** | Defaults to `http://localhost/blog_platform` in `includes/platform.php`, `admin/settings.php`, and `site_settings` | Read `APP_URL` from env (e.g., `https://your-app.onrender.com`) and update `site_base_url` in Admin Settings after first deploy. |
| 7 | **HTTPS & Secure Cookies** | `includes/auth.php:15` checks `$_SERVER['HTTPS']` only (no `HTTP_X_FORWARDED_PROTO`) | Behind Render's TLS proxy, also check `strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'` so `Secure` session cookies actually activate. |
| 8 | **Persistent Upload Storage** | Local `uploads/avatars/` & `uploads/covers/` (ephemeral on Render containers) | Mount a **Render Persistent Disk** at `/var/www/html/uploads` (and ensure `www-data` owns it), OR migrate uploads to Cloudflare R2 / AWS S3. |
| 9 | **Session Storage** | Default PHP `files` handler (`C:\xampp\tmp` locally) | Single-instance Render container works with `/tmp` (lost on restart/redeploy). For zero-downtime restarts or multiple instances, use Redis or DB-backed sessions. |
| 10 | **Apache / `.htaccess`** | Relies on root `.htaccess` (`mod_rewrite`, `Options -Indexes`, `<FilesMatch>`) and `uploads/.htaccess` (`php_flag engine off`) | In `Dockerfile`: run `a2enmod rewrite` and configure `AllowOverride All` on `/var/www/html` so internal files (`config/`, `includes/`, `migrations/`, `scripts/`, `*.sql`, `*.md`) stay `403`. |
| 11 | **Scheduled Publishing Worker** | `scripts/publish_scheduled.php` (CLI-only, guarded by `PHP_SAPI !== 'cli'`) | Configure a **Render Cron Job** running `php /var/www/html/scripts/publish_scheduled.php` every 5 minutes (same image & DB env vars), or use an external cron calling a secret-token-protected endpoint. |
| 12 | **Timezone** | Local `php.ini` uses `Europe/Berlin`; no `date_default_timezone_set()` in PHP | Set `TZ` / `date.timezone` explicitly (e.g., `Asia/Kolkata` or `UTC`) in `php.ini` / Dockerfile and DB session so scheduled post times match expectations. |
| 13 | **Production Error Handling** | Local XAMPP `php.ini` has `display_errors = 1`, `expose_php = 1` | In production `php.ini`: set `display_errors = Off`, `display_startup_errors = Off`, `log_errors = On`, `error_log = /dev/stderr`, `expose_php = Off`, `upload_max_filesize = 8M`, `post_max_size = 10M`. |
| 14 | **SMTP / Newsletter** | No SMTP client or mail transport configured | Add PHPMailer via Composer + SMTP provider credentials (`SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM`) when ready to send real emails. |
| 15 | **Secrets & First Admin** | `scripts/make_admin.php` is CLI-only (good — no public admin registration) | Never commit DB passwords or `.env`. Create the first admin account on Render via the **Render Shell** running `php /var/www/html/scripts/make_admin.php <your-email>`. |
| 16 | **Port Binding** | Apache defaults to port `80` | Render routes to `$PORT` (default `10000`). Update Apache `ports.conf` and `000-default.conf` in the Docker entrypoint to bind `${PORT:-10000}`. |
| 17 | **Container Security** | Local repo contains `.md` and `.sql` files | Add `.dockerignore` (exclude `*.md`, `.git`, local `uploads/*`, backups) so only runtime assets enter the image (keep `.htaccess` and `uploads/.htaccess`!). |

---

## 4. Required Environment Variables (Set in Render Dashboard)

*(Do NOT commit real values to Git.)*

| Variable | Example / Description | Required? |
|---|---|---|
| `DB_HOST` | Managed MySQL/MariaDB hostname | **Yes** |
| `DB_PORT` | Usually `3306` (or provider-specific port) | **Yes** |
| `DB_NAME` | `blog_platform` | **Yes** |
| `DB_USER` | Dedicated least-privilege DB user (not `root`) | **Yes** |
| `DB_PASS` | Strong generated password | **Yes** |
| `DB_SSL_CA` | Path to provider CA cert (if TLS verification required) | Recommended |
| `APP_URL` | `https://<your-service>.onrender.com` (no trailing slash) | **Yes** |
| `APP_ENV` | `production` | **Yes** |
| `TZ` | `UTC` or `Asia/Kolkata` | Recommended |
| `PORT` | Automatically injected by Render (typically `10000`) | Auto |
| `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_FROM` | External SMTP credentials | Optional (Newsletter) |

---

## 5. External Services Required

1. **Managed MySQL/MariaDB host** (required — e.g., Aiven MySQL, TiDB Cloud, Railway MySQL, or RDS).
2. **Git repository** (GitHub/GitLab) connected to Render.
3. **Render Persistent Disk** (required if storing uploaded avatars/covers on disk) — *note: Render Persistent Disks require a paid Web Service plan.* Alternatively, use **Cloudflare R2** / **AWS S3** free tier (requires a small upload-adapter update).
4. **Render Cron Job** (optional if you don't use scheduled posts; required for automatic `scripts/publish_scheduled.php`).
5. **SMTP provider** (optional — only needed when sending real newsletter campaigns or password-reset emails).

---

## 6. Windows Task Scheduler Setup (For Local XAMPP Testing)

Before deploying, you can test scheduled publishing locally on Windows:
1. Open **Task Scheduler** → **Create Basic Task...** → name it `BlueInk Publish Scheduled`.
2. Trigger: **Daily** → after creating, open Properties → Triggers → Edit → **Repeat task every `5 minutes`** indefinitely.
3. Action: **Start a program**:
   - **Program/script:** `C:\xampp\php\php.exe`
   - **Add arguments:** `C:\xampp\htdocs\blog_platform\scripts\publish_scheduled.php`
   - **Start in:** `C:\xampp\htdocs\blog_platform`

---

## 7. Pre-Deployment Preparation Order (When You Are Ready)

1. Complete the manual live browser QA checklist (`PRE_DEPLOYMENT_QA_REPORT.md` §5).
2. Provision external managed MySQL/MariaDB and import `database.sql` → `migrations/001_essential_upgrades.sql` → `migrations/002_ultimate_upgrade.sql`.
3. Update `config/db.php` for `getenv()` + optional TLS, update `includes/auth.php` for `HTTP_X_FORWARDED_PROTO`, and add `APP_URL` fallback in `includes/platform.php`.
4. Add `Dockerfile`, production `php.ini`, `.dockerignore`, and `render.yaml` (keeping local XAMPP working identically).
5. Test the Docker image locally if Docker is available, then connect to Render and set environment variables + persistent disk.
6. Run `php scripts/make_admin.php <your-email>` in Render Shell to assign your admin account.
7. Set `site_base_url` in Admin → Settings to your `https://...onrender.com` URL and verify HTTPS, `Secure` cookie flag, uploads, `.htaccess` `403`s, `sitemap.php`, and `rss.php`.
