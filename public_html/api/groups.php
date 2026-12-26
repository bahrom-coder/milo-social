<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    enforceFeatureEnabled($pdo, 'groups_enabled');

    if ($method === 'GET') {
        $groupId = (int) ($_GET['group_id'] ?? 0);
        if ($groupId > 0) {
            handleGetGroupThread($pdo, $userId, $groupId);
        }
        handleListGroups($pdo, $userId);
    }

    $input  = empty($_POST) ? getRequestData() : $_POST;
    $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));

    switch ($action) {
        case 'create':
            handleCreateGroup($pdo, $userId, $input);
            break;
        case 'join':
            handleToggleJoinGroup($pdo, $userId, $input);
            break;
        case 'send':
            handleSendGroupMessage($pdo, $userId, $input);
            break;
        case 'pin':
            handlePinGroupMessage($pdo, $userId, $input);
            break;
        default:
            jsonError('Noma\'lum groups action', 400);
    }
} catch (PDOException $e) {
    error_log('Groups PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListGroups(PDO $pdo, int $userId): never
{
    $stmt = $pdo->prepare(
        'SELECT
            g.id,
            g.owner_id,
            g.name,
            g.description,
            g.kind,
            g.created_at,
            u.username AS owner_username,
            (SELECT COUNT(*) FROM chat_group_members m WHERE m.group_id = g.id) AS members_count,
            EXISTS(SELECT 1 FROM chat_group_members m2 WHERE m2.group_id = g.id AND m2.user_id = :me) AS is_member
         FROM chat_groups g
         INNER JOIN users u ON u.id = g.owner_id
         ORDER BY is_member DESC, g.id DESC
         LIMIT 50'
    );
    $stmt->execute([':me' => $userId]);

    $groups = array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'owner_id'       => (int) $r['owner_id'],
        'owner_username' => (string) $r['owner_username'],
        'name'           => (string) $r['name'],
        'description'    => $r['description'] !== null ? (string) $r['description'] : null,
        'kind'           => (string) $r['kind'],
        'members_count'  => (int) $r['members_count'],
        'is_member'      => (bool) ((int) $r['is_member']),
        'is_owner'       => (int) $r['owner_id'] === $userId,
        'created_at'     => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse(['success' => true, 'groups' => $groups]);
}

function handleCreateGroup(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 10, 120);

    $name = trim((string) ($input['name'] ?? ''));
    $desc = trim((string) ($input['description'] ?? ''));
    $kind = strtolower(trim((string) ($input['kind'] ?? 'group')));
    if (!in_array($kind, ['group', 'channel'], true)) {
        $kind = 'group';
    }

    $len = mb_strlen($name, 'UTF-8');
    if ($len < 2 || $len > 80) {
        jsonError('Nomi 2-80 belgi bo\'lishi kerak', 422);
    }

    $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO chat_groups (owner_id, name, description, kind) VALUES (:oid, :name, :desc, :kind)');
    $ins->execute([
        ':oid'  => $userId,
        ':name' => $name,
        ':desc' => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null,
        ':kind' => $kind,
    ]);
    $gid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'owner')")
        ->execute([':gid' => $gid, ':uid' => $userId]);
    $pdo->commit();

    jsonResponse([
        'success'  => true,
        'group_id' => $gid,
        'message'  => $kind === 'channel' ? 'Kanal yaratildi' : 'Guruh yaratildi',
    ], 201);
}

