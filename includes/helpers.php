<?php
/**
 * BlueInk Blog Platform — Upgrade Helpers
 *
 * Includes:
 * - Rich text HTML allowlist sanitizer (XSS-safe via DOMDocument)
 * - Safe image upload & deletion (avatars and post cover images)
 * - URL slug generator
 * - Categories & Tags helpers
 * - Avatar & Post card rendering helpers
 * - Related posts & nested comment tree helpers
 */

declare(strict_types=1);

/**
 * Convert a string into a URL-friendly slug.
 */
function slugify(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'item';
}

/**
 * Render an avatar (uploaded image if valid on disk, else crisp initials circle).
 */
function renderAvatar(string $username, ?string $avatarPath = null, string $sizeClass = 'avatar-sm'): string
{
    if (isSafeUploadPath($avatarPath)) {
        $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $avatarPath);
        if (is_file($fullPath)) {
            return '<img src="' . e($avatarPath) . '" alt="' . e($username) . '" class="avatar avatar-img ' . e($sizeClass) . '">';
        }
    }

    return '<span class="avatar ' . e($sizeClass) . '" aria-hidden="true">' . e(getInitials($username)) . '</span>';
}

/**
 * Verify a stored relative upload path stays safely inside uploads/.
 */
function isSafeUploadPath(?string $path): bool
{
    if ($path === null || $path === '') {
        return false;
    }

    if (strpos($path, '..') !== false || strpos($path, '\\') !== false) {
        return false;
    }

    return (bool) preg_match('#^uploads/(avatars|covers)/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp|gif)$#', $path);
}

/**
 * Delete a previously uploaded image safely from disk.
 */
function deleteUploadedFile(?string $relativePath): void
{
    if (!isSafeUploadPath($relativePath)) {
        return;
    }

    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

/**
 * Check whether local image uploads are enabled (env UPLOADS_ENABLED).
 * Defaults to true locally (XAMPP); set UPLOADS_ENABLED=0 on ephemeral free hosts.
 */
function uploadsEnabled(): bool
{
    $raw = getenv('UPLOADS_ENABLED');
    if ($raw === false || trim($raw) === '') {
        return true;
    }

    $normalized = strtolower(trim($raw));
    return !in_array($normalized, ['0', 'false', 'off', 'no'], true);
}

/**
 * Handle an image upload securely (checks size, MIME via finfo, and getimagesize).
 *
 * @return array{ok: bool, path: ?string, error: ?string}
 */
function handleImageUpload(string $fieldName, string $subDir, int $maxBytes): array
{
    if (!isset($_FILES[$fieldName]) || !is_array($_FILES[$fieldName])) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }

    $file = $_FILES[$fieldName];
    $errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($errorCode === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }

    if (!uploadsEnabled()) {
        return [
            'ok'    => false,
            'path'  => null,
            'error' => 'Image uploads are temporarily disabled on this deployment until external storage is configured.',
        ];
    }

    if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
        return ['ok' => false, 'path' => null, 'error' => 'Uploaded image is too large.'];
    }

    if ($errorCode !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Image upload failed. Please try again.'];
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    $fileSize = (int) ($file['size'] ?? 0);

    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        $mb = round($maxBytes / (1024 * 1024), 1);
        return ['ok' => false, 'path' => null, 'error' => "Image must be smaller than {$mb} MB."];
    }

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'path' => null, 'error' => 'Invalid upload source.'];
    }

    $allowedMime = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpName);

    if (!is_string($mime) || !isset($allowedMime[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Only JPG, PNG, WebP, and GIF images are allowed.'];
    }

    if (@getimagesize($tmpName) === false) {
        return ['ok' => false, 'path' => null, 'error' => 'The uploaded file is not a valid image.'];
    }

    if (!in_array($subDir, ['avatars', 'covers'], true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Invalid upload destination.'];
    }

    $targetDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . $subDir;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Could not create upload directory.'];
    }

    $filename = $subDir . '_' . bin2hex(random_bytes(12)) . '.' . $allowedMime[$mime];
    $destination = $targetDir . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpName, $destination)) {
        return ['ok' => false, 'path' => null, 'error' => 'Failed to save uploaded image.'];
    }

    return [
        'ok'    => true,
        'path'  => 'uploads/' . $subDir . '/' . $filename,
        'error' => null,
    ];
}

