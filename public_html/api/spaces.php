<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    enforceFeatureEnabled($pdo, 'spaces_enabled');

    if ($method === 'GET') {
        $spaceId = (int) ($_GET['space_id'] ?? 0);
        if ($spaceId > 0) {
            handlePollSpace($pdo, $userId, $spaceId);
        }
        handleListSpaces($pdo, $userId);
    }

    $input  = getRequestData();
    $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));

    switch ($action) {
        case 'create':
            handleCreateSpace($pdo, $userId, $input);
            break;
        case 'join':
            handleJoinSpace($pdo, $userId, $input);
            break;
        case 'leave':
            handleLeaveSpace($pdo, $userId, $input);
            break;
        case 'raise_hand':
            handleRaiseHand($pdo, $userId, $input);
            break;
        case 'promote':
            handlePromoteParticipant($pdo, $userId, $input);
            break;
        case 'end':
            handleEndSpace($pdo, $userId, $input);
            break;
        default:
            jsonError('Noma\'lum spaces action', 400);
    }
} catch (PDOException $e) {
    error_log('Spaces PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListSpaces(PDO $pdo, int $userId): never
{
    $stmt = $pdo->query(
        "SELECT s.id, s.host_id, s.title, s.status, s.created_at, u.username AS host_username,
                (SELECT COUNT(*) FROM audio_space_participants p WHERE p.space_id = s.id) AS participants_count,
                (SELECT COUNT(*) FROM audio_space_participants p2 WHERE p2.space_id = s.id AND p2.role IN ('host', 'speaker')) AS speakers_count
         FROM audio_spaces s
         INNER JOIN users u ON u.id = s.host_id
         WHERE s.status = 'live' AND u.is_banned = 0
         ORDER BY s.id DESC
         LIMIT 30"
    );

    $spaces = array_map(static fn (array $r): array => [
        'id'                 => (int) $r['id'],
        'host_id'            => (int) $r['host_id'],
        'host_username'      => (string) $r['host_username'],
        'title'              => (string) $r['title'],
        'status'             => (string) $r['status'],
        'participants_count' => (int) $r['participants_count'],
        'speakers_count'     => (int) $r['speakers_count'],
        'is_host'            => (int) $r['host_id'] === $userId,
        'created_at'         => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse(['success' => true, 'spaces' => $spaces]);
}

function handleCreateSpace(PDO $pdo, int $hostId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $hostId, 10, 120);

    $title = trim((string) ($input['title'] ?? 'Ovozli xona'));
    if ($title === '') $title = 'Ovozli xona';
    if (mb_strlen($title, 'UTF-8') > 140) {
        jsonError('Xona nomi 140 belgidan oshmasligi kerak', 422);
    }

    $pdo->beginTransaction();
    $pdo->prepare("UPDATE audio_spaces SET status = 'ended', ended_at = NOW() WHERE host_id = :hid AND status = 'live'")
        ->execute([':hid' => $hostId]);

    $pdo->prepare("INSERT INTO audio_spaces (host_id, title, status) VALUES (:hid, :title, 'live')")
        ->execute([':hid' => $hostId, ':title' => $title]);
    $spaceId = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO audio_space_participants (space_id, user_id, role, hand_raised) VALUES (:sid, :uid, 'host', 0)")
        ->execute([':sid' => $spaceId, ':uid' => $hostId]);
    $pdo->commit();

    jsonResponse([
        'success'     => true,
        'space_id'    => $spaceId,
        'ice_servers' => getWebRtcIceServers(),
        'message'     => 'Audio xona ochildi',
    ], 201);
}

function handleJoinSpace(PDO $pdo, int $userId, array $input): never
{
    $spaceId = (int) ($input['space_id'] ?? 0);
    $sStmt = $pdo->prepare("SELECT id, host_id, title, status FROM audio_spaces WHERE id = :id LIMIT 1");
    $sStmt->execute([':id' => $spaceId]);
    $space = $sStmt->fetch();
    if (!$space || $space['status'] !== 'live') {
        jsonError('Audio xona topilmadi yoki yakunlangan', 404);
    }

    $hostId = (int) $space['host_id'];
    $role   = ($hostId === $userId) ? 'host' : 'listener';

    $pdo->prepare(
        'INSERT INTO audio_space_participants (space_id, user_id, role, hand_raised)
         VALUES (:sid, :uid, :role, 0)
         ON DUPLICATE KEY UPDATE joined_at = NOW()'
    )->execute([':sid' => $spaceId, ':uid' => $userId, ':role' => $role]);

    if ($userId !== $hostId) {
        $pdo->prepare(
            "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
             VALUES ('space', :cid, :sender, :target, 'join', '{}')"
        )->execute([':cid' => $spaceId, ':sender' => $userId, ':target' => $hostId]);
    }

    jsonResponse([
        'success'     => true,
        'space_id'    => $spaceId,
        'role'        => $role,
        'ice_servers' => getWebRtcIceServers(),
    ]);
}

function handleLeaveSpace(PDO $pdo, int $userId, array $input): never
{
    $spaceId = (int) ($input['space_id'] ?? 0);
    $pdo->prepare('DELETE FROM audio_space_participants WHERE space_id = :sid AND user_id = :uid')
        ->execute([':sid' => $spaceId, ':uid' => $userId]);

    $sStmt = $pdo->prepare('SELECT host_id FROM audio_spaces WHERE id = :id LIMIT 1');
    $sStmt->execute([':id' => $spaceId]);
    $hostId = (int) $sStmt->fetchColumn();
    if ($hostId > 0 && $hostId !== $userId) {
        $pdo->prepare(
            "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
             VALUES ('space', :cid, :sender, :target, 'leave', '{}')"
        )->execute([':cid' => $spaceId, ':sender' => $userId, ':target' => $hostId]);
    }

    jsonResponse(['success' => true]);
}

function handleRaiseHand(PDO $pdo, int $userId, array $input): never
{
    $spaceId = (int) ($input['space_id'] ?? 0);
    $pdo->prepare(
        'UPDATE audio_space_participants SET hand_raised = 1 - hand_raised WHERE space_id = :sid AND user_id = :uid'
    )->execute([':sid' => $spaceId, ':uid' => $userId]);

    $chk = $pdo->prepare('SELECT hand_raised FROM audio_space_participants WHERE space_id = :sid AND user_id = :uid LIMIT 1');
    $chk->execute([':sid' => $spaceId, ':uid' => $userId]);

    jsonResponse(['success' => true, 'hand_raised' => (bool) ((int) $chk->fetchColumn())]);
}

function handlePromoteParticipant(PDO $pdo, int $userId, array $input): never
{
    $spaceId  = (int) ($input['space_id'] ?? 0);
    $targetId = (int) ($input['user_id'] ?? 0);
    $newRole  = strtolower(trim((string) ($input['role'] ?? 'speaker')));
    if (!in_array($newRole, ['speaker', 'listener'], true)) {
        $newRole = 'speaker';
    }

    $sStmt = $pdo->prepare('SELECT host_id FROM audio_spaces WHERE id = :id LIMIT 1');
    $sStmt->execute([':id' => $spaceId]);
    if ((int) $sStmt->fetchColumn() !== $userId) {
        jsonError('Faqat xona egasi spiker tayinlay oladi', 403);
    }

    $pdo->prepare(
        'UPDATE audio_space_participants SET role = :role, hand_raised = 0 WHERE space_id = :sid AND user_id = :uid AND role <> \'host\''
    )->execute([':role' => $newRole, ':sid' => $spaceId, ':uid' => $targetId]);

    jsonResponse(['success' => true, 'user_id' => $targetId, 'role' => $newRole]);
}

function handleEndSpace(PDO $pdo, int $userId, array $input): never
{
    $spaceId = (int) ($input['space_id'] ?? 0);
    $pdo->prepare("UPDATE audio_spaces SET status = 'ended', ended_at = NOW() WHERE id = :sid AND host_id = :hid")
        ->execute([':sid' => $spaceId, ':hid' => $userId]);

    jsonResponse(['success' => true, 'message' => 'Audio xona yakunlandi']);
}

function handlePollSpace(PDO $pdo, int $userId, int $spaceId): never
{
    $afterId = max(0, (int) ($_GET['after_id'] ?? 0));

    $sStmt = $pdo->prepare(
        'SELECT s.id, s.host_id, s.title, s.status, u.username AS host_username
         FROM audio_spaces s INNER JOIN users u ON u.id = s.host_id WHERE s.id = :id LIMIT 1'
    );
    $sStmt->execute([':id' => $spaceId]);
    $space = $sStmt->fetch();
    if (!$space) {
        jsonError('Audio xona topilmadi', 404);
    }

    $pStmt = $pdo->prepare(
        'SELECT p.user_id, u.username, u.avatar_path, p.role, p.hand_raised
         FROM audio_space_participants p
         INNER JOIN users u ON u.id = p.user_id
         WHERE p.space_id = :sid
         ORDER BY FIELD(p.role, \'host\', \'speaker\', \'listener\'), p.hand_raised DESC, p.joined_at ASC'
    );
    $pStmt->execute([':sid' => $spaceId]);

    $participants = array_map(static fn (array $r): array => [
        'user_id'     => (int) $r['user_id'],
        'username'    => (string) $r['username'],
        'avatar_path' => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'role'        => (string) $r['role'],
        'hand_raised' => (bool) ((int) $r['hand_raised']),
    ], $pStmt->fetchAll());

    $sigStmt = $pdo->prepare(
        "SELECT id, sender_id, target_id, signal_type, payload, created_at
         FROM rtc_signals
         WHERE channel_type = 'space' AND channel_id = :cid AND target_id = :me AND id > :after_id
         ORDER BY id ASC LIMIT 50"
    );
    $sigStmt->bindValue(':cid', $spaceId, PDO::PARAM_INT);
    $sigStmt->bindValue(':me', $userId, PDO::PARAM_INT);
    $sigStmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
    $sigStmt->execute();

    $signals = array_map(static fn (array $r): array => [
        'id'          => (int) $r['id'],
        'sender_id'   => (int) $r['sender_id'],
        'target_id'   => (int) $r['target_id'],
        'signal_type' => (string) $r['signal_type'],
        'payload'     => (string) $r['payload'],
        'created_at'  => (string) $r['created_at'],
    ], $sigStmt->fetchAll());

    jsonResponse([
        'success'      => true,
        'space'        => [
            'id'            => (int) $space['id'],
            'host_id'       => (int) $space['host_id'],
            'host_username' => (string) $space['host_username'],
            'title'         => (string) $space['title'],
            'status'        => (string) $space['status'],
            'is_host'       => (int) $space['host_id'] === $userId,
        ],
        'participants' => $participants,
        'signals'      => $signals,
        'ice_servers'  => getWebRtcIceServers(),
    ]);
}
