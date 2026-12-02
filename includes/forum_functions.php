<?php
/**
 * TUNEDIK — Forum Helper Functions
 */

define('FORUM_POSTS_PER_PAGE',  20);
define('FORUM_TOPICS_PER_PAGE', 25);

// ═══════════════════════════════════════════════════════════════
// SLUG
// ═══════════════════════════════════════════════════════════════

function forumSlug(string $title): string
{
    $slug = mb_strtolower(trim($title), 'UTF-8');
    $slug = preg_replace('/[^a-z0-9\s\-]/u', '', $slug);
    $slug = preg_replace('/[\s\-]+/', '-', $slug);
    return trim($slug, '-') ?: 'topic';
}

// ═══════════════════════════════════════════════════════════════
// FORMATTING
// ═══════════════════════════════════════════════════════════════

/**
 * Safely render forum post body:
 * 1. Escape HTML  2. Auto-link URLs  3. Preserve line breaks
 */
function formatPostBody(string $body): string
{
    $safe = htmlspecialchars($body, ENT_QUOTES, 'UTF-8');

    // Auto-link URLs
    $safe = preg_replace(
        '#(https?://[^\s<>"\']{4,})#i',
        '<a href="$1" target="_blank" rel="noopener noreferrer" class="forum-link">$1</a>',
        $safe
    );

    return nl2br($safe);
}

/**
 * Human-readable time-ago string.
 */
function timeAgo(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60)        return 'just now';
    if ($diff < 3600)      return floor($diff / 60)     . 'm ago';
    if ($diff < 86400)     return floor($diff / 3600)   . 'h ago';
    if ($diff < 604800)    return floor($diff / 86400)  . 'd ago';
    if ($diff < 2592000)   return floor($diff / 604800) . 'w ago';
    return date('d M Y', strtotime($datetime));
}

// ═══════════════════════════════════════════════════════════════
// CATEGORIES
// ═══════════════════════════════════════════════════════════════

