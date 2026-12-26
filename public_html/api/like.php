<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

requireMethod('POST');

$user  = getAuthUser(true);
$input = getRequestData();

$postId   = (int) ($input['post_id'] ?? 0);
$reaction = array_key_exists('reaction', $input) ? strtolower(trim((string) $input['reaction'])) : null;
$allowed  = ['like', 'love', 'fire', 'laugh', 'wow'];

if ($postId <= 0) {
    jsonError('To\'g\'ri post_id yuborilishi shart', 422);
}
if ($reaction !== null && $reaction !== '' && !in_array($reaction, $allowed, true)) {
    jsonError('Noto\'g\'ri reaksiya turi', 422);
}

try {
    $pdo = getDB();
    enforceFeatureEnabled($pdo, 'likes_enabled');
    enforceRateLimit($pdo, 'write', (string) $user['id'], 40, 60);

    $postStmt = $pdo->prepare('SELECT id, user_id FROM posts WHERE id = :post_id LIMIT 1');
    $postStmt->execute([':post_id' => $postId]);
    $post = $postStmt->fetch();
    if (!$post) {
        jsonError('Post topilmadi', 404);
    }

    $userId   = (int) $user['id'];
    $authorId = (int) $post['user_id'];

    $pdo->beginTransaction();

    $currStmt = $pdo->prepare(
        'SELECT reaction FROM post_reactions WHERE post_id = :pid AND user_id = :uid LIMIT 1'
    );
    $currStmt->execute([':pid' => $postId, ':uid' => $userId]);
    $currReaction = $currStmt->fetchColumn();

    $checkLike = $pdo->prepare('SELECT id FROM likes WHERE post_id = :pid AND user_id = :uid LIMIT 1');
    $checkLike->execute([':pid' => $postId, ':uid' => $userId]);
    $existingLikeId = $checkLike->fetchColumn();

    $targetReaction = ($reaction === null || $reaction === '') ? 'like' : $reaction;
    $shouldRemove   = ($reaction === null && ($existingLikeId !== false || $currReaction !== false))
        || ($currReaction !== false && $currReaction === $targetReaction);

    if ($shouldRemove) {
        $pdo->prepare('DELETE FROM likes WHERE post_id = :pid AND user_id = :uid')
            ->execute([':pid' => $postId, ':uid' => $userId]);
        $pdo->prepare('DELETE FROM post_reactions WHERE post_id = :pid AND user_id = :uid')
            ->execute([':pid' => $postId, ':uid' => $userId]);
        $pdo->prepare("DELETE FROM notifications WHERE user_id = :uid AND actor_id = :aid AND type = 'like' AND post_id = :pid")
            ->execute([':uid' => $authorId, ':aid' => $userId, ':pid' => $postId]);
        $liked      = false;
        $myReaction = null;
    } else {
        if ($existingLikeId === false) {
            $pdo->prepare('INSERT IGNORE INTO likes (post_id, user_id) VALUES (:pid, :uid)')
                ->execute([':pid' => $postId, ':uid' => $userId]);
        }
        $pdo->prepare(
            'INSERT INTO post_reactions (post_id, user_id, reaction) VALUES (:pid, :uid, :react)
             ON DUPLICATE KEY UPDATE reaction = VALUES(reaction)'
        )->execute([':pid' => $postId, ':uid' => $userId, ':react' => $targetReaction]);

        $liked      = true;
        $myReaction = $targetReaction;
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM likes WHERE post_id = :post_id');
    $countStmt->execute([':post_id' => $postId]);
    $likesCount = (int) $countStmt->fetchColumn();

    $sumStmt = $pdo->prepare('SELECT reaction, COUNT(*) AS cnt FROM post_reactions WHERE post_id = :pid GROUP BY reaction');
    $sumStmt->execute([':pid' => $postId]);
    $summary = [];
    foreach ($sumStmt->fetchAll() as $row) {
        $summary[(string) $row['reaction']] = (int) $row['cnt'];
    }

    $pdo->commit();

    if ($liked) {
        createNotification($pdo, $authorId, $userId, 'like', $postId);
    }

    jsonResponse([
        'success'           => true,
        'post_id'           => $postId,
        'liked'             => $liked,
        'my_reaction'       => $myReaction,
        'likes_count'       => $likesCount,
        'reactions_summary' => empty($summary) ? new stdClass() : $summary,
    ]);
} catch (PDOException $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Like PDO error: ' . $e->getMessage());
    jsonError('Reaksiyani saqlashda xatolik yuz berdi', 500);
}