function handleToggleJoinGroup(PDO $pdo, int $userId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    if ($groupId <= 0) {
        jsonError('group_id kerak', 422);
    }

    $gStmt = $pdo->prepare('SELECT owner_id FROM chat_groups WHERE id = :id LIMIT 1');
    $gStmt->execute([':id' => $groupId]);
    $ownerId = $gStmt->fetchColumn();
    if ($ownerId === false) {
        jsonError('Guruh/kanal topilmadi', 404);
    }
    if ((int) $ownerId === $userId) {
        jsonError('Egasi o\'z guruhidan chiqa olmaydi', 422);
    }

    $chk = $pdo->prepare('SELECT 1 FROM chat_group_members WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $chk->execute([':gid' => $groupId, ':uid' => $userId]);
    if ($chk->fetchColumn()) {
        $pdo->prepare('DELETE FROM chat_group_members WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $userId]);
        $joined = false;
    } else {
        $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'member')")
            ->execute([':gid' => $groupId, ':uid' => $userId]);
        $joined = true;
    }

    jsonResponse(['success' => true, 'group_id' => $groupId, 'joined' => $joined]);
}

function handleGetGroupThread(PDO $pdo, int $userId, int $groupId): never
{
    $gStmt = $pdo->prepare(
        'SELECT g.id, g.owner_id, g.name, g.description, g.kind,
                EXISTS(SELECT 1 FROM chat_group_members m WHERE m.group_id = g.id AND m.user_id = :me) AS is_member
         FROM chat_groups g WHERE g.id = :gid LIMIT 1'
    );
    $gStmt->execute([':me' => $userId, ':gid' => $groupId]);
    $group = $gStmt->fetch();
    if (!$group) {
        jsonError('Guruh/kanal topilmadi', 404);
    }

    $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
    $mStmt = $pdo->prepare(
        'SELECT gm.id, gm.sender_id, u.username, u.avatar_path, gm.content, gm.image_path, gm.audio_path,
                gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.created_at
         FROM chat_group_messages gm
         INNER JOIN users u ON u.id = gm.sender_id
         WHERE gm.group_id = :gid AND gm.id > :after_id
         ORDER BY gm.id ASC
         LIMIT 100'
    );
    $mStmt->bindValue(':gid', $groupId, PDO::PARAM_INT);
    $mStmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
    $mStmt->execute();

    $messages = array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'sender_id'      => (int) $r['sender_id'],
        'username'       => (string) $r['username'],
        'content'        => (string) $r['content'],
        'image_path'     => $r['image_path'] !== null ? (string) $r['image_path'] : null,
        'audio_path'     => $r['audio_path'] !== null ? (string) $r['audio_path'] : null,
        'file_path'      => ($r['file_path'] ?? null) !== null ? (string) $r['file_path'] : null,
        'file_name'      => ($r['file_name'] ?? null) !== null ? (string) $r['file_name'] : null,
        'file_size'      => ($r['file_size'] ?? null) !== null ? (int) $r['file_size'] : null,
        'forwarded_from' => ($r['forwarded_from_username'] ?? null) !== null ? (string) $r['forwarded_from_username'] : null,
        'is_pinned'      => (bool) ((int) ($r['is_pinned'] ?? 0)),
        'is_mine'        => (int) $r['sender_id'] === $userId,
        'created_at'     => (string) $r['created_at'],
    ], $mStmt->fetchAll());

    $pinSt = $pdo->prepare(
        'SELECT gm.id, gm.content, gm.file_name, u.username FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.group_id = :gid AND gm.is_pinned = 1 ORDER BY gm.id DESC LIMIT 1'
    );
    $pinSt->execute([':gid' => $groupId]);
    $pinRow = $pinSt->fetch();
    $pinned = $pinRow ? [
        'id'      => (int) $pinRow['id'],
        'sender'  => (string) $pinRow['username'],
        'preview' => (string) ($pinRow['content'] !== '' ? mb_substr((string) $pinRow['content'], 0, 90, 'UTF-8') : ($pinRow['file_name'] ? ('Fayl: ' . $pinRow['file_name']) : '[Media]')),
    ] : null;

    $isOwner  = (int) $group['owner_id'] === $userId;
    $isMember = (bool) ((int) $group['is_member']);

    jsonResponse([
        'success' => true,
        'group'   => [
            'id'             => (int) $group['id'],
            'name'           => (string) $group['name'],
            'description'    => $group['description'] !== null ? (string) $group['description'] : null,
            'kind'           => (string) $group['kind'],
            'is_member'      => $isMember,
            'is_owner'       => $isOwner,
            'can_post'       => $group['kind'] === 'channel' ? $isOwner : $isMember,
            'pinned_message' => $pinned,
        ],
        'messages' => $messages,
    ]);
}

