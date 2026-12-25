# BlueInk Blog Platform — Live Testing Guide (Windows & XAMPP)

This guide walks you step by step through setting up **BlueInk Blog Platform** on **Windows** with **XAMPP** and manually verifying every feature, security control, database rule, and responsive layout.

> **Important Status Notice:**
> Live runtime testing (PHP execution, Apache serving, MySQL queries, and browser interaction) has **not** been executed yet because neither XAMPP nor PHP CLI was installed in the development environment. Do not submit screenshots or test reports as "passed" until you run the manual steps below on your machine.

---

## Testing Status Overview

### Already Executed (Automated Static & Syntax Checks)
- [x] File structure and all internal `require_once`, `href`, `action`, `src`, and `redirect()` paths verified.
- [x] Static PHP audit across all **13 PHP files** (0 errors, 0 warnings): balanced tags/delimiters, unique PDO placeholders, no SQL variable interpolation, CSRF fields on every POST form, no raw `(string) $_GET/$_POST` casts, no unescaped superglobal echoes, and proper `403`/`404`/`405` responses.
- [x] JavaScript syntax check (`node --check assets/js/script.js` → exit code `0`).
- [x] CSS brace balance check (`assets/css/style.css`).
- [x] SQL schema static review (`database.sql`: `users`, `posts`, `comments`, keys, indexes, `ON UPDATE CASCADE`, and 3 `ON DELETE CASCADE` rules).
- [x] Security and edge-case fixes applied (array-parameter `TypeError`/warning guards, concurrent duplicate email catch, `ESCAPE '!'` LIKE search portability, UTF-8 safe truncation, newline normalization, cookie cleanup on deleted account, deterministic sorting, mobile footer padding, and modal focus restoration).

### Must Be Executed Manually (Live Runtime Tests)
- [ ] PHP CLI syntax lint (`php -l`) using XAMPP's `php.exe`.
- [ ] MySQL connection and `database.sql` import in phpMyAdmin.
- [ ] Registration, duplicate email check, login, logout, and session persistence.
- [ ] Creating, viewing, editing, and deleting blog posts (including cascading deletes).
- [ ] Comment submission, display, Author badge, and Post/Redirect/Get refresh safety.
- [ ] Search (title, content, special chars `%`, `_`, `!`) and pagination (`9` posts per page).
- [ ] Two-user ownership enforcement (`403 Forbidden`) and guest redirects.
- [ ] Live XSS payload rendering and tampered CSRF token rejection.
- [ ] Responsive visual testing across desktop, tablet, and mobile viewports.

---

## 1. Install and Configure XAMPP on Windows

1. Download **XAMPP for Windows** (PHP 8.1 or 8.2 recommended) from:
   <https://www.apachefriends.org>
2. Run the installer:
   - Keep **Apache**, **MySQL**, **PHP**, and **phpMyAdmin** selected.
   - Install to the default path: `C:\xampp`
   - Allow Windows Defender Firewall access if prompted.
3. Copy your existing project folder into XAMPP's web root (`htdocs`):
   - Source: `C:\Users\Mahizhavarthini.R\blog_platform`
   - Destination: `C:\xampp\htdocs\blog_platform`

   *(PowerShell command to copy cleanly without altering your workspace copy:)*
   ```powershell
   Copy-Item -Path "C:\Users\Mahizhavarthini.R\blog_platform" -Destination "C:\xampp\htdocs\blog_platform" -Recurse -Force
   ```

4. Confirm `C:\xampp\htdocs\blog_platform\index.php` exists before proceeding.

> **Tip:** After making any future edit in your original workspace folder, remember to copy the updated file(s) into `C:\xampp\htdocs\blog_platform` (or open the `htdocs` folder directly).

---

## 2. Resolve MySQL Port `3306` Conflict with `MySQL84`

During environment inspection, an existing Windows service named **`MySQL84`** (`C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe`) was found **Running**. Because both `MySQL84` and XAMPP's MariaDB/MySQL default to port **`3306`**, XAMPP MySQL will fail to start unless you choose **one** of the options below.

### Option A — Recommended for Internship Submission: Stop `MySQL84` Temporarily
Use XAMPP's built-in MySQL (matches default `root` / empty password settings and works out of the box with phpMyAdmin):

