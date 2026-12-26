<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payments_lib.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];
$input  = $method === 'POST' ? getRequestData() : [];
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));

try {
    $pdo = getDB();

    if (random_int(1, 30) === 1) {
        $pdo->exec('DELETE FROM rtc_signals WHERE created_at < DATE_SUB(NOW(), INTERVAL 2 HOUR)');
    }

    if ($action === 'streams' || str_starts_with($action, 'stream_')) {
        enforceFeatureEnabled($pdo, 'live_enabled');
    } elseif (in_array($action, ['call_start', 'call_status', 'call_poll'], true)) {
        enforceFeatureEnabled($pdo, 'calls_enabled');
    }

    switch ($action) {
        case 'ice_config':
            jsonResponse([
                'success'     => true,
                'ice_servers' => getWebRtcIceServers(),
            ]);
            break;

        // --- 1-on-1 Audio / Video Qo'ng'iroqlar ---
        case 'call_start':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleCallStart($pdo, $userId, $input);
            break;

        case 'call_status':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleCallStatus($pdo, $userId, $input);
            break;

        case 'incoming_calls':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleIncomingCalls($pdo, $userId);
            break;

        case 'call_poll':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleCallPoll($pdo, $userId);
            break;

        // --- WebRTC Jonli Efir (Livestream) ---
        case 'streams':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleListStreams($pdo, $userId);
            break;

        case 'stream_start':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamStart($pdo, $userId, $input);
            break;

        case 'stream_end':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamEnd($pdo, $userId, $input);
            break;

        case 'stream_join':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamJoin($pdo, $user, $input);
            break;

        case 'stream_leave':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamLeave($pdo, $userId, $input);
            break;

        case 'stream_poll':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleStreamPoll($pdo, $userId);
            break;

        case 'stream_comment':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamComment($pdo, $userId, $input);
            break;

        // --- PvP Jonli Efir Jangi (1v1 Live Match) ---
        case 'stream_join_pvp':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamJoinPvp($pdo, $user, $input);
            break;

        case 'stream_leave_pvp':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamLeavePvp($pdo, $userId, $input);
            break;

        case 'stream_convert_pvp':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamConvertPvp($pdo, $userId, $input);
            break;

        case 'stream_rematch_pvp':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamRematchPvp($pdo, $userId, $input);
            break;

        case 'stream_pvp_vote':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamPvpVote($pdo, $userId, $input);
            break;

        case 'stream_send_gift':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamSendGift($pdo, $user, $input);
            break;

        case 'stream_invite_guest':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamInviteGuest($pdo, $userId, $input);
            break;

        case 'stream_join_guest':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamJoinGuest($pdo, $userId, $input);
            break;

        case 'stream_leave_guest':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamLeaveGuest($pdo, $userId, $input);
            break;

        case 'stream_toggle_screen':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamToggleScreen($pdo, $userId, $input);
            break;

        case 'stream_assign_mod':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamAssignMod($pdo, $userId, $input);
            break;

        case 'stream_kick_user':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamKickUser($pdo, $userId, $input);
            break;

        case 'stream_delete_comment':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamDeleteComment($pdo, $userId, $input);
            break;

        case 'stream_save_vod':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleStreamSaveVod($pdo, $userId, $input);
            break;

        // --- Umumiy WebRTC SDP/ICE signal ---
        case 'signal':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleSendSignal($pdo, $userId, $input);
            break;

        default:
            jsonError('Noma\'lum rtc action', 400);
    }
} catch (PDOException $e) {
    error_log('RTC PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

/* ---------------- Qo'ng'iroqlar ---------------- */

function handleCallStart(PDO $pdo, int $callerId, array $input): never
{
    enforceRateLimit($pdo, 'rtc_call', (string) $callerId, 20, 60);

    $calleeId = (int) ($input['callee_id'] ?? 0);
    $callType = strtolower(trim((string) ($input['call_type'] ?? 'video')));
    if (!in_array($callType, ['audio', 'video'], true)) {
        $callType = 'video';
    }

    if ($calleeId <= 0 || $calleeId === $callerId) {
        jsonError('To\'g\'ri callee_id ko\'rsatilishi shart', 422);
    }

    $uStmt = $pdo->prepare('SELECT id, username, avatar_path, is_banned FROM users WHERE id = :id LIMIT 1');
    $uStmt->execute([':id' => $calleeId]);
    $callee = $uStmt->fetch();
    if (!$callee || (int) $callee['is_banned'] === 1) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    if (isBlockedBetween($pdo, $callerId, $calleeId)) {
        jsonError('Bloklangan foydalanuvchiga qo\'ng\'iroq qilib bo\'lmaydi', 403);
    }

    // Oldingi javobsiz ringing qo'ng'iroqni yopish
    $pdo->prepare(
        "UPDATE calls SET status = 'ended', ended_at = NOW()
         WHERE caller_id = :cid AND status = 'ringing'"
    )->execute([':cid' => $callerId]);

    $ins = $pdo->prepare(
        "INSERT INTO calls (caller_id, callee_id, call_type, status)
         VALUES (:caller, :callee, :type, 'ringing')"
    );
    $ins->execute([
        ':caller' => $callerId,
        ':callee' => $calleeId,
        ':type'   => $callType,
    ]);
    $callId = (int) $pdo->lastInsertId();

    createNotification($pdo, $calleeId, $callerId, 'call', null);

    jsonResponse([
        'success' => true,
        'call'    => [
            'id'              => $callId,
            'caller_id'       => $callerId,
            'callee_id'       => $calleeId,
            'callee_username' => (string) $callee['username'],
            'callee_avatar'   => $callee['avatar_path'] !== null ? (string) $callee['avatar_path'] : null,
            'call_type'       => $callType,
            'status'          => 'ringing',
        ],
        'ice_servers' => getWebRtcIceServers(),
    ], 201);
}

function handleCallStatus(PDO $pdo, int $userId, array $input): never
{
    $callId = (int) ($input['call_id'] ?? 0);
    $status = strtolower(trim((string) ($input['status'] ?? '')));

    if ($callId <= 0 || !in_array($status, ['accepted', 'rejected', 'ended', 'missed'], true)) {
        jsonError('To\'g\'ri call_id va status kerak', 422);
    }

    $stmt = $pdo->prepare('SELECT id, caller_id, callee_id, status FROM calls WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $callId]);
    $call = $stmt->fetch();
    if (!$call) {
        jsonError('Qo\'ng\'iroq topilmadi', 404);
    }

    $callerId = (int) $call['caller_id'];
    $calleeId = (int) $call['callee_id'];
    if ($userId !== $callerId && $userId !== $calleeId) {
        jsonError('Ruxsat yo\'q', 403);
    }

    if (($status === 'accepted' || $status === 'rejected') && $userId !== $calleeId) {
        jsonError('Faqat qabul qiluvchi javob bera oladi', 403);
    }

    $endedSql = $status === 'accepted' ? 'NULL' : 'NOW()';
    $upd = $pdo->prepare("UPDATE calls SET status = :status, ended_at = {$endedSql} WHERE id = :id");
    $upd->execute([':status' => $status, ':id' => $callId]);

    if (in_array($status, ['rejected', 'ended', 'missed'], true)) {
        $peerId = $userId === $callerId ? $calleeId : $callerId;
        $sig    = $pdo->prepare(
            "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
             VALUES ('call', :cid, :sender, :target, 'hangup', :payload)"
        );
        $sig->execute([
            ':cid'     => $callId,
            ':sender'  => $userId,
            ':target'  => $peerId,
            ':payload' => json_encode(['status' => $status]),
        ]);
    }

    jsonResponse([
        'success' => true,
        'call_id' => $callId,
        'status'  => $status,
    ]);
}

function handleIncomingCalls(PDO $pdo, int $userId): never
{
    if (!isFeatureEnabled($pdo, 'calls_enabled')) {
        jsonResponse(['success' => true, 'incoming_calls' => []]);
    }
    // 60 soniyadan oshgan qo'ng'iroqlarni missed ga o'tkazish
    $pdo->prepare(
        "UPDATE calls SET status = 'missed', ended_at = NOW()
         WHERE callee_id = :uid AND status = 'ringing' AND created_at < DATE_SUB(NOW(), INTERVAL 60 SECOND)"
    )->execute([':uid' => $userId]);

    $stmt = $pdo->prepare(
        "SELECT c.id, c.caller_id, c.call_type, c.status, c.created_at,
                u.username AS caller_username, u.avatar_path AS caller_avatar
         FROM calls c
         INNER JOIN users u ON u.id = c.caller_id
         WHERE c.callee_id = :uid AND c.status = 'ringing' AND u.is_banned = 0
         ORDER BY c.id DESC
         LIMIT 5"
    );
    $stmt->execute([':uid' => $userId]);

    $calls = array_map(static fn (array $r): array => [
        'id'              => (int) $r['id'],
        'caller_id'       => (int) $r['caller_id'],
        'caller_username' => (string) $r['caller_username'],
        'caller_avatar'   => $r['caller_avatar'] !== null ? (string) $r['caller_avatar'] : null,
        'call_type'       => (string) $r['call_type'],
        'status'          => (string) $r['status'],
        'created_at'      => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse([
        'success' => true,
        'calls'   => $calls,
    ]);
}

function handleCallPoll(PDO $pdo, int $userId): never
{
    $callId  = (int) ($_GET['call_id'] ?? 0);
    $afterId = max(0, (int) ($_GET['after_id'] ?? 0));

    if ($callId <= 0) {
        jsonError('call_id kerak', 422);
    }

    $cStmt = $pdo->prepare(
        'SELECT c.id, c.caller_id, c.callee_id, c.call_type, c.status, c.created_at,
                uc.username AS caller_username, ud.username AS callee_username
         FROM calls c
         INNER JOIN users uc ON uc.id = c.caller_id
         INNER JOIN users ud ON ud.id = c.callee_id
         WHERE c.id = :id LIMIT 1'
    );
    $cStmt->execute([':id' => $callId]);
    $call = $cStmt->fetch();

    if (!$call) {
        jsonError('Qo\'ng\'iroq topilmadi', 404);
    }
    if ($userId !== (int) $call['caller_id'] && $userId !== (int) $call['callee_id']) {
        jsonError('Ruxsat yo\'q', 403);
    }

    $sStmt = $pdo->prepare(
        "SELECT id, sender_id, target_id, signal_type, payload, created_at
         FROM rtc_signals
         WHERE channel_type = 'call' AND channel_id = :cid AND target_id = :me AND id > :after_id
         ORDER BY id ASC
         LIMIT 50"
    );
    $sStmt->bindValue(':cid', $callId, PDO::PARAM_INT);
    $sStmt->bindValue(':me', $userId, PDO::PARAM_INT);
    $sStmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
    $sStmt->execute();

    $signals = array_map('formatSignalRow', $sStmt->fetchAll());

    jsonResponse([
        'success' => true,
        'call'    => [
            'id'              => (int) $call['id'],
            'caller_id'       => (int) $call['caller_id'],
            'callee_id'       => (int) $call['callee_id'],
            'caller_username' => (string) $call['caller_username'],
            'callee_username' => (string) $call['callee_username'],
            'call_type'       => (string) $call['call_type'],
            'status'          => (string) $call['status'],
        ],
        'signals'     => $signals,
        'ice_servers' => getWebRtcIceServers(),
    ]);
}

/* ---------------- Jonli Efirlar (Livestream + PvP) ---------------- */

function fetchStreamWithUsers(PDO $pdo, int $streamId, int $viewerId = 0): ?array
{
    $stmt = $pdo->prepare(
        "SELECT s.*,
                GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, NOW(), s.pvp_ends_at), 0)) AS remaining_sec,
                u.username AS host_username, u.avatar_path AS host_avatar,
                c.username AS challenger_username, c.avatar_path AS challenger_avatar,
                g.username AS guest_username, g.avatar_path AS guest_avatar,
                (SELECT COUNT(*) FROM stream_tickets stc WHERE stc.stream_id = s.id) AS tickets_count,
                EXISTS(SELECT 1 FROM stream_tickets st WHERE st.stream_id = s.id AND st.buyer_id = :tkt_uid) AS has_ticket,
                EXISTS(SELECT 1 FROM live_stream_moderators lsm WHERE lsm.stream_id = s.id AND lsm.user_id = :mod_uid) AS is_moderator
         FROM live_streams s
         INNER JOIN users u ON u.id = s.host_id
         LEFT JOIN users c ON c.id = s.challenger_id
         LEFT JOIN users g ON g.id = s.guest_id
         WHERE s.id = :id
         LIMIT 1"
    );
    $stmt->execute([':tkt_uid' => max(0, $viewerId), ':mod_uid' => max(0, $viewerId), ':id' => $streamId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function formatStreamPayload(array $r, int $userId): array
{
    $hostId       = (int) $r['host_id'];
    $challengerId = isset($r['challenger_id']) && $r['challenger_id'] !== null ? (int) $r['challenger_id'] : null;
    $guestId      = isset($r['guest_id']) && $r['guest_id'] !== null ? (int) $r['guest_id'] : null;
    $ticketPrice  = (int) ($r['ticket_price_uzs'] ?? 0);
    $isBroadcaster = $hostId === $userId
        || ($challengerId !== null && $challengerId === $userId)
        || ($guestId !== null && $guestId === $userId);
    $hasTicket    = $ticketPrice <= 0 || $isBroadcaster || !empty($r['has_ticket']);
    $goalTitle    = ($r['goal_title'] ?? null) !== null ? (string) $r['goal_title'] : null;
    $goalTarget   = (int) ($r['goal_target_uzs'] ?? 0);
    $goalCurrent  = (int) ($r['goal_current_uzs'] ?? 0);
    $goalPercent  = $goalTarget > 0
        ? ($goalCurrent >= $goalTarget ? 100 : ($goalCurrent > 0 ? max(1, min(99, (int) round(($goalCurrent * 100) / $goalTarget))) : 0))
        : 0;

    return [
        'id'                  => (int) $r['id'],
        'host_id'             => $hostId,
        'host_username'       => (string) ($r['host_username'] ?? ''),
        'host_avatar'         => ($r['host_avatar'] ?? null) !== null ? (string) $r['host_avatar'] : null,
        'challenger_id'       => $challengerId,
        'challenger_username' => ($r['challenger_username'] ?? null) !== null ? (string) $r['challenger_username'] : null,
        'challenger_avatar'   => ($r['challenger_avatar'] ?? null) !== null ? (string) $r['challenger_avatar'] : null,
        'guest_id'            => $guestId,
        'guest_username'      => ($r['guest_username'] ?? null) !== null ? (string) $r['guest_username'] : null,
        'guest_avatar'        => ($r['guest_avatar'] ?? null) !== null ? (string) $r['guest_avatar'] : null,
        'title'               => (string) $r['title'],
        'stream_mode'         => (string) ($r['stream_mode'] ?? 'solo'),
        'pvp_status'          => (string) ($r['pvp_status'] ?? 'idle'),
        'pvp_duration_sec'    => (int) ($r['pvp_duration_sec'] ?? 180),
        'pvp_ends_at'         => ($r['pvp_ends_at'] ?? null) !== null ? (string) $r['pvp_ends_at'] : null,
        'remaining_sec'       => (int) ($r['remaining_sec'] ?? 0),
        'host_score'          => (int) ($r['host_score'] ?? 0),
        'challenger_score'    => (int) ($r['challenger_score'] ?? 0),
        'pvp_winner'          => (string) ($r['pvp_winner'] ?? 'none'),
        'ticket_price_uzs'    => $ticketPrice,
        'has_ticket'          => $hasTicket,
        'is_ticket_locked'    => $ticketPrice > 0 && !$hasTicket,
        'tickets_count'       => (int) ($r['tickets_count'] ?? 0),
        'goal_title'          => $goalTitle,
        'goal_target_uzs'     => $goalTarget,
        'goal_current_uzs'    => $goalCurrent,
        'goal_percent'        => $goalPercent,
        'goal_reached'        => $goalTarget > 0 && $goalCurrent >= $goalTarget,
        'status'              => (string) $r['status'],
        'screen_sharing'      => (bool) ((int) ($r['screen_sharing'] ?? 0)),
        'vod_post_id'         => ($r['vod_post_id'] ?? null) !== null ? (int) $r['vod_post_id'] : null,
        'vod_video_path'      => ($r['vod_video_path'] ?? null) !== null ? (string) $r['vod_video_path'] : null,
        'viewers_count'       => (int) $r['viewers_count'],
        'started_at'          => (string) ($r['started_at'] ?? ''),
        'is_host'             => $hostId === $userId,
        'is_challenger'       => $challengerId !== null && $challengerId === $userId,
        'is_guest'            => $guestId !== null && $guestId === $userId,
        'is_moderator'        => $hostId === $userId || !empty($r['is_moderator']),
    ];
}

function syncPvpRoundCompletion(PDO $pdo, array $stream): array
{
    if (
        ($stream['stream_mode'] ?? 'solo') === 'pvp'
        && ($stream['pvp_status'] ?? 'idle') === 'active'
        && !empty($stream['pvp_ends_at'])
        && (int) ($stream['remaining_sec'] ?? 0) <= 0
    ) {
        $hScore = (int) ($stream['host_score'] ?? 0);
        $cScore = (int) ($stream['challenger_score'] ?? 0);
        $winner = $hScore > $cScore ? 'host' : ($cScore > $hScore ? 'challenger' : 'draw');

        $upd = $pdo->prepare(
            "UPDATE live_streams
             SET pvp_status = 'finished', pvp_winner = :winner, pvp_karma_awarded = 1
             WHERE id = :id AND pvp_status = 'active' AND pvp_karma_awarded = 0"
        );
        $upd->execute([':winner' => $winner, ':id' => (int) $stream['id']]);
        if ($upd->rowCount() > 0) {
            if ($winner === 'host') {
                recordUserActivityKarma($pdo, (int) $stream['host_id'], 15);
            } elseif ($winner === 'challenger' && !empty($stream['challenger_id'])) {
                recordUserActivityKarma($pdo, (int) $stream['challenger_id'], 15);
            } else {
                recordUserActivityKarma($pdo, (int) $stream['host_id'], 5);
                if (!empty($stream['challenger_id'])) {
                    recordUserActivityKarma($pdo, (int) $stream['challenger_id'], 5);
                }
            }
        }
        $fresh = fetchStreamWithUsers($pdo, (int) $stream['id']);
        return $fresh ?? $stream;
    }
    return $stream;
}

function handleListStreams(PDO $pdo, int $userId): never
{
    $stmt = $pdo->prepare(
        "SELECT s.*,
                GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, NOW(), s.pvp_ends_at), 0)) AS remaining_sec,
                u.username AS host_username, u.avatar_path AS host_avatar,
                c.username AS challenger_username, c.avatar_path AS challenger_avatar,
                g.username AS guest_username, g.avatar_path AS guest_avatar,
                (SELECT COUNT(*) FROM stream_tickets stc WHERE stc.stream_id = s.id) AS tickets_count,
                EXISTS(SELECT 1 FROM stream_tickets st WHERE st.stream_id = s.id AND st.buyer_id = :tkt_uid) AS has_ticket
         FROM live_streams s
         INNER JOIN users u ON u.id = s.host_id
         LEFT JOIN users c ON c.id = s.challenger_id
         LEFT JOIN users g ON g.id = s.guest_id
         WHERE s.status = 'live' AND u.is_banned = 0
           AND NOT EXISTS (
               SELECT 1 FROM blocks bk
               WHERE (bk.blocker_id = :b1 AND bk.blocked_id = s.host_id)
                  OR (bk.blocker_id = s.host_id AND bk.blocked_id = :b2)
           )
         ORDER BY s.id DESC
         LIMIT 30"
    );
    $stmt->execute([':tkt_uid' => $userId, ':b1' => $userId, ':b2' => $userId]);

    $streams = [];
    foreach ($stmt->fetchAll() as $row) {
        $row       = syncPvpRoundCompletion($pdo, $row);
        $streams[] = formatStreamPayload($row, $userId);
    }

    jsonResponse([
        'success' => true,
        'streams' => $streams,
    ]);
}

function handleStreamStart(PDO $pdo, int $hostId, array $input): never
{
    enforceRateLimit($pdo, 'rtc_stream', (string) $hostId, 10, 120);
    if (getSiteSetting($pdo, 'live_enabled', '1') !== '1') {
        jsonError('Jonli efirlar vaqtincha administrator tomonidan to\'xtatilgan', 403);
    }

    $title = trim((string) ($input['title'] ?? 'Jonli efir'));
    if ($title === '') {
        $title = 'Jonli efir';
    }
    if (mb_strlen($title, 'UTF-8') > 140) {
        jsonError('Efir sarlavhasi 140 ta belgidan oshmasligi kerak', 422);
    }

    $mode        = strtolower(trim((string) ($input['stream_mode'] ?? 'solo')));
    $streamMode  = $mode === 'pvp' ? 'pvp' : 'solo';
    $pvpStatus   = $streamMode === 'pvp' ? 'waiting' : 'idle';
    $durationSec = max(60, min(900, (int) ($input['pvp_duration_sec'] ?? 180)));

    $ticketPriceUzs = max(0, (int) ($input['ticket_price_uzs'] ?? 0));
    if ($ticketPriceUzs > 0 && ($ticketPriceUzs < 1000 || $ticketPriceUzs > 1000000)) {
        jsonError('Efir chiptasi narxi 1 000 dan 1 000 000 so\'mgacha bo\'lishi kerak', 422);
    }

    $goalTitle     = trim((string) ($input['goal_title'] ?? ''));
    $goalTargetUzs = max(0, (int) ($input['goal_target_uzs'] ?? 0));
    if ($goalTitle !== '' || $goalTargetUzs > 0) {
        if ($goalTitle === '') {
            $goalTitle = 'Jonli efir maqsadi';
        }
        if (mb_strlen($goalTitle, 'UTF-8') > 120) {
            jsonError('Efir maqsadi 120 ta belgidan oshmasligi kerak', 422);
        }
        if ($goalTargetUzs < 1000 || $goalTargetUzs > 50000000) {
            jsonError('Efir maqsadi summasi 1 000 dan 50 000 000 so\'mgacha bo\'lishi kerak', 422);
        }
        if (($badWord = findBannedWordInText($pdo, $goalTitle)) !== null) {
            jsonError("Maqsad matnida taqiqlangan so'z topildi ({$badWord})", 422);
        }
    } else {
        $goalTitle     = null;
        $goalTargetUzs = 0;
    }

    if (($badWord = findBannedWordInText($pdo, $title)) !== null) {
        jsonError("Efir sarlavhasida taqiqlangan so'z topildi ({$badWord})", 422);
    }

    $pdo->prepare("UPDATE live_streams SET status = 'ended', ended_at = NOW() WHERE host_id = :hid AND status = 'live'")
        ->execute([':hid' => $hostId]);

    $ins = $pdo->prepare(
        "INSERT INTO live_streams (host_id, title, stream_mode, pvp_status, pvp_duration_sec, ticket_price_uzs, goal_title, goal_target_uzs, status)
         VALUES (:hid, :title, :mode, :pstatus, :dur, :tprice, :gtitle, :gtarget, 'live')"
    );
    $ins->execute([
        ':hid'     => $hostId,
        ':title'   => $title,
        ':mode'    => $streamMode,
        ':pstatus' => $pvpStatus,
        ':dur'     => $durationSec,
        ':tprice'  => $ticketPriceUzs,
        ':gtitle'  => $goalTitle,
        ':gtarget' => $goalTargetUzs,
    ]);
    $streamId = (int) $pdo->lastInsertId();

    // Obunachilarga efir boshlangani haqida bildirishnoma (50 tagacha)
    $fStmt = $pdo->prepare('SELECT follower_id FROM follows WHERE following_id = :hid LIMIT 50');
    $fStmt->execute([':hid' => $hostId]);
    foreach ($fStmt->fetchAll(PDO::FETCH_COLUMN) as $fid) {
        createNotification($pdo, (int) $fid, $hostId, 'live', null);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId);

    jsonResponse([
        'success'     => true,
        'stream'      => $stream ? formatStreamPayload($stream, $hostId) : null,
        'ice_servers' => getWebRtcIceServers(),
    ], 201);
}

function handleStreamEnd(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stmt = $pdo->prepare('SELECT host_id FROM live_streams WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $streamId]);
    $row = $stmt->fetch();
    if (!$row) {
        jsonError('Efir topilmadi', 404);
    }
    if ((int) $row['host_id'] !== $userId) {
        jsonError('Faqat efir egasi tugata oladi', 403);
    }

    $pdo->prepare("UPDATE live_streams SET status = 'ended', ended_at = NOW(), viewers_count = 0 WHERE id = :id")
        ->execute([':id' => $streamId]);

    jsonResponse(['success' => true, 'stream_id' => $streamId, 'status' => 'ended']);
}

function handleStreamJoin(PDO $pdo, array $user, array $input): never
{
    $userId   = (int) $user['id'];
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Jonli efir topilmadi yoki yakunlangan', 404);
    }

    $hostId       = (int) $stream['host_id'];
    $challengerId = (int) ($stream['challenger_id'] ?? 0);
    if (isBlockedBetween($pdo, $userId, $hostId) || ($challengerId > 0 && isBlockedBetween($pdo, $userId, $challengerId))) {
        jsonError('Bu efirga kirib bo\'lmaydi', 403);
    }
    $banSt = $pdo->prepare("SELECT kind FROM live_stream_bans WHERE stream_id = :sid AND user_id = :uid LIMIT 1");
    $banSt->execute([':sid' => $streamId, ':uid' => $userId]);
    if ($banSt->fetchColumn() === 'kick') {
        jsonError('Siz bu jonli efirdan chetlashtirilgansiz', 403);
    }
    if (!hasStreamAccess($pdo, $stream, $userId)) {
        $tp = (int) ($stream['ticket_price_uzs'] ?? 0);
        jsonError("Bu pullik jonli efir (" . number_format($tp, 0, '.', ' ') . " so'm). Avval chipta sotib oling", 402);
    }

    if ($userId !== $hostId && $userId !== $challengerId) {
        $pdo->prepare('UPDATE live_streams SET viewers_count = viewers_count + 1 WHERE id = :id')
            ->execute([':id' => $streamId]);

        $pdo->prepare(
            "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
             VALUES ('stream', :sid, :sender, :host, 'join', :payload)"
        )->execute([
            ':sid'     => $streamId,
            ':sender'  => $userId,
            ':host'    => $hostId,
            ':payload' => json_encode(['viewer_id' => $userId, 'viewer_username' => (string) $user['username'], 'role' => 'viewer']),
        ]);

        if ($challengerId > 0) {
            $pdo->prepare(
                "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
                 VALUES ('stream', :sid, :sender, :challenger, 'join', :payload)"
            )->execute([
                ':sid'        => $streamId,
                ':sender'     => $userId,
                ':challenger' => $challengerId,
                ':payload'    => json_encode(['viewer_id' => $userId, 'viewer_username' => (string) $user['username'], 'role' => 'viewer']),
            ]);
        }
    }

    $fresh = fetchStreamWithUsers($pdo, $streamId, $userId);
    $fresh = $fresh ? syncPvpRoundCompletion($pdo, $fresh) : $stream;

    jsonResponse([
        'success'     => true,
        'stream'      => formatStreamPayload($fresh, $userId),
        'ice_servers' => getWebRtcIceServers(),
    ]);
}

function handleStreamLeave(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stmt = $pdo->prepare('SELECT host_id, challenger_id, status FROM live_streams WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $streamId]);
    $stream = $stmt->fetch();

    if ($stream && (int) $stream['host_id'] !== $userId) {
        $challengerId = (int) ($stream['challenger_id'] ?? 0);
        if ($challengerId === $userId) {
            $pdo->prepare(
                "UPDATE live_streams
                 SET challenger_id = NULL, pvp_status = 'waiting', pvp_ends_at = NULL
                 WHERE id = :id AND challenger_id = :cid"
            )->execute([':id' => $streamId, ':cid' => $userId]);
        } else {
            $pdo->prepare('UPDATE live_streams SET viewers_count = CASE WHEN viewers_count > 0 THEN viewers_count - 1 ELSE 0 END WHERE id = :id')
                ->execute([':id' => $streamId]);
        }

        $pdo->prepare(
            "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
             VALUES ('stream', :sid, :sender, :host, 'leave', :payload)"
        )->execute([
            ':sid'     => $streamId,
            ':sender'  => $userId,
            ':host'    => (int) $stream['host_id'],
            ':payload' => json_encode(['viewer_id' => $userId, 'role' => $challengerId === $userId ? 'challenger' : 'viewer']),
        ]);

        if ($challengerId > 0 && $challengerId !== $userId) {
            $pdo->prepare(
                "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
                 VALUES ('stream', :sid, :sender, :challenger, 'leave', :payload)"
            )->execute([
                ':sid'        => $streamId,
                ':sender'     => $userId,
                ':challenger' => $challengerId,
                ':payload'    => json_encode(['viewer_id' => $userId, 'role' => 'viewer']),
            ]);
        }
    }

    jsonResponse(['success' => true]);
}

function handleStreamJoinPvp(PDO $pdo, array $user, array $input): never
{
    $userId   = (int) $user['id'];
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Jonli efir topilmadi yoki yakunlangan', 404);
    }
    if (($stream['stream_mode'] ?? 'solo') !== 'pvp') {
        jsonError('Bu efir PvP jang rejimida emas', 409);
    }

    $hostId = (int) $stream['host_id'];
    if ($hostId === $userId) {
        jsonError('O\'zingizning efiringizga raqib sifatida qo\'shila olmaysiz', 422);
    }
    if (isBlockedBetween($pdo, $userId, $hostId)) {
        jsonError('Bu strimer bilan PvP qilib bo\'lmaydi', 403);
    }
    if (!hasStreamAccess($pdo, $stream, $userId)) {
        jsonError('Bu pullik PvP efiriga qo\'shilish uchun avval chipta oling', 402);
    }

    $upd = $pdo->prepare(
        "UPDATE live_streams
         SET challenger_id = :uid,
             pvp_status = 'active',
             pvp_started_at = NOW(),
             pvp_ends_at = DATE_ADD(NOW(), INTERVAL pvp_duration_sec SECOND),
             host_score = 0,
             challenger_score = 0,
             pvp_winner = 'none',
             pvp_karma_awarded = 0
         WHERE id = :id AND status = 'live' AND stream_mode = 'pvp'
           AND (challenger_id IS NULL OR challenger_id = :uid2)"
    );
    $upd->execute([':uid' => $userId, ':id' => $streamId, ':uid2' => $userId]);
    if ($upd->rowCount() === 0) {
        $latest = fetchStreamWithUsers($pdo, $streamId);
        if (!$latest || (int) ($latest['challenger_id'] ?? 0) !== $userId) {
            jsonError('PvP jang o\'rni allaqachon band qilingan', 409);
        }
    }

    $pdo->prepare(
        "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
         VALUES ('stream', :sid, :sender, :host, 'join', :payload)"
    )->execute([
        ':sid'     => $streamId,
        ':sender'  => $userId,
        ':host'    => $hostId,
        ':payload' => json_encode([
            'role'                => 'challenger',
            'challenger_id'       => $userId,
            'challenger_username' => (string) $user['username'],
        ]),
    ]);

    createNotification($pdo, $hostId, $userId, 'live', null);

    $fresh = fetchStreamWithUsers($pdo, $streamId);
    jsonResponse([
        'success'     => true,
        'stream'      => formatStreamPayload($fresh ?? $stream, $userId),
        'ice_servers' => getWebRtcIceServers(),
    ]);
}

function handleStreamLeavePvp(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId);
    if (!$stream) {
        jsonError('Efir topilmadi', 404);
    }
    $hostId       = (int) $stream['host_id'];
    $challengerId = (int) ($stream['challenger_id'] ?? 0);
    if ($challengerId !== $userId && $hostId !== $userId) {
        jsonError('Ruxsat yo\'q', 403);
    }

    if ($challengerId > 0) {
        $pdo->prepare(
            "UPDATE live_streams
             SET challenger_id = NULL, pvp_status = 'waiting', pvp_ends_at = NULL
             WHERE id = :id"
        )->execute([':id' => $streamId]);

        $targetId = $userId === $hostId ? $challengerId : $hostId;
        $pdo->prepare(
            "INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
             VALUES ('stream', :sid, :sender, :target, 'leave', :payload)"
        )->execute([
            ':sid'     => $streamId,
            ':sender'  => $userId,
            ':target'  => $targetId,
            ':payload' => json_encode(['role' => 'challenger', 'challenger_id' => $challengerId]),
        ]);
    }

    jsonResponse(['success' => true]);
}

function handleStreamConvertPvp(PDO $pdo, int $userId, array $input): never
{
    $streamId    = (int) ($input['stream_id'] ?? 0);
    $mode        = strtolower(trim((string) ($input['stream_mode'] ?? 'pvp'))) === 'solo' ? 'solo' : 'pvp';
    $durationSec = max(60, min(900, (int) ($input['pvp_duration_sec'] ?? 180)));
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Efir topilmadi', 404);
    }
    if ((int) $stream['host_id'] !== $userId) {
        jsonError('Faqat efir egasi rejimni o\'zgartira oladi', 403);
    }

    if ($mode === 'solo' && !empty($stream['challenger_id'])) {
        jsonError('Avval PvP raqib chiqishi kerak', 409);
    }

    $pvpStatus = $mode === 'pvp'
        ? (!empty($stream['challenger_id']) ? 'active' : 'waiting')
        : 'idle';

    $pdo->prepare(
        'UPDATE live_streams SET stream_mode = :mode, pvp_status = :pstatus, pvp_duration_sec = :dur WHERE id = :id'
    )->execute([
        ':mode'    => $mode,
        ':pstatus' => $pvpStatus,
        ':dur'     => $durationSec,
        ':id'      => $streamId,
    ]);

    $fresh = fetchStreamWithUsers($pdo, $streamId);
    jsonResponse([
        'success' => true,
        'stream'  => formatStreamPayload($fresh ?? $stream, $userId),
    ]);
}

