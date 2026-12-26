<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $userId): void {
        enforceFeatureEnabled($pdo, 'messages_enabled');

        if ($method === 'GET') {
            $partnerId = (int) ($_GET['user_id'] ?? 0);
            if ($partnerId > 0) {
                handleGetThread($pdo, $userId, $partnerId);
            }
            handleListConversations($pdo, $userId);
        }

        $input  = empty($_POST) ? getRequestData() : $_POST;
        $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'send')));

        if ($action === 'typing') {
            handleSetTyping($pdo, $userId, $input);
        } elseif ($action === 'react') {
            handleReactMessage($pdo, $userId, $input);
        } elseif ($action === 'edit') {
            handleEditMessage($pdo, $userId, $input);
        } elseif ($action === 'delete') {
            handleDeleteMessage($pdo, $userId, $input);
        } elseif ($action === 'pin') {
            handlePinMessage($pdo, $userId, $input);
        } elseif ($action === 'archive') {
            handleArchiveConversation($pdo, $userId, $input);
        } elseif ($action === 'mute') {
            handleMuteConversation($pdo, $userId, $input);
        } elseif ($action === 'forward') {
            handleForwardMessage($pdo, $userId, $input);
        } elseif ($action === 'view_once') {
            handleOpenViewOnceMessage($pdo, $userId, $input);
        } elseif ($action === 'game_start') {
            handleStartChatGame($pdo, $userId, $input);
        } elseif ($action === 'game_move') {
            handleMoveChatGame($pdo, $userId, $input);
        } else {
            handleSendMessage($pdo, $userId, $input);
        }
    }, 'Messages');
} catch (PDOException $e) {
    error_log('Messages PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListConversations(PDO $pdo, int $userId): never
{
    $unreadStmt = $pdo->prepare('SELECT COUNT(*) FROM messages WHERE receiver_id = :uid AND is_read = 0 AND (expires_at IS NULL OR expires_at > NOW())');
    $unreadStmt->execute([':uid' => $userId]);
    $totalUnread = (int) $unreadStmt->fetchColumn();

    $sql = 'SELECT
                u.id AS partner_id,
                u.username AS partner_username,
                u.avatar_path AS partner_avatar,
                (u.last_seen_at IS NOT NULL AND TIMESTAMPDIFF(SECOND, u.last_seen_at, NOW()) <= 120) AS partner_online,
                u.last_seen_at AS partner_last_seen,
                COALESCE(cp.is_archived, 0) AS is_archived,
                COALESCE(cp.is_muted, 0) AS is_muted,
                m.id AS last_message_id,
                m.content AS last_content,
                m.image_path AS last_image,
                m.audio_path AS last_audio,
                m.video_note_path AS last_video_note,
                m.file_path AS last_file,
                m.file_name AS last_file_name,
                m.sticker_code AS last_sticker,
                m.sender_id AS last_sender_id,
                m.is_read AS last_is_read,
                m.created_at AS last_at,
                (SELECT COUNT(*) FROM messages m2
                 WHERE m2.sender_id = u.id AND m2.receiver_id = :u_unread AND m2.is_read = 0
                   AND (m2.expires_at IS NULL OR m2.expires_at > NOW())) AS unread_count
            FROM (
                SELECT
                    CASE WHEN sender_id = :u1 THEN receiver_id ELSE sender_id END AS partner_id,
                    MAX(id) AS max_id
                FROM messages
                WHERE (sender_id = :u2 OR receiver_id = :u3)
                  AND (expires_at IS NULL OR expires_at > NOW())
                GROUP BY partner_id
            ) conv
            INNER JOIN messages m ON m.id = conv.max_id
            INNER JOIN users u ON u.id = conv.partner_id
            LEFT JOIN conversation_prefs cp ON cp.user_id = :u_pref AND cp.partner_id = u.id
            WHERE u.is_banned = 0
            ORDER BY m.id DESC
            LIMIT 60';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':u_unread' => $userId,
        ':u1'       => $userId,
        ':u2'       => $userId,
        ':u3'       => $userId,
        ':u_pref'   => $userId,
    ]);

    $conversations = array_map(static fn (array $r): array => [
        'partner_id'        => (int) $r['partner_id'],
        'partner_username'  => (string) $r['partner_username'],
        'partner_avatar'    => $r['partner_avatar'] !== null ? (string) $r['partner_avatar'] : null,
        'partner_online'    => (bool) ((int) $r['partner_online']),
        'partner_last_seen' => $r['partner_last_seen'] !== null ? (string) $r['partner_last_seen'] : null,
        'is_archived'       => (bool) ((int) ($r['is_archived'] ?? 0)),
        'is_muted'          => (bool) ((int) ($r['is_muted'] ?? 0)),
        'last_message'      => (string) ($r['last_content'] !== '' ? $r['last_content'] : (!empty($r['last_sticker']) ? '[Stiker]' : (!empty($r['last_video_note']) ? '[Video doira]' : (!empty($r['last_file_name']) ? ('[Fayl: ' . $r['last_file_name'] . ']') : ($r['last_audio'] ? '[Ovozli xabar]' : ($r['last_image'] ? '[Rasm]' : '[Xabar]')))))),
        'last_sender_id'    => (int) $r['last_sender_id'],
        'last_is_read'      => (bool) ((int) $r['last_is_read']),
        'last_at'           => (string) $r['last_at'],
        'unread_count'      => (int) $r['unread_count'],
    ], $stmt->fetchAll());

    jsonResponse([
        'success'       => true,
        'total_unread'  => $totalUnread,
        'conversations' => $conversations,
    ]);
}

