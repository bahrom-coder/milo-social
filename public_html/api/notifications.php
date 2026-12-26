<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $user): void {
        if ($method === 'GET') {
            $action = strtolower(trim((string) ($_GET['action'] ?? '')));
            if ($action === 'vapid_public_key') {
                jsonResponse(['success' => true, 'vapid_public_key' => VAPID_PUBLIC_KEY]);
            } elseif ($action === 'preferences') {
                handleNotificationPreferences($pdo, (int) $user['id'], 'GET', []);
            }
            handleGetNotifications($pdo, (int) $user['id']);
        }

        $input  = getRequestData();
        $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'read')));

        if ($action === 'register_fcm') {
            handleRegisterFcm($pdo, (int) $user['id'], $input);
        } elseif ($action === 'subscribe_web_push') {
            handleSubscribeWebPush($pdo, (int) $user['id'], $input);
        } elseif ($action === 'preferences') {
            handleNotificationPreferences($pdo, (int) $user['id'], 'POST', $input);
        } else {
            handleMarkAsRead($pdo, (int) $user['id'], $input);
        }
    }, 'Notifications');
} catch (PDOException $e) {
    error_log('Notifications PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleGetNotifications(PDO $pdo, int $userId): never
{
    $limit  = max(1, min(50, (int) ($_GET['limit'] ?? 20)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    $unreadStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
    );
    $unreadStmt->execute([':uid' => $userId]);
    $unreadCount = (int) $unreadStmt->fetchColumn();

    $totalStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :uid');
    $totalStmt->execute([':uid' => $userId]);
    $total = (int) $totalStmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT
            n.id,
            n.type,
            n.post_id,
            n.is_read,
            n.created_at,
            a.id AS actor_id,
            a.username AS actor_username,
            a.avatar_path AS actor_avatar,
            CASE
                WHEN p.id IS NULL THEN NULL
                WHEN p.price_uzs > 0 AND p.user_id <> :uid_prev
                     AND NOT EXISTS (SELECT 1 FROM post_purchases pp WHERE pp.post_id = p.id AND pp.buyer_id = :uid_prev2)
                THEN COALESCE(NULLIF(p.teaser_text, ''), 'Pullik post')
                ELSE LEFT(p.content, 80)
            END AS post_preview
         FROM notifications n
         INNER JOIN users a ON a.id = n.actor_id
         LEFT JOIN posts p ON p.id = n.post_id
         WHERE n.user_id = :uid
         ORDER BY n.created_at DESC, n.id DESC
         LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':uid_prev', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':uid_prev2', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $items = array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'type'           => (string) $r['type'],
        'post_id'        => $r['post_id'] !== null ? (int) $r['post_id'] : null,
        'is_read'        => (bool) ((int) $r['is_read']),
        'created_at'     => (string) $r['created_at'],
        'actor_id'       => (int) $r['actor_id'],
        'actor_username' => (string) $r['actor_username'],
        'actor_avatar'   => $r['actor_avatar'] !== null ? (string) $r['actor_avatar'] : null,
        'post_preview'   => $r['post_preview'] !== null ? (string) $r['post_preview'] : null,
    ], $stmt->fetchAll());

    jsonResponse([
        'success'       => true,
        'unread_count'  => $unreadCount,
        'notifications' => $items,
        'pagination'    => [
            'limit'    => $limit,
            'offset'   => $offset,
            'total'    => $total,
            'has_more' => ($offset + count($items)) < $total,
        ],
    ]);
}

function handleMarkAsRead(PDO $pdo, int $userId, array $input): never
{
    $notifId = (int) ($input['id'] ?? 0);

    if ($notifId > 0) {
        $stmt = $pdo->prepare(
            'UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :uid'
        );
        $stmt->execute([
            ':id'  => $notifId,
            ':uid' => $userId,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0'
        );
        $stmt->execute([':uid' => $userId]);
    }

    $unreadStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = :uid AND is_read = 0'
    );
    $unreadStmt->execute([':uid' => $userId]);

    jsonResponse([
        'success'      => true,
        'unread_count' => (int) $unreadStmt->fetchColumn(),
    ]);
}

function handleRegisterFcm(PDO $pdo, int $userId, array $input): never
{
    $fcmToken = trim((string) ($input['fcm_token'] ?? ''));
    $platform = strtolower(trim((string) ($input['platform'] ?? 'android')));

    if ($fcmToken === '' || strlen($fcmToken) > 255) {
        jsonError('To\'g\'ri fcm_token yuborilishi shart', 422);
    }
    if (!in_array($platform, ['android', 'web'], true)) {
        $platform = 'android';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO device_tokens (user_id, fcm_token, platform)
         VALUES (:user_id, :fcm_token, :platform)
         ON DUPLICATE KEY UPDATE
            user_id = VALUES(user_id),
            platform = VALUES(platform),
            updated_at = NOW()'
    );
    $stmt->execute([
        ':user_id'   => $userId,
        ':fcm_token' => $fcmToken,
        ':platform'  => $platform,
    ]);

    jsonResponse([
        'success' => true,
        'message' => 'FCM token saqlandi',
    ]);
}

function handleSubscribeWebPush(PDO $pdo, int $userId, array $input): never
{
    $endpoint = trim((string) ($input['endpoint'] ?? ''));
    $keys     = is_array($input['keys'] ?? null) ? $input['keys'] : [];
    $p256dh   = trim((string) ($keys['p256dh'] ?? ''));
    $authKey  = trim((string) ($keys['auth'] ?? ''));

    if ($endpoint === '' || $p256dh === '' || $authKey === '') {
        jsonError('Web Push obuna ma\'lumotlari to\'liq emas', 422);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth_key)
         VALUES (:uid, :ep, :pk, :ak)
         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth_key = VALUES(auth_key)'
    );
    $stmt->execute([
        ':uid' => $userId,
        ':ep'  => $endpoint,
        ':pk'  => $p256dh,
        ':ak'  => $authKey,
    ]);

    jsonResponse(['success' => true, 'message' => 'Web Push obunasi saqlandi']);
}

function handleNotificationPreferences(PDO $pdo, int $userId, string $method, array $input): never
{
    $current = getUserNotificationPrefs($pdo, $userId);
    if ($method === 'GET') {
        $mChats = (int) $pdo->query("SELECT COUNT(*) FROM conversation_prefs WHERE user_id = {$userId} AND is_muted = 1")->fetchColumn();
        $mGrps  = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_members WHERE user_id = {$userId} AND is_muted = 1")->fetchColumn();
        jsonResponse([
            'success'      => true,
            'prefs'        => $current,
            'muted_chats'  => $mChats,
            'muted_groups' => $mGrps,
        ]);
    }

    $updated = [];
    foreach ($current as $k => $val) {
        $updated[$k] = array_key_exists($k, $input) ? (bool) $input[$k] : $val;
    }
    $pdo->prepare('UPDATE users SET notif_prefs = :np WHERE id = :id')
        ->execute([':np' => json_encode($updated), ':id' => $userId]);

    jsonResponse([
        'success' => true,
        'prefs'   => $updated,
        'message' => !empty($updated['dnd'])
            ? '🔕 "Bezovta qilmaslik" (DND) rejimi yoqildi!'
            : 'Bildirishnoma sozlamalari saqlandi!',
    ]);
}
