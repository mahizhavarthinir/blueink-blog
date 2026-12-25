# BlueInk Blog — AWS RDS MariaDB 10.11 Migration Runbook

**Target:** AWS RDS for MariaDB `10.11` (`ap-south-1`, Mumbai)  
**Source:** Local XAMPP MariaDB `10.11.20` (`blog_platform`)  
**Safety rule:** **NEVER** run `migrations/cloud_mariadb_10_11_schema.sql` against your local XAMPP database.

---

## 1. Schema Files Overview

| File | Purpose | Use When |
|---|---|---|
| `migrations/cloud_mariadb_10_11_schema.sql` | Clean canonical schema (18 tables, 23 FKs, NO `CREATE DATABASE`/`USE`, NO user data) + idempotent `INSERT IGNORE` seeds for 8 `categories` & 13 `site_settings` | **Recommended** for fresh AWS RDS MariaDB `10.11` |
| `database.sql` | Original 6-table baseline (`CREATE DATABASE blog_platform; USE blog_platform;`) | Local XAMPP fresh setup |
| `migrations/001_essential_upgrades.sql` | Additive MariaDB upgrade from 3→6 tables | Upgrading legacy 3-table MariaDB DB |
| `migrations/002_ultimate_upgrade.sql` | Additive MariaDB upgrade from 6→18 tables | Upgrading legacy 6-table MariaDB DB |

### Exact Import Order
- **Option A — Fresh AWS RDS MariaDB 10.11 (Recommended):**
  1. Import **only** `migrations/cloud_mariadb_10_11_schema.sql` into your target RDS database.
- **Option B — Using Legacy Individual Files (only if DB is named `blog_platform`):**
  1. `database.sql`
  2. `migrations/001_essential_upgrades.sql`
  3. `migrations/002_ultimate_upgrade.sql`

---

## 2. Step-by-Step AWS RDS Setup & Migration (Execute Only After Approval)

### Step 1 — Take Local Backup First
```cmd
C:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers --default-character-set=utf8mb4 blog_platform > "C:\backups\blueink_local_backup_%DATE:~-4%%DATE:~3,2%%DATE:~0,2%.sql"
```
*(Store this backup outside the webroot and never commit it to Git.)*

### Step 2 — Provision AWS RDS MariaDB 10.11 (`ap-south-1`, Mumbai)
1. Engine: **MariaDB 10.11.x** (Free Tier template if eligible: `db.t3.micro`, Single-AZ, 20 GB `gp3`/`gp2` SSD).
2. Enable **automated backups** (7-day retention default) and **TLS enforcement** (`require_secure_transport = ON` in Parameter Group).
3. Create an initial database name (e.g., `blog_platform`) and set an **AWS Billing Alarm** (`$5` threshold).
4. Configure Security Group inbound TCP `3306` (restrict to your IP during migration and to Render's outbound CIDR ranges + TLS for production).

### Step 3 — Import Canonical Cloud Schema Over TLS
Download `https://truststore.pki.rds.amazonaws.com/global/global-bundle.pem` locally, then:
```cmd
C:\xampp\mysql\bin\mysql.exe ^
  --host=<rds-endpoint> ^
  --port=3306 ^
  --user=<rds-master-user> ^
  -p ^
  --ssl-ca=<path-to-global-bundle.pem> ^
  --ssl-verify-server-cert ^
  <target-db-name> < C:\xampp\htdocs\blog_platform\migrations\cloud_mariadb_10_11_schema.sql
```

### Step 4 — Create Least-Privilege Application DB User (Recommended)
Run on RDS (replace placeholders securely — never commit):
```sql
CREATE USER 'blueink_app'@'%' IDENTIFIED BY '<STRONG_RANDOM_PASSWORD>' REQUIRE SSL;
GRANT SELECT, INSERT, UPDATE, DELETE ON `<target-db-name>`.* TO 'blueink_app'@'%';
FLUSH PRIVILEGES;
```

### Step 5 — Optional Data Migration (Choose Carefully)
If you want to carry over local accounts/categories/draft `id=9`:
- **Exclude** temporary QA Reader `id=11`, its test avatar, and local `rate_limits` if unwanted.
- Export data-only (`--no-create-info --complete-insert --single-transaction`) for selected tables (`users`, `posts`, `comments`, `tags`, `post_tags`, `audit_logs`, etc.) and import in FK-safe order (`SET FOREIGN_KEY_CHECKS=0; ... SET FOREIGN_KEY_CHECKS=1;`).
- If starting clean instead: register your Admin user on the live Render URL, then promote via **Render Shell**:
  ```sh
  php /var/www/html/scripts/make_admin.php <your-admin-email>
  ```

### Step 6 — Update Production Base URL
In **Admin → Settings** (or via SQL on RDS), set `site_base_url` to `https://<your-service>.onrender.com` (and set `APP_URL` in Render env vars).

---

## 3. Automated Read-Only Verification

Run on Render Shell (uses Render's `DB_*` env vars automatically) or locally:
```sh
php /var/www/html/scripts/verify_db_migration.php
```
Expected exit code `0`:
- All **18** tables exist (`InnoDB`, `utf8mb4`).
- All **23** foreign keys exist.
- All **7** required `UNIQUE` indexes exist.
- **0** orphan rows & **0** self-follows.
- At least **1** active `admin` exists (after Step 5).

*(On local XAMPP right now, `verify_db_migration.php` already passes 13/13 checks with exit `0`.)*

---

## 4. Rollback Plan
1. Never modify or overwrite local XAMPP `blog_platform`.
2. Before any future production schema migration on RDS, take a **manual RDS snapshot**.
3. If an import fails on a fresh RDS instance, drop tables on **RDS only** (or restore from the manual RDS snapshot) and re-import.
4. Keep backups off-repo and encrypted.
