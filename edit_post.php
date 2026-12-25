<?php
/**
 * Edit Blog Post Page — Advanced Publishing Studio
 * Saves revision snapshots when editing published posts, supports scheduling,
 * slugs, SEO metadata, excerpt, autosave (draft/scheduled), cover upload/remove.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();
syncSessionUser($pdo);
requireRole(['author', 'admin']);

$userId = currentUserId();
$rawId  = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['post_id'] ?? null) : ($_GET['id'] ?? null);
$postId = filter_var($rawId, FILTER_VALIDATE_INT);

if (!$postId || $postId <= 0) {
    http_response_code(404);
    $pageTitle = 'Post Not Found';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="page-shell"><div class="container"><div class="status-card"><span class="status-code">404</span><h1>Blog post not found</h1><div class="status-actions"><a href="dashboard.php" class="btn btn-primary">Dashboard</a></div></div></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM posts WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $postId]);
$post = $stmt->fetch();

if (!$post) {
    http_response_code(404);
    $pageTitle = 'Post Not Found';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="page-shell"><div class="container"><div class="status-card"><span class="status-code">404</span><h1>Blog post not found</h1><div class="status-actions"><a href="dashboard.php" class="btn btn-primary">Dashboard</a></div></div></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if ((int) $post['user_id'] !== $userId && !isAdmin()) {
    http_response_code(403);
    $pageTitle = 'Access Denied';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="page-shell"><div class="container"><div class="status-card"><span class="status-code">403 Forbidden</span><h1>You cannot edit this post</h1><p>Only the original author or an administrator may edit this article.</p><div class="status-actions"><a href="view_post.php?id=' . (int) $post['id'] . '" class="btn btn-outline">View Article</a><a href="dashboard.php" class="btn btn-primary">Dashboard</a></div></div></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$categories  = getCategoriesWithCounts($pdo);
$currentTags = getTagsForPosts($pdo, [$postId])[$postId] ?? [];

$errors      = [];
$title       = (string) $post['title'];
$content     = renderArticleContent((string) $post['content']);
$excerpt     = (string) ($post['excerpt'] ?? '');
$seoTitle    = (string) ($post['seo_title'] ?? '');
$metaDesc    = (string) ($post['meta_description'] ?? '');
$categoryId  = $post['category_id'] !== null ? (string) $post['category_id'] : '';
$tagsRaw     = implode(', ', array_column($currentTags, 'name'));
$scheduledAt = !empty($post['scheduled_at']) ? date('Y-m-d\TH:i', strtotime((string) $post['scheduled_at'])) : '';
$isFeatured  = (int) $post['is_featured'];
$status      = (string) $post['status'];

$revCountStmt = $pdo->prepare('SELECT COUNT(*) FROM post_revisions WHERE post_id = :pid');
$revCountStmt->execute([':pid' => $postId]);
$revisionCount = (int) $revCountStmt->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired or the request was invalid. Please try again.';
    } else {
        $title       = trim(postString('title'));
        $rawContent  = postString('content');
        $content     = sanitizeRichHtml($rawContent);
        $plainBody   = htmlToPlainText($content);
        $excerpt     = trim(normalizeNewlines(postString('excerpt')));
        $seoTitle    = trim(postString('seo_title'));
        $metaDesc    = trim(normalizeNewlines(postString('meta_description')));
        $tagsRaw     = trim(postString('tags'));
        $scheduledAt = trim(postString('scheduled_at'));
        $isFeatured  = isset($_POST['is_featured']) && $_POST['is_featured'] === '1' ? 1 : 0;
        $removeCover = isset($_POST['remove_cover']) && $_POST['remove_cover'] === '1';

        $saveAction = postString('save_action');
        if ($saveAction === 'draft') {
            $status = 'draft';
        } elseif ($saveAction === 'schedule') {
            $status = 'scheduled';
        } elseif ($saveAction === 'publish') {
            $status = 'published';
        }

        $rawCatId    = postString('category_id');
        $parsedCatId = null;
        $categoryId  = '';
        if ($rawCatId !== '') {
            $validatedCat = filter_var($rawCatId, FILTER_VALIDATE_INT);
            if ($validatedCat && $validatedCat > 0) {
                $catCheck = $pdo->prepare('SELECT id FROM categories WHERE id = :id LIMIT 1');
                $catCheck->execute([':id' => $validatedCat]);
                if ($catCheck->fetchColumn()) {
                    $parsedCatId = $validatedCat;
                    $categoryId  = (string) $validatedCat;
                } else {
                    $errors[] = 'Selected category does not exist.';
                }
            } else {
                $errors[] = 'Invalid category selection.';
            }
        }

        if ($title === '') {
            $errors[] = 'Post title is required.';
        } elseif (textLength($title) < 3 || textLength($title) > 200) {
            $errors[] = 'Post title must be between 3 and 200 characters.';
        }
        if ($plainBody === '' || textLength($plainBody) < 10) {
            $errors[] = 'Post content must contain at least 10 readable characters.';
        } elseif (textLength($content) > 50000) {
            $errors[] = 'Post content is too long (maximum 50,000 characters).';
        }
        if (textLength($excerpt) > 500) {
            $errors[] = 'Excerpt must be 500 characters or fewer.';
        }
        if (textLength($seoTitle) > 200) {
            $errors[] = 'SEO title must be 200 characters or fewer.';
        }
        if (textLength($metaDesc) > 320) {
            $errors[] = 'Meta description must be 320 characters or fewer.';
        }

        $scheduledSql = null;
        if ($status === 'scheduled') {
            $ts = $scheduledAt !== '' ? strtotime($scheduledAt) : false;
            if ($ts === false) {
                $errors[] = 'Please choose a valid future date and time to schedule this post.';
            } elseif ($ts <= time() + 60) {
                $errors[] = 'Scheduled time must be at least 1 minute in the future.';
            } else {
                $scheduledSql = date('Y-m-d H:i:s', $ts);
            }
        }

        $newCoverPath = $post['cover_image'];
        $uploadedPath = null;
        if (empty($errors)) {
            $upload = handleImageUpload('cover_image', 'covers', 5 * 1024 * 1024);
            if (!$upload['ok']) {
                $errors[] = $upload['error'] ?? 'Cover image upload failed.';
            } elseif ($upload['path'] !== null) {
                $uploadedPath = $upload['path'];
                $newCoverPath = $uploadedPath;
            } elseif ($removeCover) {
                $newCoverPath = null;
            }
        }

        if (empty($errors)) {
            $oldCover = $post['cover_image'];
            $slug = !empty($post['slug']) ? (string) $post['slug'] : generateUniquePostSlug($pdo, $title, $postId);
            $publishedSql = $post['published_at'];
            if ($status === 'published' && empty($publishedSql)) {
                $publishedSql = date('Y-m-d H:i:s');
            }

            try {
                $pdo->beginTransaction();

                // Save revision snapshot whenever a published post changes meaningfully
                $contentChanged = ($title !== (string) $post['title']) || ($content !== (string) $post['content']);
                if ($post['status'] === 'published' && $contentChanged) {
                    $pdo->prepare(
                        'INSERT INTO post_revisions (post_id, editor_id, title, excerpt, content)
                         VALUES (:pid, :eid, :title, :excerpt, :content)'
                    )->execute([
                        ':pid'     => $postId,
                        ':eid'     => $userId,
                        ':title'   => (string) $post['title'],
                        ':excerpt' => $post['excerpt'],
                        ':content' => (string) $post['content'],
                    ]);
                }

                $updateStmt = $pdo->prepare(
                    'UPDATE posts
                     SET category_id = :cat, title = :title, slug = :slug, content = :content,
                         excerpt = :excerpt, seo_title = :seo_t, meta_description = :meta_d,
                         cover_image = :cover, status = :status, is_featured = :featured,
                         scheduled_at = :sched, published_at = :pub, updated_at = CURRENT_TIMESTAMP
                     WHERE id = :id'
                );
                $updateStmt->execute([
                    ':cat'      => $parsedCatId,
                    ':title'    => $title,
                    ':slug'     => $slug,
                    ':content'  => $content,
                    ':excerpt'  => $excerpt !== '' ? $excerpt : null,
                    ':seo_t'    => $seoTitle !== '' ? $seoTitle : null,
                    ':meta_d'   => $metaDesc !== '' ? $metaDesc : null,
                    ':cover'    => $newCoverPath,
                    ':status'   => $status,
                    ':featured' => $isFeatured,
                    ':sched'    => $scheduledSql,
                    ':pub'      => $publishedSql,
                    ':id'       => $postId,
                ]);

                syncPostTags($pdo, $postId, parseTagInput($tagsRaw));

                if (isAdmin() && (int) $post['user_id'] !== $userId) {
                    logAuditEvent($pdo, $userId, 'admin_edit_post', 'post', $postId, 'Edited post "' . $title . '" (status: ' . $status . ')');
                }

                $pdo->commit();

                if ($oldCover && $oldCover !== $newCoverPath) {
                    deleteUploadedFile((string) $oldCover);
                }

                if ($status === 'draft') {
                    setFlash('success', 'Post saved as draft.');
                } elseif ($status === 'scheduled') {
                    setFlash('success', 'Post scheduled for ' . formatDate((string) $scheduledSql, true) . '.');
                } else {
                    setFlash('success', 'Your changes have been published.');
                }
                redirect('view_post.php?id=' . $postId);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($uploadedPath !== null) {
                    deleteUploadedFile($uploadedPath);
                }
                throw $e;
            }
        } elseif ($uploadedPath !== null) {
            deleteUploadedFile($uploadedPath);
        }
    }
}

$hasCover = isSafeUploadPath($post['cover_image'] ?? null)
    && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $post['cover_image']));

$pageTitle = 'Edit Post';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container narrow-container">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:20px;">
            <a href="view_post.php?id=<?= (int) $post['id'] ?>" class="breadcrumb" style="margin-bottom:0;">&larr; Back to Article</a>
            <a href="revisions.php?post_id=<?= (int) $post['id'] ?>" class="btn btn-outline btn-sm">Revisions (<?= $revisionCount ?>)</a>
        </div>

        <div class="editor-card">
            <div class="editor-header editor-header-flex">
                <div>
                    <h1>Edit Blog Post <span class="status-pill status-<?= e($status) ?>"><?= ucfirst($status) ?></span></h1>
                    <p>Created <?= e(formatDate((string) $post['created_at'], true)) ?><?= !empty($post['slug']) ? ' · Slug: <code>' . e((string) $post['slug']) . '</code>' : '' ?></p>
                </div>
                <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                    <?php if ($status !== 'published'): ?>
                        <span class="autosave-status" id="autosaveStatus" aria-live="polite">Autosave ready</span>
                    <?php endif; ?>
                    <div class="editor-mode-tabs" role="tablist" aria-label="Editor view mode">
                        <button type="button" class="mode-tab active" data-editor-mode="write" role="tab" aria-selected="true">Write</button>
                        <button type="button" class="mode-tab" data-editor-mode="preview" role="tab" aria-selected="false">Preview</button>
                    </div>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" style="margin-bottom: 22px;" role="alert">
                    <div class="alert-text">
                        <strong>Could not save your changes:</strong>
                        <ul class="alert-list">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form action="edit_post.php?id=<?= (int) $post['id'] ?>" method="POST" enctype="multipart/form-data" class="form-stack" id="postEditorForm" data-autosave="<?= $status !== 'published' ? 'true' : 'false' ?>" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="autosave_post_id" id="autosavePostId" value="<?= (int) $post['id'] ?>">
                <input type="hidden" name="client_updated_at" id="clientUpdatedAt" value="<?= e((string) $post['updated_at']) ?>">

                <div id="editorWritePane" class="form-stack">
                    <div class="form-group">
                        <div class="form-label-row">
                            <label for="postTitle" class="form-label">Post Title <span class="required">*</span></label>
                            <span class="form-hint" id="titleCharCount">0 / 200</span>
                        </div>
                        <input type="text" id="postTitle" name="title" class="form-control" value="<?= e($title) ?>" minlength="3" maxlength="200" data-char-target="titleCharCount" required>
                    </div>

                    <div class="form-grid-2">
                        <div class="form-group">
                            <div class="form-label-row">
                                <label for="postCategory" class="form-label">Category</label>
                                <a href="categories.php" class="form-hint-link">+ Manage categories</a>
                            </div>
                            <select id="postCategory" name="category_id" class="form-control">
                                <option value="">— Select a category —</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"<?= (string) $cat['id'] === $categoryId ? ' selected' : '' ?>><?= e((string) $cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="postTags" class="form-label">Tags <span class="form-hint">(comma-separated, up to 8)</span></label>
                            <input type="text" id="postTags" name="tags" class="form-control" value="<?= e($tagsRaw) ?>" maxlength="240">
                            <div class="tag-preview-list" id="tagPreviewList" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="coverImageInput" class="form-label">Cover Image <span class="form-hint">(JPG/PNG/WebP/GIF, max 5 MB)</span></label>
                        <div class="cover-upload-box">
                            <div id="coverPreviewWrap" class="cover-preview-wrap"<?= !$hasCover ? ' hidden' : '' ?>>
                                <?php if ($hasCover): ?>
                                    <img src="<?= e((string) $post['cover_image']) ?>" alt="Current cover image" class="cover-preview-img">
                                <?php endif; ?>
                            </div>
                            <?php if (uploadsEnabled()): ?>
                                <input type="file" id="coverImageInput" name="cover_image" class="form-control form-control-file" accept="image/jpeg,image/png,image/webp,image/gif" data-image-preview="coverPreviewWrap" data-preview-type="cover">
                            <?php else: ?>
                                <span class="form-hint">Cover image uploads are temporarily disabled on this deployment until external storage is configured.</span>
                            <?php endif; ?>
                            <?php if ($hasCover): ?>
                                <label class="checkbox-inline" style="margin-top:8px;">
                                    <input type="checkbox" name="remove_cover" value="1">
                                    <span>Remove current cover image</span>
                                </label>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <div class="form-label-row">
                            <label for="richEditor" class="form-label">Article Content <span class="required">*</span></label>
                            <div class="editor-stats">
                                <span id="wordCount">0 words</span>
                                <span aria-hidden="true">&bull;</span>
                                <span id="readTimeEstimate">0 min read</span>
                            </div>
                        </div>
                        <div class="rich-editor-shell">
                            <div class="rich-toolbar" role="toolbar" aria-label="Text formatting toolbar">
                                <button type="button" class="toolbar-btn" data-cmd="bold" title="Bold"><strong>B</strong></button>
                                <button type="button" class="toolbar-btn" data-cmd="italic" title="Italic"><em>I</em></button>
                                <button type="button" class="toolbar-btn" data-cmd="underline" title="Underline"><u>U</u></button>
                                <span class="toolbar-sep" aria-hidden="true"></span>
                                <button type="button" class="toolbar-btn" data-block="h2" title="Heading 2">H2</button>
                                <button type="button" class="toolbar-btn" data-block="h3" title="Heading 3">H3</button>
                                <button type="button" class="toolbar-btn" data-block="p" title="Paragraph">P</button>
                                <span class="toolbar-sep" aria-hidden="true"></span>
                                <button type="button" class="toolbar-btn" data-cmd="insertUnorderedList" title="Bullet List">&bull; List</button>
                                <button type="button" class="toolbar-btn" data-cmd="insertOrderedList" title="Numbered List">1. List</button>
                                <button type="button" class="toolbar-btn" data-block="blockquote" title="Quote">&ldquo; Quote</button>
                                <span class="toolbar-sep" aria-hidden="true"></span>
                                <button type="button" class="toolbar-btn" data-action="link" title="Insert Link">Link</button>
                                <button type="button" class="toolbar-btn" data-cmd="removeFormat" title="Clear Formatting">Clear</button>
                            </div>
                            <div id="richEditor" class="rich-editor-area" contenteditable="true" data-placeholder="Edit your article content..." role="textbox" aria-multiline="true"><?= $content ?></div>
                        </div>
                        <textarea id="postContent" name="content" class="sr-only" tabindex="-1"><?= e($content) ?></textarea>
                    </div>

                    <div class="form-group">
                        <div class="form-label-row">
                            <label for="postExcerpt" class="form-label">Custom Excerpt <span class="form-hint">(optional)</span></label>
                            <span class="form-hint" id="excerptCharCount">0 / 500</span>
                        </div>
                        <textarea id="postExcerpt" name="excerpt" class="form-control" style="min-height:80px;" maxlength="500" data-char-target="excerptCharCount"><?= e($excerpt) ?></textarea>
                    </div>

                    <details class="advanced-details"<?= ($scheduledAt !== '' || $seoTitle !== '' || $metaDesc !== '') ? ' open' : '' ?>>
                        <summary>SEO Settings &amp; Scheduled Publishing</summary>
                        <div class="form-stack" style="margin-top:16px;">
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="seoTitle" class="form-label">SEO Title</label>
                                    <input type="text" id="seoTitle" name="seo_title" class="form-control" value="<?= e($seoTitle) ?>" maxlength="200">
                                </div>
                                <div class="form-group">
                                    <label for="scheduledAt" class="form-label">Schedule Publication <span class="form-hint">(manual publish on free hosting)</span></label>
                                    <input type="datetime-local" id="scheduledAt" name="scheduled_at" class="form-control" value="<?= e($scheduledAt) ?>">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="metaDescription" class="form-label">Meta Description</label>
                                <textarea id="metaDescription" name="meta_description" class="form-control" style="min-height:74px;" maxlength="320"><?= e($metaDesc) ?></textarea>
                            </div>
                        </div>
                    </details>

                    <label class="checkbox-card">
                        <input type="checkbox" name="is_featured" value="1"<?= $isFeatured ? ' checked' : '' ?>>
                        <span>
                            <strong>Mark as Featured Post</strong>
                            <small>Highlights this article in Featured Stories on the homepage when published.</small>
                        </span>
                    </label>
                </div>

                <div id="editorPreviewPane" class="preview-pane" hidden>
                    <div class="preview-banner">Preview Mode — Review your updates before saving.</div>
                    <div id="previewCover" class="preview-cover-slot"></div>
                    <div class="article-meta-pills" id="previewMeta"></div>
                    <h2 class="article-title" id="previewTitle">Untitled post</h2>
                    <div class="article-body" id="previewBody"></div>
                    <div class="post-card-tags" id="previewTags" style="margin-top: 20px;"></div>
                </div>

                <div class="editor-actions editor-actions-split">
                    <a href="dashboard.php" class="btn btn-outline">Cancel</a>
                    <div class="editor-submit-group">
                        <button type="submit" name="save_action" value="draft" class="btn btn-outline"><?= $status === 'scheduled' ? 'Cancel Schedule (Draft)' : 'Save Draft' ?></button>
                        <button type="submit" name="save_action" value="schedule" class="btn btn-outline">Schedule</button>
                        <button type="submit" name="save_action" value="publish" class="btn btn-primary btn-lg"><?= $status === 'published' ? 'Save & Update' : 'Publish Now' ?></button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
