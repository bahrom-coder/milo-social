<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);

try {
    $pdo = getDB();

    if ($method === 'GET') {
        handleGetBookmarks($pdo, (int) $user['id']);
    }

    handleToggleBookmark($pdo, (int) $user['id']);
} catch (PDOException $e) {
    error_log('Bookmarks PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleGetBookmarks(PDO $pdo, int $userId): never
{
    $limit  = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = :uid');
    $countStmt->execute([':uid' => $userId]);
    $total = (int) $countStmt->fetchColumn();

    $activeFilter = getActivePostFilterSql('p');
    $sql = 'SELECT ' . getPostSelectColumns(':current_user_id', ':bm_user_id')
        . getPostFromJoins()
        . " INNER JOIN bookmarks b ON b.post_id = p.id AND b.user_id = :b_uid
            WHERE u.is_banned = 0 AND p.status = 'published' AND {$activeFilter}
            ORDER BY b.created_at DESC, b.id DESC
            LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':current_user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':bm_user_id', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':b_uid', $userId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $posts = array_map(
        static fn (array $row): array => formatPostRow($row, $userId),
        $stmt->fetchAll()
    );
    $posts = hydratePostsExtras($pdo, $posts, $userId);

    jsonResponse([
        'success'    => true,
        'posts'      => $posts,
        'pagination' => [
            'limit'    => $limit,
            'offset'   => $offset,
            'total'    => $total,
            'has_more' => ($offset + count($posts)) < $total,
        ],
    ]);
}

function handleToggleBookmark(PDO $pdo, int $userId): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 40, 60);

    $input  = getRequestData();
    $postId = (int) ($input['post_id'] ?? 0);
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
        $pdo->prepare('INSERT INTO bookmarks (user_id, post_id) VALUES (:uid, :pid)')
            ->execute([':uid' => $userId, ':pid' => $postId]);
        $bookmarked = true;
    }

    jsonResponse([
        'success'    => true,
        'post_id'    => $postId,
        'bookmarked' => $bookmarked,
    ]);
}
