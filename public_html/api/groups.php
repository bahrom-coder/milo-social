<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $userId): void {
        enforceFeatureEnabled($pdo, 'groups_enabled');

        if ($method === 'GET') {
            $action  = strtolower(trim((string) ($_GET['action'] ?? '')));
            $groupId = (int) ($_GET['group_id'] ?? 0);
            if ($action === 'members' && $groupId > 0) {
                handleListGroupMembers($pdo, $userId, $groupId);
            }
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
            case 'join_by_invite':
                handleJoinByInvite($pdo, $userId, $input);
                break;
            case 'send':
                handleSendGroupMessage($pdo, $userId, $input);
                break;
            case 'vote_poll':
                handleVoteGroupPoll($pdo, $userId, $input);
                break;
            case 'pin':
                handlePinGroupMessage($pdo, $userId, $input);
                break;
            case 'delete_message':
                handleDeleteGroupMessageByMod($pdo, $userId, $input);
                break;
            case 'manage_member':
                handleManageGroupMember($pdo, $userId, $input);
                break;
            case 'update_info':
                handleUpdateGroupInfo($pdo, $userId, $input);
                break;
            case 'regenerate_invite':
                handleRegenerateGroupInvite($pdo, $userId, $input);
                break;
            case 'mute_chat':
                handleToggleGroupMute($pdo, $userId, $input);
                break;
            default:
                jsonError('Noma\'lum groups action', 400);
        }
    }, 'Groups');
} catch (PDOException $e) {
    error_log('Groups PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function getGroupMemberRole(PDO $pdo, int $groupId, int $userId): ?string
{
    $st = $pdo->prepare('SELECT role FROM chat_group_members WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $st->execute([':gid' => $groupId, ':uid' => $userId]);
    $role = $st->fetchColumn();
    return $role !== false ? (string) $role : null;
}

function handleListGroups(PDO $pdo, int $userId): never
{
    $kindFilter = strtolower(trim((string) ($_GET['kind'] ?? 'all')));
    $where = in_array($kindFilter, ['group', 'channel'], true) ? 'WHERE g.kind = :kind' : '';

    $stmt = $pdo->prepare(
        "SELECT
            g.id,
            g.owner_id,
            g.name,
            g.description,
            g.kind,
            g.invite_token,
            g.is_verified,
            g.is_frozen,
            g.created_at,
            u.username AS owner_username,
            (SELECT COUNT(*) FROM chat_group_members m WHERE m.group_id = g.id) AS members_count,
            COALESCE(me.role, '') AS my_role,
            COALESCE(me.is_muted, 0) AS is_muted
         FROM chat_groups g
         INNER JOIN users u ON u.id = g.owner_id
         LEFT JOIN chat_group_members me ON me.group_id = g.id AND me.user_id = :me
         {$where}
         ORDER BY (me.user_id IS NOT NULL) DESC, g.is_verified DESC, g.id DESC
         LIMIT 50"
    );
    $stmt->bindValue(':me', $userId, PDO::PARAM_INT);
    if ($where !== '') {
        $stmt->bindValue(':kind', $kindFilter, PDO::PARAM_STR);
    }
    $stmt->execute();

    $groups = array_map(static function (array $r) use ($userId): array {
        $myRole  = (string) ($r['my_role'] ?? '');
        $isOwner = (int) $r['owner_id'] === $userId;
        $isAdmin = $isOwner || $myRole === 'admin';
        return [
            'id'             => (int) $r['id'],
            'owner_id'       => (int) $r['owner_id'],
            'owner_username' => (string) $r['owner_username'],
            'name'           => (string) $r['name'],
            'description'    => $r['description'] !== null ? (string) $r['description'] : null,
            'kind'           => (string) $r['kind'],
            'is_verified'    => (bool) ((int) ($r['is_verified'] ?? 0)),
            'is_frozen'      => (bool) ((int) ($r['is_frozen'] ?? 0)),
            'invite_token'   => $isAdmin && !empty($r['invite_token']) ? (string) $r['invite_token'] : null,
            'members_count'  => (int) $r['members_count'],
            'is_member'      => $myRole !== '',
            'my_role'        => $myRole !== '' ? $myRole : null,
            'is_owner'       => $isOwner,
            'is_admin'       => $isAdmin,
            'is_muted'       => (bool) ((int) ($r['is_muted'] ?? 0)),
            'created_at'     => (string) $r['created_at'],
        ];
    }, $stmt->fetchAll());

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

    $inviteToken = strtoupper(bin2hex(random_bytes(5)));
    $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO chat_groups (owner_id, name, description, kind, invite_token) VALUES (:oid, :name, :desc, :kind, :tok)');
    $ins->execute([
        ':oid'  => $userId,
        ':name' => $name,
        ':desc' => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null,
        ':kind' => $kind,
        ':tok'  => $inviteToken,
    ]);
    $gid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'owner')")
        ->execute([':gid' => $gid, ':uid' => $userId]);
    $pdo->commit();

    jsonResponse([
        'success'      => true,
        'group_id'     => $gid,
        'invite_token' => $inviteToken,
        'message'      => $kind === 'channel' ? 'Kanal yaratildi' : 'Guruh yaratildi',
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

function handleJoinByInvite(PDO $pdo, int $userId, array $input): never
{
    $token = strtoupper(trim((string) ($input['invite_token'] ?? $input['token'] ?? '')));
    if ($token === '') jsonError('invite_token kerak', 422);

    $st = $pdo->prepare('SELECT id, name, kind FROM chat_groups WHERE invite_token = :t LIMIT 1');
    $st->execute([':t' => $token]);
    $g = $st->fetch();
    if (!$g) {
        jsonError('Taklif havolasi noto\'g\'ri yoki eskirgan', 404);
    }
    $gid = (int) $g['id'];

    $pdo->prepare("INSERT IGNORE INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'member')")
        ->execute([':gid' => $gid, ':uid' => $userId]);

    jsonResponse([
        'success'  => true,
        'group_id' => $gid,
        'name'     => (string) $g['name'],
        'kind'     => (string) $g['kind'],
        'message'  => "\"{$g['name']}\" safiga qo'shildingiz!",
    ]);
}

function hydrateGroupMessagePolls(PDO $pdo, array $rows, int $userId): array
{
    $pollMsgIds = [];
    foreach ($rows as $r) {
        if (!empty($r['poll_json'])) {
            $pollMsgIds[] = (int) $r['id'];
        }
    }
    $votesByMsg = [];
    $myVoteByMsg = [];
    if ($pollMsgIds !== []) {
        $in = implode(',', $pollMsgIds);
        $vSt = $pdo->query("SELECT message_id, option_idx, user_id FROM chat_group_poll_votes WHERE message_id IN ({$in})");
        foreach ($vSt->fetchAll() as $v) {
            $mid = (int) $v['message_id'];
            $oid = (int) $v['option_idx'];
            $votesByMsg[$mid][$oid] = ($votesByMsg[$mid][$oid] ?? 0) + 1;
            if ((int) $v['user_id'] === $userId) {
                $myVoteByMsg[$mid] = $oid;
            }
        }
    }

    return array_map(static function (array $r) use ($userId, $votesByMsg, $myVoteByMsg): array {
        $mid  = (int) $r['id'];
        $poll = null;
        if (!empty($r['poll_json'])) {
            $raw = json_decode((string) $r['poll_json'], true);
            if (is_array($raw) && !empty($raw['question']) && is_array($raw['options'] ?? null)) {
                $totalVotes = 0;
                $opts = [];
                foreach (array_values($raw['options']) as $idx => $optText) {
                    $cnt = (int) ($votesByMsg[$mid][$idx] ?? 0);
                    $totalVotes += $cnt;
                    $opts[] = [
                        'index' => $idx,
                        'idx'   => $idx,
                        'text'  => (string) $optText,
                        'votes' => $cnt,
                    ];
                }
                $poll = [
                    'question'    => (string) $raw['question'],
                    'options'     => $opts,
                    'total_votes' => $totalVotes,
                    'my_vote'     => $myVoteByMsg[$mid] ?? null,
                ];
            }
        }

        return [
            'id'             => $mid,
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
            'poll'           => $poll,
            'is_mine'        => (int) $r['sender_id'] === $userId,
            'created_at'     => (string) $r['created_at'],
        ];
    }, $rows);
}

function handleGetGroupThread(PDO $pdo, int $userId, int $groupId): never
{
    $gStmt = $pdo->prepare(
        "SELECT g.id, g.owner_id, g.name, g.description, g.kind, g.invite_token, g.is_verified, g.is_frozen,
                COALESCE(me.role, '') AS my_role,
                COALESCE(me.is_muted, 0) AS is_muted
         FROM chat_groups g
         LEFT JOIN chat_group_members me ON me.group_id = g.id AND me.user_id = :me
         WHERE g.id = :gid LIMIT 1"
    );
    $gStmt->execute([':me' => $userId, ':gid' => $groupId]);
    $group = $gStmt->fetch();
    if (!$group) {
        jsonError('Guruh/kanal topilmadi', 404);
    }

    $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
    $mStmt = $pdo->prepare(
        'SELECT gm.id, gm.sender_id, u.username, u.avatar_path, gm.content, gm.image_path, gm.audio_path,
                gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.poll_json, gm.created_at
         FROM chat_group_messages gm
         INNER JOIN users u ON u.id = gm.sender_id
         WHERE gm.group_id = :gid AND gm.id > :after_id
         ORDER BY gm.id ASC
         LIMIT 100'
    );
    $mStmt->bindValue(':gid', $groupId, PDO::PARAM_INT);
    $mStmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
    $mStmt->execute();
    $messages = hydrateGroupMessagePolls($pdo, $mStmt->fetchAll(), $userId);

    $pinSt = $pdo->prepare(
        'SELECT gm.id, gm.content, gm.file_name, gm.poll_json, u.username FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.group_id = :gid AND gm.is_pinned = 1 ORDER BY gm.id DESC LIMIT 1'
    );
    $pinSt->execute([':gid' => $groupId]);
    $pinRow = $pinSt->fetch();
    $pinned = $pinRow ? [
        'id'              => (int) $pinRow['id'],
        'sender'          => (string) $pinRow['username'],
        'sender_username' => (string) $pinRow['username'],
        'preview'         => (string) ($pinRow['content'] !== '' ? mb_substr((string) $pinRow['content'], 0, 90, 'UTF-8') : (!empty($pinRow['poll_json']) ? '📊 So\'rovnoma' : ($pinRow['file_name'] ? ('Fayl: ' . $pinRow['file_name']) : '[Media]'))),
    ] : null;

    $isOwner  = (int) $group['owner_id'] === $userId;
    $myRole   = (string) ($group['my_role'] ?? '');
    $isMember = $myRole !== '';
    $isAdmin  = $isOwner || $myRole === 'admin';
    $isFrozen = (bool) ((int) ($group['is_frozen'] ?? 0));

    jsonResponse([
        'success'        => true,
        'pinned_message' => $pinned,
        'group'          => [
            'id'             => (int) $group['id'],
            'name'           => (string) $group['name'],
            'description'    => $group['description'] !== null ? (string) $group['description'] : null,
            'kind'           => (string) $group['kind'],
            'is_verified'    => (bool) ((int) ($group['is_verified'] ?? 0)),
            'is_frozen'      => $isFrozen,
            'invite_token'   => $isAdmin && !empty($group['invite_token']) ? (string) $group['invite_token'] : null,
            'is_member'      => $isMember,
            'my_role'        => $myRole !== '' ? $myRole : null,
            'is_owner'       => $isOwner,
            'is_admin'       => $isAdmin,
            'is_muted'       => (bool) ((int) ($group['is_muted'] ?? 0)),
            'can_post'       => !$isFrozen && ($group['kind'] === 'channel' ? $isAdmin : $isMember),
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

    $gStmt = $pdo->prepare('SELECT owner_id, kind, is_frozen FROM chat_groups WHERE id = :id LIMIT 1');
    $gStmt->execute([':id' => $groupId]);
    $group = $gStmt->fetch();
    if (!$group) {
        jsonError('Guruh/kanal topilmadi', 404);
    }
    if ((int) ($group['is_frozen'] ?? 0) === 1) {
        jsonError('Bu guruh/kanal platforma administratori tomonidan vaqtincha muzlatilgan', 403);
    }

    $role = getGroupMemberRole($pdo, $groupId, $userId);
    if ($role === null) {
        jsonError('Avval guruhga qo\'shiling', 403);
    }
    $isAdmin = (int) $group['owner_id'] === $userId || $role === 'admin';
    if ($group['kind'] === 'channel' && !$isAdmin) {
        jsonError('Kanalga faqat egasi yoki kanal admini xabar yoza oladi', 403);
    }

    $pollQ    = trim((string) ($input['poll_question'] ?? ''));
    $pollRaw  = $input['poll_options'] ?? null;
    if (is_string($pollRaw)) {
        $decoded = json_decode($pollRaw, true);
        $pollRaw = is_array($decoded) ? $decoded : array_filter(array_map('trim', explode("\n", $pollRaw)));
    }
    $pollJson = null;
    if ($pollQ !== '' && is_array($pollRaw)) {
        $cleanOpts = [];
        foreach ($pollRaw as $opt) {
            $t = trim((string) $opt);
            if ($t !== '') $cleanOpts[] = mb_substr($t, 0, 80, 'UTF-8');
        }
        $cleanOpts = array_slice(array_values(array_unique($cleanOpts)), 0, 6);
        if (count($cleanOpts) < 2) {
            jsonError('So\'rovnoma uchun kamida 2 ta variant kiriting', 422);
        }
        $pollJson = json_encode([
            'question' => mb_substr($pollQ, 0, 180, 'UTF-8'),
            'options'  => $cleanOpts,
        ], JSON_UNESCAPED_UNICODE);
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

    if ($content === '' && !$hasImage && !$hasAudio && !$hasDoc && $pollJson === null) {
        jsonError('Xabar matnini yozing, so\'rovnoma yoki media biriktiring', 422);
    }

    $imagePath = $hasImage ? saveProcessedImage($_FILES['image'], 'grp', 1200) : null;
    $audioPath = $hasAudio ? saveUploadedMedia($_FILES['audio'], 'audio') : null;
    $docMeta   = $hasDoc ? saveUploadedDocument($_FILES['document']) : null;

    try {
        $ins = $pdo->prepare(
            'INSERT INTO chat_group_messages (group_id, sender_id, content, image_path, audio_path, file_path, file_name, file_size, poll_json)
             VALUES (:gid, :sid, :content, :img, :aud, :fp, :fn, :fs, :pj)'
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
            ':pj'      => $pollJson,
        ]);
        $msgId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        deleteUploadedFile($imagePath);
        deleteUploadedFile($audioPath);
        if ($docMeta) deleteUploadedFile($docMeta['path']);
        throw $e;
    }

    $fetch = $pdo->prepare(
        'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.image_path, gm.audio_path, gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.poll_json, gm.created_at
         FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $msgId]);
    $msgs = hydrateGroupMessagePolls($pdo, [$fetch->fetch()], $userId);

    jsonResponse([
        'success' => true,
        'message' => $msgs[0],
    ], 201);
}

function handleVoteGroupPoll(PDO $pdo, int $userId, array $input): never
{
    $msgId  = (int) ($input['message_id'] ?? 0);
    $optIdx = (int) ($input['option_idx'] ?? -1);
    if ($msgId <= 0 || $optIdx < 0) jsonError('message_id va option_idx kerak', 422);

    $st = $pdo->prepare('SELECT gm.id, gm.group_id, gm.poll_json FROM chat_group_messages gm WHERE gm.id = :id LIMIT 1');
    $st->execute([':id' => $msgId]);
    $m = $st->fetch();
    if (!$m || empty($m['poll_json'])) {
        jsonError('So\'rovnoma topilmadi', 404);
    }
    $role = getGroupMemberRole($pdo, (int) $m['group_id'], $userId);
    if ($role === null) {
        jsonError('Ovoz berish uchun guruh/kanalga qo\'shiling', 403);
    }

    $raw = json_decode((string) $m['poll_json'], true);
    $opts = is_array($raw['options'] ?? null) ? $raw['options'] : [];
    if (!isset($opts[$optIdx])) {
        jsonError('Noto\'g\'ri variant tanlandi', 422);
    }

    $pdo->prepare(
        'INSERT INTO chat_group_poll_votes (message_id, user_id, option_idx)
         VALUES (:mid, :uid, :oid)
         ON DUPLICATE KEY UPDATE option_idx = VALUES(option_idx)'
    )->execute([':mid' => $msgId, ':uid' => $userId, ':oid' => $optIdx]);

    $fetch = $pdo->prepare(
        'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.image_path, gm.audio_path, gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.poll_json, gm.created_at
         FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $msgId]);
    $hydrated = hydrateGroupMessagePolls($pdo, [$fetch->fetch()], $userId);

    jsonResponse([
        'success' => true,
        'poll'    => $hydrated[0]['poll'] ?? null,
    ]);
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
    $role = getGroupMemberRole($pdo, (int) $row['group_id'], $userId);
    if ((int) $row['owner_id'] !== $userId && $role !== 'admin') {
        jsonError('Faqat guruh/kanal egasi yoki admin xabarni qotira oladi', 403);
    }

    $nextPin = ((int) $row['is_pinned'] === 1) ? 0 : 1;
    $pdo->prepare('UPDATE chat_group_messages SET is_pinned = 0 WHERE group_id = :gid')->execute([':gid' => (int) $row['group_id']]);
    if ($nextPin === 1) {
        $pdo->prepare('UPDATE chat_group_messages SET is_pinned = 1 WHERE id = :id')->execute([':id' => $msgId]);
    }
    jsonResponse(['success' => true, 'is_pinned' => $nextPin === 1]);
}

function handleDeleteGroupMessageByMod(PDO $pdo, int $userId, array $input): never
{
    $msgId = (int) ($input['message_id'] ?? 0);
    if ($msgId <= 0) jsonError('message_id kerak', 422);

    $st = $pdo->prepare(
        'SELECT gm.id, gm.group_id, gm.sender_id, gm.image_path, gm.audio_path, gm.file_path, g.owner_id
         FROM chat_group_messages gm INNER JOIN chat_groups g ON g.id = gm.group_id
         WHERE gm.id = :id LIMIT 1'
    );
    $st->execute([':id' => $msgId]);
    $m = $st->fetch();
    if (!$m) jsonError('Xabar topilmadi', 404);

    $role = getGroupMemberRole($pdo, (int) $m['group_id'], $userId);
    $canDel = (int) $m['sender_id'] === $userId || (int) $m['owner_id'] === $userId || $role === 'admin';
    if (!$canDel) {
        jsonError('Bu xabarni o\'chirishga ruxsat yo\'q', 403);
    }

    $pdo->prepare('DELETE FROM chat_group_messages WHERE id = :id')->execute([':id' => $msgId]);
    deleteUploadedFile($m['image_path'] ?? null);
    deleteUploadedFile($m['audio_path'] ?? null);
    deleteUploadedFile($m['file_path'] ?? null);
    jsonResponse(['success' => true, 'message_id' => $msgId, 'message' => 'Xabar o\'chirildi']);
}

function handleListGroupMembers(PDO $pdo, int $userId, int $groupId): never
{
    $gSt = $pdo->prepare('SELECT id, owner_id, name, description, kind, invite_token, is_verified, is_frozen FROM chat_groups WHERE id = :id LIMIT 1');
    $gSt->execute([':id' => $groupId]);
    $g = $gSt->fetch();
    if (!$g) jsonError('Guruh/kanal topilmadi', 404);

    $myRole  = getGroupMemberRole($pdo, $groupId, $userId);
    $isOwner = (int) $g['owner_id'] === $userId;
    $isAdmin = $isOwner || $myRole === 'admin';

    $mSt = $pdo->prepare(
        "SELECT m.user_id, m.role, m.joined_at, u.username, u.avatar_path, u.email_verified
         FROM chat_group_members m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.group_id = :gid
         ORDER BY FIELD(m.role, 'owner', 'admin', 'member'), m.joined_at ASC
         LIMIT 100"
    );
    $mSt->execute([':gid' => $groupId]);

    $members = array_map(static fn (array $r): array => [
        'user_id'        => (int) $r['user_id'],
        'username'       => (string) $r['username'],
        'avatar_path'    => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'email_verified' => (bool) ((int) $r['email_verified']),
        'role'           => (string) $r['role'],
        'joined_at'      => (string) $r['joined_at'],
    ], $mSt->fetchAll());

    jsonResponse([
        'success'      => true,
        'is_owner'     => $isOwner,
        'is_admin'     => $isAdmin,
        'invite_token' => $isAdmin ? $g['invite_token'] : null,
        'members'      => $members,
    ]);
}

function handleManageGroupMember(PDO $pdo, int $userId, array $input): never
{
    $groupId   = (int) ($input['group_id'] ?? 0);
    $targetUid = (int) ($input['target_user_id'] ?? $input['user_id'] ?? 0);
    $operation = strtolower(trim((string) ($input['operation'] ?? $input['op'] ?? '')));

    if ($groupId <= 0 || $targetUid <= 0 || !in_array($operation, ['promote', 'demote', 'kick'], true)) {
        jsonError('group_id, target_user_id va operation (promote/demote/kick) kerak', 422);
    }

    $gSt = $pdo->prepare('SELECT owner_id FROM chat_groups WHERE id = :id LIMIT 1');
    $gSt->execute([':id' => $groupId]);
    $ownerId = (int) ($gSt->fetchColumn() ?: 0);
    if ($ownerId <= 0) jsonError('Guruh/kanal topilmadi', 404);
    if ($targetUid === $ownerId) jsonError('Egasini o\'zgartirish mumkin emas', 403);

    $myRole  = getGroupMemberRole($pdo, $groupId, $userId);
    $isOwner = $userId === $ownerId;
    $isAdmin = $isOwner || $myRole === 'admin';
    if (!$isAdmin) jsonError('Ruxsat yo\'q', 403);

    if (in_array($operation, ['promote', 'demote'], true) && !$isOwner) {
        jsonError('Admin tayinlash yoki yechish faqat egasiga ruxsat etilgan', 403);
    }

    $tRole = getGroupMemberRole($pdo, $groupId, $targetUid);
    if ($tRole === null) jsonError('Bu foydalanuvchi guruh a\'zosi emas', 404);
    if ($operation === 'kick' && $tRole === 'admin' && !$isOwner) {
        jsonError('Boshqa adminni chiqarish uchun egasi ruxsati kerak', 403);
    }

    if ($operation === 'kick') {
        $pdo->prepare('DELETE FROM chat_group_members WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $targetUid]);
        jsonResponse(['success' => true, 'message' => 'A\'zo guruhdan chiqarildi']);
    }

    $newRole = $operation === 'promote' ? 'admin' : 'member';
    $pdo->prepare('UPDATE chat_group_members SET role = :r WHERE group_id = :gid AND user_id = :uid')
        ->execute([':r' => $newRole, ':gid' => $groupId, ':uid' => $targetUid]);

    jsonResponse([
        'success' => true,
        'role'    => $newRole,
        'message' => $newRole === 'admin' ? '🛡️ A\'zo guruh admini etib tayinlandi' : 'Adminlik huquqi olindi',
    ]);
}

function handleUpdateGroupInfo(PDO $pdo, int $userId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    $name    = trim((string) ($input['name'] ?? ''));
    $desc    = trim((string) ($input['description'] ?? ''));
    if ($groupId <= 0 || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
        jsonError('Guruh nomi 2-80 belgi bo\'lishi kerak', 422);
    }

    $gSt = $pdo->prepare('SELECT owner_id FROM chat_groups WHERE id = :id LIMIT 1');
    $gSt->execute([':id' => $groupId]);
    $ownerId = (int) ($gSt->fetchColumn() ?: 0);
    $myRole  = getGroupMemberRole($pdo, $groupId, $userId);
    if ($ownerId <= 0) jsonError('Guruh/kanal topilmadi', 404);
    if ($userId !== $ownerId && $myRole !== 'admin') {
        jsonError('Tahrirlash faqat egasi yoki adminlar uchun', 403);
    }

    $pdo->prepare('UPDATE chat_groups SET name = :n, description = :d WHERE id = :id')
        ->execute([':n' => $name, ':d' => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null, ':id' => $groupId]);
    jsonResponse(['success' => true, 'message' => 'Ma\'lumotlar yangilandi']);
}

function handleRegenerateGroupInvite(PDO $pdo, int $userId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    $gSt = $pdo->prepare('SELECT owner_id FROM chat_groups WHERE id = :id LIMIT 1');
    $gSt->execute([':id' => $groupId]);
    $ownerId = (int) ($gSt->fetchColumn() ?: 0);
    $myRole  = getGroupMemberRole($pdo, $groupId, $userId);
    if ($ownerId <= 0) jsonError('Guruh/kanal topilmadi', 404);
    if ($userId !== $ownerId && $myRole !== 'admin') {
        jsonError('Taklif havolasini yangilash faqat adminlarga ruxsat', 403);
    }

    $token = strtoupper(bin2hex(random_bytes(5)));
    $pdo->prepare('UPDATE chat_groups SET invite_token = :t WHERE id = :id')->execute([':t' => $token, ':id' => $groupId]);
    jsonResponse(['success' => true, 'invite_token' => $token, 'message' => 'Yangi taklif kodi yaratildi']);
}

function handleToggleGroupMute(PDO $pdo, int $userId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    $st = $pdo->prepare('SELECT is_muted FROM chat_group_members WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $st->execute([':gid' => $groupId, ':uid' => $userId]);
    $cur = $st->fetchColumn();
    if ($cur === false) {
        jsonError('Avval guruh/kanalga qo\'shiling', 403);
    }
    $next = ((int) $cur === 1) ? 0 : 1;
    $pdo->prepare('UPDATE chat_group_members SET is_muted = :m WHERE group_id = :gid AND user_id = :uid')
        ->execute([':m' => $next, ':gid' => $groupId, ':uid' => $userId]);

    jsonResponse([
        'success'  => true,
        'is_muted' => $next === 1,
        'message'  => $next === 1 ? '🔇 Guruh/kanal ovozsiz qilindi' : '🔔 Guruh/kanal bildirishnomalari yoqildi',
    ]);
}