function handleStreamRematchPvp(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Efir topilmadi', 404);
    }
    $hostId       = (int) $stream['host_id'];
    $challengerId = (int) ($stream['challenger_id'] ?? 0);
    if ($userId !== $hostId && $userId !== $challengerId) {
        jsonError('Faqat jang ishtirokchilari qayta raund boshlay oladi', 403);
    }
    if ($challengerId <= 0) {
        jsonError('Qayta jang uchun ikkinchi strimer ulanishi kerak', 422);
    }

    $pdo->prepare(
        "UPDATE live_streams
         SET pvp_status = 'active',
             pvp_started_at = NOW(),
             pvp_ends_at = DATE_ADD(NOW(), INTERVAL pvp_duration_sec SECOND),
             host_score = 0,
             challenger_score = 0,
             pvp_winner = 'none',
             pvp_karma_awarded = 0
         WHERE id = :id"
    )->execute([':id' => $streamId]);

    $fresh = fetchStreamWithUsers($pdo, $streamId);
    jsonResponse([
        'success' => true,
        'stream'  => formatStreamPayload($fresh ?? $stream, $userId),
    ]);
}

function handleStreamPvpVote(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'pvp_vote', (string) $userId, 60, 60);

    $streamId = (int) ($input['stream_id'] ?? 0);
    $side     = strtolower(trim((string) ($input['side'] ?? '')));
    $points   = (int) ($input['points'] ?? 1);
    if (!in_array($points, [1, 5, 25], true)) {
        $points = 1;
    }

    if ($streamId <= 0 || !in_array($side, ['host', 'challenger'], true)) {
        jsonError('To\'g\'ri stream_id va side (host/challenger) kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Efir yakunlangan', 404);
    }
    $stream = syncPvpRoundCompletion($pdo, $stream);

    if (($stream['stream_mode'] ?? 'solo') !== 'pvp' || ($stream['pvp_status'] ?? 'idle') !== 'active') {
        jsonError('Hozir faol PvP jang ketmayapti', 409);
    }

    $hostId       = (int) $stream['host_id'];
    $challengerId = (int) ($stream['challenger_id'] ?? 0);
    if ($userId === $hostId || ($challengerId > 0 && $userId === $challengerId)) {
        jsonError('Strimerlar o\'z jangiga ovoz bera olmaydi', 403);
    }
    if (isBlockedBetween($pdo, $userId, $hostId) || !hasStreamAccess($pdo, $stream, $userId)) {
        jsonError('Bu efirda ovoz berish uchun chipta kerak', 402);
    }

    $col = $side === 'host' ? 'host_score' : 'challenger_score';
    $pdo->beginTransaction();
    $ins = $pdo->prepare(
        'INSERT INTO live_pvp_votes (stream_id, voter_id, side, points) VALUES (:sid, :uid, :side, :pts)'
    );
    $ins->execute([':sid' => $streamId, ':uid' => $userId, ':side' => $side, ':pts' => $points]);

    $upd = $pdo->prepare("UPDATE live_streams SET {$col} = {$col} + :pts WHERE id = :id");
    $upd->execute([':pts' => $points, ':id' => $streamId]);
    $pdo->commit();

    $fresh = fetchStreamWithUsers($pdo, $streamId);
    jsonResponse([
        'success' => true,
        'stream'  => formatStreamPayload($fresh ?? $stream, $userId),
    ]);
}