1. Open **PowerShell as Administrator** and stop `MySQL84`:
   ```powershell
   Stop-Service -Name "MySQL84"
   ```
   *(Optional — prevent it from auto-starting after reboot while you work on XAMPP:)*
   ```powershell
   Set-Service -Name "MySQL84" -StartupType Manual
   ```
2. Check that port `3306` is free:
   ```powershell
   Get-NetTCPConnection -LocalPort 3306 -ErrorAction SilentlyContinue
   ```
   No output means port `3306` is free for XAMPP.
3. *(Later, if you ever want `MySQL84` back:)* Stop XAMPP MySQL first, then run `Start-Service -Name "MySQL84"`.

### Option B — Keep `MySQL84` Running & Put XAMPP MySQL on Port `3307`
Use this only if you need `MySQL84` running simultaneously for another project:

1. In the **XAMPP Control Panel**, click **Config** next to **MySQL** → choose **`my.ini`**.
2. Change every `port=3306` line to `port=3307` and save.
3. Open `C:\xampp\phpMyAdmin\config.inc.php` and add:
   ```php
   $cfg['Servers'][$i]['port'] = '3307';
   ```
4. Update `DB_HOST` in `C:\xampp\htdocs\blog_platform\config\db.php` to include the port:
   ```php
   define('DB_HOST', '127.0.0.1;port=3307');
   ```
   *(Note: keep `DB_HOST` as `'localhost'` if you used Option A.)*

### Option C — Use Your Existing `MySQL84` Directly
1. Leave **MySQL** stopped in XAMPP (only start **Apache**).
2. Import `database.sql` into `MySQL84` using MySQL Workbench or the CLI:
   ```powershell
   & "C:\Program Files\MySQL\MySQL Server 8.4\bin\mysql.exe" -u root -p -e "source C:/xampp/htdocs/blog_platform/database.sql"
   ```
3. Update `DB_PASS` in `C:\xampp\htdocs\blog_platform\config\db.php` to your `MySQL84` root password.

---

## 3. Start Apache and MySQL

1. Open the **XAMPP Control Panel** (`C:\xampp\xampp-control.exe`).
2. Click **Start** next to **Apache**.
   - Wait until the **Apache** label turns green and shows ports `80, 443`.
3. Click **Start** next to **MySQL** *(skip if using Option C above)*.
   - Wait until the **MySQL** label turns green and shows port `3306` (or `3307` under Option B).
4. Quick sanity check: open `http://localhost/dashboard/` in your browser—you should see the XAMPP welcome page.

---

## 4. Import `database.sql` Using phpMyAdmin

1. Open your browser and go to:
   ```text
   http://localhost/phpmyadmin
   ```
2. Click the **Import** tab at the top.
3. Under **File to import**, click **Choose File** and select:
   ```text
   C:\xampp\htdocs\blog_platform\database.sql
   ```
4. Leave format set to **SQL** and character set set to **`utf-8`**.
5. Scroll down and click **Import** (or **Go**).
6. Expected result: green success banner confirming all SQL queries executed without errors.
7. Click **`blog_platform`** in the left sidebar and verify these **3 tables** exist:
   - `users` (`id`, `username`, `email`, `password`, `created_at`) — `email` has `UNIQUE` index `uniq_users_email`.
   - `posts` (`id`, `user_id`, `title`, `content`, `created_at`, `updated_at`) — FK `fk_posts_user` → `users(id)` (`ON DELETE CASCADE`).
   - `comments` (`id`, `post_id`, `user_id`, `comment`, `created_at`) — FK `fk_comments_post` → `posts(id)` (`ON DELETE CASCADE`) and FK `fk_comments_user` → `users(id)` (`ON DELETE CASCADE`).
8. Verify **Relation view** (select `posts` → **Structure** → **Relation view**, and repeat for `comments`) shows `CASCADE` on Delete and Update.

---

## 5. Configure `config/db.php`

Open `C:\xampp\htdocs\blog_platform\config\db.php` and verify the constants match your setup:

- **Default XAMPP (Option A):**
  ```php
  define('DB_HOST', 'localhost');
  define('DB_NAME', 'blog_platform');
  define('DB_USER', 'root');
  define('DB_PASS', '');
  define('DB_CHARSET', 'utf8mb4');
  ```
