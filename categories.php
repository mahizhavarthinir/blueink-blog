<?php
/**
 * Categories Directory & Creation Page
 * Anyone can browse categories; authenticated users can create new categories.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo    = getDBConnection();
if (isLoggedIn()) {
    syncSessionUser($pdo);
}
$errors = [];
$catName = '';
$catDesc = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isLoggedIn()) {
        setFlash('warning', 'Please log in to create a new category.');
        redirect('login.php');
    }

    if (isSuspended()) {
        $errors[] = 'Your account is currently suspended and cannot create categories.';
    } elseif (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired or the request was invalid. Please try again.';
    } else {
        $catName = trim(postString('name'));
        $catDesc = trim(postString('description'));

        if ($catName === '') {
            $errors[] = 'Category name is required.';
        } elseif (textLength($catName) < 2 || textLength($catName) > 60) {
            $errors[] = 'Category name must be between 2 and 60 characters.';
        } elseif (!preg_match('/^[a-zA-Z0-9 &+\/\-]+$/', $catName)) {
            $errors[] = 'Category name may only contain letters, numbers, spaces, &, +, /, and hyphens.';
        }

        if (textLength($catDesc) > 255) {
            $errors[] = 'Description must be 255 characters or fewer.';
        }

        if (empty($errors)) {
            $slug = slugify($catName);

            $checkStmt = $pdo->prepare(
                'SELECT id FROM categories WHERE slug = :slug OR LOWER(name) = LOWER(:name) LIMIT 1'
            );
            $checkStmt->execute([':slug' => $slug, ':name' => $catName]);

            if ($checkStmt->fetch()) {
                $errors[] = 'A category with that name already exists.';
            } else {
                $insertStmt = $pdo->prepare(
                    'INSERT INTO categories (name, slug, description) VALUES (:name, :slug, :description)'
                );
                $insertStmt->execute([
                    ':name'        => $catName,
                    ':slug'        => $slug,
                    ':description' => $catDesc !== '' ? $catDesc : null,
                ]);

                setFlash('success', 'Category "' . $catName . '" has been created!');
                redirect('categories.php');
            }
        }
    }
}

$categories = getCategoriesWithCounts($pdo);

$pageTitle  = 'Categories';
$activePage = 'categories';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container">
        <div class="page-header-row">
            <div>
                <h1 class="page-heading">Blog Categories</h1>
                <p class="section-subtitle">Explore topics across BlueInk Blog or add a new category for writers to use.</p>
            </div>
            <a href="index.php" class="btn btn-outline btn-sm">&larr; Back to Feed</a>
        </div>

        <div class="categories-layout">
            <!-- Categories Grid -->
            <div class="categories-grid">
                <?php if (empty($categories)): ?>
                    <div class="empty-state">
                        <h3>No categories yet</h3>
                        <p>Create the first category to help readers discover posts by topic.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($categories as $category): ?>
                        <a href="index.php?category=<?= e((string) $category['slug']) ?>" class="category-card">
                            <div class="category-card-top">
                                <span class="category-icon" aria-hidden="true">
                                    <?= e(strtoupper(textSubstr((string) $category['name'], 0, 1))) ?>
                                </span>
                                <span class="meta-pill">
                                    <?= (int) $category['post_count'] ?>
                                    <?= (int) $category['post_count'] === 1 ? 'post' : 'posts' ?>
                                </span>
                            </div>
                            <h3><?= e((string) $category['name']) ?></h3>
                            <p><?= e((string) ($category['description'] ?: 'Browse articles published in this category.')) ?></p>
                            <span class="category-card-link">Explore articles &rarr;</span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- Add Category Sidebar Card -->
            <aside class="editor-card sidebar-form-card">
                <div class="editor-header" style="margin-bottom: 18px; padding-bottom: 14px;">
                    <h2 style="font-size: 1.2rem;">Add New Category</h2>
                    <p style="font-size: 0.88rem;">Organize stories so readers can filter by topic.</p>
                </div>

                <?php if (isLoggedIn()): ?>
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-error" style="margin-bottom: 16px;" role="alert">
                            <div class="alert-text">
                                <ul class="alert-list" style="margin-top: 0;">
                                    <?php foreach ($errors as $error): ?>
                                        <li><?= e($error) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    <?php endif; ?>

                    <form action="categories.php" method="POST" class="form-stack" novalidate>
                        <?= csrfField() ?>

                        <div class="form-group">
                            <label for="catName" class="form-label">Category Name <span class="required">*</span></label>
                            <input
                                type="text"
                                id="catName"
                                name="name"
                                class="form-control"
                                value="<?= e($catName) ?>"
                                placeholder="e.g., Data Science"
                                minlength="2"
                                maxlength="60"
                                required
                            >
                        </div>

                        <div class="form-group">
                            <label for="catDesc" class="form-label">Short Description</label>
                            <textarea
                                id="catDesc"
                                name="description"
                                class="form-control"
                                rows="3"
                                style="min-height: 92px;"
                                maxlength="255"
                                placeholder="What kinds of posts belong in this category?"
                            ><?= e($catDesc) ?></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary btn-block">Create Category</button>
                    </form>
                <?php else: ?>
                    <p class="form-hint" style="margin-bottom: 14px; font-size: 0.92rem;">
                        Log in to create new blog categories for the community.
                    </p>
                    <a href="login.php" class="btn btn-primary btn-block">Log In to Add Category</a>
                <?php endif; ?>
            </aside>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
