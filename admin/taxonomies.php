<?php
/**
 * Admin — Categories & Tags Management (Safe CRUD — never deletes or breaks posts)
 */

$pageTitle = 'Categories & Tags';
$adminTab  = 'taxonomies';
require_once __DIR__ . '/_guard.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid CSRF token.');
        redirect('taxonomies.php');
    }

    $action = postString('action');
    if ($action === 'add_category') {
        $name = trim(postString('name'));
        $desc = trim(postString('description'));
        if ($name !== '' && textLength($name) >= 2 && textLength($name) <= 60) {
            $slug = slugify($name);
            try {
                $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (:n, :s, :d)')
                    ->execute([':n' => $name, ':s' => $slug, ':d' => $desc !== '' ? $desc : null]);
                logAuditEvent($pdo, $adminUserId, 'create_category', 'category', (int) $pdo->lastInsertId(), $name);
                setFlash('success', "Category '{$name}' created.");
            } catch (PDOException $e) {
                setFlash('error', 'Category name or slug already exists.');
            }
        }
    } elseif ($action === 'edit_category') {
        $id   = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $name = trim(postString('name'));
        $desc = trim(postString('description'));
        if ($id && $name !== '') {
            try {
                $pdo->prepare('UPDATE categories SET name = :n, slug = :s, description = :d WHERE id = :id')
                    ->execute([':n' => $name, ':s' => slugify($name), ':d' => $desc !== '' ? $desc : null, ':id' => $id]);
                logAuditEvent($pdo, $adminUserId, 'edit_category', 'category', $id, $name);
                setFlash('success', 'Category updated.');
            } catch (PDOException $e) {
                setFlash('error', 'Another category already uses that name/slug.');
            }
        }
    } elseif ($action === 'delete_category') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($id) {
            // FK ON DELETE SET NULL keeps all existing posts completely safe
            $pdo->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
            logAuditEvent($pdo, $adminUserId, 'delete_category', 'category', $id, 'Posts safely uncategorized via SET NULL');
            setFlash('success', 'Category deleted. Any posts using it were safely uncategorized.');
        }
    } elseif ($action === 'add_tag') {
        $name = trim(trim(postString('name')), '#');
        if ($name !== '' && textLength($name) >= 2 && textLength($name) <= 50) {
            try {
                $pdo->prepare('INSERT INTO tags (name, slug) VALUES (:n, :s)')
                    ->execute([':n' => $name, ':s' => slugify($name)]);
                logAuditEvent($pdo, $adminUserId, 'create_tag', 'tag', (int) $pdo->lastInsertId(), $name);
                setFlash('success', "Tag '#{$name}' created.");
            } catch (PDOException $e) {
                setFlash('error', 'Tag already exists.');
            }
        }
    } elseif ($action === 'delete_tag') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if ($id) {
            // FK post_tags ON DELETE CASCADE removes only tag links, never posts
            $pdo->prepare('DELETE FROM tags WHERE id = :id')->execute([':id' => $id]);
            logAuditEvent($pdo, $adminUserId, 'delete_tag', 'tag', $id, 'Tag removed safely');
            setFlash('success', 'Tag deleted.');
        }
    }
    redirect('taxonomies.php');
}

$categories = $pdo->query(
    'SELECT c.*, (SELECT COUNT(*) FROM posts WHERE category_id = c.id) AS post_count FROM categories c ORDER BY c.name ASC'
)->fetchAll();

$tags = $pdo->query(
    'SELECT t.*, (SELECT COUNT(*) FROM post_tags WHERE tag_id = t.id) AS post_count FROM tags t ORDER BY t.name ASC'
)->fetchAll();
?>

<div class="page-header-row">
    <div>
        <h1 class="page-heading">Categories &amp; Tags</h1>
        <p class="section-subtitle">Deleting a category uncategorizes its posts safely; deleting a tag only removes the tag link.</p>
    </div>
</div>

<div class="admin-two-col">
    <div class="panel-card">
        <div class="panel-header"><h2>Categories (<?= count($categories) ?>)</h2></div>
        <div style="padding:16px 20px; border-bottom:1px solid var(--border);">
            <form action="taxonomies.php" method="POST" class="form-stack">
                <?= csrfField() ?><input type="hidden" name="action" value="add_category">
                <input type="text" name="name" class="form-control" placeholder="New category name..." maxlength="60" required>
                <input type="text" name="description" class="form-control" placeholder="Short description (optional)" maxlength="255">
                <button type="submit" class="btn btn-primary btn-sm">Add Category</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Category</th><th>Posts</th><th class="text-right">Action</th></tr></thead>
                <tbody>
                    <?php foreach ($categories as $c): ?>
                        <tr>
                            <td>
                                <form action="taxonomies.php" method="POST" style="display:flex; gap:6px; align-items:center;">
                                    <?= csrfField() ?><input type="hidden" name="action" value="edit_category"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <input type="text" name="name" class="form-control form-control-compact" value="<?= e((string) $c['name']) ?>" required>
                                    <input type="hidden" name="description" value="<?= e((string) ($c['description'] ?? '')) ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm">Save</button>
                                </form>
                            </td>
                            <td><?= (int) $c['post_count'] ?></td>
                            <td class="text-right">
                                <form action="taxonomies.php" method="POST" class="inline-form" data-confirm-delete data-confirm-title="Delete category?" data-confirm-body="Posts in this category will NOT be deleted — they will simply become uncategorized." data-confirm-label="Delete">
                                    <?= csrfField() ?><input type="hidden" name="action" value="delete_category"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel-card">
        <div class="panel-header"><h2>Tags (<?= count($tags) ?>)</h2></div>
        <div style="padding:16px 20px; border-bottom:1px solid var(--border);">
            <form action="taxonomies.php" method="POST" style="display:flex; gap:8px;">
                <?= csrfField() ?><input type="hidden" name="action" value="add_tag">
                <input type="text" name="name" class="form-control" placeholder="New tag..." maxlength="50" required>
                <button type="submit" class="btn btn-primary btn-sm">Add</button>
            </form>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Tag</th><th>Uses</th><th class="text-right">Action</th></tr></thead>
                <tbody>
                    <?php if (empty($tags)): ?>
                        <tr><td colspan="3" class="form-hint" style="text-align:center; padding:20px;">No tags created yet.</td></tr>
                    <?php else: ?>
                        <?php foreach ($tags as $t): ?>
                            <tr>
                                <td><span class="tag-chip">#<?= e((string) $t['name']) ?></span></td>
                                <td><?= (int) $t['post_count'] ?></td>
                                <td class="text-right">
                                    <form
                                        action="taxonomies.php"
                                        method="POST"
                                        class="inline-form"
                                        data-confirm-delete
                                        data-confirm-title="Remove tag?"
                                        data-confirm-body="Remove #<?= e((string) $t['name']) ?>? Existing posts will NOT be deleted — only the tag link will be removed."
                                        data-confirm-label="Yes, Remove"
                                    >
                                        <?= csrfField() ?><input type="hidden" name="action" value="delete_tag"><input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                                        <button type="submit" class="btn btn-danger-outline btn-sm">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/_footer.php'; ?>
