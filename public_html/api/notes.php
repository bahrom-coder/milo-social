<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];
$input  = getRequestData();
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'create')));

try {
    $pdo = getDB();
    enforceRateLimit($pdo, 'write', (string) $userId, 30, 60);

    switch ($action) {
        case 'create':
            handleCreateNote($pdo, $userId, $input);
            break;
        case 'vote':
            handleVoteNote($pdo, $userId, $input);
            break;
        case 'delete':
            handleDeleteNote($pdo, $user, $input);
            break;
        default:
            jsonError('Noma\'lum notes action', 400);
    }
} catch (PDOException $e) {
    error_log('Notes PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function fetchPostContextNotes(PDO $pdo, int $postId, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT n.id, n.post_id, n.author_id, u.username, n.note_text, n.created_at,
                SUM(CASE WHEN v.is_helpful = 1 THEN 1 ELSE 0 END) AS helpful_count,
                SUM(CASE WHEN v.is_helpful = 0 THEN 1 ELSE 0 END) AS unhelpful_count
         FROM post_context_notes n
         INNER JOIN users u ON u.id = n.author_id
         LEFT JOIN context_note_votes v ON v.note_id = n.id
         WHERE n.post_id = :pid AND u.is_banned = 0
         GROUP BY n.id, n.post_id, n.author_id, u.username, n.note_text, n.created_at
         ORDER BY n.id ASC'
    );
    $stmt->execute([':pid' => $postId]);
    $rows = $stmt->fetchAll();

    $myVotes = [];
    if (!empty($rows)) {
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $vs  = $pdo->prepare("SELECT note_id, is_helpful FROM context_note_votes WHERE user_id = ? AND note_id IN ({$ph})");
        $vs->execute(array_merge([$userId], $ids));
        foreach ($vs->fetchAll() as $vr) {
            $myVotes[(int) $vr['note_id']] = ((int) $vr['is_helpful'] === 1) ? 'helpful' : 'unhelpful';
        }
    }

    $notes = array_map(static function (array $r) use ($myVotes, $userId): array {
        $nid = (int) $r['id'];
        $hc  = (int) ($r['helpful_count'] ?? 0);
        $uc  = (int) ($r['unhelpful_count'] ?? 0);
        return [
            'id'              => $nid,
            'post_id'         => (int) $r['post_id'],
            'author_id'       => (int) $r['author_id'],
            'username'        => (string) $r['username'],
            'note_text'       => (string) $r['note_text'],
            'helpful_count'   => $hc,
            'unhelpful_count' => $uc,
            'my_vote'         => $myVotes[$nid] ?? null,
            'is_promoted'     => $hc >= 1 && $hc >= $uc,
            'is_owner'        => (int) $r['author_id'] === $userId,
            'created_at'      => (string) $r['created_at'],
        ];
    }, $rows);
    sortContextNotesByHelpfulness($notes);
    return $notes;
}

function handleCreateNote(PDO $pdo, int $userId, array $input): never
{
    $postId   = (int) ($input['post_id'] ?? 0);
    $noteText = trim((string) ($input['note_text'] ?? ''));

    $len = mb_strlen($noteText, 'UTF-8');
    if ($postId <= 0 || $len < 5 || $len > 500) {
        jsonError('To\'g\'ri post_id va 5-500 belgili Subtext izohi kerak', 422);
    }

    $pStmt = $pdo->prepare("SELECT id, user_id, price_uzs FROM posts WHERE id = :pid AND status = 'published' LIMIT 1");
    $pStmt->execute([':pid' => $postId]);
    $post = $pStmt->fetch();
    if (!$post) {
        jsonError('Post topilmadi', 404);
    }
    if (isBlockedBetween($pdo, $userId, (int) $post['user_id'])) {
        jsonError('Bu postga kontekst qo\'shib bo\'lmaydi', 403);
    }
    if (!hasPaidPostAccess($pdo, $postId, (int) $post['user_id'], (int) ($post['price_uzs'] ?? 0), $userId)) {
        jsonError('Pullik postga Subtext qo\'shish uchun avval postni oching', 402);
    }

    $ins = $pdo->prepare('INSERT INTO post_context_notes (post_id, author_id, note_text) VALUES (:pid, :uid, :txt)');
    $ins->execute([':pid' => $postId, ':uid' => $userId, ':txt' => $noteText]);
    $noteId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO context_note_votes (note_id, user_id, is_helpful) VALUES (:nid, :uid, 1)')
        ->execute([':nid' => $noteId, ':uid' => $userId]);
    recordUserActivityKarma($pdo, $userId, 2);

    jsonResponse([
        'success'       => true,
        'message'       => 'Subtext (kontekst izoh) qo\'shildi',
        'post_id'       => $postId,
        'context_notes' => fetchPostContextNotes($pdo, $postId, $userId),
    ], 201);
}