function handleStreamSendGift(PDO $pdo, array $user, array $input): never
{
    enforceRateLimit($pdo, 'stream_gift', (string) $user['id'], 40, 60);
    if (getSiteSetting($pdo, 'donations_enabled', '1') !== '1') {
        jsonError('Sovg\'a yuborish vaqtincha administrator tomonidan to\'xtatilgan', 403);
    }

    $userId   = (int) $user['id'];
    $streamId = (int) ($input['stream_id'] ?? 0);
    $giftCode = trim((string) ($input['gift_code'] ?? ''));
    $quantity = max(1, min(20, (int) ($input['quantity'] ?? 1)));
    $sideReq  = strtolower(trim((string) ($input['pvp_side'] ?? 'host')));

    $gift = findLiveGiftByCode($giftCode, $pdo, true);
    if ($streamId <= 0 || !$gift) {
        jsonError('To\'g\'ri stream_id va sovg\'a turi kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Jonli efir yakunlangan', 404);
    }
    $stream = syncPvpRoundCompletion($pdo, $stream);

    $hostId       = (int) $stream['host_id'];
    $challengerId = (int) ($stream['challenger_id'] ?? 0);
    if (isBlockedBetween($pdo, $userId, $hostId) || ($challengerId > 0 && isBlockedBetween($pdo, $userId, $challengerId))) {
        jsonError('Bu efirga sovg\'a yuborib bo\'lmaydi', 403);
    }
    if (!hasStreamAccess($pdo, $stream, $userId)) {
        jsonError('Bu pullik efirga sovg\'a yuborish uchun avval chipta oling', 402);
    }

    if ($challengerId > 0 && $sideReq === 'challenger') {
        $recipientId   = $challengerId;
        $recipientName = (string) ($stream['challenger_username'] ?? 'raqib');
        $pvpSide       = 'challenger';
    } else {
        $recipientId   = $hostId;
        $recipientName = (string) ($stream['host_username'] ?? 'host');
        $pvpSide       = ($stream['stream_mode'] ?? 'solo') === 'pvp' ? 'host' : 'none';
    }

    if ($recipientId === $userId) {
        jsonError('O\'zingizga sovg\'a yubora olmaysiz', 422);
    }

    $totalCoins = (int) $gift['coins'] * $quantity;
    $totalUzs   = $totalCoins * COIN_PRICE_UZS;

    $pdo->beginTransaction();
    try {
        $uSt = $pdo->prepare('SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $userId]);
        $bal = $uSt->fetch();
        $walletUzs = (int) ($bal['wallet_balance_uzs'] ?? 0);
        $coinsBal  = (int) ($bal['coins_balance'] ?? 0);

        if ($coinsBal >= $totalCoins) {
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance - :c WHERE id = :uid')
                ->execute([':c' => $totalCoins, ':uid' => $userId]);
        } elseif ($walletUzs >= $totalUzs) {
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :uzs WHERE id = :uid')
                ->execute([':uzs' => $totalUzs, ':uid' => $userId]);
        } else {
            $pdo->rollBack();
            jsonError("Sovg'a uchun mablag'/tanga yetarli emas ({$totalCoins} 🪙 / {$totalUzs} so'm). Payme yoki Click orqali to'ldiring.", 402);
        }

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :uzs WHERE id = :rid')
            ->execute([':uzs' => $totalUzs, ':rid' => $recipientId]);
        $pdo->prepare('UPDATE live_streams SET goal_current_uzs = goal_current_uzs + :uzs WHERE id = :sid')
            ->execute([':uzs' => $totalUzs, ':sid' => $streamId]);

        $gIns = $pdo->prepare(
            'INSERT INTO stream_gifts (stream_id, sender_id, recipient_id, pvp_side, gift_code, gift_emoji, gift_name, coins_cost, amount_uzs, quantity)
             VALUES (:sid, :sender, :rec, :side, :code, :emoji, :name, :coins, :uzs, :qty)'
        );
        $gIns->execute([
            ':sid'    => $streamId,
            ':sender' => $userId,
            ':rec'    => $recipientId,
            ':side'   => $pvpSide,
            ':code'   => (string) $gift['code'],
            ':emoji'  => (string) $gift['emoji'],
            ':name'   => (string) $gift['name'],
            ':coins'  => $totalCoins,
            ':uzs'    => $totalUzs,
            ':qty'    => $quantity,
        ]);
        $giftId = (int) $pdo->lastInsertId();

        // PvP faol bo'lsa ballga qo'shamiz
        if (($stream['stream_mode'] ?? 'solo') === 'pvp' && ($stream['pvp_status'] ?? 'idle') === 'active' && in_array($pvpSide, ['host', 'challenger'], true)) {
            $col = $pvpSide === 'host' ? 'host_score' : 'challenger_score';
            $pdo->prepare("UPDATE live_streams SET {$col} = {$col} + :pts WHERE id = :sid")
                ->execute([':pts' => $totalCoins, ':sid' => $streamId]);
            $pdo->prepare(
                'INSERT INTO live_pvp_votes (stream_id, voter_id, side, points) VALUES (:sid, :uid, :side, :pts)'
            )->execute([':sid' => $streamId, ':uid' => $userId, ':side' => $pvpSide, ':pts' => $totalCoins]);
        }

        // Efir izohlariga jonli bildirish yozamiz
        $announce = "🎁 @{$recipientName} ga {$quantity}× {$gift['emoji']} {$gift['name']} (+{$totalCoins} 🪙) yuborildi!";
        $pdo->prepare('INSERT INTO live_comments (stream_id, user_id, content) VALUES (:sid, :uid, :txt)')
            ->execute([':sid' => $streamId, ':uid' => $userId, ':txt' => $announce]);

        createNotification($pdo, $recipientId, $userId, 'gift', null);
        recordUserActivityKarma($pdo, $userId, 3);
        recordUserActivityKarma($pdo, $recipientId, 3);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $uBal = $pdo->prepare('SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = :uid LIMIT 1');
    $uBal->execute([':uid' => $userId]);
    $newBal = $uBal->fetch();
    $freshStream = fetchStreamWithUsers($pdo, $streamId, $userId);

    jsonResponse([
        'success' => true,
        'gift'    => [
            'id'                 => $giftId,
            'sender_username'    => (string) $user['username'],
            'recipient_username' => $recipientName,
            'pvp_side'           => $pvpSide,
            'gift_code'          => (string) $gift['code'],
            'gift_emoji'         => (string) $gift['emoji'],
            'gift_name'          => (string) $gift['name'],
            'gif_url'            => (string) ($gift['gif_url'] ?? ''),
            'coins_cost'         => $totalCoins,
            'amount_uzs'         => $totalUzs,
            'quantity'           => $quantity,
        ],
        'stream'             => formatStreamPayload($freshStream ?? $stream, $userId),
        'wallet_balance_uzs' => (int) ($newBal['wallet_balance_uzs'] ?? 0),
        'coins_balance'      => (int) ($newBal['coins_balance'] ?? 0),
    ], 201);
}

function handleStreamPoll(PDO $pdo, int $userId): never
{
    $streamId       = (int) ($_GET['stream_id'] ?? 0);
    $afterId        = max(0, (int) ($_GET['after_id'] ?? 0));
    $afterCommentId = max(0, (int) ($_GET['after_comment_id'] ?? 0));
    $afterGiftId    = max(0, (int) ($_GET['after_gift_id'] ?? 0));

    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream) {
        jsonError('Efir topilmadi', 404);
    }
    $hostId = (int) $stream['host_id'];
    if (isBlockedBetween($pdo, $userId, $hostId)) {
        jsonError('Bu efir ma\'lumotlariga kirish taqiqlangan', 403);
    }
    $banSt = $pdo->prepare('SELECT kind FROM live_stream_bans WHERE stream_id = :sid AND user_id = :uid LIMIT 1');
    $banSt->execute([':sid' => $streamId, ':uid' => $userId]);
    $banKind = (string) ($banSt->fetchColumn() ?: '');
    if ($banKind === 'kick') {
        jsonError('Siz efirdan chiqarilgansiz', 403);
    }
    if (!hasStreamAccess($pdo, $stream, $userId)) {
        jsonError('Pullik efir oqimini olish uchun avval chipta sotib oling', 402);
    }
    $stream = syncPvpRoundCompletion($pdo, $stream);

    $sigStmt = $pdo->prepare(
        "SELECT id, sender_id, target_id, signal_type, payload, created_at
         FROM rtc_signals
         WHERE channel_type = 'stream' AND channel_id = :sid AND target_id = :me AND id > :after_id
         ORDER BY id ASC
         LIMIT 80"
    );
    $sigStmt->bindValue(':sid', $streamId, PDO::PARAM_INT);
    $sigStmt->bindValue(':me', $userId, PDO::PARAM_INT);
    $sigStmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
    $sigStmt->execute();
    $signals = array_map('formatSignalRow', $sigStmt->fetchAll());

    $cStmt = $pdo->prepare(
        'SELECT lc.id, lc.user_id, u.username, lc.content, lc.created_at
         FROM live_comments lc
         INNER JOIN users u ON u.id = lc.user_id
         WHERE lc.stream_id = :sid AND lc.id > :after_cid
         ORDER BY lc.id ASC
         LIMIT 50'
    );
    $cStmt->bindValue(':sid', $streamId, PDO::PARAM_INT);
    $cStmt->bindValue(':after_cid', $afterCommentId, PDO::PARAM_INT);
    $cStmt->execute();
    $comments = array_map(static fn (array $r): array => [
        'id'         => (int) $r['id'],
        'user_id'    => (int) $r['user_id'],
        'username'   => (string) $r['username'],
        'content'    => (string) $r['content'],
        'created_at' => (string) $r['created_at'],
    ], $cStmt->fetchAll());

    $gStmt = $pdo->prepare(
        'SELECT sg.id, sg.pvp_side, sg.gift_code, sg.gift_emoji, sg.gift_name, sg.coins_cost, sg.amount_uzs, sg.quantity,
                sg.created_at, su.username AS sender_username, ru.username AS recipient_username
         FROM stream_gifts sg
         INNER JOIN users su ON su.id = sg.sender_id
         INNER JOIN users ru ON ru.id = sg.recipient_id
         WHERE sg.stream_id = :sid AND sg.id > :after_gid
         ORDER BY sg.id ASC
         LIMIT 30'
    );
    $gStmt->bindValue(':sid', $streamId, PDO::PARAM_INT);
    $gStmt->bindValue(':after_gid', $afterGiftId, PDO::PARAM_INT);
    $gStmt->execute();
    $gifts = array_map(static fn (array $r): array => [
        'id'                 => (int) $r['id'],
        'sender_username'    => (string) $r['sender_username'],
        'recipient_username' => (string) $r['recipient_username'],
        'pvp_side'           => (string) $r['pvp_side'],
        'gift_code'          => (string) $r['gift_code'],
        'gift_emoji'         => (string) $r['gift_emoji'],
        'gift_name'          => (string) $r['gift_name'],
        'gif_url'            => giftMediaUrlByCode((string) $r['gift_code']),
        'coins_cost'         => (int) $r['coins_cost'],
        'amount_uzs'         => (int) $r['amount_uzs'],
        'quantity'           => (int) $r['quantity'],
        'created_at'         => (string) $r['created_at'],
    ], $gStmt->fetchAll());

    $modSt = $pdo->prepare(
        'SELECT u.id, u.username FROM live_stream_moderators lsm INNER JOIN users u ON u.id = lsm.user_id WHERE lsm.stream_id = :sid'
    );
    $modSt->execute([':sid' => $streamId]);

    jsonResponse([
        'success'    => true,
        'stream'     => formatStreamPayload($stream, $userId),
        'signals'    => $signals,
        'comments'   => $comments,
        'gifts'      => $gifts,
        'moderators' => $modSt->fetchAll(),
        'is_muted'   => $banKind === 'mute',
    ]);
}

function handleStreamComment(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $streamId = (int) ($input['stream_id'] ?? 0);
    $content  = trim((string) ($input['content'] ?? ''));

    if ($streamId <= 0 || $content === '' || mb_strlen($content, 'UTF-8') > 300) {
        jsonError('To\'g\'ri stream_id va 1-300 belgili izoh kerak', 422);
    }

    $stStmt = $pdo->prepare("SELECT id, host_id, challenger_id, ticket_price_uzs, status FROM live_streams WHERE id = :id LIMIT 1");
    $stStmt->execute([':id' => $streamId]);
    $stream = $stStmt->fetch();
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Efir yakunlangan', 404);
    }
    if (isBlockedBetween($pdo, $userId, (int) $stream['host_id'])) {
        jsonError('Bu efirga izoh yozib bo\'lmaydi', 403);
    }
    $banSt = $pdo->prepare('SELECT kind FROM live_stream_bans WHERE stream_id = :sid AND user_id = :uid LIMIT 1');
    $banSt->execute([':sid' => $streamId, ':uid' => $userId]);
    if ($banSt->fetchColumn()) {
        jsonError('Moderator tomonidan efir chatidan cheklangansiz', 403);
    }
    if (!hasStreamAccess($pdo, $stream, $userId)) {
        jsonError('Pullik efirda yozish uchun avval chipta sotib oling', 402);
    }
    if (($badWord = findBannedWordInText($pdo, $content)) !== null) {
        jsonError("Izoh matnida taqiqlangan so'z topildi ({$badWord})", 422);
    }

    $ins = $pdo->prepare('INSERT INTO live_comments (stream_id, user_id, content) VALUES (:sid, :uid, :content)');
    $ins->execute([':sid' => $streamId, ':uid' => $userId, ':content' => $content]);
    $cid = (int) $pdo->lastInsertId();

    $fetch = $pdo->prepare(
        'SELECT lc.id, lc.user_id, u.username, lc.content, lc.created_at
         FROM live_comments lc INNER JOIN users u ON u.id = lc.user_id WHERE lc.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $cid]);
    $row = $fetch->fetch();

    jsonResponse([
        'success' => true,
        'comment' => [
            'id'         => (int) $row['id'],
            'user_id'    => (int) $row['user_id'],
            'username'   => (string) $row['username'],
            'content'    => (string) $row['content'],
            'created_at' => (string) $row['created_at'],
        ],
    ], 201);
}

