<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * AMA / Anonim Savol-Javob API (v7.0)
 * GET  /api/ama.php?user_id=...  -> Ommaviy javob berilgan savollar + (o'zida) kiruvchi quti
 * POST /api/ama.php?action=ask   -> Anonim savol yuborish
 * POST /api/ama.php?action=answer -> Savolga javob berish (va xohlasa lentaga post qilish)
 * POST /api/ama.php?action=delete -> Savolni o'chirish
 */
$method = requireMethod('GET', 'POST');

try {
    $pdo = getDB();

    if ($method === 'GET') {
        handleGetAma($pdo);
    }

    $input  = getRequestData();
    $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'ask')));

    switch ($action) {
        case 'ask':
            enforceFeatureEnabled($pdo, 'ama_enabled');
            handleAskAma($pdo, $input);
            break;
        case 'answer':
            enforceFeatureEnabled($pdo, 'ama_enabled');
            handleAnswerAma($pdo, $input);
            break;
        case 'delete':
            handleDeleteAma($pdo, $input);
            break;
        default:
            jsonError('Noma\'lum ama action', 400);
    }
} catch (PDOException $e) {
    error_log('AMA PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleGetAma(PDO $pdo): never
{
    $me     = getAuthUser(false);
    $meId   = $me ? (int) $me['id'] : 0;
    $userId = (int) ($_GET['user_id'] ?? $meId);
    if ($userId <= 0) {
        jsonError('user_id kerak', 422);
    }

    $isSelf = $meId > 0 && $meId === $userId;

    $pubStmt = $pdo->prepare(
        'SELECT id, question_text, answer_text, answered_post_id, is_answered, created_at, answered_at
         FROM ama_questions
         WHERE recipient_id = :uid AND is_answered = 1
         ORDER BY answered_at DESC, id DESC
         LIMIT 30'
    );
    $pubStmt->execute([':uid' => $userId]);
    $answered = array_map(static fn (array $r): array => [
        'id'               => (int) $r['id'],
        'question_text'    => (string) $r['question_text'],
        'answer_text'      => (string) ($r['answer_text'] ?? ''),
        'answered_post_id' => $r['answered_post_id'] !== null ? (int) $r['answered_post_id'] : null,
        'is_answered'      => true,
        'created_at'       => (string) $r['created_at'],
        'answered_at'      => $r['answered_at'] !== null ? (string) $r['answered_at'] : null,
    ], $pubStmt->fetchAll());

    $inbox = [];
    if ($isSelf) {
        $inStmt = $pdo->prepare(
            'SELECT id, question_text, created_at
             FROM ama_questions
             WHERE recipient_id = :uid AND is_answered = 0
             ORDER BY id DESC
             LIMIT 40'
        );
        $inStmt->execute([':uid' => $userId]);
        $inbox = array_map(static fn (array $r): array => [
            'id'            => (int) $r['id'],
            'question_text' => (string) $r['question_text'],
            'is_answered'   => false,
            'created_at'    => (string) $r['created_at'],
        ], $inStmt->fetchAll());
    }

    jsonResponse([
        'success'  => true,
        'is_self'  => $isSelf,
        'inbox'    => $inbox,
        'answered' => $answered,
    ]);
}

function handleAskAma(PDO $pdo, array $input): never
{
    $me          = getAuthUser(false);
    $senderId    = $me ? (int) $me['id'] : null;
    $rateKey     = $senderId !== null ? ('u:' . $senderId) : getClientIp();
    enforceRateLimit($pdo, 'ama_ask', $rateKey, 15, 300);

    $recipientId = (int) ($input['recipient_id'] ?? 0);
    $username    = trim((string) ($input['username'] ?? ''));
    $question    = trim((string) ($input['question_text'] ?? ''));

    $qLen = mb_strlen($question, 'UTF-8');
    if ($qLen < 4 || $qLen > 500) {
        jsonError('Savol matni 4 dan 500 tagacha belgi bo\'lishi kerak', 422);
    }

    if ($recipientId > 0) {
        $uSt = $pdo->prepare('SELECT id, username, is_banned FROM users WHERE id = :id LIMIT 1');
        $uSt->execute([':id' => $recipientId]);
    } elseif ($username !== '') {
        $uSt = $pdo->prepare('SELECT id, username, is_banned FROM users WHERE username = :un LIMIT 1');
        $uSt->execute([':un' => $username]);
    } else {
        jsonError('recipient_id yoki username kerak', 422);
    }

    $target = $uSt->fetch();
    if (!$target || (int) $target['is_banned'] === 1) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    $targetId = (int) $target['id'];

    if ($senderId !== null && $senderId !== $targetId && isBlockedBetween($pdo, $senderId, $targetId)) {
        jsonError('Bu foydalanuvchiga savol yuborib bo\'lmaydi', 403);
    }

    $ins = $pdo->prepare(
        'INSERT INTO ama_questions (recipient_id, sender_id, question_text) VALUES (:rid, :sid, :q)'
    );
    $ins->execute([
        ':rid' => $targetId,
        ':sid' => $senderId,
        ':q'   => $question,
    ]);

    jsonResponse([
        'success' => true,
        'message' => '@' . (string) $target['username'] . ' ga anonim savolingiz yuborildi!',
        'ama_id'  => (int) $pdo->lastInsertId(),
    ], 201);
}

function handleAnswerAma(PDO $pdo, array $input): never
{
    $user        = getAuthUser(true);
    $userId      = (int) $user['id'];
    $amaId       = (int) ($input['ama_id'] ?? 0);
    $answerText  = trim((string) ($input['answer_text'] ?? ''));
    $publishPost = !array_key_exists('publish_post', $input) || (bool) $input['publish_post'];

    if ($amaId <= 0 || mb_strlen($answerText, 'UTF-8') < 1 || mb_strlen($answerText, 'UTF-8') > 1000) {
        jsonError('ama_id va 1-1000 belgili javob matni kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, recipient_id, question_text FROM ama_questions WHERE id = :id LIMIT 1');
    $st->execute([':id' => $amaId]);
    $ama = $st->fetch();
    if (!$ama || (int) $ama['recipient_id'] !== $userId) {
        jsonError('Savol topilmadi', 404);
    }

    $postId = null;
    if ($publishPost) {
        $pIns = $pdo->prepare(
            "INSERT INTO posts (user_id, content, ama_question_text, status)
             VALUES (:uid, :content, :aq, 'published')"
        );
        $pIns->execute([
            ':uid'     => $userId,
            ':content' => $answerText,
            ':aq'      => (string) $ama['question_text'],
        ]);
        $postId = (int) $pdo->lastInsertId();
        syncPostHashtags($pdo, $postId, $answerText);
        notifyMentions($pdo, $userId, $postId, $answerText);
    }

    $upd = $pdo->prepare(
        'UPDATE ama_questions
         SET answer_text = :ans, answered_post_id = :pid, is_answered = 1, answered_at = NOW()
         WHERE id = :id'
    );
    $upd->execute([
        ':ans' => $answerText,
        ':pid' => $postId,
        ':id'  => $amaId,
    ]);

    recordUserActivityKarma($pdo, $userId, 3);

    $post = $postId !== null ? fetchPostById($pdo, $postId, $userId) : null;

    jsonResponse([
        'success' => true,
        'message' => $publishPost ? 'Javob lentaga joylandi!' : 'Javob saqlandi',
        'post'    => $post,
    ]);
}

function handleDeleteAma(PDO $pdo, array $input): never
{
    $user   = getAuthUser(true);
    $userId = (int) $user['id'];
    $amaId  = (int) ($input['ama_id'] ?? 0);
    if ($amaId <= 0) {
        jsonError('ama_id kerak', 422);
    }

    $del = $pdo->prepare('DELETE FROM ama_questions WHERE id = :id AND recipient_id = :uid');
    $del->execute([':id' => $amaId, ':uid' => $userId]);

    jsonResponse([
        'success' => true,
        'message' => 'Savol o\'chirildi',
    ]);
}
