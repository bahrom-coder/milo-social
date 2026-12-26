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
            if ($action === 'join_requests' && $groupId > 0) {
                handleListJoinRequests($pdo, $userId, $groupId);
            }
            if ($action === 'bans' && $groupId > 0) {
                handleListGroupBans($pdo, $userId, $groupId);
            }
            if ($action === 'stats' && $groupId > 0) {
                handleGroupStatsAndLogs($pdo, $userId, $groupId);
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
            case 'review_join_request':
                handleReviewJoinRequest($pdo, $userId, $input);
                break;
            case 'add_member':
                handleAddMemberByUsername($pdo, $userId, $input);
                break;
            case 'send':
                handleSendGroupMessage($pdo, $userId, $input);
                break;
            case 'edit_message':
                handleEditGroupMessage($pdo, $userId, $input);
                break;
            case 'react':
                handleReactGroupMessage($pdo, $userId, $input);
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
            case 'upload_avatar':
                handleUploadGroupAvatar($pdo, $userId, $input);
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

function getGroupMemberRow(PDO $pdo, int $groupId, int $userId): ?array
{
    $st = $pdo->prepare('SELECT role, is_muted, can_send_messages, muted_until FROM chat_group_members WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $st->execute([':gid' => $groupId, ':uid' => $userId]);
    $row = $st->fetch();
    return $row ?: null;
}

function getGroupMemberRole(PDO $pdo, int $groupId, int $userId): ?string
{
    $row = getGroupMemberRow($pdo, $groupId, $userId);
    return $row ? (string) $row['role'] : null;
}

function assertGroupAdminOrOwner(PDO $pdo, int $groupId, int $userId): array
{
    $gSt = $pdo->prepare('SELECT * FROM chat_groups WHERE id = :id LIMIT 1');
    $gSt->execute([':id' => $groupId]);
    $g = $gSt->fetch();
    if (!$g) {
        jsonError('Guruh/kanal topilmadi', 404);
    }
    $myRole  = getGroupMemberRole($pdo, $groupId, $userId);
    $isOwner = (int) $g['owner_id'] === $userId;
    $isAdmin = $isOwner || $myRole === 'admin';
    if (!$isAdmin) {
        jsonError('Bu amal faqat egasi yoki guruh adminlari uchun', 403);
    }
    return [$g, $isOwner, $myRole];
}

function isUserBannedInGroup(PDO $pdo, int $groupId, int $userId): bool
{
    $st = $pdo->prepare('SELECT 1 FROM chat_group_bans WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $st->execute([':gid' => $groupId, ':uid' => $userId]);
    return (bool) $st->fetchColumn();
}

function recordGroupAuditLog(PDO $pdo, int $groupId, int $actorId, string $action, ?int $targetUid = null, ?string $details = null): void
{
    try {
        $pdo->prepare(
            'INSERT INTO chat_group_logs (group_id, actor_id, action_type, target_user_id, details)
             VALUES (:gid, :aid, :act, :tuid, :det)'
        )->execute([
            ':gid'  => $groupId,
            ':aid'  => $actorId,
            ':act'  => mb_substr($action, 0, 48, 'UTF-8'),
            ':tuid' => $targetUid,
            ':det'  => $details !== null && $details !== '' ? mb_substr($details, 0, 250, 'UTF-8') : null,
        ]);
    } catch (Throwable $ignore) {
    }
}

function handleListGroups(PDO $pdo, int $userId): never
{
    $kindFilter = strtolower(trim((string) ($_GET['kind'] ?? 'all')));
    $where = in_array($kindFilter, ['group', 'channel'], true) ? 'WHERE g.kind = :kind' : '';

    $stmt = $pdo->prepare(
        "SELECT
            g.id, g.owner_id, g.name, g.description, g.kind, g.invite_token, g.is_verified, g.is_frozen,
            g.is_private, g.slow_mode_sec, g.rules_text, g.avatar_path, g.created_at,
            u.username AS owner_username,
            (SELECT COUNT(*) FROM chat_group_members m WHERE m.group_id = g.id) AS members_count,
            (SELECT COUNT(*) FROM chat_group_join_requests jr WHERE jr.group_id = g.id AND jr.status = 'pending') AS pending_requests_count,
            COALESCE(me.role, '') AS my_role,
            COALESCE(me.is_muted, 0) AS is_muted,
            EXISTS(SELECT 1 FROM chat_group_join_requests j2 WHERE j2.group_id = g.id AND j2.user_id = :me2 AND j2.status = 'pending') AS my_join_pending,
            EXISTS(SELECT 1 FROM chat_group_bans b WHERE b.group_id = g.id AND b.user_id = :me3) AS is_banned_me
         FROM chat_groups g
         INNER JOIN users u ON u.id = g.owner_id
         LEFT JOIN chat_group_members me ON me.group_id = g.id AND me.user_id = :me1
         {$where}
         ORDER BY (me.user_id IS NOT NULL) DESC, g.is_verified DESC, g.id DESC
         LIMIT 60"
    );
    $stmt->bindValue(':me1', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':me2', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':me3', $userId, PDO::PARAM_INT);
    if ($where !== '') {
        $stmt->bindValue(':kind', $kindFilter, PDO::PARAM_STR);
    }
    $stmt->execute();

    $groups = array_map(static function (array $r) use ($userId): array {
        $myRole  = (string) ($r['my_role'] ?? '');
        $isOwner = (int) $r['owner_id'] === $userId;
        $isAdmin = $isOwner || $myRole === 'admin';
        return [
            'id'                     => (int) $r['id'],
            'owner_id'               => (int) $r['owner_id'],
            'owner_username'         => (string) $r['owner_username'],
            'name'                   => (string) $r['name'],
            'description'            => $r['description'] !== null ? (string) $r['description'] : null,
            'kind'                   => (string) $r['kind'],
            'is_verified'            => (bool) ((int) ($r['is_verified'] ?? 0)),
            'is_frozen'              => (bool) ((int) ($r['is_frozen'] ?? 0)),
            'is_private'             => (bool) ((int) ($r['is_private'] ?? 0)),
            'slow_mode_sec'          => (int) ($r['slow_mode_sec'] ?? 0),
            'rules_text'             => ($r['rules_text'] ?? null) !== null ? (string) $r['rules_text'] : null,
            'avatar_path'            => ($r['avatar_path'] ?? null) !== null ? (string) $r['avatar_path'] : null,
            'invite_token'           => $isAdmin && !empty($r['invite_token']) ? (string) $r['invite_token'] : null,
            'members_count'          => (int) $r['members_count'],
            'pending_requests_count' => $isAdmin ? (int) ($r['pending_requests_count'] ?? 0) : 0,
            'is_member'              => $myRole !== '',
            'my_role'                => $myRole !== '' ? $myRole : null,
            'is_owner'               => $isOwner,
            'is_admin'               => $isAdmin,
            'is_muted'               => (bool) ((int) ($r['is_muted'] ?? 0)),
            'my_join_pending'        => (bool) ((int) ($r['my_join_pending'] ?? 0)),
            'is_banned_me'           => (bool) ((int) ($r['is_banned_me'] ?? 0)),
            'created_at'             => (string) $r['created_at'],
        ];
    }, $stmt->fetchAll());

    jsonResponse(['success' => true, 'groups' => $groups]);
}

function handleCreateGroup(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 10, 120);

    $name      = trim((string) ($input['name'] ?? ''));
    $desc      = trim((string) ($input['description'] ?? ''));
    $kind      = strtolower(trim((string) ($input['kind'] ?? 'group')));
    $isPrivate = !empty($input['is_private']) ? 1 : 0;
    $slowMode  = max(0, min(3600, (int) ($input['slow_mode_sec'] ?? 0)));
    $rules     = mb_substr(trim((string) ($input['rules_text'] ?? '')), 0, 1500, 'UTF-8');
    if (!in_array($kind, ['group', 'channel'], true)) {
        $kind = 'group';
    }

    $len = mb_strlen($name, 'UTF-8');
    if ($len < 2 || $len > 80) {
        jsonError('Nomi 2-80 belgi bo\'lishi kerak', 422);
    }

    $inviteToken = strtoupper(bin2hex(random_bytes(5)));
    $pdo->beginTransaction();
    $ins = $pdo->prepare(
        'INSERT INTO chat_groups (owner_id, name, description, kind, invite_token, is_private, slow_mode_sec, rules_text)
         VALUES (:oid, :name, :desc, :kind, :tok, :priv, :slow, :rules)'
    );
    $ins->execute([
        ':oid'   => $userId,
        ':name'  => $name,
        ':desc'  => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null,
        ':kind'  => $kind,
        ':tok'   => $inviteToken,
        ':priv'  => $isPrivate,
        ':slow'  => $slowMode,
        ':rules' => $rules !== '' ? $rules : null,
    ]);
    $gid = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'owner')")
        ->execute([':gid' => $gid, ':uid' => $userId]);
    $pdo->commit();
    recordGroupAuditLog($pdo, $gid, $userId, 'create', null, $kind . ': ' . $name);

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

    $gStmt = $pdo->prepare('SELECT owner_id, name, is_private FROM chat_groups WHERE id = :id LIMIT 1');
    $gStmt->execute([':id' => $groupId]);
    $grp = $gStmt->fetch();
    if (!$grp) {
        jsonError('Guruh/kanal topilmadi', 404);
    }
    $ownerId = (int) $grp['owner_id'];
    if ($ownerId === $userId) {
        jsonError('Egasi o\'z guruhidan chiqa olmaydi', 422);
    }
    if (isUserBannedInGroup($pdo, $groupId, $userId)) {
        jsonError('Siz ushbu guruh/kanalda admin tomonidan bloklangansiz', 403);
    }

    $chk = $pdo->prepare('SELECT 1 FROM chat_group_members WHERE group_id = :gid AND user_id = :uid LIMIT 1');
    $chk->execute([':gid' => $groupId, ':uid' => $userId]);
    if ($chk->fetchColumn()) {
        $pdo->prepare('DELETE FROM chat_group_members WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $userId]);
        jsonResponse([
            'success'        => true,
            'group_id'       => $groupId,
            'joined'         => false,
            'join_requested' => false,
            'message'        => 'Siz safdan chiqdingiz',
        ]);
    }

    if ((int) ($grp['is_private'] ?? 0) === 1) {
        $jrSt = $pdo->prepare('SELECT status FROM chat_group_join_requests WHERE group_id = :gid AND user_id = :uid LIMIT 1');
        $jrSt->execute([':gid' => $groupId, ':uid' => $userId]);
        $curStatus = $jrSt->fetchColumn();
        if ($curStatus === 'pending') {
            $pdo->prepare('DELETE FROM chat_group_join_requests WHERE group_id = :gid AND user_id = :uid')
                ->execute([':gid' => $groupId, ':uid' => $userId]);
            jsonResponse([
                'success'        => true,
                'group_id'       => $groupId,
                'joined'         => false,
                'join_requested' => false,
                'message'        => 'Qo\'shilish so\'rovi bekor qilindi',
            ]);
        }

        $note = mb_substr(trim((string) ($input['note'] ?? '')), 0, 200, 'UTF-8');
        $pdo->prepare(
            "INSERT INTO chat_group_join_requests (group_id, user_id, status, note)
             VALUES (:gid, :uid, 'pending', :note)
             ON DUPLICATE KEY UPDATE status = 'pending', note = VALUES(note)"
        )->execute([':gid' => $groupId, ':uid' => $userId, ':note' => $note !== '' ? $note : null]);

        createNotification($pdo, $ownerId, $userId, 'follow_request', null);
        jsonResponse([
            'success'        => true,
            'group_id'       => $groupId,
            'joined'         => false,
            'join_requested' => true,
            'message'        => 'Qo\'shilish so\'rovi yuborildi — admin tasdiqlashini kuting',
        ]);
    }

    $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'member')")
        ->execute([':gid' => $groupId, ':uid' => $userId]);

    jsonResponse([
        'success'        => true,
        'group_id'       => $groupId,
        'joined'         => true,
        'join_requested' => false,
        'message'        => "\"{$grp['name']}\" ga qo'shildingiz!",
    ]);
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
    if (isUserBannedInGroup($pdo, $gid, $userId)) {
        jsonError('Siz ushbu guruh/kanalda admin tomonidan bloklangansiz', 403);
    }

    $pdo->prepare("INSERT IGNORE INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'member')")
        ->execute([':gid' => $gid, ':uid' => $userId]);
    $pdo->prepare("UPDATE chat_group_join_requests SET status = 'approved' WHERE group_id = :gid AND user_id = :uid AND status = 'pending'")
        ->execute([':gid' => $gid, ':uid' => $userId]);

    jsonResponse([
        'success'  => true,
        'group_id' => $gid,
        'name'     => (string) $g['name'],
        'kind'     => (string) $g['kind'],
        'message'  => "\"{$g['name']}\" safiga qo'shildingiz!",
    ]);
}

function hydrateGroupMessages(PDO $pdo, array $rows, int $userId): array
{
    $msgIds     = [];
    $pollMsgIds = [];
    foreach ($rows as $r) {
        $mid = (int) $r['id'];
        $msgIds[] = $mid;
        if (!empty($r['poll_json'])) {
            $pollMsgIds[] = $mid;
        }
    }

    $votesByMsg   = [];
    $myVoteByMsg  = [];
    if ($pollMsgIds !== []) {
        $in  = implode(',', $pollMsgIds);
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

    $reactByMsg    = [];
    $myReactByMsg  = [];
    if ($msgIds !== []) {
        $in  = implode(',', $msgIds);
        $rSt = $pdo->query("SELECT message_id, user_id, emoji FROM chat_group_reactions WHERE message_id IN ({$in})");
        foreach ($rSt->fetchAll() as $rx) {
            $mid = (int) $rx['message_id'];
            $em  = (string) $rx['emoji'];
            $reactByMsg[$mid][$em] = ($reactByMsg[$mid][$em] ?? 0) + 1;
            if ((int) $rx['user_id'] === $userId) {
                $myReactByMsg[$mid] = $em;
            }
        }
    }

    return array_map(static function (array $r) use ($userId, $votesByMsg, $myVoteByMsg, $reactByMsg, $myReactByMsg): array {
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

        $rxList = [];
        foreach (($reactByMsg[$mid] ?? []) as $em => $cnt) {
            $rxList[] = ['emoji' => (string) $em, 'count' => (int) $cnt];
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
            'views_count'    => (int) ($r['views_count'] ?? 0),
            'is_edited'      => (bool) ((int) ($r['is_edited'] ?? 0)),
            'poll'           => $poll,
            'reactions'      => $rxList,
            'my_reaction'    => $myReactByMsg[$mid] ?? null,
            'is_mine'        => (int) $r['sender_id'] === $userId,
            'created_at'     => (string) $r['created_at'],
        ];
    }, $rows);
}

function handleGetGroupThread(PDO $pdo, int $userId, int $groupId): never
{
    $gStmt = $pdo->prepare(
        "SELECT g.id, g.owner_id, g.name, g.description, g.kind, g.invite_token, g.is_verified, g.is_frozen,
                g.is_private, g.slow_mode_sec, g.rules_text, g.avatar_path, g.banned_words,
                COALESCE(me.role, '') AS my_role,
                COALESCE(me.is_muted, 0) AS is_muted,
                me.muted_until AS my_muted_until,
                (SELECT COUNT(*) FROM chat_group_join_requests jr WHERE jr.group_id = g.id AND jr.status = 'pending') AS pending_requests_count,
                EXISTS(SELECT 1 FROM chat_group_join_requests j2 WHERE j2.group_id = g.id AND j2.user_id = :me2 AND j2.status = 'pending') AS my_join_pending,
                EXISTS(SELECT 1 FROM chat_group_bans b WHERE b.group_id = g.id AND b.user_id = :me3) AS is_banned_me
         FROM chat_groups g
         LEFT JOIN chat_group_members me ON me.group_id = g.id AND me.user_id = :me1
         WHERE g.id = :gid LIMIT 1"
    );
    $gStmt->execute([':me1' => $userId, ':me2' => $userId, ':me3' => $userId, ':gid' => $groupId]);
    $group = $gStmt->fetch();
    if (!$group) {
        jsonError('Guruh/kanal topilmadi', 404);
    }

    $isOwner  = (int) $group['owner_id'] === $userId;
    $myRole   = (string) ($group['my_role'] ?? '');
    $isMember = $myRole !== '';
    $isAdmin  = $isOwner || $myRole === 'admin';
    $isFrozen = (bool) ((int) ($group['is_frozen'] ?? 0));
    $isPrivate = (bool) ((int) ($group['is_private'] ?? 0));
    $mutedUntil = $group['my_muted_until'] ? (string) $group['my_muted_until'] : null;
    $isMemberMutedNow = $mutedUntil !== null && strtotime($mutedUntil) > time();

    // Privacy gate for private group/channel: non-members see only metadata (no messages until approved)
    $messages = [];
    if (!$isPrivate || $isMember) {
        $afterId = max(0, (int) ($_GET['after_id'] ?? 0));
        $mStmt = $pdo->prepare(
            'SELECT gm.id, gm.sender_id, u.username, u.avatar_path, gm.content, gm.image_path, gm.audio_path,
                    gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned,
                    gm.poll_json, gm.views_count, gm.is_edited, gm.created_at
             FROM chat_group_messages gm
             INNER JOIN users u ON u.id = gm.sender_id
             WHERE gm.group_id = :gid AND gm.id > :after_id
             ORDER BY gm.id ASC
             LIMIT 100'
        );
        $mStmt->bindValue(':gid', $groupId, PDO::PARAM_INT);
        $mStmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
        $mStmt->execute();
        $rawMsgs = $mStmt->fetchAll();

        if ($rawMsgs !== []) {
            $incIds = [];
            foreach ($rawMsgs as &$rm) {
                if ((int) $rm['sender_id'] !== $userId) {
                    $incIds[] = (int) $rm['id'];
                    $rm['views_count'] = ((int) ($rm['views_count'] ?? 0)) + 1;
                }
            }
            unset($rm);
            if ($incIds !== []) {
                $inV = implode(',', $incIds);
                $pdo->exec("UPDATE chat_group_messages SET views_count = views_count + 1 WHERE id IN ({$inV})");
            }
        }
        $messages = hydrateGroupMessages($pdo, $rawMsgs, $userId);
    }

    $pinSt = $pdo->prepare(
        'SELECT gm.id, gm.content, gm.file_name, gm.poll_json, u.username FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.group_id = :gid AND gm.is_pinned = 1 ORDER BY gm.id DESC LIMIT 1'
    );
    $pinSt->execute([':gid' => $groupId]);
    $pinRow = $pinSt->fetch();
    $pinned = (!$isPrivate || $isMember) && $pinRow ? [
        'id'              => (int) $pinRow['id'],
        'sender'          => (string) $pinRow['username'],
        'sender_username' => (string) $pinRow['username'],
        'preview'         => (string) ($pinRow['content'] !== '' ? mb_substr((string) $pinRow['content'], 0, 90, 'UTF-8') : (!empty($pinRow['poll_json']) ? '📊 So\'rovnoma' : ($pinRow['file_name'] ? ('Fayl: ' . $pinRow['file_name']) : '[Media]'))),
    ] : null;

    $canPost = !$isFrozen && !$isMemberMutedNow && ($group['kind'] === 'channel' ? $isAdmin : $isMember);

    jsonResponse([
        'success'        => true,
        'pinned_message' => $pinned,
        'group'          => [
            'id'                     => (int) $group['id'],
            'name'                   => (string) $group['name'],
            'description'            => $group['description'] !== null ? (string) $group['description'] : null,
            'kind'                   => (string) $group['kind'],
            'is_verified'            => (bool) ((int) ($group['is_verified'] ?? 0)),
            'is_frozen'              => $isFrozen,
            'is_private'             => $isPrivate,
            'slow_mode_sec'          => (int) ($group['slow_mode_sec'] ?? 0),
            'rules_text'             => ($group['rules_text'] ?? null) !== null ? (string) $group['rules_text'] : null,
            'avatar_path'            => ($group['avatar_path'] ?? null) !== null ? (string) $group['avatar_path'] : null,
            'banned_words'           => $isAdmin && ($group['banned_words'] ?? null) !== null ? (string) $group['banned_words'] : null,
            'invite_token'           => $isAdmin && !empty($group['invite_token']) ? (string) $group['invite_token'] : null,
            'pending_requests_count' => $isAdmin ? (int) ($group['pending_requests_count'] ?? 0) : 0,
            'is_member'              => $isMember,
            'my_role'                => $myRole !== '' ? $myRole : null,
            'is_owner'               => $isOwner,
            'is_admin'               => $isAdmin,
            'is_muted'               => (bool) ((int) ($group['is_muted'] ?? 0)),
            'my_muted_until'         => $isMemberMutedNow ? $mutedUntil : null,
            'my_join_pending'        => (bool) ((int) ($group['my_join_pending'] ?? 0)),
            'is_banned_me'           => (bool) ((int) ($group['is_banned_me'] ?? 0)),
            'can_post'               => $canPost,
            'pinned_message'         => $pinned,
        ],
        'messages' => $messages,
    ]);
}

function handleSendGroupMessage(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $groupId = (int) ($input['group_id'] ?? 0);
    $content = trim((string) ($input['content'] ?? ''));

    $gStmt = $pdo->prepare('SELECT owner_id, kind, is_frozen, slow_mode_sec, banned_words FROM chat_groups WHERE id = :id LIMIT 1');
    $gStmt->execute([':id' => $groupId]);
    $group = $gStmt->fetch();
    if (!$group) {
        jsonError('Guruh/kanal topilmadi', 404);
    }
    if ((int) ($group['is_frozen'] ?? 0) === 1) {
        jsonError('Bu guruh/kanal platforma administratori tomonidan vaqtincha muzlatilgan', 403);
    }
    if (isUserBannedInGroup($pdo, $groupId, $userId)) {
        jsonError('Siz bu guruh/kanalda bloklangansiz', 403);
    }

    $memRow = getGroupMemberRow($pdo, $groupId, $userId);
    if (!$memRow) {
        jsonError('Avval guruhga qo\'shiling', 403);
    }
    $role    = (string) $memRow['role'];
    $isAdmin = (int) $group['owner_id'] === $userId || $role === 'admin';
    if ($group['kind'] === 'channel' && !$isAdmin) {
        jsonError('Kanalga faqat egasi yoki kanal admini xabar yoza oladi', 403);
    }
    if (!$isAdmin && !empty($memRow['muted_until']) && strtotime((string) $memRow['muted_until']) > time()) {
        jsonError('Siz guruh admini tomonidan vaqtincha yozishdan cheklangansiz (' . $memRow['muted_until'] . ' gacha)', 403);
    }

    $slowSec = (int) ($group['slow_mode_sec'] ?? 0);
    if (!$isAdmin && $slowSec > 0) {
        $lastSt = $pdo->prepare('SELECT TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) FROM chat_group_messages WHERE group_id = :gid AND sender_id = :uid');
        $lastSt->execute([':gid' => $groupId, ':uid' => $userId]);
        $elapsed = $lastSt->fetchColumn();
        if ($elapsed !== null && (int) $elapsed < $slowSec) {
            $wait = $slowSec - (int) $elapsed;
            jsonError("Slow Mode faol: yana {$wait} soniyadan keyin yozishingiz mumkin", 429);
        }
    }

    $bannedCsv = trim((string) ($group['banned_words'] ?? ''));
    if (!$isAdmin && $bannedCsv !== '' && $content !== '') {
        foreach (explode(',', $bannedCsv) as $bw) {
            $word = trim($bw);
            if ($word !== '' && mb_stripos($content, $word, 0, 'UTF-8') !== false) {
                jsonError("Guruh qoidalariga zid so'z ishlatildi: \"{$word}\"", 422);
            }
        }
    }

    $pollQ   = trim((string) ($input['poll_question'] ?? ''));
    $pollRaw = $input['poll_options'] ?? null;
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
        'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.image_path, gm.audio_path, gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.poll_json, gm.views_count, gm.is_edited, gm.created_at
         FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $msgId]);
    $msgs = hydrateGroupMessages($pdo, [$fetch->fetch()], $userId);

    jsonResponse([
        'success' => true,
        'message' => $msgs[0],
    ], 201);
}