/* ---------------- Umumiy Signaling ---------------- */

function handleSendSignal(PDO $pdo, int $senderId, array $input): never
{
    $channelType = strtolower(trim((string) ($input['channel_type'] ?? '')));
    $channelId   = (int) ($input['channel_id'] ?? 0);
    $targetId    = (int) ($input['target_id'] ?? 0);
    $signalType  = strtolower(trim((string) ($input['signal_type'] ?? '')));
    $rawPayload  = $input['payload'] ?? '';
    $payload     = is_string($rawPayload) ? $rawPayload : (string) json_encode($rawPayload, JSON_UNESCAPED_UNICODE);

    if (
        !in_array($channelType, ['call', 'stream', 'space'], true)
        || $channelId <= 0
        || $targetId <= 0
        || $targetId === $senderId
        || !in_array($signalType, ['offer', 'answer', 'ice', 'hangup'], true)
        || $payload === ''
        || strlen($payload) > 65535
    ) {
        jsonError('Noto\'g\'ri WebRTC signal parametrlari', 422);
    }

    if ($channelType === 'call') {
        $cStmt = $pdo->prepare('SELECT caller_id, callee_id FROM calls WHERE id = :id LIMIT 1');
        $cStmt->execute([':id' => $channelId]);
        $call = $cStmt->fetch();
        if (!$call) jsonError('Qo\'ng\'iroq topilmadi', 404);
        $validParticipants = [$senderId, $targetId];
        sort($validParticipants);
        $expected = [(int) $call['caller_id'], (int) $call['callee_id']];
        sort($expected);
        if ($validParticipants !== $expected) {
            jsonError('Bu qo\'ng\'iroq ishtirokchisi emassiz', 403);
        }
    } elseif ($channelType === 'space') {
        $spStmt = $pdo->prepare("SELECT status FROM audio_spaces WHERE id = :id LIMIT 1");
        $spStmt->execute([':id' => $channelId]);
        $spStatus = $spStmt->fetchColumn();
        if ($spStatus !== 'live') {
            jsonError('Audio xona yakunlangan', 404);
        }
    } else {
        $sStmt = $pdo->prepare('SELECT id, host_id, challenger_id, guest_id, ticket_price_uzs, status FROM live_streams WHERE id = :id LIMIT 1');
        $sStmt->execute([':id' => $channelId]);
        $stream = $sStmt->fetch();
        if (!$stream || $stream['status'] !== 'live') {
            jsonError('Efir yakunlangan', 404);
        }
        $hostId       = (int) $stream['host_id'];
        $challengerId = (int) ($stream['challenger_id'] ?? 0);
        $guestId      = (int) ($stream['guest_id'] ?? 0);
        if (isBlockedBetween($pdo, $senderId, $hostId) || !hasStreamAccess($pdo, $stream, $senderId)) {
            jsonError('Pullik efir WebRTC signaliga ruxsat yo\'q — avval chipta oling', 402);
        }
        $broadcasters = array_values(array_filter([$hostId, $challengerId, $guestId], static fn (int $x): bool => $x > 0));
        if (!in_array($senderId, $broadcasters, true) && !in_array($targetId, $broadcasters, true)) {
            jsonError('Stream signal faqat strimerlar va tomoshabin o\'rtasida bo\'lishi kerak', 403);
        }
    }

    $ins = $pdo->prepare(
        'INSERT INTO rtc_signals (channel_type, channel_id, sender_id, target_id, signal_type, payload)
         VALUES (:ctype, :cid, :sender, :target, :stype, :payload)'
    );
    $ins->execute([
        ':ctype'   => $channelType,
        ':cid'     => $channelId,
        ':sender'  => $senderId,
        ':target'  => $targetId,
        ':stype'   => $signalType,
        ':payload' => $payload,
    ]);

    jsonResponse([
        'success'   => true,
        'signal_id' => (int) $pdo->lastInsertId(),
    ], 201);
}

