<?php
/**
 * View Single Blog Post — Reader Experience
 * Features: SEO/Open Graph meta, canonical URL, reading progress bar,
 * Likes, Bookmarks, Follow Author, Share / Copy Link, Report Post/Comment,
 * session-deduplicated views + daily analytics stats, nested comments & moderation.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();
if (isLoggedIn()) {
    syncSessionUser($pdo);
}

$rawId  = $_SERVER['REQUEST_METHOD'] === 'POST' ? ($_POST['post_id'] ?? $_GET['id'] ?? null) : ($_GET['id'] ?? null);
$postId = filter_var($rawId, FILTER_VALIDATE_INT);

if (!$postId || $postId <= 0) {
    http_response_code(404);
    $pageTitle = 'Post Not Found';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="page-shell"><div class="container"><div class="status-card"><span class="status-code">404 Not Found</span><h1>Article not found</h1><p>We could not find the blog post you are looking for.</p><div class="status-actions"><a href="index.php" class="btn btn-primary">Back to Homepage</a></div></div></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$postStmt = $pdo->prepare(
    'SELECT
        p.id, p.user_id, p.category_id, p.title, p.slug, p.content, p.excerpt,
        p.seo_title, p.meta_description, p.cover_image, p.status, p.is_featured,
        p.scheduled_at, p.published_at, p.views, p.created_at, p.updated_at,
        u.username, u.avatar, u.bio,
        c.name AS category_name, c.slug AS category_slug
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.id = :id
     LIMIT 1'
);
$postStmt->execute([':id' => $postId]);
$post = $postStmt->fetch();

$currentUid = currentUserId();
$isOwner    = $post && $currentUid !== null && $currentUid === (int) $post['user_id'];
$adminUser  = isAdmin();

// Hide missing posts, drafts, and future scheduled posts from public visitors
if (!$post || ($post['status'] !== 'published' && !$isOwner && !$adminUser)) {
    http_response_code(404);
    $pageTitle = 'Post Not Found';
    require_once __DIR__ . '/includes/header.php';
    echo '<section class="page-shell"><div class="container"><div class="status-card"><span class="status-code">404 Not Found</span><h1>Article not found</h1><p>This blog post may be unpublished, scheduled, or deleted.</p><div class="status-actions"><a href="index.php" class="btn btn-primary">Browse All Articles</a></div></div></div></section>';
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

// Unique view counting (once per PHP session per post) + daily stats table
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $post['status'] === 'published') {
    if (!isset($_SESSION['viewed_posts']) || !is_array($_SESSION['viewed_posts'])) {
        $_SESSION['viewed_posts'] = [];
    }
    if (empty($_SESSION['viewed_posts'][$postId])) {
        $pdo->prepare('UPDATE posts SET views = views + 1 WHERE id = :id')->execute([':id' => $postId]);
        $pdo->prepare(
            'INSERT INTO post_daily_stats (post_id, stat_date, views)
             VALUES (:pid, CURDATE(), 1)
             ON DUPLICATE KEY UPDATE views = views + 1'
        )->execute([':pid' => $postId]);
        $_SESSION['viewed_posts'][$postId] = true;
        $post['views'] = (int) $post['views'] + 1;
    }

    // Track reading history for authenticated reader
    if ($currentUid !== null) {
        $pdo->prepare(
            'INSERT INTO reading_history (user_id, post_id, progress_percent, last_read_at)
             VALUES (:uid, :pid, 10, NOW())
             ON DUPLICATE KEY UPDATE last_read_at = NOW()'
        )->execute([':uid' => $currentUid, ':pid' => $postId]);
    }
}

$commentsEnabled = getSetting($pdo, 'allow_comments', '1') === '1';
$commentErrors   = [];
$commentText     = '';

// Top-level comment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isLoggedIn()) {
        setFlash('warning', 'Please log in to post a comment.');
        redirect('login.php');
    }
    if (isSuspended()) {
        $commentErrors[] = 'Your account is suspended and cannot post comments.';
    } elseif (!$commentsEnabled && !$adminUser) {
        $commentErrors[] = 'Comments are currently disabled by the administrator.';
    } elseif (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        $commentErrors[] = 'Your session expired or the request was invalid. Please try again.';
    } elseif (!checkRateLimit($pdo, 'comment', (string) $currentUid, 10, 60)) {
        $commentErrors[] = 'You are posting comments too quickly. Please wait a minute.';
    } else {
        $commentText = trim(normalizeNewlines(postString('comment')));

        if ($commentText === '') {
            $commentErrors[] = 'Please write a comment before submitting.';
        } elseif (textLength($commentText) < 2) {
            $commentErrors[] = 'Comment must be at least 2 characters long.';
        } elseif (textLength($commentText) > 2000) {
            $commentErrors[] = 'Comment must be 2,000 characters or fewer.';
        }

        if (empty($commentErrors)) {
            $insertCommentStmt = $pdo->prepare(
                'INSERT INTO comments (post_id, user_id, comment) VALUES (:post_id, :user_id, :comment)'
            );
            $insertCommentStmt->execute([
                ':post_id' => $postId,
                ':user_id' => $currentUid,
                ':comment' => $commentText,
            ]);
            $newCid = (int) $pdo->lastInsertId();

            createNotification(
                $pdo,
                (int) $post['user_id'],
                $currentUid,
                'post_comment',
                ($_SESSION['username'] ?? 'Someone') . ' commented on your post "' . $post['title'] . '".',
                'view_post.php?id=' . $postId . '#comment-' . $newCid,
                'comment',
                $newCid
            );

            setFlash('success', 'Your comment has been posted!');
            redirect('view_post.php?id=' . $postId . '#comment-' . $newCid);
        }
    }
}

// Engagement metrics & current user state
$likeCountStmt = $pdo->prepare('SELECT COUNT(*) FROM post_likes WHERE post_id = :pid');
$likeCountStmt->execute([':pid' => $postId]);
$likeCount = (int) $likeCountStmt->fetchColumn();

$followerCountStmt = $pdo->prepare('SELECT COUNT(*) FROM user_follows WHERE author_id = :aid');
$followerCountStmt->execute([':aid' => (int) $post['user_id']]);
$followerCount = (int) $followerCountStmt->fetchColumn();

$hasLiked      = false;
$hasBookmarked = false;
$isFollowing   = false;
if ($currentUid !== null) {
    $lk = $pdo->prepare('SELECT 1 FROM post_likes WHERE post_id = :pid AND user_id = :uid LIMIT 1');
    $lk->execute([':pid' => $postId, ':uid' => $currentUid]);
    $hasLiked = (bool) $lk->fetchColumn();

    $bm = $pdo->prepare('SELECT 1 FROM bookmarks WHERE post_id = :pid AND user_id = :uid LIMIT 1');
    $bm->execute([':pid' => $postId, ':uid' => $currentUid]);
    $hasBookmarked = (bool) $bm->fetchColumn();

    if ($currentUid !== (int) $post['user_id']) {
        $fl = $pdo->prepare('SELECT 1 FROM user_follows WHERE follower_id = :fid AND author_id = :aid LIMIT 1');
        $fl->execute([':fid' => $currentUid, ':aid' => (int) $post['user_id']]);
        $isFollowing = (bool) $fl->fetchColumn();
    }
}

$postTags = getTagsForPosts($pdo, [$postId])[$postId] ?? [];

$relatedPosts = $post['status'] === 'published'
    ? getRelatedPosts($pdo, $postId, $post['category_id'] !== null ? (int) $post['category_id'] : null, 3)
    : [];
$relatedTags = getTagsForPosts($pdo, array_column($relatedPosts, 'id'));

// Fetch comments (hide moderated hidden comments from ordinary users)
$commentsSql = 'SELECT c.id, c.user_id, c.parent_id, c.comment, c.status, c.created_at, c.updated_at, u.username, u.avatar
                FROM comments c
                INNER JOIN users u ON u.id = c.user_id
                WHERE c.post_id = :post_id';
if (!$isOwner && !$adminUser) {
    $commentsSql .= " AND c.status = 'visible'";
}
$commentsSql .= ' ORDER BY c.created_at ASC, c.id ASC';

$commentsStmt = $pdo->prepare($commentsSql);
$commentsStmt->execute([':post_id' => $postId]);
$comments     = $commentsStmt->fetchAll();
$commentTree  = buildCommentTree($comments);
$commentCount = count($comments);

$hasCover = isSafeUploadPath($post['cover_image'] ?? null)
    && is_file(__DIR__ . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $post['cover_image']));

// SEO & Open Graph Meta Tags
$canonical       = canonicalUrl($pdo, 'view_post.php?id=' . $postId);
$seoTitle        = !empty($post['seo_title']) ? (string) $post['seo_title'] : (string) $post['title'];
$metaDescription = !empty($post['meta_description'])
    ? (string) $post['meta_description']
    : (!empty($post['excerpt']) ? (string) $post['excerpt'] : makeRichExcerpt((string) $post['content'], 160));
$ogImage = $hasCover ? canonicalUrl($pdo, (string) $post['cover_image']) : '';

$extraHead = '<link rel="canonical" href="' . e($canonical) . '">' . "\n"
    . '<meta property="og:type" content="article">' . "\n"
    . '<meta property="og:title" content="' . e($seoTitle) . '">' . "\n"
    . '<meta property="og:description" content="' . e($metaDescription) . '">' . "\n"
    . '<meta property="og:url" content="' . e($canonical) . '">' . "\n"
    . ($ogImage !== '' ? '<meta property="og:image" content="' . e($ogImage) . '">' . "\n" : '');

$pageTitle = $seoTitle;
require_once __DIR__ . '/includes/header.php';
?>

<!-- Reading Progress Bar -->
<div class="reading-progress-bar" aria-hidden="true">
    <div class="reading-progress-fill" id="readingProgressFill"></div>
</div>

<section class="page-shell" id="articleRoot" data-post-id="<?= $postId ?>" data-track-progress="<?= ($currentUid !== null && $post['status'] === 'published') ? 'true' : 'false' ?>">
    <div class="container article-container">
        <a href="index.php" class="breadcrumb">&larr; Back to All Articles</a>

        <?php if ($post['status'] === 'draft'): ?>
            <div class="alert alert-warning" style="margin-bottom: 18px;">
                <span class="alert-text"><strong>Draft Preview:</strong> Only you (and admins) can view this draft. <a href="edit_post.php?id=<?= $postId ?>" style="text-decoration:underline; font-weight:700;">Edit &amp; Publish</a></span>
            </div>
        <?php elseif ($post['status'] === 'scheduled'): ?>
            <div class="alert alert-info" style="margin-bottom: 18px;">
                <span class="alert-text"><strong>Scheduled Post:</strong> Set to publish automatically on <strong><?= e(formatDate((string) $post['scheduled_at'], true)) ?></strong>. <a href="edit_post.php?id=<?= $postId ?>" style="text-decoration:underline; font-weight:700;">Edit Schedule</a></span>
            </div>
        <?php endif; ?>

        <article class="article-card">
            <?php if ($hasCover): ?>
                <div class="article-cover-wrap">
                    <img src="<?= e((string) $post['cover_image']) ?>" alt="<?= e((string) $post['title']) ?>" class="article-cover">
                </div>
            <?php endif; ?>

            <header class="article-header">
                <div class="article-meta-pills">
                    <?php if (!empty($post['category_slug']) && !empty($post['category_name'])): ?>
                        <a href="index.php?category=<?= e((string) $post['category_slug']) ?>" class="category-pill"><?= e((string) $post['category_name']) ?></a>
                    <?php endif; ?>
                    <?php if (!empty($post['is_featured'])): ?>
                        <span class="featured-pill-xs">Featured</span>
                    <?php endif; ?>
                    <span class="meta-pill"><?= e(estimateRichReadingTime((string) $post['content'])) ?></span>
                    <span class="meta-pill"><?= (int) $post['views'] ?> views</span>
                    <span class="meta-pill"><?= $commentCount ?> <?= $commentCount === 1 ? 'Comment' : 'Comments' ?></span>
                </div>

                <h1 class="article-title"><?= e((string) $post['title']) ?></h1>

                <?php if (!empty($post['excerpt'])): ?>
                    <p class="article-lead"><?= e((string) $post['excerpt']) ?></p>
                <?php endif; ?>

                <div class="article-byline">
                    <div class="post-author">
                        <?= renderAvatar((string) $post['username'], $post['avatar'] ?? null, 'avatar-md') ?>
                        <div class="post-author-info">
                            <span class="post-author-name"><?= e((string) $post['username']) ?></span>
                            <span class="post-author-date">
                                Published <?= e(formatDate((string) ($post['published_at'] ?: $post['created_at']), true)) ?>
                                <?php if ($post['updated_at'] !== $post['created_at']): ?>
                                    &bull; Updated <?= e(formatDate((string) $post['updated_at'], true)) ?>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>

                    <?php if ($isOwner || $adminUser): ?>
                        <div class="article-owner-actions">
                            <a href="edit_post.php?id=<?= $postId ?>" class="btn btn-outline btn-sm">Edit</a>
                            <a href="revisions.php?post_id=<?= $postId ?>" class="btn btn-ghost btn-sm">Revisions</a>
                            <form action="delete_post.php" method="POST" class="inline-form" data-confirm-delete data-post-title="<?= e((string) $post['title']) ?>">
                                <?= csrfField() ?>
                                <input type="hidden" name="post_id" value="<?= $postId ?>">
                                <button type="submit" class="btn btn-danger-outline btn-sm">Delete</button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>
            </header>

            <div class="article-body">
                <?= renderArticleContent((string) $post['content']) ?>
            </div>

            <?php if (!empty($postTags)): ?>
                <div class="article-tags-bar">
                    <span class="article-tags-label">Tags:</span>
                    <?php foreach ($postTags as $tag): ?>
                        <a href="index.php?tag=<?= e($tag['slug']) ?>" class="tag-chip">#<?= e($tag['name']) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Social Engagement & Share Bar -->
            <?php if ($post['status'] === 'published'): ?>
            <div class="engage-bar">
                <div class="engage-left">
                    <?php if ($currentUid !== null): ?>
                        <form action="engage_action.php" method="POST" class="inline-form" data-ajax-like>
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="toggle_like">
                            <input type="hidden" name="post_id" value="<?= $postId ?>">
                            <input type="hidden" name="return_url" value="view_post.php?id=<?= $postId ?>">
                            <button type="submit" class="engage-btn<?= $hasLiked ? ' is-active' : '' ?>" aria-pressed="<?= $hasLiked ? 'true' : 'false' ?>">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="<?= $hasLiked ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                <span class="like-count-label"><?= $likeCount ?></span>
                            </button>
                        </form>

                        <form action="engage_action.php" method="POST" class="inline-form" data-ajax-bookmark>
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="toggle_bookmark">
                            <input type="hidden" name="post_id" value="<?= $postId ?>">
                            <input type="hidden" name="return_url" value="view_post.php?id=<?= $postId ?>">
                            <button type="submit" class="engage-btn<?= $hasBookmarked ? ' is-active' : '' ?>" aria-pressed="<?= $hasBookmarked ? 'true' : 'false' ?>">
                                <svg width="17" height="17" viewBox="0 0 24 24" fill="<?= $hasBookmarked ? 'currentColor' : 'none' ?>" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>
                                <span class="bm-label"><?= $hasBookmarked ? 'Saved' : 'Save' ?></span>
                            </button>
                        </form>
                    <?php else: ?>
                        <a href="login.php" class="engage-btn" title="Log in to like this post">
                            <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                            <span><?= $likeCount ?></span>
                        </a>
                    <?php endif; ?>
                </div>

                <div class="engage-right">
                    <button type="button" class="engage-btn" data-copy-link="<?= e($canonical) ?>" title="Copy article link">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                        <span>Copy Link</span>
                    </button>
                    <a href="https://twitter.com/intent/tweet?url=<?= urlencode($canonical) ?>&text=<?= urlencode((string) $post['title']) ?>" target="_blank" rel="noopener noreferrer" class="engage-btn" title="Share on X">Share on X</a>
                    <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= urlencode($canonical) ?>" target="_blank" rel="noopener noreferrer" class="engage-btn" title="Share on LinkedIn">LinkedIn</a>
                    <?php if ($currentUid !== null && !$isOwner): ?>
                        <button type="button" class="engage-btn engage-btn-subtle" data-toggle-panel="reportPostForm">Report</button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($currentUid !== null && !$isOwner): ?>
                <form action="engage_action.php" method="POST" id="reportPostForm" class="inline-comment-form" style="margin-top:14px;" hidden>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="report">
                    <input type="hidden" name="target_type" value="post">
                    <input type="hidden" name="target_id" value="<?= $postId ?>">
                    <input type="hidden" name="return_url" value="view_post.php?id=<?= $postId ?>">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label class="form-label" for="reportPostReason">Report Reason</label>
                            <select id="reportPostReason" name="reason" class="form-control" required>
                                <option value="spam">Spam</option>
                                <option value="harassment">Harassment</option>
                                <option value="inappropriate">Inappropriate Content</option>
                                <option value="misinformation">Misinformation</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="reportPostDetails">Details (optional)</label>
                            <input type="text" id="reportPostDetails" name="details" class="form-control" maxlength="1000" placeholder="Briefly describe the issue...">
                        </div>
                    </div>
                    <div class="inline-comment-actions">
                        <button type="button" class="btn btn-ghost btn-sm" data-close-panel="reportPostForm">Cancel</button>
                        <button type="submit" class="btn btn-danger btn-sm">Submit Report</button>
                    </div>
                </form>
            <?php endif; ?>
            <?php endif; ?>
        </article>

        <!-- Author Bio & Follow Card -->
        <div class="author-bio-card" style="justify-content: space-between; flex-wrap: wrap;">
            <div style="display:flex; align-items:center; gap:18px; min-width:0; flex:1;">
                <?= renderAvatar((string) $post['username'], $post['avatar'] ?? null, 'avatar-lg') ?>
                <div>
                    <div class="author-bio-label">Written by</div>
                    <h3><?= e((string) $post['username']) ?></h3>
                    <p><?= !empty($post['bio']) ? nl2br(e((string) $post['bio']), false) : 'Contributing writer on BlueInk Blog.' ?></p>
                    <span class="form-hint" id="authorFollowerCount"><?= $followerCount ?> <?= $followerCount === 1 ? 'follower' : 'followers' ?></span>
                </div>
            </div>
            <?php if ($currentUid !== null && !$isOwner): ?>
                <form action="engage_action.php" method="POST" class="inline-form" data-ajax-follow>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="toggle_follow">
                    <input type="hidden" name="author_id" value="<?= (int) $post['user_id'] ?>">
                    <input type="hidden" name="return_url" value="view_post.php?id=<?= $postId ?>">
                    <button type="submit" class="btn <?= $isFollowing ? 'btn-outline' : 'btn-primary' ?> btn-sm">
                        <?= $isFollowing ? 'Following' : '+ Follow Author' ?>
                    </button>
                </form>
            <?php elseif ($currentUid === null): ?>
                <a href="login.php" class="btn btn-outline btn-sm">+ Follow Author</a>
            <?php endif; ?>
        </div>

        <!-- Comments Section -->
        <section class="comments-card" id="comments" aria-labelledby="commentsHeading">
            <div class="comments-header">
                <h2 id="commentsHeading">Discussion <span class="count-badge"><?= $commentCount ?></span></h2>
                <?php if (($isOwner || $adminUser) && $commentCount > 0): ?>
                    <span class="form-hint">Moderation enabled for your role.</span>
                <?php endif; ?>
            </div>

            <?php if (!$commentsEnabled && !$adminUser): ?>
                <div class="alert alert-info" style="margin-bottom:20px;">Comments are currently closed on this platform.</div>
            <?php elseif (isLoggedIn() && !isSuspended()): ?>
                <div class="comment-form-box">
                    <?php if (!empty($commentErrors)): ?>
                        <div class="alert alert-error" style="margin-bottom: 14px;" role="alert">
                            <div class="alert-text">
                                <?php foreach ($commentErrors as $error): ?>
                                    <div><?= e($error) ?></div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                    <form action="view_post.php?id=<?= $postId ?>#comments" method="POST" id="commentForm" novalidate>
                        <?= csrfField() ?>
                        <input type="hidden" name="post_id" value="<?= $postId ?>">
                        <div class="form-group">
                            <div class="form-label-row">
                                <label for="commentInput" class="form-label">Add a comment as <?= e($_SESSION['username'] ?? 'User') ?></label>
                                <span class="form-hint" id="commentCharCount">0 / 2000</span>
                            </div>
                            <textarea id="commentInput" name="comment" class="form-control comment-textarea" maxlength="2000" placeholder="Share your thoughts, feedback, or questions..." data-char-target="commentCharCount" required><?= e($commentText) ?></textarea>
                            <span class="form-error" id="commentClientError" hidden></span>
                        </div>
                        <div class="comment-form-footer">
                            <span class="form-hint">Keep discussions respectful and constructive.</span>
                            <button type="submit" class="btn btn-primary btn-sm">Post Comment</button>
                        </div>
                    </form>
                </div>
            <?php elseif (!isLoggedIn()): ?>
                <div class="guest-comment-cta">
                    <p>Want to join the discussion? Log in or create a free account to comment or reply.</p>
                    <div class="status-actions" style="gap:8px;">
                        <a href="login.php" class="btn btn-primary btn-sm">Log In</a>
                        <a href="register.php" class="btn btn-outline btn-sm">Register</a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (empty($comments)): ?>
                <div class="no-comments">No comments yet. Be the first to share your thoughts!</div>
            <?php else: ?>
                <div class="comment-list">
                    <?php renderCommentBranch($commentTree, 0, $postId, (int) $post['user_id'], $currentUid, 0); ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if (!empty($relatedPosts)): ?>
            <section class="related-section">
                <div class="section-header">
                    <div>
                        <h2 class="section-title">Related Articles</h2>
                        <p class="section-subtitle">More posts matching this topic and tags.</p>
                    </div>
                </div>
                <div class="posts-grid posts-grid-related">
                    <?php foreach ($relatedPosts as $rPost): ?>
                        <?php renderPostCard($rPost, $relatedTags[(int) $rPost['id']] ?? []); ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