function handleSendGroupMessage(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $groupId = (int) ($input['group_id'] ?? 0);
    $content = trim((string) ($input['content'] ?? ''));

    $gStmt = $pdo->prepare('SELECT owner_id, kind FROM chat_groups WHERE id = :id LIMIT 1');
    $gStmt->execute([':id' => $groupId]);
    $group = $gStmt->fetch();
    if (!$group) {
        jsonError('Guruh/kanal topilmadi', 404);
    }

    if ($group['kind'] === 'channel' && (int) $group['owner_id'] !== $userId) {
        jsonError('Kanalga faqat egasi xabar yoza oladi', 403);
    }

    $mChk = $pdo->prepare('SELECT 1 FROM chat_group_members WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $mChk->execute([':gid' => $groupId, ':uid' => $userId]);
    if (!$mChk->fetchColumn()) {
        jsonError('Avval guruhga qo\'shiling', 403);
    }

    $hasImage = isset($_FILES['image'])
        && is_array($_FILES['image'])
        && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasAudio = isset($_FILES['audio'])
        && is_array($_FILES['audio'])
        && (int) ($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasDoc = isset($_FILES['document'])
        && is_array($_FILES['document'])
        && (int) ($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($content === '' && !$hasImage && !$hasAudio && !$hasDoc) {
        jsonError('Xabar matnini yozing yoki media/fayl biriktiring', 422);
    }

    $imagePath = $hasImage ? saveProcessedImage($_FILES['image'], 'grp', 1200) : null;
    $audioPath = $hasAudio ? saveUploadedMedia($_FILES['audio'], 'audio') : null;
    $docMeta   = $hasDoc ? saveUploadedDocument($_FILES['document']) : null;

    try {
        $ins = $pdo->prepare(
            'INSERT INTO chat_group_messages (group_id, sender_id, content, image_path, audio_path, file_path, file_name, file_size)
             VALUES (:gid, :sid, :content, :img, :aud, :fp, :fn, :fs)'
        );
        $ins->execute([
            ':gid'     => $groupId,
            ':sid'     => $userId,
            ':content' => $content,
            ':img'     => $imagePath,
            ':aud'     => $audioPath,
            ':fp'      => $docMeta ? $docMeta['path'] : null,
            ':fn'      => $docMeta ? $docMeta['name'] : null,
            ':fs'      => $docMeta ? $docMeta['size'] : null,
        ]);
        $msgId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        deleteUploadedFile($imagePath);
        deleteUploadedFile($audioPath);
        if ($docMeta) deleteUploadedFile($docMeta['path']);
        throw $e;
    }

    $fetch = $pdo->prepare(
        'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.image_path, gm.audio_path, gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.created_at
         FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $msgId]);
    $r = $fetch->fetch();

    jsonResponse([
        'success' => true,
        'message' => [
            'id'             => (int) $r['id'],
            'sender_id'      => (int) $r['sender_id'],
            'username'       => (string) $r['username'],
            'content'        => (string) $r['content'],
            'image_path'     => $r['image_path'] !== null ? (string) $r['image_path'] : null,
            'audio_path'     => $r['audio_path'] !== null ? (string) $r['audio_path'] : null,
            'file_path'      => ($r['file_path'] ?? null) !== null ? (string) $r['file_path'] : null,
            'file_name'      => ($r['file_name'] ?? null) !== null ? (string) $r['file_name'] : null,
            'file_size'      => ($r['file_size'] ?? null) !== null ? (int) $r['file_size'] : null,
            'forwarded_from' => ($r['forwarded_from_username'] ?? null) !== null ? (string) $r['forwarded_from_username'] : null,
            'is_pinned'      => (bool) ((int) ($r['is_pinned'] ?? 0)),
            'is_mine'        => true,
            'created_at'     => (string) $r['created_at'],
        ],
    ], 201);
}

function handlePinGroupMessage(PDO $pdo, int $userId, array $input): never
{
    $msgId = (int) ($input['message_id'] ?? 0);
    if ($msgId <= 0) jsonError('message_id kerak', 422);

    $st = $pdo->prepare(
        'SELECT gm.id, gm.group_id, gm.is_pinned, g.owner_id
         FROM chat_group_messages gm INNER JOIN chat_groups g ON g.id = gm.group_id
         WHERE gm.id = :id LIMIT 1'
    );
    $st->execute([':id' => $msgId]);
    $row = $st->fetch();
    if (!$row) jsonError('Xabar topilmadi', 404);
    if ((int) $row['owner_id'] !== $userId) jsonError('Faqat guruh/kanal egasi xabarni qotira oladi', 403);

    $nextPin = ((int) $row['is_pinned'] === 1) ? 0 : 1;
    $pdo->prepare('UPDATE chat_group_messages SET is_pinned = 0 WHERE group_id = :gid')->execute([':gid' => (int) $row['group_id']]);
    if ($nextPin === 1) {
        $pdo->prepare('UPDATE chat_group_messages SET is_pinned = 1 WHERE id = :id')->execute([':id' => $msgId]);
    }
    jsonResponse(['success' => true, 'is_pinned' => $nextPin === 1]);
}