function handleEditGroupMessage(PDO $pdo, int $userId, array $input): never
{
    $msgId   = (int) ($input['message_id'] ?? 0);
    $content = trim((string) ($input['content'] ?? ''));
    if ($msgId <= 0 || $content === '' || mb_strlen($content, 'UTF-8') > 2000) {
        jsonError('message_id va yangi matn kerak (1-2000 belgi)', 422);
    }

    $st = $pdo->prepare(
        'SELECT gm.id, gm.group_id, gm.sender_id, g.owner_id
         FROM chat_group_messages gm INNER JOIN chat_groups g ON g.id = gm.group_id
         WHERE gm.id = :id LIMIT 1'
    );
    $st->execute([':id' => $msgId]);
    $m = $st->fetch();
    if (!$m) jsonError('Xabar topilmadi', 404);

    $role = getGroupMemberRole($pdo, (int) $m['group_id'], $userId);
    $isAdmin = (int) $m['owner_id'] === $userId || $role === 'admin';
    if ((int) $m['sender_id'] !== $userId && !$isAdmin) {
        jsonError('Bu xabarni tahrirlashga ruxsat yo\'q', 403);
    }

    $pdo->prepare('UPDATE chat_group_messages SET content = :c, is_edited = 1 WHERE id = :id')
        ->execute([':c' => $content, ':id' => $msgId]);
    if ($isAdmin && (int) $m['sender_id'] !== $userId) {
        recordGroupAuditLog($pdo, (int) $m['group_id'], $userId, 'edit_message', (int) $m['sender_id'], 'Msg #' . $msgId);
    }

    jsonResponse(['success' => true, 'message_id' => $msgId, 'content' => $content, 'is_edited' => true, 'message' => 'Xabar tahrirlandi']);
}