/**
 * Sanitize rich text HTML using a strict DOMDocument allowlist.
 * Blocks scripts, iframes, event handlers, inline styles, and unsafe link schemes.
 */
function sanitizeRichHtml(string $dirtyHtml): string
{
    $normalized = trim(normalizeNewlines($dirtyHtml));
    if ($normalized === '') {
        return '';
    }

    // If user submitted plain text with no HTML tags, format safely into paragraphs
    if (strip_tags($normalized) === $normalized) {
        return formatArticleBody($normalized);
    }

    $allowedTags = [
        'p', 'br', 'h2', 'h3', 'h4',
        'strong', 'b', 'em', 'i', 'u',
        'ul', 'ol', 'li', 'blockquote',
        'a', 'code', 'pre',
    ];

    $dropWithContent = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'noscript', 'template'];

    $dom = new DOMDocument('1.0', 'UTF-8');
    $prevErrors = libxml_use_internal_errors(true);

    $wrapped = '<?xml encoding="utf-8" ?><div id="__blueink_root__">' . $normalized . '</div>';
    $dom->loadHTML($wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($prevErrors);

    $root = null;
    foreach ($dom->getElementsByTagName('div') as $div) {
        if ($div->getAttribute('id') === '__blueink_root__') {
            $root = $div;
            break;
        }
    }

    if (!$root) {
        return formatArticleBody(strip_tags($normalized));
    }

    $cleanNode = static function (DOMNode $node) use (&$cleanNode, $dom, $allowedTags, $dropWithContent): void {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMComment) {
                $node->removeChild($child);
                continue;
            }

            if (!($child instanceof DOMElement)) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, $dropWithContent, true)) {
                $node->removeChild($child);
                continue;
            }

            // Recurse first so nested disallowed elements are also cleaned
            $cleanNode($child);

            if (!in_array($tag, $allowedTags, true)) {
                // Unwrap unknown/container tag while keeping safe inner nodes
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            // Strip all attributes except safe href on <a>
            $attrs = [];
            if ($child->hasAttributes()) {
                foreach ($child->attributes as $attr) {
                    $attrs[] = $attr->name;
                }
            }

            $safeHref = null;
            if ($tag === 'a' && $child->hasAttribute('href')) {
                $rawHref = trim($child->getAttribute('href'));
                if (preg_match('#^(https?://|mailto:)#i', $rawHref)) {
                    $safeHref = $rawHref;
                }
            }

            foreach ($attrs as $attrName) {
                $child->removeAttribute($attrName);
            }

            if ($tag === 'a') {
                if ($safeHref !== null) {
                    $child->setAttribute('href', $safeHref);
                    if (stripos($safeHref, 'http') === 0) {
                        $child->setAttribute('target', '_blank');
                        $child->setAttribute('rel', 'noopener noreferrer');
                    }
                } else {
                    // Unwrap unsafe link (e.g., javascript:...)
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                }
            }
        }
    };

    $cleanNode($root);

    $output = '';
    foreach ($root->childNodes as $child) {
        $output .= $dom->saveHTML($child);
    }

    return trim($output);
}

/**
 * Render article HTML safely (handles both legacy plain-text and rich HTML posts).
 */
function renderArticleContent(string $content): string
{
    return sanitizeRichHtml($content);
}

/**
 * Convert HTML/rich post content to plain text for accurate excerpts and word counts.
 */
function htmlToPlainText(string $content): string
{
    $spaced = preg_replace('/<\/(p|h2|h3|h4|li|blockquote|pre)>/i', ' ', $content) ?? $content;
    $spaced = preg_replace('/<br\s*\/?>/i', ' ', $spaced) ?? $spaced;
    $stripped = strip_tags($spaced);
    $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/', ' ', $decoded) ?? '');
}

/**
 * Create a clean plain-text excerpt from rich HTML or plain text.
 */
function makeRichExcerpt(string $content, int $maxLength = 145): string
{
    return makeExcerpt(htmlToPlainText($content), $maxLength);
}

/**
 * Estimate reading time from rich HTML or plain text.
 */
function estimateRichReadingTime(string $content): string
{
    return estimateReadingTime(htmlToPlainText($content));
}

