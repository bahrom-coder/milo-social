<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];
$input  = $method === 'POST' ? getRequestData() : [];
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'report')));

try {
    $pdo = getDB();

    if ($method === 'GET' && $action === 'blocks') {
        handleListBlocks($pdo, $userId);
    } elseif ($method === 'POST' && $action === 'block') {
        handleToggleBlock($pdo, $userId, $input);
    } elseif ($method === 'POST') {
        handleSubmitReport($pdo, $userId, $input);
    } else {
        jsonError('Noto\'g\'ri so\'rov', 400);
    }
} catch (PDOException $e) {
    error_log('Reports PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleSubmitReport(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'report', (string) $userId, 15, 300);

    $targetType = strtolower(trim((string) ($input['target_type'] ?? '')));
    $targetId   = (int) ($input['target_id'] ?? 0);
    $reason     = trim((string) ($input['reason'] ?? ''));

    if (!in_array($targetType, ['post', 'comment', 'user'], true) || $targetId <= 0) {
        jsonError('To\'g\'ri target_type va target_id kerak', 422);
    }
    $len = mb_strlen($reason, 'UTF-8');
    if ($len < 3 || $len > 500) {
        jsonError('Shikoyat sababi 3-500 belgi bo\'lishi kerak', 422);
    }

    $table = match ($targetType) {
        'post'    => 'posts',
        'comment' => 'comments',
        'user'    => 'users',
    };
    $exists = $pdo->prepare("SELECT id FROM {$table} WHERE id = :id LIMIT 1");
    $exists->execute([':id' => $targetId]);
    if (!$exists->fetch()) {
        jsonError('Shikoyat qilinayotgan obyekt topilmadi', 404);
    }

    $dup = $pdo->prepare(
        "SELECT id FROM reports
         WHERE reporter_id = :rid AND target_type = :tt AND target_id = :tid AND status = 'open'
         LIMIT 1"
    );
    $dup->execute([':rid' => $userId, ':tt' => $targetType, ':tid' => $targetId]);
    if ($dup->fetch()) {
        jsonError('Siz bu haqida allaqachon shikoyat yuborgansiz', 409);
    }

    $ins = $pdo->prepare(
        'INSERT INTO reports (reporter_id, target_type, target_id, reason)
         VALUES (:rid, :tt, :tid, :reason)'
    );
    $ins->execute([
        ':rid'    => $userId,
        ':tt'     => $targetType,
        ':tid'    => $targetId,
        ':reason' => $reason,
    ]);

    jsonResponse([
        'success' => true,
        'message' => 'Shikoyatingiz moderatorlarga yuborildi',
    ], 201);
}

function handleToggleBlock(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 20, 60);

    $targetId = (int) ($input['user_id'] ?? 0);
    if ($targetId <= 0 || $targetId === $userId) {
        jsonError('To\'g\'ri user_id kerak', 422);
    }

    $checkUser = $pdo->prepare('SELECT id FROM users WHERE id = :id LIMIT 1');
    $checkUser->execute([':id' => $targetId]);
    if (!$checkUser->fetch()) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }

    $check = $pdo->prepare('SELECT id FROM blocks WHERE blocker_id = :b1 AND blocked_id = :b2 LIMIT 1');
    $check->execute([':b1' => $userId, ':b2' => $targetId]);
    $existing = $check->fetch();

    if ($existing) {
        $pdo->prepare('DELETE FROM blocks WHERE id = :id')->execute([':id' => (int) $existing['id']]);
        $blocked = false;
    } else {
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO blocks (blocker_id, blocked_id) VALUES (:b1, :b2)')
            ->execute([':b1' => $userId, ':b2' => $targetId]);
        // Bloklanganda ikki tomonlama obunalarni olib tashlash
        $pdo->prepare(
            'DELETE FROM follows
             WHERE (follower_id = :u1 AND following_id = :t1)
                OR (follower_id = :t2 AND following_id = :u2)'
        )->execute([
            ':u1' => $userId,
            ':t1' => $targetId,
            ':t2' => $targetId,
            ':u2' => $userId,
        ]);
        $pdo->commit();
        $blocked = true;
    }

    jsonResponse([
        'success' => true,
        'user_id' => $targetId,
        'blocked' => $blocked,
        'message' => $blocked ? 'Foydalanuvchi bloklandi' : 'Blokdan chiqarildi',
    ]);
}

function handleListBlocks(PDO $pdo, int $userId): never
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.username, u.avatar_path, b.created_at AS blocked_at
         FROM blocks b
         INNER JOIN users u ON u.id = b.blocked_id
         WHERE b.blocker_id = :uid
         ORDER BY b.created_at DESC'
    );
    $stmt->execute([':uid' => $userId]);

    $users = array_map(static fn (array $r): array => [
        'id'          => (int) $r['id'],
        'username'    => (string) $r['username'],
        'avatar_path' => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'blocked_at'  => (string) $r['blocked_at'],
    ], $stmt->fetchAll());

    jsonResponse([
        'success' => true,
        'blocks'  => $users,
    ]);
}