- **XAMPP on port 3307 (Option B):** change `DB_HOST` to `'127.0.0.1;port=3307'`.
- **Existing `MySQL84` (Option C):** set `DB_PASS` to your `MySQL84` root password.

> **Connection failure check:** Temporarily stop MySQL in XAMPP and reload the site—you should see the friendly **"Unable to connect to the database"** card with no leaked password or stack trace. Restart MySQL immediately afterward.

---

## 6. Run PHP Syntax Check on All PHP Files

Run this PowerShell command to execute PHP's built-in linter (`php -l`) across every PHP file in the project:

```powershell
Get-ChildItem "C:\xampp\htdocs\blog_platform" -Recurse -Filter *.php | ForEach-Object {
    & "C:\xampp\php\php.exe" -l $_.FullName
}
```

**Expected output:** `No syntax errors detected in ...` for all **13** PHP files, with zero errors or warnings.

*(Optional — also check PHP version and PDO MySQL extension:)*
```powershell
& "C:\xampp\php\php.exe" -v
& "C:\xampp\php\php.exe" -m | Select-String "pdo_mysql|mbstring"
```

---

## 7. Open the Website in Your Browser

Navigate to:
```text
http://localhost/blog_platform/
```

**Initial Homepage Checks:**
- [ ] Navbar shows **BlueInk** logo, **Home**, **Log In**, and **Get Started**.
- [ ] Hero banner displays **0 Articles • 0 Writers • 0 Comments** initially.
- [ ] Empty state card displays **"No blog posts published yet"** with **Create an Account** button.
- [ ] Open DevTools (`F12`) → **Console** and **Network** tabs: verify **0** JavaScript errors and **0** failed (`404`/`500`) requests for `style.css` and `script.js`.

---

## 8. Registration, Login & Logout Testing

### A. User Registration (`register.php`)
1. Click **Get Started**.
2. **Invalid input checks:**
   - Submit empty form → error list displays required messages for username, email, and password.
   - Enter username `ab` (too short) → rejected (`3–50` characters).
   - Enter invalid email `not-an-email` → rejected.
   - Enter password `short` → rejected (`at least 8 characters`).
   - Enter mismatched confirm password → rejected (`Passwords do not match.`).
3. **Password UX checks:**
   - Click the eye toggle on both password inputs → toggles between hidden and visible.
   - Type `abc` → strength meter shows **Weak**; type `Abcdef1!` → shows **Strong**.
4. **Valid registration (User A):**
   - Username: `Alice Writer`
   - Email: `alice@example.com`
   - Password: `Password123!`
   - Confirm Password: `Password123!`
   - Click **Create Account** → green success banner appears with **Proceed to Log In →**.
5. **Duplicate email check:**
   - Try registering again with `ALICE@EXAMPLE.COM` (uppercase tests case-insensitive normalization).
   - Expected: error **"An account with this email address already exists. Please log in instead."**
6. **Verify password hashing in phpMyAdmin:**
   - Open `blog_platform` → `users` → **Browse**.
   - Confirm `password` starts with `$2y$` (bcrypt hash), **not** `Password123!`.

### B. User Login (`login.php`)
1. Try `alice@example.com` with wrong password `WrongPassword!` → generic error **"Invalid email address or password."**
2. Try non-existent email `nobody@example.com` → same generic error (prevents account enumeration).
3. Log in with `alice@example.com` / `Password123!`:
   - Expected: redirected to `dashboard.php` with green flash banner **"Welcome back, Alice Writer!"**
   - Navbar now displays **Home**, **Write Post**, **Dashboard**, user pill **Alice Writer**, and **Log Out**.
4. While logged in, manually visit `http://localhost/blog_platform/login.php` and `register.php`:
   - Expected: both redirect back to `dashboard.php`.

### C. Session & Logout (`logout.php`)
1. Verify session cookie in DevTools (`F12`) → **Application** → **Cookies** → `http://localhost`:
   - `PHPSESSID` has **`HttpOnly`** checked and **`SameSite`** set to **`Lax`**.
2. Visit `http://localhost/blog_platform/logout.php` directly in the address bar (GET):
   - Expected: displays **"Ready to log out?"** confirmation page (does not silently log out via GET).
3. Click **Log Out** (POST with CSRF token):
   - Expected: redirected to `index.php?logged_out=1` with info banner **"You have been logged out successfully."**