function handleReactGroupMessage(PDO $pdo, int $userId, array $input): never
{
    $msgId = (int) ($input['message_id'] ?? 0);
    $emoji = trim((string) ($input['emoji'] ?? ''));
    $allowed = ['❤️', '👍', '🔥', '👏', '😂'];
    if ($msgId <= 0 || !in_array($emoji, $allowed, true)) {
        jsonError('Noto\'g\'ri reaksiya', 422);
    }

    $st = $pdo->prepare('SELECT group_id FROM chat_group_messages WHERE id = :id LIMIT 1');
    $st->execute([':id' => $msgId]);
    $gid = (int) ($st->fetchColumn() ?: 0);
    if ($gid <= 0) jsonError('Xabar topilmadi', 404);
    if (getGroupMemberRole($pdo, $gid, $userId) === null) {
        jsonError('Reaksiya qo\'yish uchun a\'zo bo\'ling', 403);
    }

    $curSt = $pdo->prepare('SELECT emoji FROM chat_group_reactions WHERE message_id = :mid AND user_id = :uid LIMIT 1');
    $curSt->execute([':mid' => $msgId, ':uid' => $userId]);
    $curEmoji = $curSt->fetchColumn();
    if ($curEmoji === $emoji) {
        $pdo->prepare('DELETE FROM chat_group_reactions WHERE message_id = :mid AND user_id = :uid')
            ->execute([':mid' => $msgId, ':uid' => $userId]);
        $myReact = null;
    } else {
        $pdo->prepare(
            'INSERT INTO chat_group_reactions (message_id, user_id, emoji) VALUES (:mid, :uid, :em)
             ON DUPLICATE KEY UPDATE emoji = VALUES(emoji)'
        )->execute([':mid' => $msgId, ':uid' => $userId, ':em' => $emoji]);
        $myReact = $emoji;
    }

    $rSt = $pdo->prepare('SELECT emoji, COUNT(*) AS cnt FROM chat_group_reactions WHERE message_id = :mid GROUP BY emoji');
    $rSt->execute([':mid' => $msgId]);
    $rxList = array_map(static fn (array $r): array => ['emoji' => (string) $r['emoji'], 'count' => (int) $r['cnt']], $rSt->fetchAll());

    jsonResponse(['success' => true, 'reactions' => $rxList, 'my_reaction' => $myReact]);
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
    if (getGroupMemberRole($pdo, (int) $m['group_id'], $userId) === null) {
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
        'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.image_path, gm.audio_path, gm.file_path, gm.file_name, gm.file_size, gm.forwarded_from_username, gm.is_pinned, gm.poll_json, gm.views_count, gm.is_edited, gm.created_at
         FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id WHERE gm.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $msgId]);
    $hydrated = hydrateGroupMessages($pdo, [$fetch->fetch()], $userId);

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
    recordGroupAuditLog($pdo, (int) $row['group_id'], $userId, $nextPin === 1 ? 'pin_message' : 'unpin_message', null, 'Msg #' . $msgId);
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
    $isAdmin = (int) $m['owner_id'] === $userId || $role === 'admin';
    if ((int) $m['sender_id'] !== $userId && !$isAdmin) {
        jsonError('Bu xabarni o\'chirishga ruxsat yo\'q', 403);
    }

    $pdo->prepare('DELETE FROM chat_group_messages WHERE id = :id')->execute([':id' => $msgId]);
    deleteUploadedFile($m['image_path'] ?? null);
    deleteUploadedFile($m['audio_path'] ?? null);
    deleteUploadedFile($m['file_path'] ?? null);
    if ($isAdmin && (int) $m['sender_id'] !== $userId) {
        recordGroupAuditLog($pdo, (int) $m['group_id'], $userId, 'delete_message', (int) $m['sender_id'], 'Msg #' . $msgId);
    }
    jsonResponse(['success' => true, 'message_id' => $msgId, 'message' => 'Xabar o\'chirildi']);
}