function handleGetThread(PDO $pdo, int $userId, int $partnerId): never
{
    if ($partnerId === $userId) {
        jsonError('O\'zingiz bilan chat ochib bo\'lmaydi', 422);
    }

    $pStmt = $pdo->prepare(
        'SELECT id, username, avatar_path, is_banned, last_seen_at,
                (last_seen_at IS NOT NULL AND TIMESTAMPDIFF(SECOND, last_seen_at, NOW()) <= 120) AS is_online,
                (typing_to_user_id = :me_typing AND typing_until IS NOT NULL AND typing_until > NOW()) AS is_typing
         FROM users WHERE id = :id LIMIT 1'
    );
    $pStmt->execute([':me_typing' => $userId, ':id' => $partnerId]);
    $partner = $pStmt->fetch();

    if (!$partner || (int) $partner['is_banned'] === 1) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    if (isBlockedBetween($pdo, $userId, $partnerId)) {
        jsonError('Bu foydalanuvchi bilan yozishma bloklangan', 403);
    }

    $pdo->prepare('UPDATE messages SET is_read = 1 WHERE sender_id = :partner AND receiver_id = :me AND is_read = 0')
        ->execute([':partner' => $partnerId, ':me' => $userId]);

    $afterId = max(0, (int) ($_GET['after_id'] ?? 0));

    $sql = 'SELECT m.id, m.sender_id, m.receiver_id, m.reply_to_id, m.content, m.image_path, m.audio_path,
                   m.video_note_path, m.file_path, m.file_name, m.file_size, m.forwarded_from_username, m.is_pinned,
                   m.sticker_code, m.is_read, m.updated_at, m.is_deleted, m.expires_at,
                   m.message_type, m.is_view_once, m.viewed_at, m.game_data_json, m.created_at,
                   rm.content AS reply_content, rm.is_deleted AS reply_deleted, ru.username AS reply_username
            FROM messages m
            LEFT JOIN messages rm ON rm.id = m.reply_to_id
            LEFT JOIN users ru ON ru.id = rm.sender_id
            WHERE ((m.sender_id = :me1 AND m.receiver_id = :p1) OR (m.sender_id = :p2 AND m.receiver_id = :me2))
              AND (m.expires_at IS NULL OR m.expires_at > NOW())
              AND m.id > :after_id
            ORDER BY m.id ASC
            LIMIT 100';

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':me1', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':p1', $partnerId, PDO::PARAM_INT);
    $stmt->bindValue(':p2', $partnerId, PDO::PARAM_INT);
    $stmt->bindValue(':me2', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':after_id', $afterId, PDO::PARAM_INT);
    $stmt->execute();

    $rows     = $stmt->fetchAll();
    $messages = hydrateMessageReactions($pdo, array_map(
        static fn (array $r): array => formatMessageRow($r, $userId),
        $rows
    ));

    $updatedMessages = [];
    if ($afterId > 0) {
        $updStmt = $pdo->prepare(
            'SELECT m.id, m.sender_id, m.receiver_id, m.reply_to_id, m.content, m.image_path, m.audio_path,
                    m.video_note_path, m.file_path, m.file_name, m.file_size, m.forwarded_from_username, m.is_pinned,
                    m.sticker_code, m.is_read, m.updated_at, m.is_deleted, m.expires_at,
                    m.message_type, m.is_view_once, m.viewed_at, m.game_data_json, m.created_at,
                    rm.content AS reply_content, rm.is_deleted AS reply_deleted, ru.username AS reply_username
             FROM messages m
             LEFT JOIN messages rm ON rm.id = m.reply_to_id
             LEFT JOIN users ru ON ru.id = rm.sender_id
             WHERE ((m.sender_id = :me1 AND m.receiver_id = :p1) OR (m.sender_id = :p2 AND m.receiver_id = :me2))
               AND (m.expires_at IS NULL OR m.expires_at > NOW())
               AND m.id <= :after_id AND m.updated_at IS NOT NULL AND m.updated_at >= DATE_SUB(NOW(), INTERVAL 20 SECOND)'
        );
        $updStmt->execute([
            ':me1'      => $userId,
            ':p1'       => $partnerId,
            ':p2'       => $partnerId,
            ':me2'      => $userId,
            ':after_id' => $afterId,
        ]);
        $updatedMessages = hydrateMessageReactions($pdo, array_map(
            static fn (array $r): array => formatMessageRow($r, $userId),
            $updStmt->fetchAll()
        ));
    }

    $pinSt = $pdo->prepare(
        'SELECT m.id, m.content, m.file_name, m.image_path, m.video_note_path, u.username AS sender_username
         FROM messages m INNER JOIN users u ON u.id = m.sender_id
         WHERE ((m.sender_id = :u1 AND m.receiver_id = :p1) OR (m.sender_id = :p2 AND m.receiver_id = :u2))
           AND m.is_pinned = 1 AND m.is_deleted = 0
         ORDER BY m.id DESC LIMIT 1'
    );
    $pinSt->execute([':u1' => $userId, ':p1' => $partnerId, ':p2' => $partnerId, ':u2' => $userId]);
    $pinRow = $pinSt->fetch();
    $pinnedMessage = $pinRow ? [
        'id'      => (int) $pinRow['id'],
        'sender'  => (string) $pinRow['sender_username'],
        'preview' => (string) ($pinRow['content'] !== '' ? mb_substr((string) $pinRow['content'], 0, 90, 'UTF-8') : (!empty($pinRow['file_name']) ? ('Fayl: ' . $pinRow['file_name']) : (!empty($pinRow['video_note_path']) ? 'Video doiracha' : '[Media]'))),
    ] : null;

    $muteSt = $pdo->prepare('SELECT is_muted FROM conversation_prefs WHERE user_id = :u AND partner_id = :p LIMIT 1');
    $muteSt->execute([':u' => $userId, ':p' => $partnerId]);
    $partnerMuted = (int) ($muteSt->fetchColumn() ?: 0) === 1;

    jsonResponse([
        'success' => true,
        'partner' => [
            'id'           => (int) $partner['id'],
            'username'     => (string) $partner['username'],
            'avatar_path'  => $partner['avatar_path'] !== null ? (string) $partner['avatar_path'] : null,
            'is_online'    => (bool) ((int) $partner['is_online']),
            'is_typing'    => (bool) ((int) $partner['is_typing']),
            'is_muted'     => $partnerMuted,
            'last_seen_at' => $partner['last_seen_at'] !== null ? (string) $partner['last_seen_at'] : null,
        ],
        'pinned_message'   => $pinnedMessage,
        'messages'         => $messages,
        'updated_messages' => $updatedMessages,
    ]);
}

