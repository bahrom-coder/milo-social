<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $userId): void {
        enforceFeatureEnabled($pdo, 'stories_enabled');

        if ($method === 'GET') {
            $action = strtolower(trim((string) ($_GET['action'] ?? 'list')));
            if ($action === 'viewers') {
                handleStoryViewers($pdo, $userId);
            }
            handleListStories($pdo, $userId);
        }

        $input  = empty($_POST) ? getRequestData() : $_POST;
        $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'create')));

        if ($action === 'view') {
            handleViewStory($pdo, $userId, $input);
        } elseif ($action === 'delete') {
            handleDeleteStory($pdo, $userId, $input);
        } elseif ($action === 'react') {
            handleReactStory($pdo, $userId, $input);
        } elseif ($action === 'reply') {
            handleReplyStory($pdo, $userId, $input);
        } else {
            handleCreateStory($pdo, $userId, $input);
        }
    }, 'Stories');
} catch (PDOException $e) {
    error_log('Stories PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function ensureStoryReactionsReady(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `story_reactions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `story_id` INT UNSIGNED NOT NULL,
            `user_id` INT UNSIGNED NOT NULL,
            `emoji` VARCHAR(16) NOT NULL,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_story_react_user` (`story_id`, `user_id`),
            KEY `idx_sr_story` (`story_id`),
            CONSTRAINT `fk_sr_story` FOREIGN KEY (`story_id`) REFERENCES `stories` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function getStoryReactionsData(PDO $pdo, array $storyIds, int $userId): array
{
    if (empty($storyIds)) {
        return ['counts' => [], 'mine' => []];
    }
    try {
        ensureStoryReactionsReady($pdo);
        $ph = implode(',', array_fill(0, count($storyIds), '?'));
        $st = $pdo->prepare("SELECT story_id, user_id, emoji FROM story_reactions WHERE story_id IN ({$ph})");
        $st->execute(array_values($storyIds));
        $counts = [];
        $mine   = [];
        foreach ($st->fetchAll() as $r) {
            $sid = (int) $r['story_id'];
            $em  = (string) $r['emoji'];
            if (!isset($counts[$sid])) {
                $counts[$sid] = [];
            }
            $counts[$sid][$em] = ($counts[$sid][$em] ?? 0) + 1;
            if ((int) $r['user_id'] === $userId) {
                $mine[$sid] = $em;
            }
        }
        return ['counts' => $counts, 'mine' => $mine];
    } catch (Throwable $e) {
        error_log('Story reactions fetch warning: ' . $e->getMessage());
        return ['counts' => [], 'mine' => []];
    }
}

function handleListStories(PDO $pdo, int $userId): never
{
    // Muddati o'tgan story fayllarini tozalash (10% ehtimol bilan; highlightga saqlanganlarini o'chirmaydi)
    if (random_int(1, 10) === 1) {
        $exp = $pdo->query('SELECT id, image_path, video_path FROM stories WHERE expires_at <= NOW()')->fetchAll();
        $hlChk = $pdo->prepare('SELECT 1 FROM story_highlight_items WHERE image_path = :p OR video_path = :p2 LIMIT 1');
        foreach ($exp as $row) {
            foreach (['image_path', 'video_path'] as $col) {
                $p = $row[$col] !== null ? (string) $row[$col] : '';
                if ($p !== '') {
                    $hlChk->execute([':p' => $p, ':p2' => $p]);
                    if (!$hlChk->fetchColumn()) {
                        deleteUploadedFile($p);
                    }
                }
            }
        }
        $pdo->exec('DELETE FROM stories WHERE expires_at <= NOW()');
    }

    $stmt = $pdo->prepare(
        "SELECT
            s.id,
            s.user_id,
            s.text_content,
            s.bg_color,
            s.image_path,
            s.video_path,
            s.visibility,
            s.created_at,
            s.expires_at,
            u.username,
            u.avatar_path,
            (SELECT COUNT(*) FROM story_views sv WHERE sv.story_id = s.id) AS views_count,
            EXISTS(SELECT 1 FROM story_views sv2 WHERE sv2.story_id = s.id AND sv2.user_id = :me_view) AS is_viewed
         FROM stories s
         INNER JOIN users u ON u.id = s.user_id
         WHERE s.expires_at > NOW() AND u.is_banned = 0
           AND (
               s.visibility = 'public'
               OR s.user_id = :me_owner
               OR (
                   s.visibility = 'close_friends'
                   AND EXISTS (SELECT 1 FROM close_friends cf WHERE cf.user_id = s.user_id AND cf.friend_id = :me_cf)
               )
           )
           AND NOT EXISTS (
               SELECT 1 FROM blocks bk
               WHERE (bk.blocker_id = :b1 AND bk.blocked_id = s.user_id)
                  OR (bk.blocker_id = s.user_id AND bk.blocked_id = :b2)
           )
         ORDER BY (s.user_id = :me_first) DESC, s.id ASC"
    );
    $stmt->execute([
        ':me_view'  => $userId,
        ':me_owner' => $userId,
        ':me_cf'    => $userId,
        ':b1'       => $userId,
        ':b2'       => $userId,
        ':me_first' => $userId,
    ]);

    $rows = $stmt->fetchAll();
    $storyIds = array_map(static fn (array $r): int => (int) $r['id'], $rows);
    $reactData = getStoryReactionsData($pdo, $storyIds, $userId);

    $grouped = [];
    foreach ($rows as $r) {
        $uid = (int) $r['user_id'];
        $sid = (int) $r['id'];
        if (!isset($grouped[$uid])) {
            $grouped[$uid] = [
                'user_id'           => $uid,
                'username'          => (string) $r['username'],
                'avatar_path'       => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
                'has_unseen'        => false,
                'has_close_friends' => false,
                'stories'           => [],
            ];
        }
        $viewed = (bool) ((int) $r['is_viewed']);
        $vis    = (string) ($r['visibility'] ?? 'public');
        if (!$viewed) {
            $grouped[$uid]['has_unseen'] = true;
        }
        if ($vis === 'close_friends') {
            $grouped[$uid]['has_close_friends'] = true;
        }
        $summaryArr = $reactData['counts'][$sid] ?? [];
        $grouped[$uid]['stories'][] = [
            'id'                => $sid,
            'user_id'           => $uid,
            'text_content'      => $r['text_content'] !== null ? (string) $r['text_content'] : null,
            'bg_color'          => (string) $r['bg_color'],
            'image_path'        => $r['image_path'] !== null ? (string) $r['image_path'] : null,
            'video_path'        => $r['video_path'] !== null ? (string) $r['video_path'] : null,
            'visibility'        => $vis,
            'created_at'        => (string) $r['created_at'],
            'expires_at'        => (string) $r['expires_at'],
            'views_count'       => (int) $r['views_count'],
            'is_viewed'         => $viewed,
            'is_owner'          => $uid === $userId,
            'my_reaction'       => $reactData['mine'][$sid] ?? null,
            'reactions_summary' => empty($summaryArr) ? new stdClass() : $summaryArr,
        ];
    }

    jsonResponse([
        'success' => true,
        'groups'  => array_values($grouped),
    ]);
}

function handleCreateStory(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 20, 60);

    $text    = trim((string) ($input['text_content'] ?? ''));
    $bgColor = trim((string) ($input['bg_color'] ?? '#2563eb'));
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $bgColor)) {
        $bgColor = '#2563eb';
    }
    if (mb_strlen($text, 'UTF-8') > 300) {
        jsonError('Story matni 300 ta belgidan oshmasligi kerak', 422);
    }

    $visibility = strtolower(trim((string) ($input['visibility'] ?? 'public')));
    if (!in_array($visibility, ['public', 'close_friends'], true)) {
        $visibility = 'public';
    }

    $hasImage = isset($_FILES['image'])
        && is_array($_FILES['image'])
        && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasVideo = isset($_FILES['video'])
        && is_array($_FILES['video'])
        && (int) ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($text === '' && !$hasImage && !$hasVideo) {
        jsonError('Story matnini yozing yoki rasm/video tanlang', 422);
    }

    $imagePath = $hasImage ? saveProcessedImage($_FILES['image'], 'story', 1080) : null;
    $videoPath = $hasVideo ? saveUploadedMedia($_FILES['video'], 'video') : null;

    try {
        $ins = $pdo->prepare(
            'INSERT INTO stories (user_id, text_content, bg_color, image_path, video_path, visibility, expires_at)
             VALUES (:uid, :txt, :bg, :img, :vid, :vis, DATE_ADD(NOW(), INTERVAL 24 HOUR))'
        );
        $ins->execute([
            ':uid' => $userId,
            ':txt' => $text !== '' ? $text : null,
            ':bg'  => $bgColor,
            ':img' => $imagePath,
            ':vid' => $videoPath,
            ':vis' => $visibility,
        ]);
    } catch (Throwable $e) {
        deleteUploadedFile($imagePath);
        deleteUploadedFile($videoPath);
        throw $e;
    }

    jsonResponse([
        'success'  => true,
        'message'  => 'Story joylandi (24 soat amal qiladi)',
        'story_id' => (int) $pdo->lastInsertId(),
    ], 201);
}

function handleViewStory(PDO $pdo, int $userId, array $input): never
{
    $storyId = (int) ($input['story_id'] ?? 0);
    if ($storyId <= 0) {
        jsonError('story_id kerak', 422);
    }

    $pdo->prepare('INSERT IGNORE INTO story_views (story_id, user_id) VALUES (:sid, :uid)')
        ->execute([':sid' => $storyId, ':uid' => $userId]);

    jsonResponse(['success' => true]);
}

function handleStoryViewers(PDO $pdo, int $userId): never
{
    $storyId = (int) ($_GET['story_id'] ?? 0);
    $st = $pdo->prepare('SELECT user_id FROM stories WHERE id = :id LIMIT 1');
    $st->execute([':id' => $storyId]);
    $ownerId = (int) $st->fetchColumn();
    if ($ownerId !== $userId) {
        jsonError('Faqat story egasi ko\'rganlarni ko\'ra oladi', 403);
    }

    ensureStoryReactionsReady($pdo);
    $stmt = $pdo->prepare(
        'SELECT u.id, u.username, u.avatar_path, sv.viewed_at, sr.emoji AS reaction
         FROM story_views sv
         INNER JOIN users u ON u.id = sv.user_id
         LEFT JOIN story_reactions sr ON sr.story_id = sv.story_id AND sr.user_id = sv.user_id
         WHERE sv.story_id = :sid ORDER BY sv.viewed_at DESC LIMIT 50'
    );
    $stmt->execute([':sid' => $storyId]);

    jsonResponse([
        'success' => true,
        'viewers' => $stmt->fetchAll(),
    ]);
}

function handleReactStory(PDO $pdo, int $userId, array $input): never
{
    ensureStoryReactionsReady($pdo);
    $storyId = (int) ($input['story_id'] ?? 0);
    $emoji   = trim((string) ($input['emoji'] ?? '❤️'));
    $allowed = ['❤️', '🔥', '😂', '👏', '😮'];
    if ($storyId <= 0 || !in_array($emoji, $allowed, true)) {
        jsonError('Noto\'g\'ri story_id yoki emoji', 422);
    }

    $st = $pdo->prepare('SELECT user_id FROM stories WHERE id = :id AND expires_at > NOW() LIMIT 1');
    $st->execute([':id' => $storyId]);
    $ownerId = (int) ($st->fetchColumn() ?: 0);
    if ($ownerId <= 0) {
        jsonError('Story topilmadi yoki muddati tugagan', 404);
    }
    if (isBlockedBetween($pdo, $userId, $ownerId)) {
        jsonError('Ruxsat yo\'q', 403);
    }

    $cur = $pdo->prepare('SELECT emoji FROM story_reactions WHERE story_id = :sid AND user_id = :uid LIMIT 1');
    $cur->execute([':sid' => $storyId, ':uid' => $userId]);
    $existing = $cur->fetchColumn();

    if ($existing === $emoji) {
        $pdo->prepare('DELETE FROM story_reactions WHERE story_id = :sid AND user_id = :uid')
            ->execute([':sid' => $storyId, ':uid' => $userId]);
        $myReaction = null;
    } else {
        $pdo->prepare(
            'INSERT INTO story_reactions (story_id, user_id, emoji) VALUES (:sid, :uid, :e)
             ON DUPLICATE KEY UPDATE emoji = VALUES(emoji)'
        )->execute([':sid' => $storyId, ':uid' => $userId, ':e' => $emoji]);
        $myReaction = $emoji;
        if ($ownerId !== $userId) {
            createNotification($pdo, $ownerId, $userId, 'like', null);
        }
    }

    $reactData = getStoryReactionsData($pdo, [$storyId], $userId);
    $summaryArr = $reactData['counts'][$storyId] ?? [];
    jsonResponse([
        'success'           => true,
        'story_id'          => $storyId,
        'my_reaction'       => $myReaction,
        'reactions_summary' => empty($summaryArr) ? new stdClass() : $summaryArr,
    ]);
}

function handleReplyStory(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 20, 60);
    $storyId = (int) ($input['story_id'] ?? 0);
    $content = trim((string) ($input['content'] ?? ''));
    if ($storyId <= 0 || $content === '' || mb_strlen($content, 'UTF-8') > 500) {
        jsonError('Story va 1-500 belgili javob matni kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, user_id, text_content FROM stories WHERE id = :id AND expires_at > NOW() LIMIT 1');
    $st->execute([':id' => $storyId]);
    $story = $st->fetch();
    if (!$story) {
        jsonError('Story topilmadi yoki muddati tugagan', 404);
    }
    $ownerId = (int) $story['user_id'];
    if ($ownerId === $userId) {
        jsonError('O\'z storyingizga javob yozib bo\'lmaydi', 422);
    }
    if (isBlockedBetween($pdo, $userId, $ownerId)) {
        jsonError('Bu foydalanuvchiga xabar yubora olmaysiz', 403);
    }

    $snippet = trim((string) ($story['text_content'] ?? ''));
    $prefix  = $snippet !== ''
        ? '📖 "' . mb_substr($snippet, 0, 40, 'UTF-8') . '" storyga javob: '
        : '📖 Storyga javob: ';
    $fullMsg = mb_substr($prefix . $content, 0, 2000, 'UTF-8');

    $pdo->prepare('INSERT INTO messages (sender_id, receiver_id, content) VALUES (:s, :r, :c)')
        ->execute([':s' => $userId, ':r' => $ownerId, ':c' => $fullMsg]);
    createNotification($pdo, $ownerId, $userId, 'message', null);

    jsonResponse([
        'success' => true,
        'message' => 'Storyga javob shaxsiy xabarga yuborildi!',
    ], 201);
}

function handleDeleteStory(PDO $pdo, int $userId, array $input): never
{
    $storyId = (int) ($input['story_id'] ?? 0);
    $st = $pdo->prepare('SELECT user_id, image_path FROM stories WHERE id = :id LIMIT 1');
    $st->execute([':id' => $storyId]);
    $row = $st->fetch();
    if (!$row) {
        jsonError('Story topilmadi', 404);
    }
    if ((int) $row['user_id'] !== $userId) {
        jsonError('Ruxsat yo\'q', 403);
    }

    $pdo->prepare('DELETE FROM stories WHERE id = :id')->execute([':id' => $storyId]);
    deleteUploadedFile($row['image_path'] !== null ? (string) $row['image_path'] : null);

    jsonResponse(['success' => true, 'message' => 'Story o\'chirildi']);
}
