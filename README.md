# BlueInk — Blog Platform with Comments

A complete, responsive, and secure **Blog Platform with Comments** built for **Internship Task 4** using pure **HTML5, CSS3, JavaScript, PHP, and MySQL** (designed for local development with **XAMPP**).

---

## Table of Contents
1. [Project Description](#project-description)
2. [Key Features](#key-features)
3. [Technology Stack](#technology-stack)
4. [Folder Structure](#folder-structure)
5. [Installation & XAMPP Configuration](#installation--xampp-configuration)
6. [Importing `database.sql` in phpMyAdmin](#importing-databasesql-in-phpmyadmin)
7. [Running the Project Locally](#running-the-project-locally)
8. [Testing Instructions](#testing-instructions)
9. [Security Measures Implemented](#security-measures-implemented)
10. [Troubleshooting](#troubleshooting)

---

## Project Description

**BlueInk Blog** is a multi-user blogging web application where visitors can browse and search published articles, and registered users can create an account, log in to a personal dashboard, publish blog posts, edit or delete their own posts, and participate in discussions by leaving comments on any post.

It features a clean, modern white-and-blue interface with responsive layouts for desktop, tablet, and mobile screens.

---

## Key Features

- **User Registration & Authentication**
  - Register with username, email, and password (with confirm password and live strength meter).
  - Validates all inputs on both client and server sides.
  - Prevents duplicate email registrations.
  - Passwords hashed securely using PHP's `password_hash()` and verified with `password_verify()`.
  - Session-based login with `session_regenerate_id(true)` and CSRF-protected POST logout.
- **Blog Post Management (CRUD)**
  - Create new blog posts with title and multi-paragraph content (live word count and reading time estimate).
  - Browse all published blog posts as responsive cards on the homepage with pagination.
  - View complete individual articles with author details, publish/update timestamps, and reading time.
  - Edit and delete existing posts through a sleek confirmation modal.
  - Strict ownership enforcement: only the original author can edit or delete their own posts.
- **Comments System**
  - Logged-in users can post comments beneath any article.
  - Displays commenter initials avatar, username, `Author` badge when applicable, and comment timestamp.
  - Validates comment length and prevents unauthorized or unauthenticated submissions.
  - Cascading deletes automatically remove comments when a post or user is deleted.
- **User Dashboard**
  - Displays profile details (username, email, member-since date).
  - Summary counters for **Published Posts**, **Comments Received**, and **Comments Written**.
  - Responsive post management table with **View**, **Edit**, and **Delete** actions.
- **Search & Pagination**
  - Search blog posts by title or content from the homepage using prepared SQL statements.
  - Preserves search queries across pagination links and displays match counts.

---

## Technology Stack

- **Frontend:** HTML5, CSS3 (custom responsive theme, no frameworks), Vanilla JavaScript (ES6+)
- **Backend:** PHP 8.x (PDO)
- **Database:** MySQL / MariaDB
- **Local Server:** XAMPP (Apache + MySQL + phpMyAdmin)

---

## Folder Structure

```text
blog_platform/
├── assets/
│   ├── css/
│   │   └── style.css          # Responsive white & blue theme
│   └── js/
│       └── script.js          # Mobile nav, modals, counters, validation
├── config/
│   └── db.php                 # PDO database connection (XAMPP defaults)
├── includes/
│   ├── auth.php               # Sessions, CSRF, flash messages & helpers
│   ├── header.php             # Reusable HTML head & navigation bar
│   └── footer.php             # Reusable footer & delete modal
├── index.php                  # Homepage, search & paginated post grid
├── register.php               # User registration page
├── login.php                  # User login page
├── logout.php                 # CSRF-protected logout handler
├── dashboard.php              # Authenticated user dashboard
├── create_post.php            # Create a new blog post
├── edit_post.php              # Edit own blog post (ownership check)
├── delete_post.php            # POST-only delete handler (ownership check)
├── view_post.php              # Full article view & comment system
├── database.sql               # Database schema (users, posts, comments)
└── README.md                  # Documentation & setup guide
```

---

## Installation & XAMPP Configuration

1. **Install XAMPP** (if not already installed) from [https://www.apachefriends.org](https://www.apachefriends.org).
2. **Place the project inside `htdocs`:**
   - Copy or move the entire `blog_platform` folder into your XAMPP web root directory:
     ```text
     C:\xampp\htdocs\blog_platform
     ```
     *(On macOS: `/Applications/XAMPP/htdocs/blog_platform`; on Linux: `/opt/lampp/htdocs/blog_platform`)*
3. **Start Apache and MySQL:**
   - Open the **XAMPP Control Panel**.
   - Click **Start** next to **Apache**.
   - Click **Start** next to **MySQL**.
   - Verify both indicators turn green.
4. **Verify database configuration (`config/db.php`):**
   - By default, XAMPP uses:
     ```php
     define('DB_HOST', 'localhost');
     define('DB_NAME', 'blog_platform');
     define('DB_USER', 'root');
     define('DB_PASS', '');
     ```
   - Update `DB_USER` / `DB_PASS` only if you have customized your local MySQL root password.

---

## Importing `database.sql` in phpMyAdmin

1. Open your browser and navigate to:
   ```text
   http://localhost/phpmyadmin
   ```
2. Click the **Import** tab in the top navigation bar.
3. Click **Choose File** and select:
   ```text
   C:\xampp\htdocs\blog_platform\database.sql
   ```
4. Scroll down and click **Import** (or **Go**).
5. Refresh the left sidebar and confirm the **`blog_platform`** database appears with 3 tables:
   - `users`
   - `posts`
   - `comments`

*(Alternative CLI method if you prefer the terminal:)*
```bash
mysql -u root < database.sql
```

---

## Running the Project Locally

1. Ensure Apache and MySQL are running in XAMPP.
2. Open your browser and visit:
   ```text
   http://localhost/blog_platform/
   ```
3. Click **Get Started** to register your first user account and begin publishing articles.

---

## Testing Instructions

Use this checklist to verify every feature works end-to-end:

1. **Registration**
   - Visit `register.php`, submit empty or invalid fields and confirm error alerts appear.
   - Register **User A** (e.g., `alice@example.com`) and verify the success message appears.
   - Try registering again with `alice@example.com` and verify the duplicate email error is shown.
2. **Login & Logout**
   - Log in with a wrong password and confirm an error is displayed.
   - Log in with **User A**'s correct credentials and confirm redirection to `dashboard.php`.
   - Click **Log Out** and verify you are redirected to `index.php` and protected pages redirect back to `login.php`.
3. **Create, View, Edit, Delete Posts**
   - Log in as **User A**, click **Create New Post**, publish an article, and confirm redirection to `view_post.php?id=...`.
   - Confirm the post appears on both `index.php` and `dashboard.php`, and the **Published Posts** counter increments.
   - Click **Edit**, update the title/content, save changes, and verify the updated timestamp displays.
   - Create a second post and test **Delete** from `dashboard.php` (confirm modal appears and post is deleted permanently).
4. **Comments**
   - While logged out, open a post and verify the comment box is replaced by a login/register prompt.
   - Log in, submit an empty comment (blocked by validation), then submit a valid comment and confirm it appears with your username and date.
   - Verify refreshing the page does not duplicate the comment (Post/Redirect/Get pattern).
5. **Access Control & Ownership**
   - Register and log in as **User B** (`bob@example.com`).
   - Open **User A**'s post and verify **Edit** and **Delete** buttons are hidden.
   - Manually visit `edit_post.php?id=<User A post ID>` and verify a **403 Forbidden** page is shown.
   - Add a comment as **User B** and verify **User A**'s dashboard **Comments Received** counter increases.
6. **Search**
   - Use the search bar on `index.php` to search by a word from a post title and by a word from post content.
   - Search a non-existent keyword and verify the friendly empty state appears with a **Clear Search** button.
7. **Cascading Delete**
   - Log in as **User A** and delete the post that has comments.
   - Confirm the post's comments are automatically removed from the `comments` table in phpMyAdmin.

---

## Security Measures Implemented

- **SQL Injection Prevention:** All queries use PDO prepared statements with `ATTR_EMULATE_PREPARES => false`.
- **Password Security:** Passwords hashed with `password_hash($pw, PASSWORD_DEFAULT)` and checked with `password_verify()`.
- **XSS Prevention:** All dynamic/user-generated content escaped via `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
- **CSRF Protection:** Cryptographically random session tokens (`random_bytes(32)`) checked with `hash_equals()` on all POST forms (`register`, `login`, `logout`, `create_post`, `edit_post`, `delete_post`, and comments).
- **Authorization & Ownership:** Session auth guards protect private pages; edit and delete queries double-check `user_id` ownership both in PHP and inside SQL `WHERE id = :id AND user_id = :user_id`.
- **Safe HTTP Methods:** All create, update, delete, comment, and logout operations require `POST` requests.
- **Session Hardening:** `httponly`, `samesite=Lax`, `use_strict_mode`, and `session_regenerate_id(true)` on login.

---

## Troubleshooting

- **"Unable to connect to the database" page:** Make sure MySQL is running in XAMPP, `database.sql` has been imported, and credentials in `config/db.php` match your MySQL configuration.
- **404 Not Found on `http://localhost/blog_platform/`:** Confirm the folder is named exactly `blog_platform` inside `C:\xampp\htdocs\`.
- **Port conflict in XAMPP:** If Apache fails to start due to port 80 being in use, switch Apache's port to `8080` in XAMPP Config and access the site at `http://localhost:8080/blog_platform/`.
- **Styling not updating:** Hard refresh your browser with `Ctrl + F5` (or `Cmd + Shift + R` on macOS) to clear cached CSS/JS.