function handleListGroupMembers(PDO $pdo, int $userId, int $groupId): never
{
    $gSt = $pdo->prepare('SELECT * FROM chat_groups WHERE id = :id LIMIT 1');
    $gSt->execute([':id' => $groupId]);
    $g = $gSt->fetch();
    if (!$g) jsonError('Guruh/kanal topilmadi', 404);

    $myRole  = getGroupMemberRole($pdo, $groupId, $userId);
    $isOwner = (int) $g['owner_id'] === $userId;
    $isAdmin = $isOwner || $myRole === 'admin';

    $mSt = $pdo->prepare(
        "SELECT m.user_id, m.role, m.muted_until, m.joined_at, u.username, u.avatar_path, u.email_verified
         FROM chat_group_members m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.group_id = :gid
         ORDER BY FIELD(m.role, 'owner', 'admin', 'member'), m.joined_at ASC
         LIMIT 150"
    );
    $mSt->execute([':gid' => $groupId]);

    $members = array_map(static function (array $r): array {
        $mu = ($r['muted_until'] ?? null) !== null ? (string) $r['muted_until'] : null;
        $isMutedNow = $mu !== null && strtotime($mu) > time();
        return [
            'user_id'        => (int) $r['user_id'],
            'username'       => (string) $r['username'],
            'avatar_path'    => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
            'email_verified' => (bool) ((int) $r['email_verified']),
            'role'           => (string) $r['role'],
            'muted_until'    => $isMutedNow ? $mu : null,
            'joined_at'      => (string) $r['joined_at'],
        ];
    }, $mSt->fetchAll());

    $pendingCnt = 0;
    $bansCnt    = 0;
    if ($isAdmin) {
        $pendingCnt = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_join_requests WHERE group_id = {$groupId} AND status = 'pending'")->fetchColumn();
        $bansCnt    = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_bans WHERE group_id = {$groupId}")->fetchColumn();
    }

    jsonResponse([
        'success'                => true,
        'is_owner'               => $isOwner,
        'is_admin'               => $isAdmin,
        'invite_token'           => $isAdmin ? $g['invite_token'] : null,
        'pending_requests_count' => $pendingCnt,
        'bans_count'             => $bansCnt,
        'group'                  => [
            'id'            => (int) $g['id'],
            'name'          => (string) $g['name'],
            'description'   => $g['description'] !== null ? (string) $g['description'] : '',
            'kind'          => (string) $g['kind'],
            'is_private'    => (bool) ((int) ($g['is_private'] ?? 0)),
            'slow_mode_sec' => (int) ($g['slow_mode_sec'] ?? 0),
            'rules_text'    => ($g['rules_text'] ?? null) !== null ? (string) $g['rules_text'] : '',
            'banned_words'  => $isAdmin && ($g['banned_words'] ?? null) !== null ? (string) $g['banned_words'] : '',
            'avatar_path'   => ($g['avatar_path'] ?? null) !== null ? (string) $g['avatar_path'] : null,
        ],
        'members'                => $members,
    ]);
}

