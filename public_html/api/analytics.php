<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

requireMethod('GET');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    publishDueScheduledPosts($pdo);

    $sumStmt = $pdo->prepare(
        "SELECT
            SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_count,
            SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS drafts_count,
            SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_count,
            COALESCE(SUM(CASE WHEN status = 'published' THEN views_count ELSE 0 END), 0) AS total_views
         FROM posts WHERE user_id = :uid"
    );
    $sumStmt->execute([':uid' => $userId]);
    $sum = $sumStmt->fetch() ?: [];

    $engStmt = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM likes l INNER JOIN posts p ON p.id = l.post_id WHERE p.user_id = :u1) AS total_likes,
            (SELECT COUNT(*) FROM comments c INNER JOIN posts p ON p.id = c.post_id WHERE p.user_id = :u2) AS total_comments,
            (SELECT COUNT(*) FROM posts r INNER JOIN posts orig ON orig.id = r.repost_of_id WHERE orig.user_id = :u3) AS total_reposts,
            (SELECT COUNT(*) FROM follows WHERE following_id = :u4) AS followers_count'
    );
    $engStmt->execute([':u1' => $userId, ':u2' => $userId, ':u3' => $userId, ':u4' => $userId]);
    $eng = $engStmt->fetch() ?: [];

    $topStmt = $pdo->prepare(
        "SELECT p.id, LEFT(p.content, 90) AS preview, p.views_count, p.created_at,
                (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS likes_count,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
         FROM posts p
         WHERE p.user_id = :uid AND p.status = 'published'
         ORDER BY p.views_count DESC, likes_count DESC, p.id DESC
         LIMIT 5"
    );
    $topStmt->execute([':uid' => $userId]);

    $topPosts = array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'preview'        => (string) ($r['preview'] ?: '[Media / So\'rovnoma]'),
        'views_count'    => (int) $r['views_count'],
        'likes_count'    => (int) $r['likes_count'],
        'comments_count' => (int) $r['comments_count'],
        'created_at'     => (string) $r['created_at'],
    ], $topStmt->fetchAll());

    $amaStmt = $pdo->prepare('SELECT COUNT(*) FROM ama_questions WHERE recipient_id = :uid AND is_answered = 1');
    $amaStmt->execute([':uid' => $userId]);
    $amaCount = (int) $amaStmt->fetchColumn();

    jsonResponse([
        'success'   => true,
        'analytics' => [
            'published_count'    => (int) ($sum['published_count'] ?? 0),
            'drafts_count'       => (int) ($sum['drafts_count'] ?? 0),
            'scheduled_count'    => (int) ($sum['scheduled_count'] ?? 0),
            'total_views'        => (int) ($sum['total_views'] ?? 0),
            'total_likes'        => (int) ($eng['total_likes'] ?? 0),
            'total_comments'     => (int) ($eng['total_comments'] ?? 0),
            'total_reposts'      => (int) ($eng['total_reposts'] ?? 0),
            'followers_count'    => (int) ($eng['followers_count'] ?? 0),
            'karma_points'       => (int) ($user['karma_points'] ?? 0),
            'streak_days'        => (int) ($user['streak_days'] ?? 0),
            'karma_level'        => (string) ($user['karma_level'] ?? getKarmaLevelTitle(0)),
            'ama_answered_count' => $amaCount,
            'top_posts'          => $topPosts,
        ],
    ]);
} catch (PDOException $e) {
    error_log('Analytics PDO error: ' . $e->getMessage());
    jsonError('Statistikani yuklashda xatolik', 500);
}