function formatSignalRow(array $r): array
{
    return [
        'id'          => (int) $r['id'],
        'sender_id'   => (int) $r['sender_id'],
        'target_id'   => (int) $r['target_id'],
        'signal_type' => (string) $r['signal_type'],
        'payload'     => (string) $r['payload'],
        'created_at'  => (string) $r['created_at'],
    ];
}

function handleStreamInviteGuest(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    $username = ltrim(trim((string) ($input['username'] ?? '')), '@');
    $guestId  = (int) ($input['guest_id'] ?? 0);
    if ($streamId <= 0 || ($username === '' && $guestId <= 0)) {
        jsonError('stream_id va mehmon @username ko\'rsating', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Efir topilmadi yoki yakunlangan', 404);
    }
    if ((int) $stream['host_id'] !== $userId) {
        jsonError('Faqat efir egasi mehmon taklif qila oladi', 403);
    }

    if ($guestId > 0) {
        $uSt = $pdo->prepare('SELECT id, username FROM users WHERE id = :id AND is_banned = 0 LIMIT 1');
        $uSt->execute([':id' => $guestId]);
    } else {
        $uSt = $pdo->prepare('SELECT id, username FROM users WHERE username = :u AND is_banned = 0 LIMIT 1');
        $uSt->execute([':u' => $username]);
    }
    $guest = $uSt->fetch();
    if (!$guest) {
        jsonError('Mehmon foydalanuvchi topilmadi', 404);
    }
    $gid = (int) $guest['id'];
    if ($gid === $userId || isBlockedBetween($pdo, $userId, $gid)) {
        jsonError('Ushbu foydalanuvchini mehmon qilib bo\'lmaydi', 422);
    }

    $pdo->prepare('UPDATE live_streams SET guest_id = :gid WHERE id = :id')->execute([':gid' => $gid, ':id' => $streamId]);
    createNotification($pdo, $gid, $userId, 'mention', null);

    $updated = fetchStreamWithUsers($pdo, $streamId, $userId);
    jsonResponse([
        'success' => true,
        'stream'  => $updated ? formatStreamPayload($updated, $userId) : null,
        'message' => '@' . (string) $guest['username'] . ' jonli efirga mehmon (Co-Host) sifatida taklif qilindi!',
    ]);
}

function handleStreamJoinGuest(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream || $stream['status'] !== 'live') {
        jsonError('Efir yakunlangan', 404);
    }
    $hostId = (int) $stream['host_id'];
    if ($hostId === $userId) {
        jsonError('Siz ushbu efirning boshlovchisisiz', 422);
    }
    if (($stream['stream_mode'] ?? 'solo') === 'pvp') {
        jsonError('PvP rejimida Raqib sifatida qo\'shiling', 422);
    }
    if (isBlockedBetween($pdo, $userId, $hostId) || !hasStreamAccess($pdo, $stream, $userId)) {
        jsonError('Efirga mehmon bo\'lib chiqish uchun ruxsat yoki chipta kerak', 403);
    }

    $curGuest = isset($stream['guest_id']) && $stream['guest_id'] !== null ? (int) $stream['guest_id'] : 0;
    if ($curGuest > 0 && $curGuest !== $userId) {
        jsonError('Efirda hozir boshqa mehmon bor', 409);
    }
    if ($curGuest !== $userId) {
        $pdo->prepare('UPDATE live_streams SET guest_id = :gid WHERE id = :id AND (guest_id IS NULL OR guest_id = :gid2)')
            ->execute([':gid' => $userId, ':id' => $streamId, ':gid2' => $userId]);
    }

    $updated = fetchStreamWithUsers($pdo, $streamId, $userId);
    jsonResponse([
        'success' => true,
        'stream'  => $updated ? formatStreamPayload($updated, $userId) : null,
        'message' => 'Siz efirga mehmon (Co-Host) sifatida qo\'shildingiz!',
    ]);
}