function handleListJoinRequests(PDO $pdo, int $userId, int $groupId): never
{
    assertGroupAdminOrOwner($pdo, $groupId, $userId);
    $st = $pdo->prepare(
        "SELECT jr.id, jr.user_id, jr.note, jr.created_at, u.username, u.avatar_path, u.email_verified
         FROM chat_group_join_requests jr
         INNER JOIN users u ON u.id = jr.user_id
         WHERE jr.group_id = :gid AND jr.status = 'pending'
         ORDER BY jr.id ASC LIMIT 100"
    );
    $st->execute([':gid' => $groupId]);
    $requests = array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'user_id'        => (int) $r['user_id'],
        'username'       => (string) $r['username'],
        'avatar_path'    => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'email_verified' => (bool) ((int) $r['email_verified']),
        'note'           => $r['note'] !== null ? (string) $r['note'] : null,
        'created_at'     => (string) $r['created_at'],
    ], $st->fetchAll());
    jsonResponse(['success' => true, 'requests' => $requests]);
}

function handleReviewJoinRequest(PDO $pdo, int $userId, array $input): never
{
    $groupId   = (int) ($input['group_id'] ?? 0);
    $targetUid = (int) ($input['target_user_id'] ?? $input['user_id'] ?? 0);
    $decision  = strtolower(trim((string) ($input['decision'] ?? '')));
    if ($groupId <= 0 || $targetUid <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        jsonError('group_id, user_id va decision (approve/reject) kerak', 422);
    }
    [$g] = assertGroupAdminOrOwner($pdo, $groupId, $userId);

    $pdo->beginTransaction();
    $pdo->prepare('UPDATE chat_group_join_requests SET status = :st WHERE group_id = :gid AND user_id = :uid')
        ->execute([':st' => $decision === 'approve' ? 'approved' : 'rejected', ':gid' => $groupId, ':uid' => $targetUid]);
    if ($decision === 'approve') {
        $pdo->prepare("INSERT IGNORE INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'member')")
            ->execute([':gid' => $groupId, ':uid' => $targetUid]);
    }
    $pdo->commit();

    recordGroupAuditLog($pdo, $groupId, $userId, $decision === 'approve' ? 'approve_join' : 'reject_join', $targetUid);
    if ($decision === 'approve') {
        createNotification($pdo, $targetUid, $userId, 'follow', null);
    }

    jsonResponse([
        'success' => true,
        'message' => $decision === 'approve' ? '✓ So\'rov tasdiqlandi' : 'So\'rov rad etildi',
    ]);
}

