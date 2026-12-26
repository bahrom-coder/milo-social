<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

requireMethod('GET');

try {
    $pdo           = getDB();
    $currentUser   = getAuthUser(false);
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $tagsStmt = $pdo->query(
        'SELECT h.tag, COUNT(ph.post_id) AS posts_count
         FROM hashtags h
         INNER JOIN post_hashtags ph ON ph.hashtag_id = h.id
         GROUP BY h.id, h.tag
         ORDER BY posts_count DESC, h.tag ASC
         LIMIT 8'
    );
    $trendingTags = array_map(static fn (array $r): array => [
        'tag'         => (string) $r['tag'],
        'posts_count' => (int) $r['posts_count'],
    ], $tagsStmt->fetchAll());

    $usersStmt = $pdo->prepare(
        'SELECT
            u.id,
            u.username,
            u.bio,
            u.avatar_path,
            (SELECT COUNT(*) FROM follows f WHERE f.following_id = u.id) AS followers_count
         FROM users u
         WHERE u.is_banned = 0
           AND u.id <> :me1
           AND NOT EXISTS (SELECT 1 FROM follows f2 WHERE f2.follower_id = :me2 AND f2.following_id = u.id)
           AND NOT EXISTS (
               SELECT 1 FROM blocks bk
               WHERE (bk.blocker_id = :me3 AND bk.blocked_id = u.id)
                  OR (bk.blocker_id = u.id AND bk.blocked_id = :me4)
           )
         ORDER BY followers_count DESC, u.id DESC
         LIMIT 6'
    );
    $usersStmt->execute([
        ':me1' => $currentUserId,
        ':me2' => $currentUserId,
        ':me3' => $currentUserId,
        ':me4' => $currentUserId,
    ]);

    $suggestedUsers = array_map(static fn (array $r): array => [
        'id'              => (int) $r['id'],
        'username'        => (string) $r['username'],
        'bio'             => $r['bio'] !== null ? (string) $r['bio'] : null,
        'avatar_path'     => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'followers_count' => (int) $r['followers_count'],
    ], $usersStmt->fetchAll());

    jsonResponse([
        'success'         => true,
        'trending_tags'   => $trendingTags,
        'suggested_users' => $suggestedUsers,
    ]);
} catch (PDOException $e) {
    error_log('Discover PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}
