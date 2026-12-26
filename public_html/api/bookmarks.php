<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $user): void {
        if ($method === 'GET') {
            handleGetBookmarks($pdo, (int) $user['id']);
        }

        $input  = empty($_POST) ? getRequestData() : $_POST;
        $action = strtolower(trim((string) ($input['action'] ?? $_GET['action'] ?? 'toggle')));
        if ($action === 'set_collection') {
            handleSetBookmarkCollection($pdo, (int) $user['id'], $input);
        }

        handleToggleBookmark($pdo, (int) $user['id'], $input);
    }, 'Bookmarks');
} catch (PDOException $e) {
    error_log('Bookmarks PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function getUserBookmarkCollections(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare(
        "SELECT COALESCE(NULLIF(TRIM(collection_name), ''), 'Umumiy') AS name, COUNT(*) AS cnt
         FROM bookmarks
         WHERE user_id = :uid
         GROUP BY COALESCE(NULLIF(TRIM(collection_name), ''), 'Umumiy')
         ORDER BY cnt DESC, name ASC"
    );
    $st->execute([':uid' => $userId]);
    return array_map(static fn (array $r): array => [
        'name'  => (string) $r['name'],
        'count' => (int) $r['cnt'],
    ], $st->fetchAll());
}

function handleGetBookmarks(PDO $pdo, int $userId): never
{
    $limit      = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
    $offset     = max(0, (int) ($_GET['offset'] ?? 0));
    $collection = trim((string) ($_GET['collection'] ?? ''));

    $colWhere = '';
    if ($collection !== '' && strcasecmp($collection, 'all') !== 0) {
        if (strcasecmp($collection, 'Umumiy') === 0) {
            $colWhere = " AND (b.collection_name IS NULL OR TRIM(b.collection_name) = '' OR LOWER(TRIM(b.collection_name)) = 'umumiy')";
        } else {
            $colWhere = ' AND LOWER(TRIM(b.collection_name)) = :col_name';
        }
    }

    $countSql = 'SELECT COUNT(*) FROM bookmarks b WHERE b.user_id = :uid' . $colWhere;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->bindValue(':uid', $userId, PDO::PARAM_INT);
    if ($colWhere !== '' && str_contains($colWhere, ':col_name')) {
        $countStmt->bindValue(':col_name', mb_strtolower($collection, 'UTF-8'), PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $activeFilter = getActivePostFilterSql('p');
    $sql = 'SELECT ' . getPostSelectColumns(':current_user_id', ':bm_user_id')
        . ", COALESCE(NULLIF(TRIM(b.collection_name), ''), 'Umumiy') AS bookmark_collection"
        . getPostFromJoins()
        . " INNER JOIN bookmarks b ON b.post_id = p.id AND b.user_id = :b_uid
            WHERE u.is_banned = 0 AND p.status = 'published' AND {$activeFilter}{$colWhere}
            ORDER BY b.created_at DESC, b.id DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':current_user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':bm_user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':b_uid', $userId, PDO::PARAM_INT);
    if ($colWhere !== '' && str_contains($colWhere, ':col_name')) {
        $stmt->bindValue(':col_name', mb_strtolower($collection, 'UTF-8'), PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $rawRows = $stmt->fetchAll();
    $posts = [];
    foreach ($rawRows as $row) {
        $formatted = formatPostRow($row, $userId);
        $formatted['collection_name'] = (string) ($row['bookmark_collection'] ?? 'Umumiy');
        $posts[] = $formatted;
    }
    $posts = hydratePostsExtras($pdo, $posts, $userId);

    jsonResponse([
        'success'     => true,
        'posts'       => $posts,
        'collections' => getUserBookmarkCollections($pdo, $userId),
        'pagination'  => [
            'limit'    => $limit,
            'offset'   => $offset,
            'total'    => $total,
            'has_more' => ($offset + count($posts)) < $total,
        ],
    ]);
}

function handleToggleBookmark(PDO $pdo, int $userId, ?array $preParsed = null): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $input  = $preParsed ?? getRequestData();
    $postId = (int) ($input['post_id'] ?? 0);
    $col    = mb_substr(trim((string) ($input['collection_name'] ?? '')), 0, 60, 'UTF-8');
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id yuborilishi shart', 422);
    }

    $postStmt = $pdo->prepare('SELECT id FROM posts WHERE id = :id LIMIT 1');
    $postStmt->execute([':id' => $postId]);
    if (!$postStmt->fetch()) {
        jsonError('Post topilmadi', 404);
    }

    $check = $pdo->prepare('SELECT id FROM bookmarks WHERE user_id = :uid AND post_id = :pid LIMIT 1');
    $check->execute([':uid' => $userId, ':pid' => $postId]);
    $existing = $check->fetch();

    if ($existing) {
        $pdo->prepare('DELETE FROM bookmarks WHERE id = :id')->execute([':id' => (int) $existing['id']]);
        $bookmarked = false;
    } else {
        $pdo->prepare('INSERT INTO bookmarks (user_id, post_id, collection_name) VALUES (:uid, :pid, :col)')
            ->execute([':uid' => $userId, ':pid' => $postId, ':col' => $col !== '' ? $col : null]);
        $bookmarked = true;
    }

    jsonResponse([
        'success'         => true,
        'post_id'         => $postId,
        'bookmarked'      => $bookmarked,
        'collection_name' => $bookmarked ? ($col !== '' ? $col : 'Umumiy') : null,
        'collections'     => getUserBookmarkCollections($pdo, $userId),
    ]);
}

function handleSetBookmarkCollection(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $postId = (int) ($input['post_id'] ?? 0);
    $col    = mb_substr(trim((string) ($input['collection_name'] ?? '')), 0, 60, 'UTF-8');
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id kerak', 422);
    }

    $postStmt = $pdo->prepare('SELECT id FROM posts WHERE id = :id LIMIT 1');
    $postStmt->execute([':id' => $postId]);
    if (!$postStmt->fetch()) {
        jsonError('Post topilmadi', 404);
    }

    $colVal = ($col === '' || strcasecmp($col, 'Umumiy') === 0) ? null : $col;
    $check = $pdo->prepare('SELECT id FROM bookmarks WHERE user_id = :uid AND post_id = :pid LIMIT 1');
    $check->execute([':uid' => $userId, ':pid' => $postId]);
    $existing = $check->fetch();

    if ($existing) {
        $pdo->prepare('UPDATE bookmarks SET collection_name = :col WHERE id = :id')
            ->execute([':col' => $colVal, ':id' => (int) $existing['id']]);
    } else {
        $pdo->prepare('INSERT INTO bookmarks (user_id, post_id, collection_name) VALUES (:uid, :pid, :col)')
            ->execute([':uid' => $userId, ':pid' => $postId, ':col' => $colVal]);
    }

    jsonResponse([
        'success'         => true,
        'post_id'         => $postId,
        'bookmarked'      => true,
        'collection_name' => $colVal ?? 'Umumiy',
        'collections'     => getUserBookmarkCollections($pdo, $userId),
        'message'         => 'Post "' . ($colVal ?? 'Umumiy') . '" to\'plamiga saqlandi',
    ]);
}
