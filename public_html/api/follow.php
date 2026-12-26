<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');

try {
    $pdo = getDB();

    if ($method === 'GET') {
        $action = strtolower(trim((string) ($_GET['action'] ?? '')));
        if ($action === 'requests') {
            handleGetFollowRequests($pdo);
        }
        handleGetFollowList($pdo);
    } else {
        $input  = getRequestData();
        $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));
        if ($action === 'respond_request') {
            handleRespondFollowRequest($pdo, $input);
        }
        handleToggleFollow($pdo, $input);
    }
} catch (PDOException $e) {
    error_log('Follow PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleToggleFollow(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $targetUserId = (int) ($input['user_id'] ?? 0);
    $currentId    = (int) $user['id'];

    if ($targetUserId <= 0) {
        jsonError('To\'g\'ri user_id yuborilishi shart', 422);
    }
    if ($targetUserId === $currentId) {
        jsonError('O\'zingizga obuna bo\'la olmaysiz', 422);
    }

    $targetStmt = $pdo->prepare('SELECT id, is_banned, is_private FROM users WHERE id = :id LIMIT 1');
    $targetStmt->execute([':id' => $targetUserId]);
    $target = $targetStmt->fetch();
    if (!$target || (int) $target['is_banned'] === 1) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    if (isBlockedBetween($pdo, $currentId, $targetUserId)) {
        jsonError('Bloklangan foydalanuvchiga obuna bo\'lib bo\'lmaydi', 403);
    }

    $pdo->beginTransaction();

    $checkStmt = $pdo->prepare(
        'SELECT id FROM follows WHERE follower_id = :follower AND following_id = :following LIMIT 1'
    );
    $checkStmt->execute([':follower' => $currentId, ':following' => $targetUserId]);
    $existing = $checkStmt->fetch();

    $following = false;
    $requested = false;

    if ($existing) {
        $pdo->prepare('DELETE FROM follows WHERE id = :id')->execute([':id' => (int) $existing['id']]);
        $pdo->prepare("DELETE FROM notifications WHERE user_id = :uid AND actor_id = :aid AND type = 'follow'")
            ->execute([':uid' => $targetUserId, ':aid' => $currentId]);
    } elseif ((int) ($target['is_private'] ?? 0) === 1) {
        $reqChk = $pdo->prepare('SELECT 1 FROM follow_requests WHERE requester_id = :r AND target_id = :t LIMIT 1');
        $reqChk->execute([':r' => $currentId, ':t' => $targetUserId]);
        if ($reqChk->fetchColumn()) {
            $pdo->prepare('DELETE FROM follow_requests WHERE requester_id = :r AND target_id = :t')
                ->execute([':r' => $currentId, ':t' => $targetUserId]);
            $requested = false;
        } else {
            $pdo->prepare('INSERT INTO follow_requests (requester_id, target_id) VALUES (:r, :t)')
                ->execute([':r' => $currentId, ':t' => $targetUserId]);
            $requested = true;
        }
    } else {
        $pdo->prepare('INSERT INTO follows (follower_id, following_id) VALUES (:follower, :following)')
            ->execute([':follower' => $currentId, ':following' => $targetUserId]);
        $following = true;
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM follows WHERE following_id = :target_id');
    $countStmt->execute([':target_id' => $targetUserId]);
    $followersCount = (int) $countStmt->fetchColumn();

    $pdo->commit();

    if ($following) {
        createNotification($pdo, $targetUserId, $currentId, 'follow', null);
    } elseif ($requested) {
        createNotification($pdo, $targetUserId, $currentId, 'follow_request', null);
    }

    jsonResponse([
        'success'         => true,
        'user_id'         => $targetUserId,
        'following'       => $following,
        'requested'       => $requested,
        'followers_count' => $followersCount,
    ]);
}

function handleGetFollowRequests(PDO $pdo): never
{
    $user = getAuthUser(true);
    $uid  = (int) $user['id'];

    $stmt = $pdo->prepare(
        'SELECT u.id, u.username, u.bio, u.avatar_path, fr.created_at
         FROM follow_requests fr
         INNER JOIN users u ON u.id = fr.requester_id
         WHERE fr.target_id = :uid AND u.is_banned = 0
         ORDER BY fr.created_at DESC'
    );
    $stmt->execute([':uid' => $uid]);

    $requests = array_map(static fn (array $r): array => [
        'user_id'     => (int) $r['id'],
        'username'    => (string) $r['username'],
        'bio'         => $r['bio'] !== null ? (string) $r['bio'] : null,
        'avatar_path' => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'created_at'  => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse(['success' => true, 'requests' => $requests]);
}

function handleRespondFollowRequest(PDO $pdo, array $input): never
{
    $user        = getAuthUser(true);
    $uid         = (int) $user['id'];
    $requesterId = (int) ($input['user_id'] ?? 0);
    $accept      = !empty($input['accept']);

    if ($requesterId <= 0) {
        jsonError('To\'g\'ri user_id kerak', 422);
    }

    $del = $pdo->prepare('DELETE FROM follow_requests WHERE requester_id = :r AND target_id = :t');
    $del->execute([':r' => $requesterId, ':t' => $uid]);

    if ($accept && $del->rowCount() > 0) {
        $pdo->prepare('INSERT IGNORE INTO follows (follower_id, following_id) VALUES (:f, :t)')
            ->execute([':f' => $requesterId, ':t' => $uid]);
        createNotification($pdo, $uid, $requesterId, 'follow', null);
    }

    jsonResponse([
        'success'  => true,
        'accepted' => $accept,
        'message'  => $accept ? 'Obuna so\'rovi tasdiqlandi' : 'Obuna so\'rovi rad etildi',
    ]);
}

function handleGetFollowList(PDO $pdo): never
{
    $currentUser   = getAuthUser(false);
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $targetUserId = (int) ($_GET['user_id'] ?? $currentUserId);
    $type         = strtolower(trim((string) ($_GET['type'] ?? 'followers')));

    if ($targetUserId <= 0) {
        jsonError('To\'g\'ri user_id ko\'rsatilishi shart', 422);
    }

    if ($type === 'following') {
        $sql = 'SELECT u.id, u.username, u.bio, u.avatar_path,
                    EXISTS(SELECT 1 FROM follows f2 WHERE f2.follower_id = :me AND f2.following_id = u.id) AS is_following
                FROM follows f
                INNER JOIN users u ON u.id = f.following_id
                WHERE f.follower_id = :target_id AND u.is_banned = 0
                ORDER BY f.created_at DESC';
    } else {
        $type = 'followers';
        $sql = 'SELECT u.id, u.username, u.bio, u.avatar_path,
                    EXISTS(SELECT 1 FROM follows f2 WHERE f2.follower_id = :me AND f2.following_id = u.id) AS is_following
                FROM follows f
                INNER JOIN users u ON u.id = f.follower_id
                WHERE f.following_id = :target_id AND u.is_banned = 0
                ORDER BY f.created_at DESC';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':me', $currentUserId, PDO::PARAM_INT);
    $stmt->bindValue(':target_id', $targetUserId, PDO::PARAM_INT);
    $stmt->execute();

    $users = array_map(static fn (array $r): array => [
        'id'           => (int) $r['id'],
        'username'     => (string) $r['username'],
        'bio'          => $r['bio'] !== null ? (string) $r['bio'] : null,
        'avatar_path'  => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'is_following' => (bool) ((int) $r['is_following']),
    ], $stmt->fetchAll());

    jsonResponse([
        'success' => true,
        'type'    => $type,
        'users'   => $users,
    ]);
}