4. Try visiting `dashboard.php` or `create_post.php` while logged out:
   - Expected: redirected to `login.php` with warning **"Please log in to continue."**
5. Log back in as Alice (`alice@example.com` / `Password123!`) for the next section.

---

## 9. Blog Post Creation, Viewing, Editing & Deletion Testing

### A. Create Post (`create_post.php`)
1. Click **Write Post** or **Create New Post** from the dashboard.
2. Submit with empty title / 5-char content → validation errors appear.
3. Verify live counters update as you type:
   - Title character counter (`0 / 200`).
   - Content word count & estimated reading time (`min read`).
4. Create **Post 1** with multi-paragraph content (leave a blank line between paragraphs) and click **Publish Post**:
   - Expected: redirected to `view_post.php?id=1` with **"Your blog post has been published!"**
   - Paragraphs display cleanly separated with comfortable spacing.
   - Author shows **Alice Writer**, avatar initials **AW**, timestamp, and **Edit** / **Delete** buttons.
5. Check **Home** (`index.php`) and **Dashboard** (`dashboard.php`):
   - Hero stats show `1 Article • 1 Writer • 0 Comments`.
   - Dashboard shows `1` Published Post and lists **Post 1**.

### B. Edit Post (`edit_post.php`)
1. Click **Edit** on **Post 1**.
2. Change title and add a sentence, then click **Save Changes**.
3. Expected:
   - Redirected to `view_post.php?id=1` with **"Your changes have been saved."**
   - **Updated** timestamp now appears beside **Published** timestamp on `view_post.php`, `dashboard.php`, and the homepage card.
4. Visit `edit_post.php?id=99999` → expected **404 Not Found** card.

### C. Delete Post (`delete_post.php`) & Cascading Delete Check
1. Create a temporary **Post 2** and leave a comment on it (see Section 10).
2. Confirm `delete_post.php` visited via GET (`http://localhost/blog_platform/delete_post.php`) returns **405 Method Not Allowed**.
3. From **Dashboard**, click **Delete** on **Post 2**:
   - Expected: custom confirmation modal opens naming **Post 2**.
   - Click **Cancel** (or press `Escape`) → modal closes, focus returns to Delete button, post is **not** deleted.
4. Click **Delete** again → click **Yes, Delete Post**:
   - Expected: redirected to `dashboard.php` with success banner; **Post 2** is gone and Published Posts count drops.
5. In **phpMyAdmin**, inspect `posts` and `comments` tables:
   - Confirm **Post 2** and **all of its comments** were automatically removed by `ON DELETE CASCADE`.

---

## 10. Comment Submission and Display Testing

1. **Guest view:** Log out and open **Post 1** (`view_post.php?id=1`).
   - Expected: comment form is **hidden** and replaced by the blue prompt box with **Log In** and **Register** buttons.
2. **Unauthorized POST check:** Using PowerShell while unauthenticated, verify guests cannot submit comments:
   ```powershell
   Invoke-WebRequest -Uri "http://localhost/blog_platform/view_post.php?id=1" -Method POST -Body @{post_id="1"; comment="Guest attempt"} -MaximumRedirection 0 -ErrorAction SilentlyContinue | Select-Object StatusCode, @{n="Location";e={$_.Headers.Location}}
   ```
   - Expected: HTTP `302` redirecting to `login.php`.
3. **Authenticated comment validation:** Log back in as Alice and open **Post 1**:
   - Submit empty comment or single character `a` → client-side error appears below the textarea.
   - Verify character counter (`0 / 2000`) updates live.
4. **Valid comment submission:** Submit a multi-line comment (e.g., `"Great first post!\nThanks for sharing."`):
   - Expected: comment appears under **Discussion**, badge increments to `1`, shows **Alice Writer**, **`AUTHOR`** pill badge, timestamp, and preserved line break.
5. **Refresh safety (Post/Redirect/Get):** Press `F5` to refresh the page.
   - Expected: comment is **not** duplicated; count stays `1`.
6. **Dashboard stats:** Open `dashboard.php` → **Comments Received** = `1`, **Comments Written** = `1`.

---

## 11. Search and Pagination Testing

1. **Title search:** On `index.php`, search for a unique word from **Post 1**'s title.
   - Expected: banner shows `Showing 1 result for "..."` and matching card appears.
