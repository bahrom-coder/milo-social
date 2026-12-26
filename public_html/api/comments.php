<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST', 'PUT', 'PATCH', 'DELETE');

try {
    $pdo = getDB();

    if ($method === 'GET') {
        handleGetComments($pdo);
    }

    $input  = getRequestData();
    $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));

    if ($method === 'PUT' || $method === 'PATCH' || ($method === 'POST' && $action === 'update')) {
        enforceFeatureEnabled($pdo, 'comments_enabled');
        handleUpdateComment($pdo, $input);
    } elseif ($method === 'DELETE' || ($method === 'POST' && $action === 'delete')) {
        handleDeleteComment($pdo, $input);
    } else {
        enforceFeatureEnabled($pdo, 'comments_enabled');
        handleCreateComment($pdo, $input);
    }
} catch (PDOException $e) {
    error_log('Comments PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleGetComments(PDO $pdo): never
{
    $currentUser   = getAuthUser(false);
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $postId = (int) ($_GET['post_id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id ko\'rsatilishi shart', 422);
    }

    $postStmt = $pdo->prepare('SELECT id, user_id, price_uzs FROM posts WHERE id = :post_id LIMIT 1');
    $postStmt->execute([':post_id' => $postId]);
    $post = $postStmt->fetch();
    if (!$post) {
        jsonError('Post topilmadi', 404);
    }

    $postOwnerId = (int) $post['user_id'];
    if ($currentUserId > 0 && isBlockedBetween($pdo, $currentUserId, $postOwnerId)) {
        jsonError('Bu post izohlarini ko\'rib bo\'lmaydi', 403);
    }
    if (!hasPaidPostAccess($pdo, $postId, $postOwnerId, (int) ($post['price_uzs'] ?? 0), $currentUserId)) {
        jsonError('Pullik post izohlarini ko\'rish uchun avval postni oching', 402);
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, c.parent_comment_id, u.username, u.avatar_path AS author_avatar, c.content, c.sticker_code, c.created_at, c.updated_at
         FROM comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.post_id = :post_id AND u.is_banned = 0
         ORDER BY COALESCE(c.parent_comment_id, c.id) ASC, (c.parent_comment_id IS NOT NULL) ASC, c.id ASC'
    );
    $stmt->execute([':post_id' => $postId]);

    $comments = array_map(
        static fn (array $row): array => formatCommentRow($row, $currentUserId, $postOwnerId),
        $stmt->fetchAll()
    );

    jsonResponse([
        'success'  => true,
        'post_id'  => $postId,
        'comments' => $comments,
    ]);
}

function handleCreateComment(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceNotMaintenanceForWrite($pdo, $user);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $postId          = (int) ($input['post_id'] ?? 0);
    $parentCommentId = (int) ($input['parent_comment_id'] ?? 0);
    $content         = trim((string) ($input['content'] ?? ''));
    $stickerCode     = trim((string) ($input['sticker_code'] ?? ''));
    $stickerObj      = $stickerCode !== '' ? resolveSticker($stickerCode) : null;
    if ($stickerCode !== '' && $stickerObj === null) {
        jsonError('Noto\'g\'ri sticker_code', 422);
    }

    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id yuborilishi shart', 422);
    }

    $len = mb_strlen($content, 'UTF-8');
    if (($len === 0 && $stickerObj === null) || $len > 1000) {
        jsonError('Izoh matni 1-1000 belgi yoki stiker bo\'lishi kerak', 422);
    }
    if ($content !== '' && ($badWord = findBannedWordInText($pdo, $content)) !== null) {
        jsonError("Izoh matnida taqiqlangan so'z topildi ({$badWord})", 422);
    }

    $postStmt = $pdo->prepare('SELECT id, user_id, price_uzs FROM posts WHERE id = :post_id LIMIT 1');
    $postStmt->execute([':post_id' => $postId]);
    $post = $postStmt->fetch();
    if (!$post) {
        jsonError('Post topilmadi', 404);
    }

    $userId      = (int) $user['id'];
    $postOwnerId = (int) $post['user_id'];

    if (isBlockedBetween($pdo, $userId, $postOwnerId)) {
        jsonError('Bu postga izoh yozib bo\'lmaydi', 403);
    }
    if (!hasPaidPostAccess($pdo, $postId, $postOwnerId, (int) ($post['price_uzs'] ?? 0), $userId)) {
        jsonError('Pullik postga izoh yozish uchun avval postni oching', 402);
    }

    $parentAuthorId = 0;
    $resolvedParent = null;
    if ($parentCommentId > 0) {
        $pStmt = $pdo->prepare('SELECT id, post_id, user_id, parent_comment_id FROM comments WHERE id = :cid LIMIT 1');
        $pStmt->execute([':cid' => $parentCommentId]);
        $pRow = $pStmt->fetch();
        if (!$pRow || (int) $pRow['post_id'] !== $postId) {
            jsonError('Javob berilayotgan izoh topilmadi', 404);
        }
        $parentAuthorId = (int) $pRow['user_id'];
        $resolvedParent = ($pRow['parent_comment_id'] ?? null) !== null ? (int) $pRow['parent_comment_id'] : (int) $pRow['id'];
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO comments (post_id, user_id, parent_comment_id, content, sticker_code) VALUES (:post_id, :user_id, :parent_id, :content, :sticker)'
    );
    $insertStmt->execute([
        ':post_id'   => $postId,
        ':user_id'   => $userId,
        ':parent_id' => $resolvedParent,
        ':content'   => $content,
        ':sticker'   => $stickerObj ? $stickerObj['code'] : null,
    ]);

    $commentId = (int) $pdo->lastInsertId();

    $fetchStmt = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, c.parent_comment_id, u.username, u.avatar_path AS author_avatar, c.content, c.sticker_code, c.created_at, c.updated_at
         FROM comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.id = :id LIMIT 1'
    );
    $fetchStmt->execute([':id' => $commentId]);
    $row = $fetchStmt->fetch();

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM comments WHERE post_id = :post_id');
    $countStmt->execute([':post_id' => $postId]);
    $commentsCount = (int) $countStmt->fetchColumn();

    createNotification($pdo, $postOwnerId, $userId, 'comment', $postId);
    if ($parentAuthorId > 0 && $parentAuthorId !== $postOwnerId) {
        createNotification($pdo, $parentAuthorId, $userId, 'comment', $postId);
    }
    notifyMentions($pdo, $userId, $postId, $content);

    jsonResponse([
        'success'        => true,
        'message'        => 'Izoh qo\'shildi',
        'comment'        => formatCommentRow($row, $userId, $postOwnerId),
        'comments_count' => $commentsCount,
    ], 201);
}

