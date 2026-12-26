<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    jsonError('GET metodi kerak', 405);
}

$token = getBearerToken();
if ($token === null && isset($_GET['token'])) {
    $cand = trim((string) $_GET['token']);
    if (preg_match('/^[a-f0-9]{64}$/i', $cand)) {
        $token = $cand;
    }
}

if ($token === null) {
    jsonError('Avtorizatsiya talab qilinadi', 401);
}

$pdo = getDB();
$uStmt = $pdo->prepare(
    'SELECT u.id, u.is_banned FROM user_tokens t
     INNER JOIN users u ON u.id = t.user_id
     WHERE t.token = :token AND t.expires_at > NOW() LIMIT 1'
);
$uStmt->execute([':token' => $token]);
$uRow = $uStmt->fetch();

if (!$uRow || (int) $uRow['is_banned'] === 1) {
    jsonError('Token yaroqsiz', 401);
}

$userId = (int) $uRow['id'];
$chatPartnerId = max(0, (int) ($_GET['chat_partner_id'] ?? 0));

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');
header('Connection: keep-alive');

if (function_exists('apache_setenv')) {
    @apache_setenv('no-gzip', '1');
}
while (ob_get_level() > 0) {
    @ob_end_flush();
}
@set_time_limit(20);

echo "retry: 2000\n";

$lastHash = '';
$loops = 8; // ~6.4 soniyalik sikl: EventSource qayta avtomatik ulanadi, PHP workerlar band bo'lmaydi

for ($i = 0; $i < $loops; $i++) {
    if (connection_aborted()) {
        break;
    }

    $q = $pdo->prepare(
        'SELECT
            (SELECT COUNT(*) FROM notifications WHERE user_id = :u1 AND is_read = 0) AS unread_notif,
            (SELECT COUNT(*) FROM messages WHERE receiver_id = :u2 AND is_read = 0) AS unread_dm,
            (SELECT COALESCE(MAX(id), 0) FROM messages WHERE receiver_id = :u3 OR sender_id = :u4) AS max_dm_id'
    );
    $q->execute([':u1' => $userId, ':u2' => $userId, ':u3' => $userId, ':u4' => $userId]);
    $row = $q->fetch();

    $isTyping = false;
    $partnerOnline = false;
    if ($chatPartnerId > 0) {
        $pStmt = $pdo->prepare(
            'SELECT (last_seen_at IS NOT NULL AND TIMESTAMPDIFF(SECOND, last_seen_at, NOW()) <= 120) AS is_online,
                    (typing_to_user_id = :me AND typing_until IS NOT NULL AND typing_until > NOW()) AS is_typing
             FROM users WHERE id = :pid LIMIT 1'
        );
        $pStmt->execute([':me' => $userId, ':pid' => $chatPartnerId]);
        $pr = $pStmt->fetch();
        if ($pr) {
            $partnerOnline = (bool) ((int) $pr['is_online']);
            $isTyping      = (bool) ((int) $pr['is_typing']);
        }
    }

    $payload = [
        'unread_notifications' => (int) ($row['unread_notif'] ?? 0),
        'unread_messages'      => (int) ($row['unread_dm'] ?? 0),
        'max_message_id'       => (int) ($row['max_dm_id'] ?? 0),
        'partner_online'       => $partnerOnline,
        'partner_typing'       => $isTyping,
    ];
    $json = (string) json_encode($payload);
    if ($json !== $lastHash) {
        $lastHash = $json;
        echo "event: state\n";
        echo "data: {$json}\n\n";
        @flush();
    } else {
        echo ": keepalive\n\n";
        @flush();
    }

    usleep(800000);
}