/**
 * Fetch all categories along with published post counts.
 *
 * @return array<int, array<string, mixed>>
 */
function getCategoriesWithCounts(PDO $pdo): array
{
    $stmt = $pdo->query(
        "SELECT
            c.id,
            c.name,
            c.slug,
            c.description,
            COUNT(p.id) AS post_count
         FROM categories c
         LEFT JOIN posts p ON p.category_id = c.id AND p.status = 'published'
         GROUP BY c.id, c.name, c.slug, c.description
         ORDER BY c.name ASC"
    );
    return $stmt->fetchAll();
}

/**
 * Fetch all tags attached to a list of post IDs in one query.
 *
 * @param array<int, int> $postIds
 * @return array<int, array<int, array{id: int, name: string, slug: string}>>
 */
function getTagsForPosts(PDO $pdo, array $postIds): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $postIds), static fn(int $id): bool => $id > 0)));
    if (empty($ids)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT pt.post_id, t.id, t.name, t.slug
         FROM post_tags pt
         INNER JOIN tags t ON t.id = pt.tag_id
         WHERE pt.post_id IN ({$placeholders})
         ORDER BY t.name ASC"
    );
    $stmt->execute($ids);

    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $grouped[(int) $row['post_id']][] = [
            'id'   => (int) $row['id'],
            'name' => (string) $row['name'],
            'slug' => (string) $row['slug'],
        ];
    }

    return $grouped;
}

/**
 * Parse a comma-separated tags input string into unique clean tag names (max 8).
 *
 * @return array<int, string>
 */
function parseTagInput(string $rawTags, int $maxTags = 8): array
{
    $parts = explode(',', $rawTags);
    $seen = [];
    $result = [];

    foreach ($parts as $part) {
        $clean = trim(preg_replace('/\s+/', ' ', $part) ?? '');
        $clean = trim($clean, '#');
        if ($clean === '' || textLength($clean) < 2) {
            continue;
        }
        if (textLength($clean) > 40) {
            $clean = textSubstr($clean, 0, 40);
        }
        $slug = slugify($clean);
        if (isset($seen[$slug])) {
            continue;
        }
        $seen[$slug] = true;
        $result[] = $clean;
        if (count($result) >= $maxTags) {
            break;
        }
    }

    return $result;
}

/**
 * Sync tags for a given post inside the database.
 *
 * @param array<int, string> $tagNames
 */
function syncPostTags(PDO $pdo, int $postId, array $tagNames): void
{
    $delStmt = $pdo->prepare('DELETE FROM post_tags WHERE post_id = :post_id');
    $delStmt->execute([':post_id' => $postId]);

    if (empty($tagNames)) {
        return;
    }

    $findStmt = $pdo->prepare('SELECT id FROM tags WHERE slug = :slug LIMIT 1');
    $insertTagStmt = $pdo->prepare('INSERT INTO tags (name, slug) VALUES (:name, :slug)');
    $linkStmt = $pdo->prepare('INSERT IGNORE INTO post_tags (post_id, tag_id) VALUES (:post_id, :tag_id)');

    foreach ($tagNames as $name) {
        $slug = slugify($name);
        $findStmt->execute([':slug' => $slug]);
        $tagId = $findStmt->fetchColumn();

        if (!$tagId) {
            try {
                $insertTagStmt->execute([':name' => $name, ':slug' => $slug]);
                $tagId = (int) $pdo->lastInsertId();
            } catch (PDOException $e) {
                $findStmt->execute([':slug' => $slug]);
                $tagId = (int) $findStmt->fetchColumn();
            }
        } else {
            $tagId = (int) $tagId;
        }

        if ($tagId > 0) {
            $linkStmt->execute([':post_id' => $postId, ':tag_id' => $tagId]);
        }
    }
}

/**
 * Fetch related published posts based on matching category and/or shared tags.
 *
 * @return array<int, array<string, mixed>>
 */
