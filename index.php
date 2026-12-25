<?php
/**
 * Homepage — Modern BlueInk Blog Feed
 * Features: Hero & welcome message, search (title/content/tags), categories bar,
 * Featured posts, Trending/Popular posts, Latest articles with cover images,
 * category/tag filtering, and pagination.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/platform.php';

$pdo = getDBConnection();

if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1' && !isLoggedIn()) {
    setFlash('info', 'You have been logged out successfully.');
}

// Filters: search query, category slug, tag slug
$searchQuery  = trim(getString('q'));
$categorySlug = trim(getString('category'));
$tagSlug      = trim(getString('tag'));

if (textLength($searchQuery) > 100) {
    $searchQuery = textSubstr($searchQuery, 0, 100);
}

$isFiltering = ($searchQuery !== '' || $categorySlug !== '' || $tagSlug !== '');

// Pagination (reads configurable default from site_settings)
$perPage     = max(3, min(30, (int) getSetting($pdo, 'posts_per_page', '9')));
$currentPage = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT);
$currentPage = ($currentPage && $currentPage > 0) ? $currentPage : 1;

// Platform stats (published posts only)
$stats = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM posts WHERE status = 'published') AS total_posts,
        (SELECT COUNT(*) FROM users) AS total_users,
        (SELECT COUNT(*) FROM comments c INNER JOIN posts p ON p.id = c.post_id WHERE p.status = 'published' AND c.status = 'visible') AS total_comments,
        (SELECT COUNT(*) FROM categories) AS total_categories"
)->fetch() ?: ['total_posts' => 0, 'total_users' => 0, 'total_comments' => 0, 'total_categories' => 0];

$categories = getCategoriesWithCounts($pdo);

$activeCategory = null;
if ($categorySlug !== '') {
    foreach ($categories as $cat) {
        if ($cat['slug'] === $categorySlug) {
            $activeCategory = $cat;
            break;
        }
    }
}

$activeTag = null;
if ($tagSlug !== '') {
    $tStmt = $pdo->prepare('SELECT id, name, slug FROM tags WHERE slug = :slug LIMIT 1');
    $tStmt->execute([':slug' => $tagSlug]);
    $activeTag = $tStmt->fetch() ?: null;
}

// Featured & Trending sections shown on default unfiltered homepage
$featuredPosts = [];
$trendingPosts = [];
if (!$isFiltering && $currentPage === 1) {
    $featStmt = $pdo->query(
        "SELECT
            p.id, p.title, p.content, p.cover_image, p.is_featured, p.views,
            p.created_at, p.updated_at,
            u.username, u.avatar,
            c.name AS category_name, c.slug AS category_slug,
            COUNT(cm.id) AS comment_count
         FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN comments cm ON cm.post_id = p.id AND cm.status = 'visible'
         WHERE p.status = 'published' AND p.is_featured = 1
         GROUP BY p.id, p.title, p.content, p.cover_image, p.is_featured, p.views, p.created_at, p.updated_at, u.username, u.avatar, c.name, c.slug
         ORDER BY p.created_at DESC, p.id DESC
         LIMIT 3"
    );
    $featuredPosts = $featStmt->fetchAll();

    $trendStmt = $pdo->query(
        "SELECT
            p.id, p.title, p.cover_image, p.views, p.created_at,
            u.username, u.avatar,
            c.name AS category_name, c.slug AS category_slug,
            COUNT(cm.id) AS comment_count
         FROM posts p
         INNER JOIN users u ON u.id = p.user_id
         LEFT JOIN categories c ON c.id = p.category_id
         LEFT JOIN comments cm ON cm.post_id = p.id AND cm.status = 'visible'
         WHERE p.status = 'published'
         GROUP BY p.id, p.title, p.cover_image, p.views, p.created_at, u.username, u.avatar, c.name, c.slug
         ORDER BY (p.views + COUNT(cm.id) * 5) DESC, p.created_at DESC
         LIMIT 4"
    );
    $trendingPosts = $trendStmt->fetchAll();
}

// Build dynamic WHERE clause using prepared parameters only
$whereParts = ["p.status = 'published'"];
$binds      = [];

if ($categorySlug !== '') {
    $whereParts[] = 'c.slug = :category_slug';
    $binds[':category_slug'] = $categorySlug;
}

if ($tagSlug !== '') {
    $whereParts[] = 'EXISTS (SELECT 1 FROM post_tags pt INNER JOIN tags t ON t.id = pt.tag_id WHERE pt.post_id = p.id AND t.slug = :tag_slug)';
    $binds[':tag_slug'] = $tagSlug;
}

if ($searchQuery !== '') {
    $escapedSearch = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $searchQuery);
    $likeParam = '%' . $escapedSearch . '%';

    $whereParts[] = "(
        p.title LIKE :q_title ESCAPE '!'
        OR p.content LIKE :q_content ESCAPE '!'
        OR EXISTS (
            SELECT 1 FROM post_tags pt_s
            INNER JOIN tags t_s ON t_s.id = pt_s.tag_id
            WHERE pt_s.post_id = p.id
              AND t_s.name LIKE :q_tag ESCAPE '!'
        )
    )";
    $binds[':q_title']   = $likeParam;
    $binds[':q_content'] = $likeParam;
    $binds[':q_tag']     = $likeParam;
}

$whereSql = implode(' AND ', $whereParts);

// Count matching posts
$countStmt = $pdo->prepare(
    "SELECT COUNT(DISTINCT p.id)
     FROM posts p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE {$whereSql}"
);
foreach ($binds as $key => $val) {
    $countStmt->bindValue($key, $val, PDO::PARAM_STR);
}
$countStmt->execute();
$totalMatching = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalMatching / $perPage));
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;

// Fetch paginated posts
$postsStmt = $pdo->prepare(
    "SELECT
        p.id, p.title, p.content, p.cover_image, p.is_featured, p.views,
        p.created_at, p.updated_at,
        u.username, u.avatar,
        c.name AS category_name, c.slug AS category_slug,
        COUNT(cm.id) AS comment_count
     FROM posts p
     INNER JOIN users u ON u.id = p.user_id
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN comments cm ON cm.post_id = p.id AND cm.status = 'visible'
     WHERE {$whereSql}
     GROUP BY p.id, p.title, p.content, p.cover_image, p.is_featured, p.views, p.created_at, p.updated_at, u.username, u.avatar, c.name, c.slug
     ORDER BY p.created_at DESC, p.id DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($binds as $key => $val) {
    $postsStmt->bindValue($key, $val, PDO::PARAM_STR);
}
$postsStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$postsStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$postsStmt->execute();
$posts = $postsStmt->fetchAll();

// Batch load tags for featured and latest cards
$allCardIds = array_merge(array_column($featuredPosts, 'id'), array_column($posts, 'id'));
$tagsByPost = getTagsForPosts($pdo, $allCardIds);

$buildPageUrl = static function (int $page) use ($searchQuery, $categorySlug, $tagSlug): string {
    $params = ['page' => $page];
    if ($searchQuery !== '') {
        $params['q'] = $searchQuery;
    }
    if ($categorySlug !== '') {
        $params['category'] = $categorySlug;
    }
    if ($tagSlug !== '') {
        $params['tag'] = $tagSlug;
    }
    return 'index.php?' . http_build_query($params);
};

$pageTitle = $searchQuery !== ''
    ? 'Search: ' . $searchQuery
    : ($activeCategory ? $activeCategory['name'] : ($activeTag ? '#' . $activeTag['name'] : 'Home'));
$activePage = 'home';
$welcomeUser = currentUser();
require_once __DIR__ . '/includes/header.php';
?>

<!-- Editorial Hero Section -->
<section class="hero">
    <div class="container hero-grid">
        <div class="hero-content">
            <div class="hero-badge">
                <span class="hero-badge-dot" aria-hidden="true"></span>
                <?= $welcomeUser ? 'Welcome back, ' . e($welcomeUser['username']) : 'Independent Editorial Journal' ?>
            </div>
            <h1>Ideas Deserve a <span class="text-accent">Beautiful Place.</span></h1>
            <p class="hero-subtitle">
                Craft thoughtful stories, discover curated topics across categories, and join calm, meaningful discussions with readers everywhere.
            </p>

            <!-- Search Form (title, content, and tags) -->
            <form action="index.php" method="GET" class="search-form" role="search" aria-label="Search blog posts">
                <?php if ($categorySlug !== ''): ?>
                    <input type="hidden" name="category" value="<?= e($categorySlug) ?>">
                <?php endif; ?>
                <svg class="search-icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <label for="searchInput" class="sr-only">Search articles by title, content, or tag</label>
                <input
                    type="search"
                    id="searchInput"
                    name="q"
                    class="search-input"
                    value="<?= e($searchQuery) ?>"
                    placeholder="Search by title, keyword, or tag..."
                    maxlength="100"
                >
                <?php if ($searchQuery !== ''): ?>
                    <a href="<?= e($categorySlug !== '' ? 'index.php?category=' . urlencode($categorySlug) : 'index.php') ?>" class="search-clear" aria-label="Clear search">&times;</a>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm">Search</button>
            </form>

            <div class="hero-cta-row">
                <a href="#latest" class="btn btn-primary btn-lg">Explore Articles</a>
                <?php if (canAuthor()): ?>
                    <a href="create_post.php" class="btn btn-white-outline btn-lg">+ Write a Story</a>
                <?php elseif ($welcomeUser): ?>
                    <a href="reading_list.php" class="btn btn-white-outline btn-lg">My Reading List</a>
                <?php else: ?>
                    <a href="register.php" class="btn btn-white-outline btn-lg">Start Writing</a>
                <?php endif; ?>
            </div>

            <div class="hero-stats">
                <span class="hero-stat-item"><strong><?= (int) $stats['total_posts'] ?></strong> <?= (int) $stats['total_posts'] === 1 ? 'Article' : 'Articles' ?></span>
                <span aria-hidden="true">&bull;</span>
                <span class="hero-stat-item"><strong><?= (int) $stats['total_users'] ?></strong> <?= (int) $stats['total_users'] === 1 ? 'Writer' : 'Writers' ?></span>
                <span aria-hidden="true">&bull;</span>
                <span class="hero-stat-item"><strong><?= (int) $stats['total_categories'] ?></strong> Categories</span>
                <span aria-hidden="true">&bull;</span>
                <span class="hero-stat-item"><strong><?= (int) $stats['total_comments'] ?></strong> <?= (int) $stats['total_comments'] === 1 ? 'Comment' : 'Comments' ?></span>
            </div>
        </div>

        <!-- Refined Editorial Quote & Highlights Card -->
        <aside class="hero-editorial-frame" aria-label="Editorial highlights">
            <span class="editorial-kicker">BlueInk Editorial</span>
            <div class="editorial-rule" aria-hidden="true"></div>
            <p class="editorial-quote">&ldquo;Good writing is quiet clarity — a place where thoughtful ideas linger.&rdquo;</p>
            <p class="editorial-sub">Publish long-form essays with rich formatting, organize stories by topic and tags, and foster respectful conversations.</p>
            <div class="editorial-pillars">
                <div class="editorial-pillar">
                    <strong>Rich Editor</strong>
                    <span>Drafts, formatting &amp; live preview</span>
                </div>
                <div class="editorial-pillar">
                    <strong>Curated Topics</strong>
                    <span>Categories, tags &amp; smart search</span>
                </div>
                <div class="editorial-pillar">
                    <strong>Author Profiles</strong>
                    <span>Portraits, bios &amp; settings</span>
                </div>
                <div class="editorial-pillar">
                    <strong>Discussions</strong>
                    <span>Nested replies &amp; moderation</span>
                </div>
            </div>
        </aside>
    </div>
</section>

<!-- Blog Categories Strip -->
<?php if (!empty($categories)): ?>
<section class="category-strip">
    <div class="container">
        <div class="category-strip-inner">
            <a href="index.php" class="cat-strip-pill<?= !$isFiltering ? ' active' : '' ?>">All Topics</a>
            <?php foreach ($categories as $cat): ?>
                <a
                    href="index.php?category=<?= e((string) $cat['slug']) ?>"
                    class="cat-strip-pill<?= $categorySlug === $cat['slug'] ? ' active' : '' ?>"
                >
                    <?= e((string) $cat['name']) ?>
                    <span class="cat-count"><?= (int) $cat['post_count'] ?></span>
                </a>
            <?php endforeach; ?>
            <a href="categories.php" class="cat-strip-more">All Categories &rarr;</a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Featured Posts Section -->
<?php if (!empty($featuredPosts)): ?>
<section class="section section-featured">
    <div class="container">
        <div class="section-header">
            <div>
                <h2 class="section-title">Featured Stories</h2>
                <p class="section-subtitle">Handpicked highlights from our writers.</p>
            </div>
        </div>
        <div class="posts-grid">
            <?php foreach ($featuredPosts as $fPost): ?>
                <?php renderPostCard($fPost, $tagsByPost[(int) $fPost['id']] ?? [], true); ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Explore by Category Cards -->
<?php if (!$isFiltering && $currentPage === 1 && !empty($categories)): ?>
<section class="section section-featured">
    <div class="container">
        <div class="section-header">
            <div>
                <h2 class="section-title">Explore by Category</h2>
                <p class="section-subtitle">Dive into curated topics crafted by the BlueInk community.</p>
            </div>
            <a href="categories.php" class="btn btn-outline btn-sm">Manage Categories &rarr;</a>
        </div>
        <div class="home-categories-grid">
            <?php foreach (array_slice($categories, 0, 8) as $catCard): ?>
                <a href="index.php?category=<?= e((string) $catCard['slug']) ?>" class="category-card">
                    <div class="category-card-top">
                        <span class="category-icon" aria-hidden="true"><?= e(strtoupper(textSubstr((string) $catCard['name'], 0, 1))) ?></span>
                        <span class="meta-pill"><?= (int) $catCard['post_count'] ?> <?= (int) $catCard['post_count'] === 1 ? 'post' : 'posts' ?></span>
                    </div>
                    <h3><?= e((string) $catCard['name']) ?></h3>
                    <p><?= e((string) ($catCard['description'] ?: 'Discover stories in this topic.')) ?></p>
                    <span class="category-card-link">Explore &rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Trending / Popular Posts Section -->
<?php if (!empty($trendingPosts)): ?>
<section class="section section-trending">
    <div class="container">
        <div class="section-header">
            <div>
                <h2 class="section-title">Trending Now</h2>
                <p class="section-subtitle">Most viewed and discussed articles on BlueInk.</p>
            </div>
        </div>
        <div class="trending-grid">
            <?php foreach ($trendingPosts as $idx => $tPost): ?>
                <a href="view_post.php?id=<?= (int) $tPost['id'] ?>" class="trending-card">
                    <span class="trending-rank">0<?= $idx + 1 ?></span>
                    <div class="trending-body">
                        <div class="trending-meta">
                            <?php if (!empty($tPost['category_name'])): ?>
                                <span class="category-pill category-pill-xs"><?= e((string) $tPost['category_name']) ?></span>
                            <?php endif; ?>
                            <span><?= (int) $tPost['views'] ?> views</span>
                        </div>
                        <h3><?= e((string) $tPost['title']) ?></h3>
                        <span class="trending-author">
                            <?= e((string) $tPost['username']) ?> &bull; <?= e(formatDate((string) $tPost['created_at'])) ?>
                        </span>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Latest Articles / Filtered Results Section -->
<section class="section" id="latest">
    <div class="container">
        <?php if ($isFiltering): ?>
            <div class="search-banner">
                <span>
                    Showing <strong><?= $totalMatching ?></strong> <?= $totalMatching === 1 ? 'article' : 'articles' ?>
                    <?php if ($activeCategory): ?>
                        in <strong><?= e((string) $activeCategory['name']) ?></strong>
                    <?php endif; ?>
                    <?php if ($activeTag): ?>
                        tagged <strong>#<?= e((string) $activeTag['name']) ?></strong>
                    <?php endif; ?>
                    <?php if ($searchQuery !== ''): ?>
                        matching &ldquo;<strong><?= e($searchQuery) ?></strong>&rdquo;
                    <?php endif; ?>
                </span>
                <a href="index.php" class="btn btn-outline btn-sm">Clear Filters</a>
            </div>
        <?php else: ?>
            <div class="section-header">
                <div>
                    <h2 class="section-title">Latest Articles</h2>
                    <p class="section-subtitle">Fresh perspectives and stories from the BlueInk community.</p>
                </div>
                <?php if (canAuthor()): ?>
                    <a href="create_post.php" class="btn btn-primary btn-sm">+ Write Article</a>
                <?php elseif (isLoggedIn()): ?>
                    <a href="categories.php" class="btn btn-outline btn-sm">Browse Categories &rarr;</a>
                <?php else: ?>
                    <a href="register.php" class="btn btn-outline btn-sm">Start Writing &rarr;</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (empty($posts)): ?>
            <div class="empty-state">
                <div class="empty-icon" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <?php if ($isFiltering): ?>
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        <?php else: ?>
                            <path d="M12 20h9"></path>
                            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path>
                        <?php endif; ?>
                    </svg>
                </div>
                <?php if ($isFiltering): ?>
                    <h3>No matching articles found</h3>
                    <p>Try adjusting your search keywords, category, or tag filter.</p>
                    <a href="index.php" class="btn btn-primary">Browse All Articles</a>
                <?php else: ?>
                    <h3>No blog posts published yet</h3>
                    <p>Be the first writer to share a story with cover imagery, rich formatting, and tags!</p>
                    <?php if (canAuthor()): ?>
                        <a href="create_post.php" class="btn btn-primary">Write the First Post</a>
                    <?php elseif (isLoggedIn()): ?>
                        <a href="categories.php" class="btn btn-outline">Browse Categories</a>
                    <?php else: ?>
                        <a href="register.php" class="btn btn-primary">Create an Account</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="posts-grid">
                <?php foreach ($posts as $post): ?>
                    <?php renderPostCard($post, $tagsByPost[(int) $post['id']] ?? []); ?>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="pagination" aria-label="Blog pages">
                    <a
                        href="<?= e($buildPageUrl(max(1, $currentPage - 1))) ?>"
                        class="page-link<?= $currentPage <= 1 ? ' disabled' : '' ?>"
                        <?= $currentPage <= 1 ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                    >&larr; Prev</a>

                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <a
                            href="<?= e($buildPageUrl($p)) ?>"
                            class="page-link<?= $p === $currentPage ? ' active' : '' ?>"
                            <?= $p === $currentPage ? 'aria-current="page"' : '' ?>
                        ><?= $p ?></a>
                    <?php endfor; ?>

                    <a
                        href="<?= e($buildPageUrl(min($totalPages, $currentPage + 1))) ?>"
                        class="page-link<?= $currentPage >= $totalPages ? ' disabled' : '' ?>"
                        <?= $currentPage >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : '' ?>
                    >Next &rarr;</a>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