function handleStreamLeaveGuest(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }
    $stream = fetchStreamWithUsers($pdo, $streamId, $userId);
    if (!$stream) {
        jsonError('Efir topilmadi', 404);
    }
    $isHost  = (int) $stream['host_id'] === $userId;
    $isGuest = isset($stream['guest_id']) && (int) $stream['guest_id'] === $userId;
    if (!$isHost && !$isGuest) {
        jsonError('Ruxsat yo\'q', 403);
    }
    $pdo->prepare('UPDATE live_streams SET guest_id = NULL WHERE id = :id')->execute([':id' => $streamId]);
    $updated = fetchStreamWithUsers($pdo, $streamId, $userId);
    jsonResponse([
        'success' => true,
        'stream'  => $updated ? formatStreamPayload($updated, $userId) : null,
        'message' => 'Mehmon efirdan uzildi',
    ]);
}

function canModerateStream(PDO $pdo, int $streamId, int $userId): bool
{
    $st = $pdo->prepare('SELECT host_id FROM live_streams WHERE id = :id LIMIT 1');
    $st->execute([':id' => $streamId]);
    $hostId = (int) $st->fetchColumn();
    if ($hostId <= 0) return false;
    if ($hostId === $userId) return true;
    $mod = $pdo->prepare('SELECT 1 FROM live_stream_moderators WHERE stream_id = :sid AND user_id = :uid LIMIT 1');
    $mod->execute([':sid' => $streamId, ':uid' => $userId]);
    return (bool) $mod->fetchColumn();
}