function handleUpdateComment(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $commentId = (int) ($input['comment_id'] ?? $input['id'] ?? $_GET['id'] ?? 0);
    $content   = trim((string) ($input['content'] ?? ''));

    if ($commentId <= 0) {
        jsonError('To\'g\'ri comment_id yuborilishi shart', 422);
    }

    $len = mb_strlen($content, 'UTF-8');
    if ($len === 0 || $len > 1000) {
        jsonError('Izoh matni 1-1000 belgi oralig\'ida bo\'lishi kerak', 422);
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, p.user_id AS post_owner_id
         FROM comments c
         INNER JOIN posts p ON p.id = c.post_id
         WHERE c.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $commentId]);
    $existing = $stmt->fetch();

    if (!$existing) {
        jsonError('Izoh topilmadi', 404);
    }
    if ((int) $existing['user_id'] !== (int) $user['id']) {
        jsonError('Siz faqat o\'z izohingizni tahrirlashingiz mumkin', 403);
    }

    $pdo->prepare('UPDATE comments SET content = :content, updated_at = NOW() WHERE id = :id')
        ->execute([':content' => $content, ':id' => $commentId]);

    $fetchStmt = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, c.parent_comment_id, u.username, u.avatar_path AS author_avatar, c.content, c.sticker_code, c.created_at, c.updated_at
         FROM comments c
         INNER JOIN users u ON u.id = c.user_id
         WHERE c.id = :id LIMIT 1'
    );
    $fetchStmt->execute([':id' => $commentId]);

    jsonResponse([
        'success' => true,
        'message' => 'Izoh yangilandi',
        'comment' => formatCommentRow($fetchStmt->fetch(), (int) $user['id'], (int) $existing['post_owner_id']),
    ]);
}

function handleDeleteComment(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $commentId = (int) ($input['comment_id'] ?? $input['id'] ?? $_GET['id'] ?? 0);
    if ($commentId <= 0) {
        jsonError('To\'g\'ri comment_id yuborilishi shart', 422);
    }

    $stmt = $pdo->prepare(
        'SELECT c.id, c.post_id, c.user_id, p.user_id AS post_owner_id
         FROM comments c
         INNER JOIN posts p ON p.id = c.post_id
         WHERE c.id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $commentId]);
    $existing = $stmt->fetch();

    if (!$existing) {
        jsonError('Izoh topilmadi', 404);
    }

    $userId = (int) $user['id'];
    if ((int) $existing['user_id'] !== $userId && (int) $existing['post_owner_id'] !== $userId && ($user['role'] ?? 'user') !== 'admin') {
        jsonError('Bu izohni o\'chirishga ruxsatingiz yo\'q', 403);
    }

    $pdo->prepare('DELETE FROM comments WHERE id = :id')->execute([':id' => $commentId]);

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM comments WHERE post_id = :post_id');
    $countStmt->execute([':post_id' => (int) $existing['post_id']]);

    jsonResponse([
        'success'        => true,
        'message'        => 'Izoh o\'chirildi',
        'comment_id'     => $commentId,
        'post_id'        => (int) $existing['post_id'],
        'comments_count' => (int) $countStmt->fetchColumn(),
    ]);
}

function formatCommentRow(array $row, int $currentUserId = 0, int $postOwnerId = 0): array
{
    $authorId = (int) $row['user_id'];
    return [
        'id'                => (int) $row['id'],
        'post_id'           => (int) $row['post_id'],
        'user_id'           => $authorId,
        'parent_comment_id' => ($row['parent_comment_id'] ?? null) !== null ? (int) $row['parent_comment_id'] : null,
        'username'          => (string) $row['username'],
        'author_avatar'     => ($row['author_avatar'] ?? null) !== null ? (string) $row['author_avatar'] : null,
        'content'           => (string) $row['content'],
        'sticker'           => resolveSticker($row['sticker_code'] ?? null),
        'created_at'        => (string) $row['created_at'],
        'updated_at'        => ($row['updated_at'] ?? null) !== null ? (string) $row['updated_at'] : null,
        'is_owner'          => $currentUserId > 0 && $authorId === $currentUserId,
        'can_delete'        => $currentUserId > 0 && ($authorId === $currentUserId || $postOwnerId === $currentUserId),
    ];
}