2. **Content search:** Search for a word that appears **only** inside **Post 1**'s body (not the title).
   - Expected: **Post 1** is returned.
3. **Special wildcard characters:** Search for `%`, `_`, and `!`.
   - Expected: matches **only** posts literally containing those characters (does not act as a SQL wildcard returning every post).
4. **Empty search result:** Search for `xyznonexistent999`.
   - Expected: friendly **"No matching articles found"** card with **Browse All Posts** button and **Clear Search** link.
5. **Pagination (`9` posts per page):**
   - Create enough posts as Alice so there are at least **10 total posts** in `posts`.
   - Visit `http://localhost/blog_platform/` → page `1` shows **9** cards plus pagination links (`← Prev`, `1`, `2`, `Next →`).
   - Click **`2`** → `index.php?page=2` shows the remaining older post(s).
   - Perform a search that returns results and verify pagination links keep `&q=...` in the URL.
   - Visit `index.php?page=999` → safely clamps to the last valid page without error.

---

## 12. Two-User Authorization & Ownership Testing

1. Log out of **Alice** (`alice@example.com`).
2. Register and log in as **User B**:
   - Username: `Bob Reader`
   - Email: `bob@example.com`
   - Password: `Password456!`
3. Open Alice's **Post 1** (`http://localhost/blog_platform/view_post.php?id=1`):
   - Expected: **Edit** and **Delete** buttons are **hidden**.
4. **Comment as User B:** Post a comment as Bob.
   - Expected: appears with **Bob Reader**, **no** `AUTHOR` badge, and Bob's dashboard shows `0` Published Posts, `0` Comments Received, `1` Comment Written.
   - Later check Alice's dashboard: **Comments Received** increases by `1`.
