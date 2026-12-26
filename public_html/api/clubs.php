<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Qiziqish Klublari / Communities API (v7.0)
 */
$method = requireMethod('GET', 'POST');
$user   = getAuthUser(false);
$userId = $user ? (int) $user['id'] : 0;

try {
    $pdo = getDB();
    enforceFeatureEnabled($pdo, 'clubs_enabled');

    if ($method === 'GET') {
        $clubId = (int) ($_GET['id'] ?? 0);
        if ($clubId > 0) {
            handleGetClubDetail($pdo, $clubId, $userId);
        }
        handleListClubs($pdo, $userId);
    }

    if ($userId <= 0) {
        jsonError('Avtorizatsiya talab qilinadi', 401);
    }

    $input  = getRequestData();
    $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'create')));

    switch ($action) {
        case 'create':
            handleCreateClub($pdo, $userId, $input);
            break;
        case 'join':
        case 'toggle_join':
            handleToggleJoinClub($pdo, $userId, $input);
            break;
        default:
            jsonError('Noma\'lum clubs action', 400);
    }
} catch (PDOException $e) {
    error_log('Clubs PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListClubs(PDO $pdo, int $userId): never
{
    $q        = trim((string) ($_GET['q'] ?? ''));
    $category = trim((string) ($_GET['category'] ?? ''));

    $conds  = ['1=1'];
    $params = [];

    if ($category !== '' && $category !== 'all') {
        $conds[]         = 'c.category = :cat';
        $params[':cat']  = $category;
    }
    if ($q !== '') {
        $conds[]         = '(c.name LIKE :q1 OR c.description LIKE :q2)';
        $pat             = '%' . escapeLike($q) . '%';
        $params[':q1']   = $pat;
        $params[':q2']   = $pat;
    }

    $where = implode(' AND ', $conds);
    $sql   = "SELECT c.id, c.owner_id, u.username AS owner_username, c.slug, c.name, c.description, c.rules,
                     c.category, c.icon_emoji, c.created_at,
                     (SELECT COUNT(*) FROM community_members cm WHERE cm.community_id = c.id) AS members_count,
                     (SELECT COUNT(*) FROM posts p WHERE p.community_id = c.id AND p.status = 'published') AS posts_count,
                     EXISTS(SELECT 1 FROM community_members cm2 WHERE cm2.community_id = c.id AND cm2.user_id = :me_uid) AS is_member
              FROM communities c
              INNER JOIN users u ON u.id = c.owner_id
              WHERE {$where}
              ORDER BY members_count DESC, c.id DESC
              LIMIT 40";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':me_uid', $userId, PDO::PARAM_INT);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->execute();

    $clubs = array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'owner_id'       => (int) $r['owner_id'],
        'owner_username' => (string) $r['owner_username'],
        'slug'           => (string) $r['slug'],
        'name'           => (string) $r['name'],
        'description'    => $r['description'] !== null ? (string) $r['description'] : '',
        'rules'          => $r['rules'] !== null ? (string) $r['rules'] : '',
        'category'       => (string) $r['category'],
        'icon_emoji'     => (string) $r['icon_emoji'],
        'members_count'  => (int) $r['members_count'],
        'posts_count'    => (int) $r['posts_count'],
        'is_member'      => (bool) ((int) $r['is_member']),
        'is_owner'       => $userId > 0 && (int) $r['owner_id'] === $userId,
        'created_at'     => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse([
        'success' => true,
        'clubs'   => $clubs,
    ]);
}

function handleGetClubDetail(PDO $pdo, int $clubId, int $userId): never
{
    $stmt = $pdo->prepare(
        "SELECT c.id, c.owner_id, u.username AS owner_username, c.slug, c.name, c.description, c.rules,
                c.category, c.icon_emoji, c.created_at,
                (SELECT COUNT(*) FROM community_members cm WHERE cm.community_id = c.id) AS members_count,
                (SELECT COUNT(*) FROM posts p WHERE p.community_id = c.id AND p.status = 'published') AS posts_count,
                EXISTS(SELECT 1 FROM community_members cm2 WHERE cm2.community_id = c.id AND cm2.user_id = :me_uid) AS is_member
         FROM communities c
         INNER JOIN users u ON u.id = c.owner_id
         WHERE c.id = :cid LIMIT 1"
    );
    $stmt->execute([':me_uid' => $userId, ':cid' => $clubId]);
    $r = $stmt->fetch();
    if (!$r) {
        jsonError('Klub topilmadi', 404);
    }

    jsonResponse([
        'success' => true,
        'club'    => [
            'id'             => (int) $r['id'],
            'owner_id'       => (int) $r['owner_id'],
            'owner_username' => (string) $r['owner_username'],
            'slug'           => (string) $r['slug'],
            'name'           => (string) $r['name'],
            'description'    => $r['description'] !== null ? (string) $r['description'] : '',
            'rules'          => $r['rules'] !== null ? (string) $r['rules'] : '',
            'category'       => (string) $r['category'],
            'icon_emoji'     => (string) $r['icon_emoji'],
            'members_count'  => (int) $r['members_count'],
            'posts_count'    => (int) $r['posts_count'],
            'is_member'      => (bool) ((int) $r['is_member']),
            'is_owner'       => $userId > 0 && (int) $r['owner_id'] === $userId,
            'created_at'     => (string) $r['created_at'],
        ],
    ]);
}

function handleCreateClub(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 10, 300);

    $name     = trim((string) ($input['name'] ?? ''));
    $desc     = trim((string) ($input['description'] ?? ''));
    $rules    = trim((string) ($input['rules'] ?? ''));
    $category = mb_strtolower(trim((string) ($input['category'] ?? 'umumiy')), 'UTF-8');
    $emoji    = trim((string) ($input['icon_emoji'] ?? '✨'));

    if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 80) {
        jsonError('Klub nomi 3 dan 80 tagacha belgi bo\'lishi kerak', 422);
    }
    if (!in_array($category, ['umumiy', 'it', 'startap', 'kitob', 'dizayn', 'talim', 'sport'], true)) {
        $category = 'umumiy';
    }
    $emoji = mb_substr($emoji !== '' ? $emoji : '✨', 0, 8, 'UTF-8');

    $baseSlug = preg_replace('/[^a-z0-9]+/i', '-', mb_strtolower($name, 'UTF-8'));
    $baseSlug = trim((string) $baseSlug, '-') ?: 'club';
    $slug     = mb_substr($baseSlug, 0, 46, 'UTF-8') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);

    try {
        $pdo->beginTransaction();

        $ins = $pdo->prepare(
            'INSERT INTO communities (owner_id, slug, name, description, rules, category, icon_emoji)
             VALUES (:oid, :slug, :name, :desc, :rules, :cat, :emo)'
        );
        $ins->execute([
            ':oid'   => $userId,
            ':slug'  => $slug,
            ':name'  => $name,
            ':desc'  => $desc !== '' ? mb_substr($desc, 0, 400, 'UTF-8') : null,
            ':rules' => $rules !== '' ? mb_substr($rules, 0, 1000, 'UTF-8') : null,
            ':cat'   => $category,
            ':emo'   => $emoji,
        ]);
        $clubId = (int) $pdo->lastInsertId();

        $pdo->prepare("INSERT INTO community_members (community_id, user_id, role) VALUES (:cid, :uid, 'owner')")
            ->execute([':cid' => $clubId, ':uid' => $userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    recordUserActivityKarma($pdo, $userId, 5);

    jsonResponse([
        'success' => true,
        'message' => 'Klub muvaffaqiyatli yaratildi!',
        'club_id' => $clubId,
    ], 201);
}

function handleToggleJoinClub(PDO $pdo, int $userId, array $input): never
{
    $clubId = (int) ($input['community_id'] ?? $input['club_id'] ?? 0);
    if ($clubId <= 0) {
        jsonError('community_id kerak', 422);
    }

    $cSt = $pdo->prepare('SELECT id, owner_id FROM communities WHERE id = :cid LIMIT 1');
    $cSt->execute([':cid' => $clubId]);
    $club = $cSt->fetch();
    if (!$club) {
        jsonError('Klub topilmadi', 404);
    }

    $mSt = $pdo->prepare('SELECT role FROM community_members WHERE community_id = :cid AND user_id = :uid LIMIT 1');
    $mSt->execute([':cid' => $clubId, ':uid' => $userId]);
    $existing = $mSt->fetchColumn();

    if ($existing !== false) {
        if ((int) $club['owner_id'] === $userId) {
            jsonError('Klub egasi o\'z klubini tark eta olmaydi', 400);
        }
        $pdo->prepare('DELETE FROM community_members WHERE community_id = :cid AND user_id = :uid')
            ->execute([':cid' => $clubId, ':uid' => $userId]);
        $joined = false;
    } else {
        $pdo->prepare("INSERT INTO community_members (community_id, user_id, role) VALUES (:cid, :uid, 'member')")
            ->execute([':cid' => $clubId, ':uid' => $userId]);
        $joined = true;
        createNotification($pdo, (int) $club['owner_id'], $userId, 'club', null);
    }

    $cntSt = $pdo->prepare('SELECT COUNT(*) FROM community_members WHERE community_id = :cid');
    $cntSt->execute([':cid' => $clubId]);

    jsonResponse([
        'success'       => true,
        'community_id'  => $clubId,
        'joined'        => $joined,
        'members_count' => (int) $cntSt->fetchColumn(),
    ]);
}