function getAllForumCategories(): array
{
    return getDB()->query('
        SELECT fc.*,
               (SELECT COUNT(*) FROM forum_topics   WHERE category_id = fc.id) AS topic_count,
               (SELECT COUNT(*) FROM forum_posts fp
                JOIN forum_topics ft ON ft.id = fp.topic_id
                WHERE ft.category_id = fc.id AND fp.is_deleted = 0) AS post_count,
               (SELECT ft2.id        FROM forum_topics ft2 WHERE ft2.category_id = fc.id ORDER BY ft2.last_post_at DESC LIMIT 1) AS last_topic_id,
               (SELECT ft2.title     FROM forum_topics ft2 WHERE ft2.category_id = fc.id ORDER BY ft2.last_post_at DESC LIMIT 1) AS last_topic_title,
               (SELECT ft2.last_post_at FROM forum_topics ft2 WHERE ft2.category_id = fc.id ORDER BY ft2.last_post_at DESC LIMIT 1) AS last_activity,
               (SELECT CONCAT(u2.first_name," ",u2.last_name)
                FROM forum_topics ft2 JOIN users u2 ON u2.id = ft2.last_post_user_id
                WHERE ft2.category_id = fc.id ORDER BY ft2.last_post_at DESC LIMIT 1) AS last_poster_name
        FROM forum_categories fc
        ORDER BY fc.display_order ASC, fc.id ASC
    ')->fetchAll();
}

function getForumCategoryById(int $id): ?array
{
    $stmt = getDB()->prepare('SELECT * FROM forum_categories WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function getForumCategoryBySlug(string $slug): ?array
{
    $stmt = getDB()->prepare('SELECT * FROM forum_categories WHERE slug = :s LIMIT 1');
    $stmt->execute([':s' => $slug]);
    return $stmt->fetch() ?: null;
}

// ═══════════════════════════════════════════════════════════════
// TOPICS
// ═══════════════════════════════════════════════════════════════

function getTopicsByCategory(int $categoryId, int $page = 1): array
{
    $offset = ($page - 1) * FORUM_TOPICS_PER_PAGE;
    $stmt   = getDB()->prepare('
        SELECT ft.*,
               u.first_name, u.last_name, u.profile_picture,
               lu.first_name AS last_first, lu.last_name AS last_last,
               (SELECT COUNT(*) FROM forum_posts WHERE topic_id = ft.id AND is_deleted = 0) - 1 AS reply_count
        FROM forum_topics ft
        JOIN users u ON u.id = ft.user_id
        LEFT JOIN users lu ON lu.id = ft.last_post_user_id
        WHERE ft.category_id = :cid
        ORDER BY ft.is_pinned DESC, ft.last_post_at DESC
        LIMIT :limit OFFSET :offset
    ');
    $stmt->bindValue(':cid',    $categoryId, PDO::PARAM_INT);
    $stmt->bindValue(':limit',  FORUM_TOPICS_PER_PAGE, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function countTopicsInCategory(int $categoryId): int
{
    $stmt = getDB()->prepare('SELECT COUNT(*) FROM forum_topics WHERE category_id = :cid');
    $stmt->execute([':cid' => $categoryId]);
    return (int)$stmt->fetchColumn();
}

function getTopicById(int $id): ?array
{
    $stmt = getDB()->prepare('
        SELECT ft.*,
               fc.name AS category_name, fc.slug AS category_slug, fc.id AS category_id,
               u.first_name, u.last_name, u.profile_picture, u.role AS user_role,
               (SELECT COUNT(*) FROM forum_posts WHERE topic_id = ft.id AND is_deleted = 0) - 1 AS reply_count
        FROM forum_topics ft
        JOIN forum_categories fc ON fc.id = ft.category_id
        JOIN users u ON u.id = ft.user_id
        WHERE ft.id = :id LIMIT 1
    ');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

// ═══════════════════════════════════════════════════════════════
// POSTS
// ═══════════════════════════════════════════════════════════════

function getPostsByTopic(int $topicId, int $page = 1): array
{
    $offset = ($page - 1) * FORUM_POSTS_PER_PAGE;
    $stmt   = getDB()->prepare('
        SELECT fp.*,
               u.first_name, u.last_name, u.profile_picture, u.role AS user_role, u.created_at AS user_joined,
               (SELECT COUNT(*) FROM forum_posts fp2 WHERE fp2.user_id = fp.user_id AND fp2.is_deleted = 0) AS user_post_count,
               qp.body AS quote_body,
               qu.first_name AS quote_first, qu.last_name AS quote_last
        FROM forum_posts fp
        JOIN users u ON u.id = fp.user_id
        LEFT JOIN forum_posts qp ON qp.id = fp.quote_post_id
        LEFT JOIN users qu ON qu.id = qp.user_id
        WHERE fp.topic_id = :tid
        ORDER BY fp.created_at ASC
        LIMIT :limit OFFSET :offset
    ');
    $stmt->bindValue(':tid',    $topicId, PDO::PARAM_INT);
    $stmt->bindValue(':limit',  FORUM_POSTS_PER_PAGE, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function countPostsInTopic(int $topicId): int
{
    $stmt = getDB()->prepare('SELECT COUNT(*) FROM forum_posts WHERE topic_id = :tid AND is_deleted = 0');
    $stmt->execute([':tid' => $topicId]);
    return (int)$stmt->fetchColumn();
}

function getPostById(int $id): ?array
{
    $stmt = getDB()->prepare('SELECT * FROM forum_posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

// ═══════════════════════════════════════════════════════════════
// LIKES
// ═══════════════════════════════════════════════════════════════

function hasLikedPost(int $userId, int $postId): bool
{
    $stmt = getDB()->prepare(
        'SELECT COUNT(*) FROM forum_likes WHERE user_id = :uid AND post_id = :pid'
    );
    $stmt->execute([':uid' => $userId, ':pid' => $postId]);
    return (int)$stmt->fetchColumn() > 0;
}

function getLikeCountForPost(int $postId): int
{
    $stmt = getDB()->prepare('SELECT COUNT(*) FROM forum_likes WHERE post_id = :pid');
    $stmt->execute([':pid' => $postId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Returns an array of post_id => like_count for all posts in a topic.
 * Also returns whether the current user has liked each post.
 */
function getLikesForTopic(int $topicId, int $userId): array
{
    $stmt = getDB()->prepare('
        SELECT fp.id AS post_id,
               COUNT(fl.id) AS like_count,
               MAX(CASE WHEN fl.user_id = :uid THEN 1 ELSE 0 END) AS user_liked
        FROM forum_posts fp
        LEFT JOIN forum_likes fl ON fl.post_id = fp.id
        WHERE fp.topic_id = :tid
        GROUP BY fp.id
    ');
    $stmt->execute([':tid' => $topicId, ':uid' => $userId]);
    $rows   = $stmt->fetchAll();
    $result = [];
    foreach ($rows as $r) {
        $result[(int)$r['post_id']] = [
            'count'  => (int)$r['like_count'],
            'liked'  => (bool)$r['user_liked'],
        ];
    }
    return $result;
}

// ═══════════════════════════════════════════════════════════════
// PAGINATION HELPER
// ═══════════════════════════════════════════════════════════════

function forumPagination(int $current, int $total, string $baseUrl): string
{
    if ($total <= 1) return '';

    $html = '<nav><ul class="pagination pagination-sm mb-0 flex-wrap">';

    // Prev
    $prevDisabled = $current <= 1;
    $html .= '<li class="page-item ' . ($prevDisabled ? 'disabled' : '') . '">'
           . '<a class="page-link" href="' . ($prevDisabled ? '#' : $baseUrl . ($current - 1)) . '">&laquo;</a></li>';

    // Pages
    for ($i = 1; $i <= $total; $i++) {
        if ($total > 7 && ($i > 2 && $i < $current - 1)) {
            if ($i === 3) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            continue;
        }
        if ($total > 7 && ($i > $current + 1 && $i < $total - 1)) {
            if ($i === $current + 2) $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>';
            continue;
        }
        $active = $i === $current ? 'active' : '';
        $html  .= '<li class="page-item ' . $active . '">'
               .  '<a class="page-link" href="' . $baseUrl . $i . '">' . $i . '</a></li>';
    }

    // Next
    $nextDisabled = $current >= $total;
    $html .= '<li class="page-item ' . ($nextDisabled ? 'disabled' : '') . '">'
           . '<a class="page-link" href="' . ($nextDisabled ? '#' : $baseUrl . ($current + 1)) . '">&raquo;</a></li>';

    $html .= '</ul></nav>';
    return $html;
}

// ═══════════════════════════════════════════════════════════════
// ROLE LABEL
// ═══════════════════════════════════════════════════════════════

function forumRoleBadge(string $role): string
{
    $map = [
        'admin'               => ['Admin',     'danger'],
        'financial_secretary' => ['Fin. Sec.',  'warning text-dark'],
        'nec_member'          => ['NEC',        'info text-dark'],
        'member'              => ['Member',     'secondary'],
    ];
    [$label, $bg] = $map[$role] ?? ['Member', 'secondary'];
    return '<span class="badge bg-' . $bg . '">' . $label . '</span>';
}
