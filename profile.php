<?php
/**
 * User Profile & Account Settings Page
 * Authenticated users can view stats, edit profile details, upload/remove avatar,
 * update biography, change password securely, and browse their published posts.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

requireAuth();

$pdo    = getDBConnection();
syncSessionUser($pdo);
$userId = currentUserId();

// Fetch fresh user row
$userStmt = $pdo->prepare(
    'SELECT id, username, email, password, bio, avatar, created_at FROM users WHERE id = :id LIMIT 1'
);
$userStmt->execute([':id' => $userId]);
$user = $userStmt->fetch();

if (!$user) {
    destroySession();
    redirect('login.php');
}

$profileErrors  = [];
$passwordErrors = [];
$activeTab      = 'profile';

$formUsername = (string) $user['username'];
$formEmail    = (string) $user['email'];
$formBio      = (string) ($user['bio'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = postString('action');

    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        if ($action === 'password') {
            $passwordErrors[] = 'Your session expired or the request was invalid. Please try again.';
            $activeTab = 'security';
        } else {
            $profileErrors[] = 'Your session expired or the request was invalid. Please try again.';
        }
    } elseif ($action === 'profile') {
        $activeTab    = 'profile';
        $formUsername = trim(postString('username'));
        $formEmail    = strtolower(trim(postString('email')));
        $formBio      = trim(normalizeNewlines(postString('bio')));
        $removeAvatar = isset($_POST['remove_avatar']) && $_POST['remove_avatar'] === '1';

        if ($formUsername === '') {
            $profileErrors[] = 'Username is required.';
        } elseif (textLength($formUsername) < 3 || textLength($formUsername) > 50) {
            $profileErrors[] = 'Username must be between 3 and 50 characters.';
        } elseif (!preg_match('/^[a-zA-Z0-9_ .-]+$/', $formUsername)) {
            $profileErrors[] = 'Username may only contain letters, numbers, spaces, dots, hyphens, and underscores.';
        }

        if ($formEmail === '') {
            $profileErrors[] = 'Email address is required.';
        } elseif (textLength($formEmail) > 100 || !filter_var($formEmail, FILTER_VALIDATE_EMAIL)) {
            $profileErrors[] = 'Please enter a valid email address.';
        }

        if (textLength($formBio) > 600) {
            $profileErrors[] = 'Biography must be 600 characters or fewer.';
        }

        // Duplicate email check (excluding current user)
        if (empty($profileErrors)) {
            $dupStmt = $pdo->prepare(
                'SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1'
            );
            $dupStmt->execute([':email' => $formEmail, ':id' => $userId]);
            if ($dupStmt->fetch()) {
                $profileErrors[] = 'That email address is already registered to another account.';
            }
        }

        // Handle optional avatar upload
        $newAvatarPath = $user['avatar'];
        $uploadedPath  = null;
        if (empty($profileErrors)) {
            $upload = handleImageUpload('avatar', 'avatars', 2 * 1024 * 1024);
            if (!$upload['ok']) {
                $profileErrors[] = $upload['error'] ?? 'Avatar upload failed.';
            } elseif ($upload['path'] !== null) {
                $uploadedPath  = $upload['path'];
                $newAvatarPath = $uploadedPath;
            } elseif ($removeAvatar) {
                $newAvatarPath = null;
            }
        }

        if (empty($profileErrors)) {
            $oldAvatar = $user['avatar'];

            try {
                $updateStmt = $pdo->prepare(
                    'UPDATE users
                     SET username = :username, email = :email, bio = :bio, avatar = :avatar
                     WHERE id = :id'
                );
                $updateStmt->execute([
                    ':username' => $formUsername,
                    ':email'    => $formEmail,
                    ':bio'      => $formBio !== '' ? $formBio : null,
                    ':avatar'   => $newAvatarPath,
                    ':id'       => $userId,
                ]);

                // Delete replaced or removed old avatar file safely
                if ($oldAvatar && $oldAvatar !== $newAvatarPath) {
                    deleteUploadedFile((string) $oldAvatar);
                }

                $_SESSION['username'] = $formUsername;
                $_SESSION['email']    = $formEmail;
                $_SESSION['avatar']   = $newAvatarPath;

                setFlash('success', 'Your profile has been updated successfully.');
                redirect('profile.php');
            } catch (PDOException $e) {
                if ($uploadedPath !== null) {
                    deleteUploadedFile($uploadedPath);
                }
                if ($e->getCode() === '23000') {
                    $profileErrors[] = 'That email address is already in use.';
                } else {
                    throw $e;
                }
            }
        } elseif ($uploadedPath !== null) {
            deleteUploadedFile($uploadedPath);
        }
    } elseif ($action === 'password') {
        $activeTab       = 'security';
        $currentPassword = postString('current_password');
        $newPassword     = postString('new_password');
        $confirmPassword = postString('confirm_password');

        if ($currentPassword === '') {
            $passwordErrors[] = 'Please enter your current password.';
        } elseif (!password_verify($currentPassword, (string) $user['password'])) {
            $passwordErrors[] = 'Your current password is incorrect.';
        }

        if ($newPassword === '') {
            $passwordErrors[] = 'Please enter a new password.';
        } elseif (strlen($newPassword) < 8) {
            $passwordErrors[] = 'New password must be at least 8 characters long.';
        } elseif (strlen($newPassword) > 72) {
            $passwordErrors[] = 'New password must be 72 characters or fewer.';
        }

        if ($newPassword !== $confirmPassword) {
            $passwordErrors[] = 'New password and confirmation do not match.';
        }

        if (empty($passwordErrors) && password_verify($newPassword, (string) $user['password'])) {
            $passwordErrors[] = 'Your new password must be different from your current password.';
        }

        if (empty($passwordErrors)) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $pwStmt = $pdo->prepare('UPDATE users SET password = :password WHERE id = :id');
            $pwStmt->execute([':password' => $hash, ':id' => $userId]);

            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            setFlash('success', 'Your password has been updated securely.');
            redirect('profile.php#security');
        }
    }
}

// Keep navbar session synced
$_SESSION['username'] = (string) $user['username'];
$_SESSION['email']    = (string) $user['email'];
$_SESSION['avatar']   = $user['avatar'] ?? null;

// Fetch user stats
$statsStmt = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*) FROM posts WHERE user_id = :u1 AND status = 'published') AS published_posts,
        (SELECT COUNT(*) FROM posts WHERE user_id = :u2 AND status = 'draft') AS draft_posts,
        (SELECT COALESCE(SUM(views), 0) FROM posts WHERE user_id = :u3) AS total_views,
        (SELECT COUNT(*) FROM comments WHERE user_id = :u4) AS total_comments"
);
$statsStmt->execute([':u1' => $userId, ':u2' => $userId, ':u3' => $userId, ':u4' => $userId]);
$stats = $statsStmt->fetch() ?: ['published_posts' => 0, 'draft_posts' => 0, 'total_views' => 0, 'total_comments' => 0];

// Fetch user's published posts
$postsStmt = $pdo->prepare(
    "SELECT
        p.id,
        p.title,
        p.content,
        p.cover_image,
        p.is_featured,
        p.views,
        p.created_at,
        p.updated_at,
        u.username,
        u.avatar,
        c.name AS category_name,
        c.slug AS category_slug,
        COUNT(cm.id) AS comment_count
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN comments cm ON cm.post_id = p.id AND cm.status = 'visible'
     WHERE p.user_id = :user_id AND p.status = 'published'
     GROUP BY p.id, p.title, p.content, p.cover_image, p.is_featured, p.views, p.created_at, p.updated_at, u.username, u.avatar, c.name, c.slug
     ORDER BY p.created_at DESC, p.id DESC"
);
$postsStmt->execute([':user_id' => $userId]);
$publishedPosts = $postsStmt->fetchAll();
$tagsByPost = getTagsForPosts($pdo, array_column($publishedPosts, 'id'));

$pageTitle  = 'My Profile';
$activePage = 'profile';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <!-- Profile Overview Banner -->
        <div class="profile-hero">
            <div class="profile-hero-main">
                <?= renderAvatar((string) $user['username'], $user['avatar'] ?? null, 'avatar-xl') ?>
                <div class="profile-hero-info">
                    <h1><?= e((string) $user['username']) ?></h1>
                    <p class="profile-hero-email"><?= e((string) $user['email']) ?></p>
                    <p class="profile-hero-bio">
                        <?= !empty($user['bio'])
                            ? nl2br(e((string) $user['bio']), false)
                            : 'No biography added yet. Tell readers a bit about yourself in the settings below.' ?>
                    </p>
                    <span class="profile-since">Member since <?= e(formatDate((string) $user['created_at'])) ?></span>
                </div>
            </div>
            <div class="profile-hero-actions">
                <?php if (canAuthor()): ?>
                    <a href="create_post.php" class="btn btn-white">+ Write Post</a>
                    <a href="dashboard.php" class="btn btn-white-outline">Dashboard</a>
                <?php else: ?>
                    <a href="reading_list.php" class="btn btn-white">Reading List</a>
                    <a href="following.php" class="btn btn-white-outline">Following</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Profile Stats -->
        <div class="stats-grid stats-grid-4">
            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                </span>
                <div>
                    <div class="stat-value"><?= (int) $stats['published_posts'] ?></div>
                    <div class="stat-label">Published Posts</div>
                </div>
            </div>

            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
                </span>
                <div>
                    <div class="stat-value"><?= (int) $stats['draft_posts'] ?></div>
                    <div class="stat-label">Drafts Saved</div>
                </div>
            </div>

            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                </span>
                <div>
                    <div class="stat-value"><?= (int) $stats['total_comments'] ?></div>
                    <div class="stat-label">Comments Written</div>
                </div>
            </div>

            <div class="stat-card">
                <span class="stat-icon" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                </span>
                <div>
                    <div class="stat-value"><?= (int) $stats['total_views'] ?></div>
                    <div class="stat-label">Total Post Views</div>
                </div>
            </div>
        </div>

        <!-- Settings Tabs -->
        <div class="editor-card" style="margin-bottom: 36px;">
            <div class="tab-bar" role="tablist" aria-label="Account Settings">
                <button
                    type="button"
                    role="tab"
                    class="tab-btn<?= $activeTab === 'profile' ? ' active' : '' ?>"
                    aria-selected="<?= $activeTab === 'profile' ? 'true' : 'false' ?>"
                    data-tab-target="tabProfile"
                >Profile Details</button>
                <button
                    type="button"
                    role="tab"
                    class="tab-btn<?= $activeTab === 'security' ? ' active' : '' ?>"
                    aria-selected="<?= $activeTab === 'security' ? 'true' : 'false' ?>"
                    data-tab-target="tabSecurity"
                    id="security"
                >Password &amp; Security</button>
            </div>

            <!-- Tab 1: Edit Profile -->
            <div class="tab-panel" id="tabProfile"<?= $activeTab !== 'profile' ? ' hidden' : '' ?>>
                <?php if (!empty($profileErrors)): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;" role="alert">
                        <div class="alert-text">
                            <strong>Could not update profile:</strong>
                            <ul class="alert-list">
                                <?php foreach ($profileErrors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>

                <form action="profile.php" method="POST" enctype="multipart/form-data" class="form-stack" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="profile">

                    <div class="avatar-upload-row">
                        <div id="avatarPreviewWrap">
                            <?= renderAvatar((string) $user['username'], $user['avatar'] ?? null, 'avatar-xl') ?>
                        </div>
                        <div class="avatar-upload-controls">
                            <label for="avatarInput" class="form-label">Profile Picture</label>
                            <?php if (uploadsEnabled()): ?>
                                <input
                                    type="file"
                                    id="avatarInput"
                                    name="avatar"
                                    class="form-control form-control-file"
                                    accept="image/jpeg,image/png,image/webp,image/gif"
                                    data-image-preview="avatarPreviewWrap"
                                    data-preview-type="avatar"
                                >
                                <span class="form-hint">JPG, PNG, WebP, or GIF up to 2 MB.</span>
                            <?php else: ?>
                                <span class="form-hint">Avatar uploads are temporarily disabled on this deployment until external storage is configured. Your initials avatar will be used.</span>
                            <?php endif; ?>
                            <?php if (!empty($user['avatar'])): ?>
                                <label class="checkbox-inline" style="margin-top: 6px;">
                                    <input type="checkbox" name="remove_avatar" value="1">
                                    <span>Remove current profile picture</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="profileUsername" class="form-label">Username <span class="required">*</span></label>
                            <input
                                type="text"
                                id="profileUsername"
                                name="username"
                                class="form-control"
                                value="<?= e($formUsername) ?>"
                                minlength="3"
                                maxlength="50"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="profileEmail" class="form-label">Email Address <span class="required">*</span></label>
                            <input
                                type="email"
                                id="profileEmail"
                                name="email"
                                class="form-control"
                                value="<?= e($formEmail) ?>"
                                maxlength="100"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="form-label-row">
                            <label for="profileBio" class="form-label">Personal Biography</label>
                            <span class="form-hint" id="bioCharCount">0 / 600</span>
                        </div>
                        <textarea
                            id="profileBio"
                            name="bio"
                            class="form-control"
                            rows="4"
                            style="min-height: 110px;"
                            maxlength="600"
                            placeholder="Write a short bio about your interests, expertise, or what you write about..."
                            data-char-target="bioCharCount"
                        ><?= e($formBio) ?></textarea>
                    </div>

                    <div class="editor-actions">
                        <button type="submit" class="btn btn-primary">Save Profile Changes</button>
                    </div>
                </form>
            </div>

            <!-- Tab 2: Security / Change Password -->
            <div class="tab-panel" id="tabSecurity"<?= $activeTab !== 'security' ? ' hidden' : '' ?>>
                <?php if (!empty($passwordErrors)): ?>
                    <div class="alert alert-error" style="margin-bottom: 20px;" role="alert">
                        <div class="alert-text">
                            <strong>Could not update password:</strong>
                            <ul class="alert-list">
                                <?php foreach ($passwordErrors as $error): ?>
                                    <li><?= e($error) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    </div>
                <?php endif; ?>

                <form action="profile.php" method="POST" class="form-stack" style="max-width: 520px;" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="password">

                    <div class="form-group">
                        <label for="currentPassword" class="form-label">Current Password <span class="required">*</span></label>
                        <div class="password-wrapper">
                            <input type="password" id="currentPassword" name="current_password" class="form-control" autocomplete="current-password" required>
                            <button type="button" class="password-toggle" data-toggle-password="currentPassword" aria-label="Show password">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="registerPassword" class="form-label">New Password <span class="required">*</span></label>
                        <div class="password-wrapper">
                            <input type="password" id="registerPassword" name="new_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" data-toggle-password="registerPassword" aria-label="Show password">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                        <div class="strength-meter" aria-hidden="true">
                            <div class="strength-bar"><div class="strength-fill" id="strengthFill"></div></div>
                            <span class="strength-label" id="strengthLabel"></span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirmNewPassword" class="form-label">Confirm New Password <span class="required">*</span></label>
                        <div class="password-wrapper">
                            <input type="password" id="confirmNewPassword" name="confirm_password" class="form-control" minlength="8" maxlength="72" autocomplete="new-password" required>
                            <button type="button" class="password-toggle" data-toggle-password="confirmNewPassword" aria-label="Show password">
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="editor-actions" style="justify-content: flex-start;">
                        <button type="submit" class="btn btn-primary">Update Password</button>
                    </div>
                </form>
            </div>
        </div>

        <?php if (canAuthor() || !empty($publishedPosts)): ?>
        <!-- Published Posts Grid -->
        <div class="section-header">
            <div>
                <h2 class="section-title">My Published Articles</h2>
                <p class="section-subtitle">Public stories authored by <?= e((string) $user['username']) ?>.</p>
            </div>
            <?php if (canAuthor()): ?>
                <a href="dashboard.php" class="btn btn-outline btn-sm">Manage All &amp; Drafts &rarr;</a>
            <?php endif; ?>
        </div>

        <?php if (empty($publishedPosts)): ?>
            <div class="empty-state">
                <h3>No published articles yet</h3>
                <p>Ready to share your ideas? Start writing a post or publish one of your drafts.</p>
                <a href="create_post.php" class="btn btn-primary">Write a Post</a>
            </div>
        <?php else: ?>
            <div class="posts-grid">
                <?php foreach ($publishedPosts as $post): ?>
                    <?php renderPostCard($post, $tagsByPost[(int) $post['id']] ?? []); ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