function handleStreamToggleScreen(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) jsonError('stream_id kerak', 422);

    $st = $pdo->prepare('SELECT host_id, screen_sharing FROM live_streams WHERE id = :id LIMIT 1');
    $st->execute([':id' => $streamId]);
    $row = $st->fetch();
    if (!$row || (int) $row['host_id'] !== $userId) jsonError('Faqat efir egasi ekran ulasha oladi', 403);

    $next = isset($input['screen_sharing']) ? (!empty($input['screen_sharing']) ? 1 : 0) : ((int) $row['screen_sharing'] === 1 ? 0 : 1);
    $pdo->prepare('UPDATE live_streams SET screen_sharing = :ss WHERE id = :id')->execute([':ss' => $next, ':id' => $streamId]);
    $updated = fetchStreamWithUsers($pdo, $streamId, $userId);
    jsonResponse(['success' => true, 'screen_sharing' => $next === 1, 'stream' => $updated ? formatStreamPayload($updated, $userId) : null]);
}

function handleStreamAssignMod(PDO $pdo, int $userId, array $input): never
{
    $streamId   = (int) ($input['stream_id'] ?? 0);
    $targetUser = ltrim(trim((string) ($input['username'] ?? '')), '@');
    $targetId   = (int) ($input['target_user_id'] ?? 0);
    if ($streamId <= 0 || ($targetUser === '' && $targetId <= 0)) {
        jsonError('stream_id va username kerak', 422);
    }

    $st = $pdo->prepare('SELECT host_id FROM live_streams WHERE id = :id LIMIT 1');
    $st->execute([':id' => $streamId]);
    if ((int) $st->fetchColumn() !== $userId) jsonError('Faqat efir egasi moderator tayinlay oladi', 403);

    if ($targetId <= 0) {
        $uSt = $pdo->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
        $uSt->execute([':u' => $targetUser]);
        $targetId = (int) $uSt->fetchColumn();
    }
    if ($targetId <= 0 || $targetId === $userId) jsonError('To\'g\'ri foydalanuvchi topilmadi', 404);

    $pdo->prepare('INSERT IGNORE INTO live_stream_moderators (stream_id, user_id, assigned_by) VALUES (:sid, :uid, :by)')
        ->execute([':sid' => $streamId, ':uid' => $targetId, ':by' => $userId]);
    jsonResponse(['success' => true, 'message' => 'Moderator tayinlandi!']);
}

