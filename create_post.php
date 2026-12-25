<?php
/**
 * Create Blog Post Page — Advanced Publishing Studio
 * Requires author or admin role. Supports rich text, cover images, categories, tags,
 * excerpts, SEO metadata, slugs, drafts, scheduled publishing, and autosave.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();
syncSessionUser($pdo);
requireRole(['author', 'admin']);

$categories = getCategoriesWithCounts($pdo);

$errors      = [];
$title       = '';
$content     = '';
$excerpt     = '';
$seoTitle    = '';
$metaDesc    = '';
$categoryId  = '';
$tagsRaw     = '';
$scheduledAt = '';
$isFeatured  = 0;
$status      = getSetting($pdo, 'default_post_status', 'draft');
if (!in_array($status, ['draft', 'published'], true)) {
    $status = 'draft';
}
$draftPostId = 0;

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
        $draftPostId = (int) (filter_input(INPUT_POST, 'autosave_post_id', FILTER_VALIDATE_INT) ?: 0);

        $saveAction = postString('save_action');
        if ($saveAction === 'draft') {
            $status = 'draft';
        } elseif ($saveAction === 'schedule') {
            $status = 'scheduled';
        } else {
            $status = 'published';
        }

        // Validate category
        $rawCatId    = postString('category_id');
        $parsedCatId = null;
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

        if ($plainBody === '') {
            $errors[] = 'Post content is required.';
        } elseif (textLength($plainBody) < 10) {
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

        // Validate scheduled publication timestamp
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

        // Cover image upload
        $coverPath = null;
        if (empty($errors)) {
            $upload = handleImageUpload('cover_image', 'covers', 5 * 1024 * 1024);
            if (!$upload['ok']) {
                $errors[] = $upload['error'] ?? 'Cover image upload failed.';
            } else {
                $coverPath = $upload['path'];
            }
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $publishedSql = $status === 'published' ? date('Y-m-d H:i:s') : null;
                $userId = currentUserId();

                // Reuse autosaved draft row if one belongs to this user
                $updatedExisting = false;
                if ($draftPostId > 0) {
                    $check = $pdo->prepare('SELECT id, user_id FROM posts WHERE id = :id LIMIT 1');
                    $check->execute([':id' => $draftPostId]);
                    $existingRow = $check->fetch();
                    if ($existingRow && (int) $existingRow['user_id'] === $userId) {
                        $slug = generateUniquePostSlug($pdo, $title, $draftPostId);
                        $stmt = $pdo->prepare(
                            'UPDATE posts
                             SET category_id = :cat, title = :title, slug = :slug, content = :content,
                                 excerpt = :excerpt, seo_title = :seo_t, meta_description = :meta_d,
                                 cover_image = COALESCE(:cover, cover_image),
                                 status = :status, is_featured = :featured,
                                 scheduled_at = :sched, published_at = :pub, updated_at = CURRENT_TIMESTAMP
                             WHERE id = :id AND user_id = :uid'
                        );
                        $stmt->execute([
                            ':cat'      => $parsedCatId,
                            ':title'    => $title,
                            ':slug'     => $slug,
                            ':content'  => $content,
                            ':excerpt'  => $excerpt !== '' ? $excerpt : null,
                            ':seo_t'    => $seoTitle !== '' ? $seoTitle : null,
                            ':meta_d'   => $metaDesc !== '' ? $metaDesc : null,
                            ':cover'    => $coverPath,
                            ':status'   => $status,
                            ':featured' => $isFeatured,
                            ':sched'    => $scheduledSql,
                            ':pub'      => $publishedSql,
                            ':id'       => $draftPostId,
                            ':uid'      => $userId,
                        ]);
                        $newPostId = $draftPostId;
                        $updatedExisting = true;
                    }
                }

                if (!$updatedExisting) {
                    $slug = generateUniquePostSlug($pdo, $title);
                    $stmt = $pdo->prepare(
                        'INSERT INTO posts (user_id, category_id, title, slug, content, excerpt, seo_title, meta_description, cover_image, status, is_featured, scheduled_at, published_at)
                         VALUES (:uid, :cat, :title, :slug, :content, :excerpt, :seo_t, :meta_d, :cover, :status, :featured, :sched, :pub)'
                    );
                    $stmt->execute([
                        ':uid'      => $userId,
                        ':cat'      => $parsedCatId,
                        ':title'    => $title,
                        ':slug'     => $slug,
                        ':content'  => $content,
                        ':excerpt'  => $excerpt !== '' ? $excerpt : null,
                        ':seo_t'    => $seoTitle !== '' ? $seoTitle : null,
                        ':meta_d'   => $metaDesc !== '' ? $metaDesc : null,
                        ':cover'    => $coverPath,
                        ':status'   => $status,
                        ':featured' => $isFeatured,
                        ':sched'    => $scheduledSql,
                        ':pub'      => $publishedSql,
                    ]);
                    $newPostId = (int) $pdo->lastInsertId();
                }

                syncPostTags($pdo, $newPostId, parseTagInput($tagsRaw));

                // Notify followers when published immediately
                if ($status === 'published') {
                    $fStmt = $pdo->prepare('SELECT follower_id FROM user_follows WHERE author_id = :aid');
                    $fStmt->execute([':aid' => $userId]);
                    foreach ($fStmt->fetchAll(PDO::FETCH_COLUMN) as $fid) {
                        createNotification(
                            $pdo,
                            (int) $fid,
                            $userId,
                            'followed_post',
                            ($_SESSION['username'] ?? 'An author') . ' published "' . $title . '".',
                            'view_post.php?id=' . $newPostId,
                            'post',
                            $newPostId
                        );
                    }
                }

                $pdo->commit();

                if ($status === 'draft') {
                    setFlash('success', 'Draft saved. Only you can view it until published.');
                } elseif ($status === 'scheduled') {
                    setFlash('success', 'Post scheduled for ' . formatDate((string) $scheduledSql, true) . '.');
                } else {
                    setFlash('success', 'Your blog post has been published!');
                }
                redirect('view_post.php?id=' . $newPostId);
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($coverPath !== null) {
                    deleteUploadedFile($coverPath);
                }
                throw $e;
            }
        }
    }
}

$pageTitle  = 'Create Post';
$activePage = 'create';
require_once __DIR__ . '/includes/header.php';
?>

<section class="page-shell">
    <div class="container narrow-container">
        <a href="dashboard.php" class="breadcrumb">&larr; Back to Dashboard</a>

        <div class="editor-card">
            <div class="editor-header editor-header-flex">
                <div>
                    <h1>Write a New Blog Post</h1>
                    <p>Drafts autosave every 15 seconds while you write. Use Preview before publishing.</p>
                </div>
                <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                    <span class="autosave-status" id="autosaveStatus" aria-live="polite">Autosave ready</span>
                    <div class="editor-mode-tabs" role="tablist" aria-label="Editor view mode">
                        <button type="button" class="mode-tab active" data-editor-mode="write" role="tab" aria-selected="true">Write</button>
                        <button type="button" class="mode-tab" data-editor-mode="preview" role="tab" aria-selected="false">Preview</button>
                    </div>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error" style="margin-bottom: 22px;" role="alert">
                    <div class="alert-text">
                        <strong>Could not save your post:</strong>
                        <ul class="alert-list">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            <?php endif; ?>

            <form action="create_post.php" method="POST" enctype="multipart/form-data" class="form-stack" id="postEditorForm" data-autosave="true" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="autosave_post_id" id="autosavePostId" value="<?= $draftPostId > 0 ? $draftPostId : '' ?>">
                <input type="hidden" name="client_updated_at" id="clientUpdatedAt" value="">

                <div id="editorWritePane" class="form-stack">
                    <div class="form-group">
                        <div class="form-label-row">
                            <label for="postTitle" class="form-label">Post Title <span class="required">*</span></label>
                            <span class="form-hint" id="titleCharCount">0 / 200</span>
                        </div>
                        <input type="text" id="postTitle" name="title" class="form-control" value="<?= e($title) ?>" placeholder="Give your article a clear, engaging title..." minlength="3" maxlength="200" data-char-target="titleCharCount" required>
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
                            <input type="text" id="postTags" name="tags" class="form-control" value="<?= e($tagsRaw) ?>" placeholder="e.g., php, mysql, web-dev" maxlength="240">
                            <div class="tag-preview-list" id="tagPreviewList" aria-live="polite"></div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="coverImageInput" class="form-label">Cover Image <span class="form-hint">(optional, JPG/PNG/WebP/GIF, max 5 MB)</span></label>
                        <?php if (uploadsEnabled()): ?>
                            <div class="cover-upload-box">
                                <div id="coverPreviewWrap" class="cover-preview-wrap" hidden></div>
                                <input type="file" id="coverImageInput" name="cover_image" class="form-control form-control-file" accept="image/jpeg,image/png,image/webp,image/gif" data-image-preview="coverPreviewWrap" data-preview-type="cover">
                            </div>
                        <?php else: ?>
                            <div class="cover-upload-box">
                                <span class="form-hint">Cover image uploads are temporarily disabled on this deployment until external storage is configured. You can still write and publish posts normally.</span>
                            </div>
                        <?php endif; ?>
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
                                <button type="button" class="toolbar-btn" data-cmd="bold" title="Bold (Ctrl+B)"><strong>B</strong></button>
                                <button type="button" class="toolbar-btn" data-cmd="italic" title="Italic (Ctrl+I)"><em>I</em></button>
                                <button type="button" class="toolbar-btn" data-cmd="underline" title="Underline (Ctrl+U)"><u>U</u></button>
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
                            <div id="richEditor" class="rich-editor-area" contenteditable="true" data-placeholder="Start writing your blog post here..." role="textbox" aria-multiline="true"><?= $content ?></div>
                        </div>
                        <textarea id="postContent" name="content" class="sr-only" tabindex="-1"><?= e($content) ?></textarea>
                    </div>

                    <div class="form-group">
                        <div class="form-label-row">
                            <label for="postExcerpt" class="form-label">Custom Excerpt <span class="form-hint">(optional)</span></label>
                            <span class="form-hint" id="excerptCharCount">0 / 500</span>
                        </div>
                        <textarea id="postExcerpt" name="excerpt" class="form-control" style="min-height:80px;" maxlength="500" placeholder="Short summary shown on cards, RSS feed, and search results..." data-char-target="excerptCharCount"><?= e($excerpt) ?></textarea>
                    </div>

                    <!-- SEO & Scheduling Collapsible Details -->
                    <details class="advanced-details">
                        <summary>SEO Settings &amp; Scheduled Publishing</summary>
                        <div class="form-stack" style="margin-top:16px;">
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="seoTitle" class="form-label">SEO Title <span class="form-hint">(optional)</span></label>
                                    <input type="text" id="seoTitle" name="seo_title" class="form-control" value="<?= e($seoTitle) ?>" maxlength="200" placeholder="Defaults to post title">
                                </div>
                                <div class="form-group">
                                    <label for="scheduledAt" class="form-label">Schedule Publication <span class="form-hint">(future date/time; manual publish on free hosting)</span></label>
                                    <input type="datetime-local" id="scheduledAt" name="scheduled_at" class="form-control" value="<?= e($scheduledAt) ?>">
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="metaDescription" class="form-label">Meta Description <span class="form-hint">(max 320 chars)</span></label>
                                <textarea id="metaDescription" name="meta_description" class="form-control" style="min-height:74px;" maxlength="320" placeholder="Concise description for search engines and Open Graph previews..."><?= e($metaDesc) ?></textarea>
                            </div>
                        </div>
                    </details>

                    <label class="checkbox-card">
                        <input type="checkbox" name="is_featured" value="1"<?= $isFeatured ? ' checked' : '' ?>>
                        <span>
                            <strong>Mark as Featured Post</strong>
                            <small>Highlights this article in Featured Stories on the homepage once published.</small>
                        </span>
                    </label>
                </div>

                <!-- Live Preview Pane -->
                <div id="editorPreviewPane" class="preview-pane" hidden>
                    <div class="preview-banner">Preview Mode — This is how your article will appear to readers.</div>
                    <div id="previewCover" class="preview-cover-slot"></div>
                    <div class="article-meta-pills" id="previewMeta"></div>
                    <h2 class="article-title" id="previewTitle">Untitled post</h2>
                    <div class="article-body" id="previewBody"></div>
                    <div class="post-card-tags" id="previewTags" style="margin-top: 20px;"></div>
                </div>

                <div class="editor-actions editor-actions-split">
                    <a href="dashboard.php" class="btn btn-outline">Cancel</a>
                    <div class="editor-submit-group">
                        <button type="submit" name="save_action" value="draft" class="btn btn-outline">Save Draft</button>
                        <button type="submit" name="save_action" value="schedule" class="btn btn-outline">Schedule</button>
                        <button type="submit" name="save_action" value="publish" class="btn btn-primary btn-lg">Publish Post</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