function handleListGroupBans(PDO $pdo, int $userId, int $groupId): never
{
    assertGroupAdminOrOwner($pdo, $groupId, $userId);
    $st = $pdo->prepare(
        'SELECT b.user_id, b.reason, b.created_at, u.username, bu.username AS banned_by_username
         FROM chat_group_bans b
         INNER JOIN users u ON u.id = b.user_id
         LEFT JOIN users bu ON bu.id = b.banned_by
         WHERE b.group_id = :gid
         ORDER BY b.created_at DESC LIMIT 100'
    );
    $st->execute([':gid' => $groupId]);
    $bans = array_map(static fn (array $r): array => [
        'user_id'            => (int) $r['user_id'],
        'username'           => (string) $r['username'],
        'banned_by_username' => $r['banned_by_username'] !== null ? (string) $r['banned_by_username'] : null,
        'reason'             => $r['reason'] !== null ? (string) $r['reason'] : null,
        'created_at'         => (string) $r['created_at'],
    ], $st->fetchAll());
    jsonResponse(['success' => true, 'bans' => $bans]);
}

function handleGroupStatsAndLogs(PDO $pdo, int $userId, int $groupId): never
{
    [$g] = assertGroupAdminOrOwner($pdo, $groupId, $userId);

    $membersCnt = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_members WHERE group_id = {$groupId}")->fetchColumn();
    $adminsCnt  = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_members WHERE group_id = {$groupId} AND role IN ('owner','admin')")->fetchColumn();
    $bansCnt    = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_bans WHERE group_id = {$groupId}")->fetchColumn();
    $pendCnt    = (int) $pdo->query("SELECT COUNT(*) FROM chat_group_join_requests WHERE group_id = {$groupId} AND status = 'pending'")->fetchColumn();
    $msgRow     = $pdo->query(
        "SELECT COUNT(*) AS total_msgs,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS msgs_7d,
                COALESCE(SUM(views_count), 0) AS total_views,
                SUM(CASE WHEN poll_json IS NOT NULL THEN 1 ELSE 0 END) AS polls_cnt
         FROM chat_group_messages WHERE group_id = {$groupId}"
    )->fetch();

    $topSt = $pdo->prepare(
        'SELECT gm.sender_id, u.username, COUNT(*) AS msg_count
         FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id
         WHERE gm.group_id = :gid
         GROUP BY gm.sender_id, u.username
         ORDER BY msg_count DESC LIMIT 5'
    );
    $topSt->execute([':gid' => $groupId]);

    $logSt = $pdo->prepare(
        'SELECT l.id, l.action_type, l.details, l.created_at, a.username AS actor_username, tu.username AS target_username
         FROM chat_group_logs l
         INNER JOIN users a ON a.id = l.actor_id
         LEFT JOIN users tu ON tu.id = l.target_user_id
         WHERE l.group_id = :gid
         ORDER BY l.id DESC LIMIT 40'
    );
    $logSt->execute([':gid' => $groupId]);

    jsonResponse([
        'success' => true,
        'stats'   => [
            'members_count'          => $membersCnt,
            'admins_count'           => $adminsCnt,
            'bans_count'             => $bansCnt,
            'pending_requests_count' => $pendCnt,
            'messages_count'         => (int) ($msgRow['total_msgs'] ?? 0),
            'messages_7d'            => (int) ($msgRow['msgs_7d'] ?? 0),
            'total_views'            => (int) ($msgRow['total_views'] ?? 0),
            'polls_count'            => (int) ($msgRow['polls_cnt'] ?? 0),
            'is_verified'            => (bool) ((int) ($g['is_verified'] ?? 0)),
        ],
        'top_members' => array_map(static fn (array $r): array => [
            'user_id'   => (int) $r['sender_id'],
            'username'  => (string) $r['username'],
            'msg_count' => (int) $r['msg_count'],
        ], $topSt->fetchAll()),
        'logs' => array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'action_type'     => (string) $r['action_type'],
            'actor_username'  => (string) $r['actor_username'],
            'target_username' => $r['target_username'] !== null ? (string) $r['target_username'] : null,
            'details'         => $r['details'] !== null ? (string) $r['details'] : null,
            'created_at'      => (string) $r['created_at'],
        ], $logSt->fetchAll()),
    ]);
}