function handleStreamKickUser(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    $targetId = (int) ($input['target_user_id'] ?? 0);
    $kind     = strtolower(trim((string) ($input['kind'] ?? 'mute')));
    if (!in_array($kind, ['mute', 'kick'], true)) $kind = 'mute';
    if ($streamId <= 0 || $targetId <= 0) jsonError('stream_id va target_user_id kerak', 422);
    if (!canModerateStream($pdo, $streamId, $userId)) jsonError('Moderator huquqi yo\'q', 403);

    $st = $pdo->prepare('SELECT host_id FROM live_streams WHERE id = :id LIMIT 1');
    $st->execute([':id' => $streamId]);
    if ((int) $st->fetchColumn() === $targetId) jsonError('Efir egasini cheklab bo\'lmaydi', 422);

    $pdo->prepare(
        'INSERT INTO live_stream_bans (stream_id, user_id, banned_by, kind) VALUES (:sid, :uid, :by, :k)
         ON DUPLICATE KEY UPDATE kind = VALUES(kind), banned_by = VALUES(banned_by)'
    )->execute([':sid' => $streamId, ':uid' => $targetId, ':by' => $userId, ':k' => $kind]);

    jsonResponse(['success' => true, 'message' => $kind === 'kick' ? 'Foydalanuvchi efirdan chiqarildi' : 'Foydalanuvchi chatdan o\'chirildi']);
}

function handleStreamDeleteComment(PDO $pdo, int $userId, array $input): never
{
    $streamId  = (int) ($input['stream_id'] ?? 0);
    $commentId = (int) ($input['comment_id'] ?? 0);
    if ($streamId <= 0 || $commentId <= 0) jsonError('stream_id va comment_id kerak', 422);
    if (!canModerateStream($pdo, $streamId, $userId)) jsonError('Moderator huquqi yo\'q', 403);

    $pdo->prepare('DELETE FROM live_comments WHERE id = :cid AND stream_id = :sid')->execute([':cid' => $commentId, ':sid' => $streamId]);
    jsonResponse(['success' => true]);
}

function handleStreamSaveVod(PDO $pdo, int $userId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    $caption  = trim((string) ($input['caption'] ?? ''));
    if ($streamId <= 0) jsonError('stream_id kerak', 422);

    $st = $pdo->prepare('SELECT id, host_id, title, vod_post_id FROM live_streams WHERE id = :id LIMIT 1');
    $st->execute([':id' => $streamId]);
    $stream = $st->fetch();
    if (!$stream || (int) $stream['host_id'] !== $userId) jsonError('Faqat efir egasi yozuvni saqlay oladi', 403);

    $hasVideo  = isset($_FILES['video']) && is_array($_FILES['video']) && (int) ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $videoPath = $hasVideo ? saveUploadedMedia($_FILES['video'], 'video') : null;
    $postText  = $caption !== '' ? $caption : ("🎥 Jonli efir yozuvi (VOD): " . (string) $stream['title']);

    $pdo->prepare("INSERT INTO posts (user_id, content, video_path, status, visibility) VALUES (:uid, :cnt, :vp, 'published', 'public')")
        ->execute([':uid' => $userId, ':cnt' => mb_substr($postText, 0, 2000, 'UTF-8'), ':vp' => $videoPath]);
    $postId = (int) $pdo->lastInsertId();

    $pdo->prepare('UPDATE live_streams SET vod_post_id = :pid, vod_video_path = COALESCE(:vp, vod_video_path) WHERE id = :sid')
        ->execute([':pid' => $postId, ':vp' => $videoPath, ':sid' => $streamId]);

    jsonResponse(['success' => true, 'post_id' => $postId, 'vod_video_path' => $videoPath, 'message' => 'Efir yozuvi lentaga joylandi!'], 201);
}