5. **Direct URL edit attack:** While logged in as Bob, visit `http://localhost/blog_platform/edit_post.php?id=1` (Alice's post ID).
   - Expected: HTTP **`403 Forbidden`** status (check Network tab in DevTools) and **"You cannot edit this post"** card.
6. **Direct POST delete attack:** While logged in as Bob, test submitting a forged delete form via DevTools:
   - Inspect Alice's post page, copy the active CSRF token from Bob's comment form hidden input (`csrf_token`).
   - In DevTools Console on `http://localhost/blog_platform/`:
     ```javascript
     const token = document.querySelector('input[name="csrf_token"]').value;
     fetch('delete_post.php', {
       method: 'POST',
       headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
       body: `csrf_token=${encodeURIComponent(token)}&post_id=1`
     }).then(r => console.log('HTTP status:', r.status));
     ```
   - Expected: `HTTP status: 403`, and Alice's post remains untouched in the database.

---

## 13. XSS, CSRF & Input Hardening Testing

### A. XSS Prevention
Create a post (or edit one) and post a comment containing:
```html
<script>alert('XSS')</script><img src=x onerror="alert('IMG_XSS')">
```
Verify **all** of these render the script/tag as harmless **literal text** with **no alert popup**:
- [ ] Homepage post card title and excerpt (`index.php`).
- [ ] Full article title and body (`view_post.php`).
- [ ] Comment text (`view_post.php`).
- [ ] Dashboard table row (`dashboard.php`).
- [ ] Delete confirmation modal message (click **Delete** on that post, then **Cancel**).
- [ ] Browser search banner (`index.php?q=<script>alert(1)</script>`).

### B. CSRF Protection
1. Open `create_post.php`, open DevTools (`F12`) → **Elements**, locate `<input type="hidden" name="csrf_token" ...>`.
2. Temporarily change its `value` attribute to `tampered_token`.
3. Fill out a title/content and click **Publish Post**.
   - Expected: rejected with **"Your session expired or the request was invalid. Please try again."** and no post is created.
4. Repeat this quick tamper test on **Post Comment** (`view_post.php`) and **Edit Post** (`edit_post.php`).

### C. Malformed Array Parameters (PHP 8 Safety)
Visit these URLs and confirm **no PHP Warning or Fatal `TypeError`** appears:
- `http://localhost/blog_platform/index.php?q[]=test`
- `http://localhost/blog_platform/view_post.php?id[]=1`
- `http://localhost/blog_platform/edit_post.php?id[]=1`

*(Expected: clean page load or `404 Not Found` card with no raw PHP errors.)*

---

## 14. Responsive UI Testing (Desktop, Tablet & Mobile)

Open DevTools (`F12`) → click the **Toggle Device Toolbar** (`Ctrl + Shift + M`):

| Viewport | Width | What to Verify |
| --- | --- | --- |
| **Desktop** | `1280 × 800` | Full inline navbar, 3-column post grid, 3-column dashboard stats, side-by-side table actions, aligned 3-column footer. |
| **Tablet** | `768 × 1024` | 2-column grid down to `992px`, hamburger menu appears at `<= 768px`, no horizontal scrollbar. |
| **Mobile** | `390 × 844` | Single-column post cards, hamburger menu opens/closes smoothly, dashboard table converts into labeled stacked cards, full-width Search & modal buttons, aligned `16px` footer padding, long emails wrap cleanly without overflowing. |

Also verify:
- [ ] Sticky navbar gains a subtle shadow when scrolling down.
- [ ] Flash alerts can be dismissed with `×` and success/info alerts auto-dismiss after ~6 seconds.
- [ ] Opening the Delete modal and pressing `Escape` closes it cleanly.

---

## 15. Common Errors & Solutions

| Error / Symptom | Likely Cause | Solution |
| --- | --- | --- |
| **XAMPP MySQL stops immediately / "Port 3306 in use"** | `MySQL84` Windows service is running on port `3306`. | Run `Stop-Service MySQL84` in an Administrator PowerShell (Section 2, Option A) or switch XAMPP MySQL to port `3307` (Option B). |
| **"Unable to connect to the database" card** | MySQL not started, `database.sql` not imported, or wrong credentials in `config/db.php`. | Start MySQL in XAMPP, verify `blog_platform` DB exists in phpMyAdmin, and verify `DB_HOST`, `DB_USER`, `DB_PASS` in `config/db.php`. |
| **HTTP `404` at `http://localhost/blog_platform/`** | Project folder wasn't copied to `C:\xampp\htdocs\blog_platform`. | Copy the folder into `C:\xampp\htdocs\blog_platform` and confirm `index.php` is directly inside it. |
| **Apache fails to start (Port 80 blocked)** | IIS, Skype, or another service is using port `80`. | In XAMPP Control Panel → Apache **Config** → `httpd.conf`, change `Listen 80` to `Listen 8080` and `ServerName localhost:80` to `ServerName localhost:8080`, then open `http://localhost:8080/blog_platform/`. |
| **CSS/JS changes do not appear** | Browser cached older static assets. | Hard refresh with `Ctrl + F5` (or open in an Incognito window). |
| **"Your session expired or the request was invalid"** | Cookies blocked, session timed out, or browser switched between `127.0.0.1` and `localhost`. | Stick consistently to `http://localhost/blog_platform/`, ensure cookies are enabled, refresh the page, and resubmit. |
| **phpMyAdmin shows `Access denied for user 'root'@'localhost'`** | MySQL root password was previously set. | Update `$cfg['Servers'][$i]['password']` in `C:\xampp\phpMyAdmin\config.inc.php` and `DB_PASS` in `config/db.php`. |
| **Blank white page / hidden PHP error** | PHP `display_errors` is off or fatal error occurred. | Check `C:\xampp\apache\logs\error.log` and re-run the `php -l` syntax check command from Section 6. |
| **SQL error during `database.sql` import** | Importing into an older non-InnoDB table setup or partial import. | Drop the empty `blog_platform` database in phpMyAdmin (if needed), confirm MySQL/MariaDB is InnoDB-capable, and re-import `database.sql`. |

---

## Final Sign-Off Checklist (Complete After Live Testing)

- [ ] `php -l` passed for all 13 PHP files.
- [ ] `database.sql` imported with `users`, `posts`, and `comments` + cascading FKs verified.
- [ ] Registration, duplicate email rejection, login, logout, and session checks passed.
- [ ] Post CRUD + cascading comment deletion passed.
- [ ] Comments + PRG refresh safety passed.
- [ ] Search (title, content, `%`, `_`, `!`) + pagination passed.
- [ ] Two-user ownership (`403` on edit and delete) passed.
- [ ] XSS, CSRF, and malformed array-parameter checks passed.
- [ ] Desktop, tablet, and mobile layouts checked with zero console errors.