function handleAddMemberByUsername(PDO $pdo, int $userId, array $input): never
{
    $groupId  = (int) ($input['group_id'] ?? 0);
    $username = ltrim(trim((string) ($input['username'] ?? '')), '@');
    if ($groupId <= 0 || $username === '') jsonError('group_id va @username kerak', 422);

    assertGroupAdminOrOwner($pdo, $groupId, $userId);
    $uSt = $pdo->prepare('SELECT id, username, is_banned FROM users WHERE username = :u LIMIT 1');
    $uSt->execute([':u' => $username]);
    $u = $uSt->fetch();
    if (!$u || (int) $u['is_banned'] === 1) jsonError("@{$username} foydalanuvchi topilmadi", 404);

    $tUid = (int) $u['id'];
    if (isBlockedBetween($pdo, $userId, $tUid)) jsonError('Bloklangan foydalanuvchini qo\'shib bo\'lmaydi', 403);
    if (isUserBannedInGroup($pdo, $groupId, $tUid)) jsonError("@{$u['username']} bu guruhda bloklangan — avval Unban qiling", 409);

    $pdo->prepare("INSERT IGNORE INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'member')")
        ->execute([':gid' => $groupId, ':uid' => $tUid]);
    recordGroupAuditLog($pdo, $groupId, $userId, 'add_member', $tUid, '@' . $u['username']);
    createNotification($pdo, $tUid, $userId, 'follow', null);

    jsonResponse(['success' => true, 'message' => "@{$u['username']} qo'shildi!"]);
}

