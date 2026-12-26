<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

requireMethod('GET');

$q     = trim((string) ($_GET['q'] ?? ''));
$type  = strtolower(trim((string) ($_GET['type'] ?? 'all')));
$limit = max(1, min(30, (int) ($_GET['limit'] ?? 15)));

if ($q === '') {
    jsonResponse([
        'success'  => true,
        'query'    => '',
        'users'    => [],
        'hashtags' => [],
        'posts'    => [],
    ]);
}

if (mb_strlen($q, 'UTF-8') > 100) {
    jsonError('Qidiruv so\'zi 100 ta belgidan oshmasligi kerak', 422);
}

try {
    $pdo           = getDB();
    enforceFeatureEnabled($pdo, 'search_enabled');
    publishDueScheduledPosts($pdo);
    $currentUser   = getAuthUser(false);
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $cleanTag    = mb_strtolower(ltrim($q, '#@'), 'UTF-8');
    $likePattern = '%' . escapeLike($q) . '%';
    $tagPattern  = '%' . escapeLike($cleanTag) . '%';
    $users       = [];
    $hashtags    = [];
    $posts       = [];

    if ($type === 'all' || $type === 'users') {
        $uStmt = $pdo->prepare(
            "SELECT
                u.id,
                u.username,
                u.bio,
                u.avatar_path,
                (SELECT COUNT(*) FROM follows f WHERE f.following_id = u.id) AS followers_count,
                EXISTS(SELECT 1 FROM follows f2 WHERE f2.follower_id = :me AND f2.following_id = u.id) AS is_following
             FROM users u
             WHERE u.is_banned = 0 AND u.username LIKE :pattern ESCAPE '\\\\'
             ORDER BY followers_count DESC, u.username ASC
             LIMIT :limit"
        );
        $uStmt->bindValue(':me', $currentUserId, PDO::PARAM_INT);
        $uStmt->bindValue(':pattern', $tagPattern, PDO::PARAM_STR);
        $uStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $uStmt->execute();

        $users = array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'username'        => (string) $r['username'],
            'bio'             => $r['bio'] !== null ? (string) $r['bio'] : null,
            'avatar_path'     => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
            'followers_count' => (int) $r['followers_count'],
            'is_following'    => (bool) ((int) $r['is_following']),
        ], $uStmt->fetchAll());
    }

    if ($type === 'all' || $type === 'hashtags') {
        $hStmt = $pdo->prepare(
            "SELECT h.tag, COUNT(ph.post_id) AS posts_count
             FROM hashtags h
             INNER JOIN post_hashtags ph ON ph.hashtag_id = h.id
             WHERE h.tag LIKE :tag_pattern ESCAPE '\\\\'
             GROUP BY h.id, h.tag
             ORDER BY posts_count DESC, h.tag ASC
             LIMIT :limit"
        );
        $hStmt->bindValue(':tag_pattern', $tagPattern, PDO::PARAM_STR);
        $hStmt->bindValue(':limit', 8, PDO::PARAM_INT);
        $hStmt->execute();

        $hashtags = array_map(static fn (array $r): array => [
            'tag'         => (string) $r['tag'],
            'posts_count' => (int) $r['posts_count'],
        ], $hStmt->fetchAll());
    }

    if ($type === 'all' || $type === 'posts') {
        $privClause = $currentUserId > 0
            ? ' AND (u.is_private = 0 OR p.user_id = :priv_me OR EXISTS (SELECT 1 FROM follows fp WHERE fp.follower_id = :priv_fol AND fp.following_id = p.user_id))'
            : ' AND u.is_private = 0';

        $activeFilter = getActivePostFilterSql('p');
        $pSql = 'SELECT ' . getPostSelectColumns(':current_user_id', ':bm_user_id')
            . getPostFromJoins()
            . " WHERE u.is_banned = 0 AND p.status = 'published' AND p.thread_order = 1 AND {$activeFilter} {$privClause}
                AND ((p.price_uzs = 0 AND p.content LIKE :pattern ESCAPE '\\\\')
                     OR (p.price_uzs > 0 AND COALESCE(p.teaser_text, '') LIKE :teaser_pattern ESCAPE '\\\\'))
                ORDER BY p.created_at DESC, p.id DESC LIMIT :limit";

        $pStmt = $pdo->prepare($pSql);
        $pStmt->bindValue(':current_user_id', $currentUserId, PDO::PARAM_INT);
        $pStmt->bindValue(':bm_user_id', $currentUserId, PDO::PARAM_INT);
        if ($currentUserId > 0) {
            $pStmt->bindValue(':priv_me', $currentUserId, PDO::PARAM_INT);
            $pStmt->bindValue(':priv_fol', $currentUserId, PDO::PARAM_INT);
        }
        $pStmt->bindValue(':pattern', $likePattern, PDO::PARAM_STR);
        $pStmt->bindValue(':teaser_pattern', $likePattern, PDO::PARAM_STR);
        $pStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $pStmt->execute();

        $posts = array_map(
            static fn (array $row): array => formatPostRow($row, $currentUserId),
            $pStmt->fetchAll()
        );
        $posts = hydratePostsExtras($pdo, $posts, $currentUserId);
    }

    jsonResponse([
        'success'  => true,
        'query'    => $q,
        'users'    => $users,
        'hashtags' => $hashtags,
        'posts'    => $posts,
    ]);
} catch (PDOException $e) {
    error_log('Search PDO error: ' . $e->getMessage());
    jsonError('Qidiruvda xatolik yuz berdi', 500);
}