function handleVoteNote(PDO $pdo, int $userId, array $input): never
{
    $noteId    = (int) ($input['note_id'] ?? 0);
    $isHelpful = !array_key_exists('is_helpful', $input) || (bool) $input['is_helpful'];
    if ($noteId <= 0) {
        jsonError('note_id kerak', 422);
    }

    $nStmt = $pdo->prepare('SELECT id, post_id, author_id FROM post_context_notes WHERE id = :id LIMIT 1');
    $nStmt->execute([':id' => $noteId]);
    $note = $nStmt->fetch();
    if (!$note) {
        jsonError('Kontekst izoh topilmadi', 404);
    }

    $val = $isHelpful ? 1 : 0;
    $cur = $pdo->prepare('SELECT is_helpful FROM context_note_votes WHERE note_id = :nid AND user_id = :uid LIMIT 1');
    $cur->execute([':nid' => $noteId, ':uid' => $userId]);
    $existing = $cur->fetchColumn();

    if ($existing !== false && (int) $existing === $val) {
        $pdo->prepare('DELETE FROM context_note_votes WHERE note_id = :nid AND user_id = :uid')
            ->execute([':nid' => $noteId, ':uid' => $userId]);
    } else {
        $pdo->prepare(
            'INSERT INTO context_note_votes (note_id, user_id, is_helpful) VALUES (:nid, :uid, :val)
             ON DUPLICATE KEY UPDATE is_helpful = VALUES(is_helpful)'
        )->execute([':nid' => $noteId, ':uid' => $userId, ':val' => $val]);
        if ($isHelpful && (int) $note['author_id'] !== $userId && $existing === false) {
            recordUserActivityKarma($pdo, (int) $note['author_id'], 5);
        }
    }

    $postId = (int) $note['post_id'];
    jsonResponse([
        'success'       => true,
        'post_id'       => $postId,
        'context_notes' => fetchPostContextNotes($pdo, $postId, $userId),
    ]);
}

function handleDeleteNote(PDO $pdo, array $user, array $input): never
{
    $userId = (int) $user['id'];
    $noteId = (int) ($input['note_id'] ?? 0);
    if ($noteId <= 0) {
        jsonError('note_id kerak', 422);
    }

    $nStmt = $pdo->prepare('SELECT id, post_id, author_id FROM post_context_notes WHERE id = :id LIMIT 1');
    $nStmt->execute([':id' => $noteId]);
    $note = $nStmt->fetch();
    if (!$note) {
        jsonError('Izoh topilmadi', 404);
    }
    if ((int) $note['author_id'] !== $userId && ($user['role'] ?? 'user') !== 'admin') {
        jsonError('Ruxsat yo\'q', 403);
    }

    $pdo->prepare('DELETE FROM post_context_notes WHERE id = :id')->execute([':id' => $noteId]);
    $postId = (int) $note['post_id'];

    jsonResponse([
        'success'       => true,
        'message'       => 'Kontekst izoh o\'chirildi',
        'post_id'       => $postId,
        'context_notes' => fetchPostContextNotes($pdo, $postId, $userId),
    ]);
}