function getRelatedPosts(PDO $pdo, int $postId, ?int $categoryId, int $limit = 3): array
{
    $stmt = $pdo->prepare(
        "SELECT id, title, content, cover_image, created_at, views, username, avatar, category_name, category_slug, relevance_score
         FROM (
             SELECT
                 p.id,
                 p.title,
                 p.content,
                 p.cover_image,
                 p.created_at,
                 p.views,
                 u.username,
                 u.avatar,
                 c.name AS category_name,
                 c.slug AS category_slug,
                 (
                     CASE WHEN :cat_match_id IS NOT NULL AND p.category_id = :cat_match_eq THEN 2 ELSE 0 END
                     + (
                         SELECT COUNT(*)
                         FROM post_tags pt1
                         INNER JOIN post_tags pt2 ON pt2.tag_id = pt1.tag_id
                         WHERE pt1.post_id = p.id AND pt2.post_id = :post_id_tags
                     ) * 3
                 ) AS relevance_score
             FROM posts p
             INNER JOIN users u ON u.id = p.user_id
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.status = 'published'
               AND p.id <> :post_id_exclude
         ) AS related_candidates
         WHERE related_candidates.relevance_score > 0
         ORDER BY related_candidates.relevance_score DESC, related_candidates.created_at DESC
         LIMIT :limit"
    );

    $stmt->bindValue(':cat_match_id', $categoryId, $categoryId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':cat_match_eq', $categoryId, $categoryId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt->bindValue(':post_id_tags', $postId, PDO::PARAM_INT);
    $stmt->bindValue(':post_id_exclude', $postId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return $stmt->fetchAll();
}

/**
 * Group flat comment rows into a nested tree keyed by parent_id.
 *
 * @param array<int, array<string, mixed>> $comments
 * @return array<int, array<int, array<string, mixed>>>
 */
function buildCommentTree(array $comments): array
{
    $tree = [];
    $validIds = [];

    foreach ($comments as $comment) {
        $validIds[(int) $comment['id']] = true;
    }

    foreach ($comments as $comment) {
        $parentId = isset($comment['parent_id']) && $comment['parent_id'] !== null
            ? (int) $comment['parent_id']
            : 0;

        // If parent is somehow missing, promote to root cleanly
        if ($parentId > 0 && !isset($validIds[$parentId])) {
            $parentId = 0;
        }

        $tree[$parentId][] = $comment;
    }

    return $tree;
}

/**
 * Recursively render nested comments and replies with edit, delete, reply, and moderation controls.
 *
 * @param array<int, array<int, array<string, mixed>>> $tree
 */
function renderCommentBranch(
    array $tree,
    int $parentId,
    int $postId,
    int $postAuthorId,
    ?int $currentUserId,
    int $depth = 0
): void {
    if (empty($tree[$parentId])) {
        return;
    }

    $maxReplyDepth = 3;

    foreach ($tree[$parentId] as $comment) {
        $commentId   = (int) $comment['id'];
        $commentUid  = (int) $comment['user_id'];
        $isPostOwner = $currentUserId !== null && $currentUserId === $postAuthorId;
        $isCommenter = $currentUserId !== null && $currentUserId === $commentUid;
        $isAdminUser = function_exists('isAdmin') && isAdmin();
        $isAuthorTag = $commentUid === $postAuthorId;
        $isHidden    = ($comment['status'] ?? 'visible') === 'hidden';
        $canEdit     = $isCommenter || $isAdminUser;
        $canDelete   = $isCommenter || $isPostOwner || $isAdminUser;
        $isModerated = !$isCommenter && ($isPostOwner || $isAdminUser);
        $isEdited    = !empty($comment['updated_at']);
        $nestClass   = $depth > 0 ? ' comment-reply' : '';
        if ($isHidden) {
            $nestClass .= ' comment-is-hidden';
        }
        ?>
        <div class="comment-item<?= $nestClass ?>" id="comment-<?= $commentId ?>">
            <?= renderAvatar((string) $comment['username'], $comment['avatar'] ?? null, $depth > 0 ? 'avatar-sm' : 'avatar-md') ?>
            <div class="comment-content">
                <div class="comment-meta">
                    <span class="comment-author"><?= e((string) $comment['username']) ?></span>
                    <?php if ($isAuthorTag): ?>
                        <span class="author-tag">Author</span>
                    <?php endif; ?>
                    <?php if ($isHidden): ?>
                        <span class="status-pill status-draft">Hidden by Mod</span>
                    <?php endif; ?>
                    <span class="comment-date">
                        <?= e(formatDate((string) $comment['created_at'], true)) ?>
                        <?php if ($isEdited): ?>
                            <span class="edited-label">(edited)</span>
                        <?php endif; ?>
                    </span>
                </div>

                <div class="comment-text" id="commentBody-<?= $commentId ?>"><?= nl2br(e((string) $comment['comment']), false) ?></div>

                <?php if ($currentUserId !== null): ?>
                    <div class="comment-actions">
                        <button
                            type="button"
                            class="comment-action-btn"
                            data-toggle-panel="replyForm-<?= $commentId ?>"
                        >Reply</button>

                        <?php if ($canEdit): ?>
                            <button
                                type="button"
                                class="comment-action-btn"
                                data-toggle-panel="editForm-<?= $commentId ?>"
                            >Edit</button>
                        <?php endif; ?>

                        <?php if ($canDelete): ?>
                            <form
                                action="comment_action.php"
                                method="POST"
                                class="inline-form"
                                data-confirm-delete
                                data-confirm-title="<?= $isModerated ? 'Remove this comment?' : 'Delete your comment?' ?>"
                                data-post-title="<?= $isModerated ? 'this comment by ' . e((string) $comment['username']) : 'your comment' ?>"
                                data-confirm-label="Yes, Delete"
                                data-confirm-body="<?= $isModerated ? 'As a moderator, you are removing this comment. Any replies under it will also be removed.' : 'This comment and any replies under it will be permanently deleted.' ?>"
                            >
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="post_id" value="<?= $postId ?>">
                                <input type="hidden" name="comment_id" value="<?= $commentId ?>">
                                <button type="submit" class="comment-action-btn comment-action-danger">
                                    <?= $isModerated ? 'Remove (Mod)' : 'Delete' ?>
                                </button>
                            </form>
                        <?php endif; ?>

                        <?php if (!$isCommenter): ?>
                            <button type="button" class="comment-action-btn" data-toggle-panel="reportCommentForm-<?= $commentId ?>">Report</button>
                        <?php endif; ?>
                    </div>

                    <?php if (!$isCommenter): ?>
                        <form action="engage_action.php" method="POST" id="reportCommentForm-<?= $commentId ?>" class="inline-comment-form" hidden>
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="report">
                            <input type="hidden" name="target_type" value="comment">
                            <input type="hidden" name="target_id" value="<?= $commentId ?>">
                            <input type="hidden" name="return_url" value="view_post.php?id=<?= $postId ?>#comment-<?= $commentId ?>">
                            <div class="form-grid-2">
                                <select name="reason" class="form-control" required>
                                    <option value="spam">Spam</option>
                                    <option value="harassment">Harassment</option>
                                    <option value="inappropriate">Inappropriate Content</option>
                                    <option value="misinformation">Misinformation</option>
                                    <option value="other">Other</option>
                                </select>
                                <input type="text" name="details" class="form-control" maxlength="1000" placeholder="Optional details...">
                            </div>
                            <div class="inline-comment-actions">
                                <button type="button" class="btn btn-ghost btn-sm" data-close-panel="reportCommentForm-<?= $commentId ?>">Cancel</button>
                                <button type="submit" class="btn btn-danger btn-sm">Submit Report</button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <!-- Inline Reply Form -->
                    <form
                        action="comment_action.php"
                        method="POST"
                        class="inline-comment-form"
                        id="replyForm-<?= $commentId ?>"
                        hidden
                    >
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="reply">
                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                        <input type="hidden" name="parent_id" value="<?= $commentId ?>">
                        <textarea
                            name="comment"
                            class="form-control comment-reply-textarea"
                            rows="2"
                            maxlength="2000"
                            placeholder="Write a reply to <?= e((string) $comment['username']) ?>..."
                            required
                        ></textarea>
                        <div class="inline-comment-actions">
                            <button type="button" class="btn btn-ghost btn-sm" data-close-panel="replyForm-<?= $commentId ?>">Cancel</button>
                            <button type="submit" class="btn btn-primary btn-sm">Post Reply</button>
                        </div>
                    </form>

                    <?php if ($canEdit): ?>
                        <!-- Inline Edit Form -->
                        <form
                            action="comment_action.php"
                            method="POST"
                            class="inline-comment-form"
                            id="editForm-<?= $commentId ?>"
                            hidden
                        >
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="edit">
                            <input type="hidden" name="post_id" value="<?= $postId ?>">
                            <input type="hidden" name="comment_id" value="<?= $commentId ?>">
                            <textarea
                                name="comment"
                                class="form-control comment-reply-textarea"
                                rows="3"
                                maxlength="2000"
                                required
                            ><?= e((string) $comment['comment']) ?></textarea>
                            <div class="inline-comment-actions">
                                <button type="button" class="btn btn-ghost btn-sm" data-close-panel="editForm-<?= $commentId ?>">Cancel</button>
                                <button type="submit" class="btn btn-primary btn-sm">Save Edit</button>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if (!empty($tree[$commentId])): ?>
                    <div class="comment-children<?= $depth >= $maxReplyDepth ? ' comment-children-flat' : '' ?>">
                        <?php renderCommentBranch($tree, $commentId, $postId, $postAuthorId, $currentUserId, $depth + 1); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
}

/**
 * Render a modern post card with optional cover image, category badge, tags, views, and comments.
 *
 * @param array<string, mixed> $post
 * @param array<int, array{id: int, name: string, slug: string}> $tags
 */
function renderPostCard(array $post, array $tags = [], bool $featuredBadge = false): void
{
    $postId = (int) $post['id'];
    $hasCover = isSafeUploadPath($post['cover_image'] ?? null)
        && is_file(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $post['cover_image']));
    ?>
    <article class="post-card">
        <a href="view_post.php?id=<?= $postId ?>" class="post-card-cover-link" tabindex="-1" aria-hidden="true">
            <?php if ($hasCover): ?>
                <img src="<?= e((string) $post['cover_image']) ?>" alt="" class="post-card-cover" loading="lazy">
            <?php else: ?>
                <div class="post-card-cover post-card-cover-fallback">
                    <span class="fallback-monogram"><?= e(strtoupper(textSubstr((string) ($post['category_name'] ?? 'BlueInk'), 0, 2))) ?></span>
                </div>
            <?php endif; ?>
            <?php if ($featuredBadge || !empty($post['is_featured'])): ?>
                <span class="cover-featured-badge">Featured</span>
            <?php endif; ?>
        </a>

        <div class="post-card-body">
            <div class="post-card-meta-top">
                <?php if (!empty($post['category_slug']) && !empty($post['category_name'])): ?>
                    <a href="index.php?category=<?= e((string) $post['category_slug']) ?>" class="category-pill">
                        <?= e((string) $post['category_name']) ?>
                    </a>
                <?php else: ?>
                    <span class="meta-pill"><?= e(estimateRichReadingTime((string) $post['content'])) ?></span>
                <?php endif; ?>
                <span class="meta-date"><?= e(formatDate((string) $post['created_at'])) ?></span>
            </div>

            <h3 class="post-card-title">
                <a href="view_post.php?id=<?= $postId ?>"><?= e((string) $post['title']) ?></a>
            </h3>

            <p class="post-card-excerpt">
                <?= e(makeRichExcerpt((string) $post['content'], 135)) ?>
            </p>

            <?php if (!empty($tags)): ?>
                <div class="post-card-tags">
                    <?php foreach (array_slice($tags, 0, 3) as $tag): ?>
                        <a href="index.php?tag=<?= e($tag['slug']) ?>" class="tag-chip">#<?= e($tag['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="post-card-footer">
                <div class="post-author">
                    <?= renderAvatar((string) $post['username'], $post['avatar'] ?? null, 'avatar-sm') ?>
                    <div class="post-author-info">
                        <span class="post-author-name"><?= e((string) $post['username']) ?></span>
                        <span class="post-author-date"><?= e(estimateRichReadingTime((string) $post['content'])) ?></span>
                    </div>
                </div>
                <div class="post-metrics">
                    <?php if (isset($post['views'])): ?>
                        <span class="metric-item" title="Views">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <?= (int) $post['views'] ?>
                        </span>
                    <?php endif; ?>
                    <span class="metric-item" title="Comments">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
                        <?= (int) ($post['comment_count'] ?? 0) ?>
                    </span>
                </div>
            </div>
        </div>
    </article>
    <?php
}