function handleManageGroupMember(PDO $pdo, int $userId, array $input): never
{
    $groupId   = (int) ($input['group_id'] ?? 0);
    $targetUid = (int) ($input['target_user_id'] ?? $input['user_id'] ?? 0);
    $operation = strtolower(trim((string) ($input['operation'] ?? $input['op'] ?? '')));
    $allowed   = ['promote', 'demote', 'kick', 'mute', 'unmute', 'ban', 'unban', 'transfer_owner'];

    if ($groupId <= 0 || $targetUid <= 0 || !in_array($operation, $allowed, true)) {
        jsonError('Noto\'g\'ri manage_member amali', 422);
    }

    [$g, $isOwner] = assertGroupAdminOrOwner($pdo, $groupId, $userId);
    $ownerId = (int) $g['owner_id'];
    if ($targetUid === $ownerId) jsonError('Egasini o\'zgartirish mumkin emas', 403);

    if (in_array($operation, ['promote', 'demote', 'transfer_owner'], true) && !$isOwner) {
        jsonError('Bu amal faqat guruh/kanal egasiga ruxsat etilgan', 403);
    }

    if ($operation === 'unban') {
        $pdo->prepare('DELETE FROM chat_group_bans WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $targetUid]);
        recordGroupAuditLog($pdo, $groupId, $userId, 'unban', $targetUid);
        jsonResponse(['success' => true, 'message' => 'Blokdan chiqarildi']);
    }

    $tRole = getGroupMemberRole($pdo, $groupId, $targetUid);
    if ($operation !== 'ban' && $tRole === null) {
        jsonError('Bu foydalanuvchi guruh a\'zosi emas', 404);
    }
    if (in_array($operation, ['kick', 'mute', 'unmute', 'ban'], true) && $tRole === 'admin' && !$isOwner) {
        jsonError('Boshqa admin ustida bu amal uchun egasi ruxsati kerak', 403);
    }

    if ($operation === 'kick') {
        $pdo->prepare('DELETE FROM chat_group_members WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $targetUid]);
        recordGroupAuditLog($pdo, $groupId, $userId, 'kick', $targetUid);
        jsonResponse(['success' => true, 'message' => 'A\'zo guruhdan chiqarildi']);
    }

    if ($operation === 'ban') {
        $reason = mb_substr(trim((string) ($input['reason'] ?? '')), 0, 220, 'UTF-8');
        $pdo->beginTransaction();
        $pdo->prepare('DELETE FROM chat_group_members WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $targetUid]);
        $pdo->prepare(
            'INSERT INTO chat_group_bans (group_id, user_id, banned_by, reason) VALUES (:gid, :uid, :by, :r)
             ON DUPLICATE KEY UPDATE banned_by = VALUES(banned_by), reason = VALUES(reason)'
        )->execute([':gid' => $groupId, ':uid' => $targetUid, ':by' => $userId, ':r' => $reason !== '' ? $reason : null]);
        $pdo->commit();
        recordGroupAuditLog($pdo, $groupId, $userId, 'ban', $targetUid, $reason);
        jsonResponse(['success' => true, 'message' => '🚫 Foydalanuvchi bloklandi']);
    }

    if ($operation === 'mute') {
        $mins = max(5, min(525600, (int) ($input['duration_minutes'] ?? 60)));
        $pdo->prepare('UPDATE chat_group_members SET muted_until = DATE_ADD(NOW(), INTERVAL :m MINUTE) WHERE group_id = :gid AND user_id = :uid')
            ->execute([':m' => $mins, ':gid' => $groupId, ':uid' => $targetUid]);
        recordGroupAuditLog($pdo, $groupId, $userId, 'mute_member', $targetUid, "{$mins} daqiqa");
        jsonResponse(['success' => true, 'message' => "🔇 A'zo {$mins} daqiqaga cheklandi"]);
    }

    if ($operation === 'unmute') {
        $pdo->prepare('UPDATE chat_group_members SET muted_until = NULL WHERE group_id = :gid AND user_id = :uid')
            ->execute([':gid' => $groupId, ':uid' => $targetUid]);
        recordGroupAuditLog($pdo, $groupId, $userId, 'unmute_member', $targetUid);
        jsonResponse(['success' => true, 'message' => '🔊 Yozish cheklovi olib tashlandi']);
    }

    if ($operation === 'transfer_owner') {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE chat_groups SET owner_id = :newOid WHERE id = :gid')->execute([':newOid' => $targetUid, ':gid' => $groupId]);
        $pdo->prepare("UPDATE chat_group_members SET role = 'admin' WHERE group_id = :gid AND user_id = :oldOid")->execute([':gid' => $groupId, ':oldOid' => $ownerId]);
        $pdo->prepare("UPDATE chat_group_members SET role = 'owner' WHERE group_id = :gid AND user_id = :newOid")->execute([':gid' => $groupId, ':newOid' => $targetUid]);
        $pdo->commit();
        recordGroupAuditLog($pdo, $groupId, $userId, 'transfer_owner', $targetUid);
        jsonResponse(['success' => true, 'message' => '👑 Egalik huquqi muvaffaqiyatli o\'tkazildi!']);
    }

    $newRole = $operation === 'promote' ? 'admin' : 'member';
    $pdo->prepare('UPDATE chat_group_members SET role = :r WHERE group_id = :gid AND user_id = :uid')
        ->execute([':r' => $newRole, ':gid' => $groupId, ':uid' => $targetUid]);
    recordGroupAuditLog($pdo, $groupId, $userId, $operation, $targetUid);

    jsonResponse([
        'success' => true,
        'role'    => $newRole,
        'message' => $newRole === 'admin' ? '🛡️ A\'zo guruh admini etib tayinlandi' : 'Adminlik huquqi olindi',
    ]);
}

function handleUpdateGroupInfo(PDO $pdo, int $userId, array $input): never
{
    $groupId   = (int) ($input['group_id'] ?? 0);
    $name      = trim((string) ($input['name'] ?? ''));
    $desc      = trim((string) ($input['description'] ?? ''));
    if ($groupId <= 0 || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
        jsonError('Guruh nomi 2-80 belgi bo\'lishi kerak', 422);
    }

    [$g, $isOwner] = assertGroupAdminOrOwner($pdo, $groupId, $userId);
    $kind      = ($isOwner && isset($input['kind']) && in_array($input['kind'], ['group', 'channel'], true)) ? (string) $input['kind'] : (string) $g['kind'];
    $isPrivate = array_key_exists('is_private', $input) ? (!empty($input['is_private']) ? 1 : 0) : (int) ($g['is_private'] ?? 0);
    $slowSec   = array_key_exists('slow_mode_sec', $input) ? max(0, min(3600, (int) $input['slow_mode_sec'])) : (int) ($g['slow_mode_sec'] ?? 0);
    $rulesText = array_key_exists('rules_text', $input) ? mb_substr(trim((string) ($input['rules_text'] ?? '')), 0, 1500, 'UTF-8') : (string) ($g['rules_text'] ?? '');
    $bannedW   = array_key_exists('banned_words', $input) ? mb_substr(trim((string) ($input['banned_words'] ?? '')), 0, 480, 'UTF-8') : (string) ($g['banned_words'] ?? '');

    $pdo->prepare(
        'UPDATE chat_groups
         SET name = :n, description = :d, kind = :k, is_private = :p, slow_mode_sec = :sm, rules_text = :rt, banned_words = :bw
         WHERE id = :id'
    )->execute([
        ':n'  => $name,
        ':d'  => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null,
        ':k'  => $kind,
        ':p'  => $isPrivate,
        ':sm' => $slowSec,
        ':rt' => $rulesText !== '' ? $rulesText : null,
        ':bw' => $bannedW !== '' ? $bannedW : null,
        ':id' => $groupId,
    ]);
    recordGroupAuditLog($pdo, $groupId, $userId, 'update_info', null, $name);
    jsonResponse(['success' => true, 'message' => 'Sozlamalar va ma\'lumotlar yangilandi']);
}

function handleUploadGroupAvatar(PDO $pdo, int $userId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    if ($groupId <= 0) jsonError('group_id kerak', 422);
    [$g] = assertGroupAdminOrOwner($pdo, $groupId, $userId);

    if (!isset($_FILES['avatar']) || !is_array($_FILES['avatar'])) {
        jsonError('Rasm fayli kerak', 422);
    }
    $path = saveProcessedImage($_FILES['avatar'], 'grp_av', 512);
    $oldPath = $g['avatar_path'] ?? null;
    $pdo->prepare('UPDATE chat_groups SET avatar_path = :p WHERE id = :id')->execute([':p' => $path, ':id' => $groupId]);
    if ($oldPath) deleteUploadedFile((string) $oldPath);
    recordGroupAuditLog($pdo, $groupId, $userId, 'upload_avatar');
    jsonResponse(['success' => true, 'avatar_path' => $path, 'message' => 'Guruh rasmi yangilandi']);
}

function handleRegenerateGroupInvite(PDO $pdo, int $userId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    if ($groupId <= 0) jsonError('group_id kerak', 422);
    assertGroupAdminOrOwner($pdo, $groupId, $userId);

    $token = strtoupper(bin2hex(random_bytes(5)));
    $pdo->prepare('UPDATE chat_groups SET invite_token = :t WHERE id = :id')->execute([':t' => $token, ':id' => $groupId]);
    recordGroupAuditLog($pdo, $groupId, $userId, 'regenerate_invite');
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