function handleSendMessage(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $receiverId  = (int) ($input['receiver_id'] ?? 0);
    $replyToId   = (int) ($input['reply_to_id'] ?? 0);
    $content     = trim((string) ($input['content'] ?? ''));
    $stickerCode = trim((string) ($input['sticker_code'] ?? ''));
    $stickerObj  = $stickerCode !== '' ? resolveSticker($stickerCode) : null;
    if ($stickerCode !== '' && $stickerObj === null) {
        jsonError('Noto\'g\'ri sticker_code', 422);
    }
    $ttlSeconds  = max(0, min(86400, (int) ($input['ttl_seconds'] ?? 0)));
    $expiresSql  = $ttlSeconds > 0 ? date('Y-m-d H:i:s', time() + $ttlSeconds) : null;
    $isViewOnce  = !empty($input['is_view_once']) ? 1 : 0;

    if ($receiverId <= 0 || $receiverId === $userId) {
        jsonError('To\'g\'ri receiver_id ko\'rsatilishi shart', 422);
    }
    if (mb_strlen($content, 'UTF-8') > 2000) {
        jsonError('Xabar 2000 ta belgidan oshmasligi kerak', 422);
    }

    $rStmt = $pdo->prepare('SELECT id, is_banned FROM users WHERE id = :id LIMIT 1');
    $rStmt->execute([':id' => $receiverId]);
    $receiver = $rStmt->fetch();
    if (!$receiver || (int) $receiver['is_banned'] === 1) {
        jsonError('Qabul qiluvchi topilmadi', 404);
    }
    if (isBlockedBetween($pdo, $userId, $receiverId)) {
        jsonError('Bu foydalanuvchiga xabar yubora olmaysiz', 403);
    }

    $validReplyId = null;
    if ($replyToId > 0) {
        $chkR = $pdo->prepare(
            'SELECT id FROM messages WHERE id = :rid AND ((sender_id = :u1 AND receiver_id = :p1) OR (sender_id = :p2 AND receiver_id = :u2)) LIMIT 1'
        );
        $chkR->execute([':rid' => $replyToId, ':u1' => $userId, ':p1' => $receiverId, ':p2' => $receiverId, ':u2' => $userId]);
        if ($chkR->fetchColumn()) {
            $validReplyId = $replyToId;
        }
    }

    $hasImage = isset($_FILES['image'])
        && is_array($_FILES['image'])
        && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasAudio = isset($_FILES['audio'])
        && is_array($_FILES['audio'])
        && (int) ($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasVideoNote = isset($_FILES['video_note'])
        && is_array($_FILES['video_note'])
        && (int) ($_FILES['video_note']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasDoc = isset($_FILES['document'])
        && is_array($_FILES['document'])
        && (int) ($_FILES['document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($content === '' && !$hasImage && !$hasAudio && !$hasVideoNote && !$hasDoc && $stickerObj === null) {
        jsonError('Xabar matnini yozing, stiker, fayl, rasm, video doiracha yoki ovoz yuboring', 422);
    }

    $imagePath     = $hasImage ? saveProcessedImage($_FILES['image'], 'msg', 1200) : null;
    $audioPath     = $hasAudio ? saveUploadedMedia($_FILES['audio'], 'audio') : null;
    $videoNotePath = $hasVideoNote ? saveUploadedMedia($_FILES['video_note'], 'video_note') : null;
    $docMeta       = $hasDoc ? saveUploadedDocument($_FILES['document']) : null;
    if ($isViewOnce === 1 && $imagePath === null && $videoNotePath === null) {
        $isViewOnce = 0;
    }
    $msgType       = $isViewOnce === 1 ? 'view_once' : 'normal';

    try {
        $ins = $pdo->prepare(
            'INSERT INTO messages (sender_id, receiver_id, reply_to_id, content, image_path, audio_path, video_note_path, file_path, file_name, file_size, sticker_code, expires_at, message_type, is_view_once)
             VALUES (:sender, :receiver, :reply_to_id, :content, :image_path, :audio_path, :vnote, :fpath, :fname, :fsize, :sticker, :exp, :mtype, :vo)'
        );
        $ins->execute([
            ':sender'      => $userId,
            ':receiver'    => $receiverId,
            ':reply_to_id' => $validReplyId,
            ':content'     => $content,
            ':image_path'  => $imagePath,
            ':audio_path'  => $audioPath,
            ':vnote'       => $videoNotePath,
            ':fpath'       => $docMeta ? $docMeta['path'] : null,
            ':fname'       => $docMeta ? $docMeta['name'] : null,
            ':fsize'       => $docMeta ? $docMeta['size'] : null,
            ':sticker'     => $stickerObj ? $stickerObj['code'] : null,
            ':exp'         => $expiresSql,
            ':mtype'       => $msgType,
            ':vo'          => $isViewOnce,
        ]);

        $msgId = (int) $pdo->lastInsertId();

        $pdo->prepare('UPDATE users SET typing_to_user_id = NULL, typing_until = NULL WHERE id = :uid')
            ->execute([':uid' => $userId]);

        $fetch = $pdo->prepare(
            'SELECT m.id, m.sender_id, m.receiver_id, m.reply_to_id, m.content, m.image_path, m.audio_path,
                    m.video_note_path, m.file_path, m.file_name, m.file_size, m.forwarded_from_username, m.is_pinned,
                    m.sticker_code, m.is_read, m.updated_at, m.is_deleted, m.expires_at,
                    m.message_type, m.is_view_once, m.viewed_at, m.game_data_json, m.created_at,
                    rm.content AS reply_content, rm.is_deleted AS reply_deleted, ru.username AS reply_username
             FROM messages m
             LEFT JOIN messages rm ON rm.id = m.reply_to_id
             LEFT JOIN users ru ON ru.id = rm.sender_id
             WHERE m.id = :id LIMIT 1'
        );
        $fetch->execute([':id' => $msgId]);
        $row = $fetch->fetch();
    } catch (Throwable $e) {
        deleteUploadedFile($imagePath);
        deleteUploadedFile($audioPath);
        deleteUploadedFile($videoNotePath);
        if ($docMeta) deleteUploadedFile($docMeta['path']);
        throw $e;
    }

    createNotification($pdo, $receiverId, $userId, 'message', null);

    $msg = formatMessageRow($row, $userId);
    $msg['reactions'] = [];

    jsonResponse([
        'success' => true,
        'message' => $msg,
    ], 201);
}

function handleSetTyping(PDO $pdo, int $userId, array $input): never
{
    $receiverId = (int) ($input['receiver_id'] ?? 0);
    if ($receiverId <= 0) {
        jsonResponse(['success' => true]);
    }
    $pdo->prepare(
        'UPDATE users SET typing_to_user_id = :rid, typing_until = DATE_ADD(NOW(), INTERVAL 6 SECOND) WHERE id = :uid'
    )->execute([':rid' => $receiverId, ':uid' => $userId]);

    jsonResponse(['success' => true]);
}

function handleReactMessage(PDO $pdo, int $userId, array $input): never
{
    $messageId = (int) ($input['message_id'] ?? 0);
    $emoji     = trim((string) ($input['emoji'] ?? '❤️'));
    $allowed   = ['❤️', '🔥', '😂', '👍', '😮'];

    if ($messageId <= 0 || !in_array($emoji, $allowed, true)) {
        jsonError('To\'g\'ri message_id va emoji kerak', 422);
    }

    $mStmt = $pdo->prepare('SELECT sender_id, receiver_id FROM messages WHERE id = :id LIMIT 1');
    $mStmt->execute([':id' => $messageId]);
    $msg = $mStmt->fetch();
    if (!$msg || ((int) $msg['sender_id'] !== $userId && (int) $msg['receiver_id'] !== $userId)) {
        jsonError('Xabar topilmadi', 404);
    }

    $curr = $pdo->prepare('SELECT emoji FROM message_reactions WHERE message_id = :mid AND user_id = :uid LIMIT 1');
    $curr->execute([':mid' => $messageId, ':uid' => $userId]);
    $existing = $curr->fetchColumn();

    if ($existing === $emoji) {
        $pdo->prepare('DELETE FROM message_reactions WHERE message_id = :mid AND user_id = :uid')
            ->execute([':mid' => $messageId, ':uid' => $userId]);
    } else {
        $pdo->prepare(
            'INSERT INTO message_reactions (message_id, user_id, emoji) VALUES (:mid, :uid, :e)
             ON DUPLICATE KEY UPDATE emoji = VALUES(emoji)'
        )->execute([':mid' => $messageId, ':uid' => $userId, ':e' => $emoji]);
    }

    $rStmt = $pdo->prepare('SELECT emoji FROM message_reactions WHERE message_id = :mid');
    $rStmt->execute([':mid' => $messageId]);

    jsonResponse([
        'success'    => true,
        'message_id' => $messageId,
        'reactions'  => $rStmt->fetchAll(PDO::FETCH_COLUMN),
    ]);
}

function hydrateMessageReactions(PDO $pdo, array $messages): array
{
    if (empty($messages)) return [];
    $ids = array_map(static fn (array $m): int => (int) $m['id'], $messages);
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT message_id, emoji FROM message_reactions WHERE message_id IN ({$ph})");
    $stmt->execute($ids);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $map[(int) $r['message_id']][] = (string) $r['emoji'];
    }
    foreach ($messages as &$m) {
        $m['reactions'] = $map[(int) $m['id']] ?? [];
    }
    unset($m);
    return $messages;
}

function handleEditMessage(PDO $pdo, int $userId, array $input): never
{
    $messageId = (int) ($input['message_id'] ?? 0);
    $content   = trim((string) ($input['content'] ?? ''));

    if ($messageId <= 0 || $content === '' || mb_strlen($content, 'UTF-8') > 2000) {
        jsonError('To\'g\'ri message_id va 1-2000 belgili matn kerak', 422);
    }

    $chk = $pdo->prepare('SELECT sender_id, is_deleted FROM messages WHERE id = :id LIMIT 1');
    $chk->execute([':id' => $messageId]);
    $row = $chk->fetch();
    if (!$row || (int) $row['sender_id'] !== $userId || (int) $row['is_deleted'] === 1) {
        jsonError('Xabarni tahrirlab bo\'lmaydi', 403);
    }

    $pdo->prepare('UPDATE messages SET content = :content, updated_at = NOW() WHERE id = :id')
        ->execute([':content' => $content, ':id' => $messageId]);

    $fetch = $pdo->prepare(
        'SELECT m.id, m.sender_id, m.receiver_id, m.reply_to_id, m.content, m.image_path, m.audio_path,
                m.sticker_code, m.is_read, m.updated_at, m.is_deleted, m.expires_at, m.created_at,
                rm.content AS reply_content, rm.is_deleted AS reply_deleted, ru.username AS reply_username
         FROM messages m
         LEFT JOIN messages rm ON rm.id = m.reply_to_id
         LEFT JOIN users ru ON ru.id = rm.sender_id
         WHERE m.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $messageId]);
    $msg = formatMessageRow($fetch->fetch(), $userId);
    $msg['reactions'] = [];

    jsonResponse(['success' => true, 'message' => $msg]);
}

function handleDeleteMessage(PDO $pdo, int $userId, array $input): never
{
    $messageId = (int) ($input['message_id'] ?? 0);
    if ($messageId <= 0) {
        jsonError('message_id kerak', 422);
    }

    $chk = $pdo->prepare('SELECT sender_id, image_path, audio_path FROM messages WHERE id = :id LIMIT 1');
    $chk->execute([':id' => $messageId]);
    $row = $chk->fetch();
    if (!$row || (int) $row['sender_id'] !== $userId) {
        jsonError('Faqat o\'z xabaringizni o\'chira olasiz', 403);
    }

    $pdo->prepare(
        "UPDATE messages SET is_deleted = 1, content = '', image_path = NULL, audio_path = NULL, updated_at = NOW() WHERE id = :id"
    )->execute([':id' => $messageId]);
    deleteUploadedFile($row['image_path'] !== null ? (string) $row['image_path'] : null);
    deleteUploadedFile($row['audio_path'] !== null ? (string) $row['audio_path'] : null);

    jsonResponse(['success' => true, 'message_id' => $messageId, 'is_deleted' => true]);
}

function formatMessageRow(array $row, int $currentUserId): array
{
    $senderId   = (int) $row['sender_id'];
    $isDeleted  = (bool) ((int) ($row['is_deleted'] ?? 0));
    $isMine     = $senderId === $currentUserId;
    $isViewOnce = (bool) ((int) ($row['is_view_once'] ?? 0));
    $isViewed   = !empty($row['viewed_at']);
    $msgType    = (string) ($row['message_type'] ?? 'normal');
    $replyToId  = ($row['reply_to_id'] ?? null) !== null ? (int) $row['reply_to_id'] : null;

    $replyTo = null;
    if ($replyToId !== null && ($row['reply_username'] ?? null) !== null) {
        $replyTo = [
            'id'       => $replyToId,
            'username' => (string) $row['reply_username'],
            'content'  => ((int) ($row['reply_deleted'] ?? 0) === 1)
                ? 'O\'chirilgan xabar'
                : (mb_substr((string) ($row['reply_content'] ?? ''), 0, 80, 'UTF-8') ?: '[Media]'),
        ];
    }

    $hideMediaForViewOnce = $isDeleted || ($isViewOnce && ($isViewed || !$isMine));

    $gameData = null;
    if (!$isDeleted && !empty($row['game_data_json'])) {
        $gd = json_decode((string) $row['game_data_json'], true);
        if (is_array($gd)) {
            if (($gd['type'] ?? '') === 'rps' && ($gd['status'] ?? 'waiting') === 'waiting') {
                // Raqib yashirin yurishni ko'rmasligi uchun niqoblaymiz
                if ($currentUserId !== (int) ($gd['p1'] ?? 0) && !empty($gd['p1_move'])) {
                    $gd['p1_move'] = 'hidden';
                }
            }
            $gameData = $gd;
        }
    }

    return [
        'id'              => (int) $row['id'],
        'sender_id'       => $senderId,
        'receiver_id'     => (int) $row['receiver_id'],
        'reply_to_id'     => $replyToId,
        'reply_to'        => $replyTo,
        'content'         => $isDeleted ? '' : (string) $row['content'],
        'image_path'      => $hideMediaForViewOnce ? null : ($row['image_path'] !== null ? (string) $row['image_path'] : null),
        'audio_path'      => $isDeleted ? null : (($row['audio_path'] ?? null) !== null ? (string) $row['audio_path'] : null),
        'video_note_path' => $hideMediaForViewOnce ? null : (($row['video_note_path'] ?? null) !== null ? (string) $row['video_note_path'] : null),
        'file_path'       => $isDeleted ? null : (($row['file_path'] ?? null) !== null ? (string) $row['file_path'] : null),
        'file_name'       => $isDeleted ? null : (($row['file_name'] ?? null) !== null ? (string) $row['file_name'] : null),
        'file_size'       => $isDeleted ? null : (($row['file_size'] ?? null) !== null ? (int) $row['file_size'] : null),
        'forwarded_from'  => ($row['forwarded_from_username'] ?? null) !== null ? (string) $row['forwarded_from_username'] : null,
        'is_pinned'       => (bool) ((int) ($row['is_pinned'] ?? 0)),
        'sticker'         => $isDeleted ? null : resolveSticker($row['sticker_code'] ?? null),
        'expires_at'      => ($row['expires_at'] ?? null) !== null ? (string) $row['expires_at'] : null,
        'message_type'    => $msgType,
        'is_view_once'    => $isViewOnce,
        'is_viewed'       => $isViewed,
        'game_data'       => $gameData,
        'is_read'         => (bool) ((int) $row['is_read']),
        'is_deleted'      => $isDeleted,
        'updated_at'      => ($row['updated_at'] ?? null) !== null ? (string) $row['updated_at'] : null,
        'is_mine'         => $isMine,
        'created_at'      => (string) $row['created_at'],
    ];
}

function handlePinMessage(PDO $pdo, int $userId, array $input): never
{
    $messageId = (int) ($input['message_id'] ?? 0);
    if ($messageId <= 0) jsonError('message_id kerak', 422);

    $st = $pdo->prepare('SELECT id, sender_id, receiver_id, is_pinned, is_deleted FROM messages WHERE id = :id LIMIT 1');
    $st->execute([':id' => $messageId]);
    $m = $st->fetch();
    if (!$m || (int) $m['is_deleted'] === 1 || ((int) $m['sender_id'] !== $userId && (int) $m['receiver_id'] !== $userId)) {
        jsonError('Xabar topilmadi', 404);
    }

    $partnerId = (int) $m['sender_id'] === $userId ? (int) $m['receiver_id'] : (int) $m['sender_id'];
    $nextPin   = ((int) $m['is_pinned'] === 1) ? 0 : 1;

    $pdo->prepare(
        'UPDATE messages SET is_pinned = 0, updated_at = NOW() WHERE ((sender_id = :u1 AND receiver_id = :p1) OR (sender_id = :p2 AND receiver_id = :u2)) AND is_pinned = 1'
    )->execute([':u1' => $userId, ':p1' => $partnerId, ':p2' => $partnerId, ':u2' => $userId]);

    if ($nextPin === 1) {
        $pdo->prepare('UPDATE messages SET is_pinned = 1, updated_at = NOW() WHERE id = :id')->execute([':id' => $messageId]);
    }
    jsonResponse(['success' => true, 'is_pinned' => $nextPin === 1]);
}

function handleArchiveConversation(PDO $pdo, int $userId, array $input): never
{
    $partnerId = (int) ($input['partner_id'] ?? 0);
    if ($partnerId <= 0 || $partnerId === $userId) jsonError('partner_id kerak', 422);
    $archived = !empty($input['is_archived']) ? 1 : 0;

    $pdo->prepare(
        'INSERT INTO conversation_prefs (user_id, partner_id, folder, is_archived) VALUES (:u, :p, :f, :a)
         ON DUPLICATE KEY UPDATE folder = VALUES(folder), is_archived = VALUES(is_archived)'
    )->execute([
        ':u' => $userId,
        ':p' => $partnerId,
        ':f' => $archived ? 'archive' : 'personal',
        ':a' => $archived,
    ]);
    jsonResponse(['success' => true, 'is_archived' => $archived === 1]);
}

function handleMuteConversation(PDO $pdo, int $userId, array $input): never
{
    $partnerId = (int) ($input['partner_id'] ?? 0);
    if ($partnerId <= 0 || $partnerId === $userId) jsonError('partner_id kerak', 422);

    $curSt = $pdo->prepare('SELECT is_muted FROM conversation_prefs WHERE user_id = :u AND partner_id = :p LIMIT 1');
    $curSt->execute([':u' => $userId, ':p' => $partnerId]);
    $curMuted = (int) ($curSt->fetchColumn() ?: 0);
    $muted = array_key_exists('is_muted', $input) ? (!empty($input['is_muted']) ? 1 : 0) : (1 - $curMuted);

    $pdo->prepare(
        'INSERT INTO conversation_prefs (user_id, partner_id, is_muted) VALUES (:u, :p, :m)
         ON DUPLICATE KEY UPDATE is_muted = VALUES(is_muted)'
    )->execute([
        ':u' => $userId,
        ':p' => $partnerId,
        ':m' => $muted,
    ]);

    jsonResponse([
        'success'  => true,
        'is_muted' => $muted === 1,
        'message'  => $muted === 1 ? '🔇 Chat bildirishnomalari ovozsiz qilindi' : '🔔 Chat bildirishnomalari yoqildi',
    ]);
}

function handleForwardMessage(PDO $pdo, int $userId, array $input): never
{
    $msgId      = (int) ($input['message_id'] ?? 0);
    $targetId   = (int) ($input['target_user_id'] ?? $input['receiver_id'] ?? 0);
    if ($msgId <= 0 || $targetId <= 0 || $targetId === $userId) {
        jsonError('To\'g\'ri message_id va qabul qiluvchi kerak', 422);
    }

    $st = $pdo->prepare(
        'SELECT m.*, u.username AS sender_username
         FROM messages m INNER JOIN users u ON u.id = m.sender_id
         WHERE m.id = :id AND (m.sender_id = :u1 OR m.receiver_id = :u2) AND m.is_deleted = 0 LIMIT 1'
    );
    $st->execute([':id' => $msgId, ':u1' => $userId, ':u2' => $userId]);
    $orig = $st->fetch();
    if (!$orig) jsonError('Asl xabar topilmadi', 404);
    if (isBlockedBetween($pdo, $userId, $targetId)) jsonError('Yozishma bloklangan', 403);

    $pdo->prepare(
        'INSERT INTO messages (sender_id, receiver_id, content, image_path, audio_path, video_note_path, file_path, file_name, file_size, forwarded_from_username, sticker_code)
         VALUES (:s, :r, :c, :img, :aud, :vnote, :fpath, :fname, :fsize, :fwd, :st)'
    )->execute([
        ':s'     => $userId,
        ':r'     => $targetId,
        ':c'     => (string) $orig['content'],
        ':img'   => $orig['image_path'],
        ':aud'   => $orig['audio_path'],
        ':vnote' => $orig['video_note_path'] ?? null,
        ':fpath' => $orig['file_path'] ?? null,
        ':fname' => $orig['file_name'] ?? null,
        ':fsize' => $orig['file_size'] ?? null,
        ':fwd'   => (string) $orig['sender_username'],
        ':st'    => $orig['sticker_code'],
    ]);
    createNotification($pdo, $targetId, $userId, 'message', null);
    jsonResponse(['success' => true, 'message' => 'Xabar yo\'naltirildi'], 201);
}

function handleOpenViewOnceMessage(PDO $pdo, int $userId, array $input): never
{
    $msgId = (int) ($input['message_id'] ?? 0);
    if ($msgId <= 0) jsonError('message_id kerak', 422);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM messages WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $msgId]);
        $m = $st->fetch();
        if (!$m || (int) $m['is_deleted'] === 1 || (int) $m['is_view_once'] !== 1) {
            $pdo->rollBack();
            jsonError('Bir martalik media topilmadi', 404);
        }
        if ((int) $m['receiver_id'] !== $userId && (int) $m['sender_id'] !== $userId) {
            $pdo->rollBack();
            jsonError('Ruxsat yo\'q', 403);
        }
        if ((int) $m['receiver_id'] !== $userId) {
            $pdo->rollBack();
            jsonError('Bir martalik mediani faqat qabul qiluvchi ochishi mumkin', 403);
        }
        if (!empty($m['viewed_at'])) {
            $pdo->rollBack();
            jsonError('Bu media allaqachon 1 marta ko\'rilgan va o\'chirilgan', 410);
        }

        $imgPath = $m['image_path'] !== null ? (string) $m['image_path'] : null;
        $vidPath = $m['video_note_path'] !== null ? (string) $m['video_note_path'] : null;

        $pdo->prepare('UPDATE messages SET viewed_at = NOW(), updated_at = NOW() WHERE id = :id')
            ->execute([':id' => $msgId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    jsonResponse([
        'success'         => true,
        'message_id'      => $msgId,
        'image_path'      => $imgPath,
        'video_note_path' => $vidPath,
    ]);
}

function handleStartChatGame(PDO $pdo, int $userId, array $input): never
{
    $receiverId = (int) ($input['receiver_id'] ?? 0);
    $gameType   = strtolower(trim((string) ($input['game_type'] ?? 'xo')));
    $betCoins   = max(0, min(500, (int) ($input['bet_coins'] ?? 0)));
    if (!in_array($gameType, ['xo', 'rps'], true)) jsonError('O\'yin turi xo yoki rps bo\'lishi kerak', 422);
    if ($receiverId <= 0 || $receiverId === $userId) jsonError('receiver_id kerak', 422);
    if (isBlockedBetween($pdo, $userId, $receiverId)) jsonError('Yozishma bloklangan', 403);

    $p1Move = strtolower(trim((string) ($input['move'] ?? '')));
    if ($gameType === 'rps' && !in_array($p1Move, ['rock', 'paper', 'scissors'], true)) {
        $p1Move = ['rock', 'paper', 'scissors'][random_int(0, 2)];
    }

    if ($gameType === 'xo') {
        $gameData = [
            'type'      => 'xo',
            'p1'        => $userId,
            'p2'        => $receiverId,
            'turn_id'   => $receiverId,
            'board'     => array_fill(0, 9, null),
            'winner_id' => null,
            'draw'      => false,
            'status'    => 'active',
            'bet_coins' => 0,
        ];
        $label = '🎮 Mini-o\'yin: X-O (Tic-Tac-Toe)';
    } else {
        $gameData = [
            'type'      => 'rps',
            'p1'        => $userId,
            'p2'        => $receiverId,
            'p1_move'   => $p1Move,
            'p2_move'   => null,
            'winner_id' => null,
            'draw'      => false,
            'status'    => 'waiting',
            'bet_coins' => 0,
        ];
        $label = '✊✌✋ Mini-o\'yin: Tosh-Qaychi-Qog\'oz';
    }

    $pdo->prepare(
        "INSERT INTO messages (sender_id, receiver_id, content, message_type, game_data_json)
         VALUES (:s, :r, :c, 'game', :gd)"
    )->execute([
        ':s'  => $userId,
        ':r'  => $receiverId,
        ':c'  => $label,
        ':gd' => json_encode($gameData, JSON_UNESCAPED_UNICODE),
    ]);
    $msgId = (int) $pdo->lastInsertId();
    createNotification($pdo, $receiverId, $userId, 'message', null);

    $fetch = $pdo->prepare(
        'SELECT m.id, m.sender_id, m.receiver_id, m.reply_to_id, m.content, m.image_path, m.audio_path,
                m.video_note_path, m.file_path, m.file_name, m.file_size, m.forwarded_from_username, m.is_pinned,
                m.sticker_code, m.is_read, m.updated_at, m.is_deleted, m.expires_at,
                m.message_type, m.is_view_once, m.viewed_at, m.game_data_json, m.created_at,
                NULL AS reply_content, 0 AS reply_deleted, NULL AS reply_username
         FROM messages m WHERE m.id = :id LIMIT 1'
    );
    $fetch->execute([':id' => $msgId]);
    $msg = formatMessageRow($fetch->fetch(), $userId);
    $msg['reactions'] = [];
    jsonResponse(['success' => true, 'message' => $msg], 201);
}

function handleMoveChatGame(PDO $pdo, int $userId, array $input): never
{
    $msgId = (int) ($input['message_id'] ?? 0);
    if ($msgId <= 0) jsonError('message_id kerak', 422);

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT * FROM messages WHERE id = :id AND message_type = 'game' LIMIT 1 FOR UPDATE");
        $st->execute([':id' => $msgId]);
        $m = $st->fetch();
        if (!$m || (int) $m['is_deleted'] === 1) {
            $pdo->rollBack();
            jsonError('O\'yin xabari topilmadi', 404);
        }

        $gd = json_decode((string) $m['game_data_json'], true);
        if (!is_array($gd)) {
            $pdo->rollBack();
            jsonError('O\'yin holati buzilgan', 400);
        }
        $p1 = (int) ($gd['p1'] ?? 0);
        $p2 = (int) ($gd['p2'] ?? 0);
        if ($userId !== $p1 && $userId !== $p2) {
            $pdo->rollBack();
            jsonError('Siz bu o\'yin ishtirokchisi emassiz', 403);
        }
        if (($gd['status'] ?? '') === 'finished') {
            $pdo->rollBack();
            jsonError('Bu o\'yin allaqachon tugagan', 409);
        }

        if (($gd['type'] ?? '') === 'xo') {
            if ((int) ($gd['turn_id'] ?? 0) !== $userId) {
                $pdo->rollBack();
                jsonError('Hozir raqib navbati', 409);
            }
            $cell = (int) ($input['cell'] ?? -1);
            $board = $gd['board'] ?? array_fill(0, 9, null);
            if ($cell < 0 || $cell > 8 || $board[$cell] !== null) {
                $pdo->rollBack();
                jsonError('Bo\'sh katak tanlang', 422);
            }
            $mark         = $userId === $p1 ? 'X' : 'O';
            $board[$cell] = $mark;
            $gd['board']  = $board;

            $lines = [[0,1,2],[3,4,5],[6,7,8],[0,3,6],[1,4,7],[2,5,8],[0,4,8],[2,4,6]];
            $winMark = null;
            foreach ($lines as [$a, $b, $c]) {
                if ($board[$a] !== null && $board[$a] === $board[$b] && $board[$b] === $board[$c]) {
                    $winMark = $board[$a];
                    break;
                }
            }
            if ($winMark !== null) {
                $gd['winner_id'] = $winMark === 'X' ? $p1 : $p2;
                $gd['status']    = 'finished';
            } elseif (!in_array(null, $board, true)) {
                $gd['draw']   = true;
                $gd['status'] = 'finished';
            } else {
                $gd['turn_id'] = $userId === $p1 ? $p2 : $p1;
            }
        } elseif (($gd['type'] ?? '') === 'rps') {
            if ($userId !== $p2) {
                $pdo->rollBack();
                jsonError('Siz allaqachon tanlov qilgansiz — raqib javobini kuting', 409);
            }
            $p2Move = strtolower(trim((string) ($input['move'] ?? '')));
            if (!in_array($p2Move, ['rock', 'paper', 'scissors'], true)) {
                $pdo->rollBack();
                jsonError('rock, paper yoki scissors tanlang', 422);
            }
            $p1Move = (string) ($gd['p1_move'] ?? 'rock');
            $gd['p2_move'] = $p2Move;
            $gd['status']  = 'finished';
            if ($p1Move === $p2Move) {
                $gd['draw'] = true;
            } elseif (
                ($p1Move === 'rock' && $p2Move === 'scissors')
                || ($p1Move === 'paper' && $p2Move === 'rock')
                || ($p1Move === 'scissors' && $p2Move === 'paper')
            ) {
                $gd['winner_id'] = $p1;
            } else {
                $gd['winner_id'] = $p2;
            }
        }

        $pdo->prepare('UPDATE messages SET game_data_json = :gd, updated_at = NOW() WHERE id = :id')
            ->execute([':gd' => json_encode($gd, JSON_UNESCAPED_UNICODE), ':id' => $msgId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    jsonResponse(['success' => true, 'message_id' => $msgId, 'game_data' => $gd]);
}
