<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST', 'PUT', 'PATCH', 'DELETE');

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method): void {
        if ($method === 'GET') {
            $postId = (int) ($_GET['id'] ?? 0);
            if ($postId > 0) {
                handleGetSinglePost($pdo, $postId);
            }
            handleGetPosts($pdo);
        }

        $input  = empty($_POST) ? getRequestData() : $_POST;
        $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));

        if ($method === 'PUT' || $method === 'PATCH' || ($method === 'POST' && $action === 'update')) {
            handleUpdatePost($pdo, $input);
        } elseif ($method === 'DELETE' || ($method === 'POST' && $action === 'delete')) {
            handleDeletePost($pdo, $input);
        } elseif ($method === 'POST' && $action === 'vote_poll') {
            handleVotePoll($pdo, $input);
        } elseif ($method === 'POST' && $action === 'pin') {
            handleTogglePinPost($pdo, $input);
        } elseif ($method === 'POST' && $action === 'view') {
            handleTrackPostViews($pdo, $input);
        } elseif ($method === 'POST' && $action === 'publish_draft') {
            handlePublishDraft($pdo, $input);
        } elseif ($method === 'POST' && $action === 'unlock') {
            handleUnlockPost($pdo, $input);
        } elseif ($method === 'POST' && $action === 'debate_vote') {
            handleVoteDebate($pdo, $input);
        } elseif ($method === 'POST' && $action === 'set_visibility') {
            handleSetPostVisibility($pdo, $input);
        } elseif ($method === 'POST' && $action === 'answer_quiz') {
            handleAnswerQuiz($pdo, $input);
        } else {
            handleCreatePost($pdo, $input);
        }
    }, 'Posts');
} catch (PDOException $e) {
    error_log('Posts PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleGetSinglePost(PDO $pdo, int $postId): never
{
    publishDueScheduledPosts($pdo);
    $currentUser   = getAuthUser(false);
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $post = fetchPostById($pdo, $postId, $currentUserId);
    if ($post === null) {
        jsonError('Post topilmadi', 404);
    }
    if ($post['status'] !== 'published' && (int) $post['user_id'] !== $currentUserId) {
        jsonError('Post topilmadi', 404);
    }
    if ((int) $post['user_id'] !== $currentUserId) {
        $isExpired = !empty($post['expires_at']) && strtotime((string) $post['expires_at']) <= time();
        $isViewCapped = $post['max_views'] !== null && (int) $post['views_count'] >= (int) $post['max_views'];
        if ($isExpired || $isViewCapped) {
            jsonError('Bu vaqt kapsulasi muddati tugagan', 404);
        }
    }
    if ($currentUserId > 0 && isBlockedBetween($pdo, $currentUserId, (int) $post['user_id'])) {
        jsonError('Bu post ko\'rsatilmaydi', 403);
    }

    if ($post['status'] === 'published') {
        $pdo->prepare('UPDATE posts SET views_count = views_count + 1 WHERE id = :id')
            ->execute([':id' => $postId]);
        $post['views_count'] = (int) ($post['views_count'] ?? 0) + 1;
    }

    jsonResponse([
        'success' => true,
        'post'    => $post,
    ]);
}

/**
 * Lenta: feed=all|following|bookmarks|drafts va ixtiyoriy tag=#hashtag
 */
function handleGetPosts(PDO $pdo): never
{
    publishDueScheduledPosts($pdo);

    $feedMode = strtolower(trim((string) ($_GET['feed'] ?? 'all')));
    if (!in_array($feedMode, ['all', 'following', 'bookmarks', 'drafts', 'for_you', 'reels', 'archived'], true)) {
        $feedMode = 'all';
    }
    if ($feedMode === 'reels') {
        enforceFeatureEnabled($pdo, 'reels_enabled');
    }

    $tag         = mb_strtolower(ltrim(trim((string) ($_GET['tag'] ?? '')), '#'), 'UTF-8');
    $communityId = (int) ($_GET['community_id'] ?? 0);

    $currentUser   = getAuthUser(in_array($feedMode, ['following', 'bookmarks', 'drafts', 'archived'], true));
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $limit  = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    $conditions = ['u.is_banned = 0', 'p.thread_order = 1'];
    $params     = [];

    if ($feedMode === 'drafts') {
        $conditions[]         = "p.user_id = :draft_uid AND p.status IN ('draft', 'scheduled')";
        $params[':draft_uid'] = $currentUserId;
    } elseif ($feedMode === 'archived') {
        $conditions[]        = "p.user_id = :arch_uid AND p.visibility = 'archived'";
        $params[':arch_uid'] = $currentUserId;
    } else {
        $conditions[] = "p.status = 'published'";
        $conditions[] = "p.visibility <> 'archived'";
        $conditions[] = getActivePostFilterSql('p');
        if ($currentUserId > 0) {
            $conditions[] = "(p.visibility <> 'close_friends' OR p.user_id = :cf_me OR EXISTS (
                SELECT 1 FROM close_friends cf WHERE cf.user_id = p.user_id AND cf.friend_id = :cf_me2
            ))";
            $params[':cf_me']  = $currentUserId;
            $params[':cf_me2'] = $currentUserId;
        } else {
            $conditions[] = "p.visibility <> 'close_friends'";
        }
        if ($feedMode === 'reels') {
            $conditions[] = "p.video_path IS NOT NULL AND p.video_path <> '' AND p.price_uzs = 0 AND p.visibility = 'public'";
        }
    }

    if ($communityId > 0) {
        $conditions[]      = 'p.community_id = :comm_id';
        $params[':comm_id'] = $communityId;
    }

    if ($currentUserId > 0) {
        $conditions[] = 'NOT EXISTS (
            SELECT 1 FROM blocks bk
            WHERE (bk.blocker_id = :blk1 AND bk.blocked_id = p.user_id)
               OR (bk.blocker_id = p.user_id AND bk.blocked_id = :blk2)
        )';
        $params[':blk1'] = $currentUserId;
        $params[':blk2'] = $currentUserId;
    }

    if ($feedMode === 'all' || $feedMode === 'for_you') {
        if ($currentUserId > 0) {
            $conditions[] = '(u.is_private = 0 OR p.user_id = :priv_me OR EXISTS (
                SELECT 1 FROM follows fp WHERE fp.follower_id = :priv_fol AND fp.following_id = p.user_id
            ))';
            $params[':priv_me']  = $currentUserId;
            $params[':priv_fol'] = $currentUserId;
        } else {
            $conditions[] = 'u.is_private = 0';
        }
    } elseif ($feedMode === 'following') {
        $conditions[] = '(p.user_id = :uid_self OR p.user_id IN (SELECT following_id FROM follows WHERE follower_id = :uid_follow))';
        $params[':uid_self']   = $currentUserId;
        $params[':uid_follow'] = $currentUserId;
    } elseif ($feedMode === 'bookmarks') {
        $conditions[] = 'EXISTS (SELECT 1 FROM bookmarks bfilter WHERE bfilter.post_id = p.id AND bfilter.user_id = :bm_filter_uid)';
        $params[':bm_filter_uid'] = $currentUserId;
    }

    if ($tag !== '') {
        $conditions[] = 'EXISTS (
            SELECT 1 FROM post_hashtags ph
            INNER JOIN hashtags h ON h.id = ph.hashtag_id
            WHERE ph.post_id = p.id AND h.tag = :hashtag
        )';
        $params[':hashtag'] = $tag;
    }

    $whereSql = 'WHERE ' . implode(' AND ', $conditions);

    $countSql  = 'SELECT COUNT(*) FROM posts p INNER JOIN users u ON u.id = p.user_id ' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    foreach ($params as $k => $v) {
        $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $countStmt->execute();
    $total = (int) $countStmt->fetchColumn();

    $orderBySql = $feedMode === 'for_you'
        ? 'ORDER BY (((SELECT COUNT(*) FROM likes lf WHERE lf.post_id = p.id) * 2 + (SELECT COUNT(*) FROM comments cf WHERE cf.post_id = p.id) * 3 + (SELECT COUNT(*) FROM posts rf WHERE rf.repost_of_id = p.id) * 3 + p.views_count * 0.05 + LEAST(u.karma_points, 300) * 0.1) / POW(GREATEST(TIMESTAMPDIFF(HOUR, p.created_at, NOW()), 0) + 2, 1.25)) DESC, p.id DESC'
        : 'ORDER BY p.created_at DESC, p.id DESC';

    $sql = 'SELECT ' . getPostSelectColumns(':current_user_id', ':bm_user_id')
        . getPostFromJoins()
        . " {$whereSql} {$orderBySql} LIMIT :limit OFFSET :offset";

    $stmt = $pdo->prepare($sql);
    $stmt->bindValue(':current_user_id', $currentUserId, PDO::PARAM_INT);
    $stmt->bindValue(':bm_user_id', $currentUserId, PDO::PARAM_INT);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $posts = array_map(
        static fn (array $row): array => formatPostRow($row, $currentUserId),
        $stmt->fetchAll()
    );
    $posts = hydratePostsExtras($pdo, $posts, $currentUserId);

    jsonResponse([
        'success'    => true,
        'feed'       => $feedMode,
        'tag'        => $tag !== '' ? $tag : null,
        'posts'      => $posts,
        'pagination' => [
            'limit'    => $limit,
            'offset'   => $offset,
            'total'    => $total,
            'has_more' => ($offset + count($posts)) < $total,
        ],
    ]);
}

function handleCreatePost(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceFeatureEnabled($pdo, 'posts_create_enabled');
    enforceNotMaintenanceForWrite($pdo, $user);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $content     = trim((string) ($input['content'] ?? ''));
    $repostOfId  = (int) ($input['repost_of_id'] ?? 0);
    $remixOfId   = (int) ($input['remix_of_id'] ?? 0);
    $remixMode   = strtolower(trim((string) ($input['remix_mode'] ?? 'none')));
    if ($remixOfId > 0 && !in_array($remixMode, ['duet', 'stitch'], true)) {
        $remixMode = 'duet';
    }
    if ($remixOfId <= 0) {
        $remixMode = 'none';
    }
    $communityId = (int) ($input['community_id'] ?? 0);

    if (mb_strlen($content, 'UTF-8') > 2000) {
        jsonError('Post matni 2000 ta belgidan oshmasligi kerak', 422);
    }
    if ($content !== '' && ($badWord = findBannedWordInText($pdo, $content)) !== null) {
        jsonError("Post matnida taqiqlangan so'z topildi ({$badWord})", 422);
    }

    if ($communityId > 0) {
        $cmChk = $pdo->prepare('SELECT 1 FROM community_members WHERE community_id = :cid AND user_id = :uid LIMIT 1');
        $cmChk->execute([':cid' => $communityId, ':uid' => (int) $user['id']]);
        if (!$cmChk->fetchColumn()) {
            jsonError('Bu klubga post joylash uchun avval klubga qo\'shiling', 403);
        }
    }

    $origPost = null;
    if ($repostOfId > 0) {
        $origStmt = $pdo->prepare('SELECT id, user_id, price_uzs FROM posts WHERE id = :id LIMIT 1');
        $origStmt->execute([':id' => $repostOfId]);
        $origPost = $origStmt->fetch();
        if (!$origPost) {
            jsonError('Ulashilayotgan post topilmadi', 404);
        }
        if ((int) ($origPost['price_uzs'] ?? 0) > 0) {
            jsonError('Pullik postni repost qilib bo\'lmaydi', 403);
        }
        if (isBlockedBetween($pdo, (int) $user['id'], (int) $origPost['user_id'])) {
            jsonError('Bu postni ulasha olmaysiz', 403);
        }
    }

    $hasSingleImage = isset($_FILES['image'])
        && is_array($_FILES['image'])
        && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasMultiImages = isset($_FILES['images'])
        && is_array($_FILES['images'])
        && is_array($_FILES['images']['name'] ?? null);
    $hasVideo = isset($_FILES['video'])
        && is_array($_FILES['video'])
        && (int) ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    if ($remixOfId > 0) {
        $rxStmt = $pdo->prepare('SELECT id, user_id, price_uzs, video_path FROM posts WHERE id = :id LIMIT 1');
        $rxStmt->execute([':id' => $remixOfId]);
        $rxOrig = $rxStmt->fetch();
        if (!$rxOrig) {
            jsonError('Duet/Stitch uchun asl video post topilmadi', 404);
        }
        if ((int) ($rxOrig['price_uzs'] ?? 0) > 0) {
            jsonError('Pullik postdan Duet/Stitch qilib bo\'lmaydi', 403);
        }
        if (isBlockedBetween($pdo, (int) $user['id'], (int) $rxOrig['user_id'])) {
            jsonError('Bu post bilan Duet/Stitch qilib bo\'lmaydi', 403);
        }
        if (!$hasVideo) {
            jsonError('Duet/Stitch uchun javob videosini yuklang', 422);
        }
    }
    $hasAudio = isset($_FILES['audio'])
        && is_array($_FILES['audio'])
        && (int) ($_FILES['audio']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    $imageFiles = [];
    if ($hasMultiImages) {
        $names = $_FILES['images']['name'];
        foreach ($names as $idx => $nm) {
            $err = (int) ($_FILES['images']['error'][$idx] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            if (count($imageFiles) >= 4) break;
            $imageFiles[] = [
                'name'     => $_FILES['images']['name'][$idx],
                'type'     => $_FILES['images']['type'][$idx] ?? '',
                'tmp_name' => $_FILES['images']['tmp_name'][$idx] ?? '',
                'error'    => $err,
                'size'     => $_FILES['images']['size'][$idx] ?? 0,
            ];
        }
    }
    if ($hasSingleImage && count($imageFiles) < 4) {
        array_unshift($imageFiles, $_FILES['image']);
    }

    $status      = strtolower(trim((string) ($input['status'] ?? 'published')));
    $scheduledAt = trim((string) ($input['scheduled_at'] ?? ''));
    if (!in_array($status, ['published', 'draft', 'scheduled'], true)) {
        $status = 'published';
    }
    $scheduledSql = null;
    if ($status === 'scheduled') {
        $ts = strtotime($scheduledAt);
        if ($ts === false || $ts <= time()) {
            jsonError('Rejalashtirish vaqti kelajakda bo\'lishi kerak', 422);
        }
        $scheduledSql = date('Y-m-d H:i:s', $ts);
    }

    $pollQuestion = trim((string) ($input['poll_question'] ?? ''));
    $rawOptions   = $input['poll_options'] ?? [];
    if (is_string($rawOptions) && trim($rawOptions) !== '') {
        $decodedOpts = json_decode($rawOptions, true);
        $rawOptions  = is_array($decodedOpts) ? $decodedOpts : explode("\n", $rawOptions);
    }
    $pollOptions = is_array($rawOptions)
        ? array_values(array_filter(array_map(static fn ($o): string => trim((string) $o), $rawOptions), static fn (string $s): bool => $s !== ''))
        : [];

    if ($pollQuestion !== '') {
        if (mb_strlen($pollQuestion, 'UTF-8') > 200 || count($pollOptions) < 2 || count($pollOptions) > 4) {
            jsonError('So\'rovnoma savoli (max 200) va 2-4 ta variant kiritilishi kerak', 422);
        }
    }

    // Vaqt kapsulasi / Ko'rish limiti
    $expiresMinutes = (int) ($input['expires_in_minutes'] ?? 0);
    $expiresSql     = $expiresMinutes > 0 ? date('Y-m-d H:i:s', time() + min($expiresMinutes, 43200) * 60) : null;
    $maxViewsRaw    = (int) ($input['max_views'] ?? 0);
    $maxViewsSql    = $maxViewsRaw > 0 ? min($maxViewsRaw, 100000) : null;

    // Savolli Qulf (Unlock with Answer)
    $unlockQ   = trim((string) ($input['unlock_question'] ?? ''));
    $unlockAns = trim((string) ($input['unlock_answer'] ?? ''));
    $unlockSec = trim((string) ($input['unlock_secret_text'] ?? ''));
    $unlockHash = null;
    if ($unlockQ !== '' || $unlockAns !== '' || $unlockSec !== '') {
        if (mb_strlen($unlockQ, 'UTF-8') < 3 || mb_strlen($unlockQ, 'UTF-8') > 255
            || $unlockAns === '' || mb_strlen($unlockAns, 'UTF-8') > 100
            || $unlockSec === '' || mb_strlen($unlockSec, 'UTF-8') > 1000) {
            jsonError('Savolli qulf uchun savol, javob va yashirin matn to\'liq kiritilishi kerak', 422);
        }
        $normAns    = mb_strtolower($unlockAns, 'UTF-8');
        $unlockHash = password_hash($normAns, PASSWORD_DEFAULT);
    } else {
        $unlockQ   = null;
        $unlockSec = null;
    }

    // Debat (Tarafma-taraf)
    $debateTopic = trim((string) ($input['debate_topic'] ?? ''));
    $debateSideA = trim((string) ($input['debate_side_a'] ?? ''));
    $debateSideB = trim((string) ($input['debate_side_b'] ?? ''));
    if ($debateTopic !== '') {
        if (mb_strlen($debateTopic, 'UTF-8') > 200 || $debateSideA === '' || $debateSideB === '') {
            jsonError('Debat mavzusi va A/B taraf nomlari kiritilishi kerak', 422);
        }
    }

    // Thread seriyasi (qo'shimcha qismlar)
    $rawThread = $input['thread_parts'] ?? [];
    if (is_string($rawThread) && trim($rawThread) !== '') {
        $decTh     = json_decode($rawThread, true);
        $rawThread = is_array($decTh) ? $decTh : [$rawThread];
    }
    $threadParts = is_array($rawThread)
        ? array_slice(array_values(array_filter(array_map(static fn ($t): string => trim((string) $t), $rawThread), static fn (string $s): bool => $s !== '')), 0, 9)
        : [];

    // Pullik post sozlamalari (Pay-to-unlock)
    $priceUzs   = max(0, (int) ($input['price_uzs'] ?? 0));
    $teaserText = trim((string) ($input['teaser_text'] ?? ''));
    if ($priceUzs > 0) {
        enforceFeatureEnabled($pdo, 'donations_enabled');
        if ($priceUzs < 1000 || $priceUzs > 5000000) {
            jsonError('Pullik post narxi 1 000 dan 5 000 000 so\'mgacha bo\'lishi kerak', 422);
        }
        if ($repostOfId > 0) {
            jsonError('Repost uchun pullik narx belgilab bo\'lmaydi', 422);
        }
        if (mb_strlen($teaserText, 'UTF-8') > 280) {
            jsonError('Qisqacha tizer matni 280 ta belgidan oshmasligi kerak', 422);
        }
        if ($teaserText !== '' && ($badWord = findBannedWordInText($pdo, $teaserText)) !== null) {
            jsonError("Tizer matnida taqiqlangan so'z topildi ({$badWord})", 422);
        }
    } else {
        $teaserText = '';
    }

    // Maqsadli Donat (Donation Goal)
    $goalTitle     = trim((string) ($input['goal_title'] ?? ''));
    $goalTargetUzs = max(0, (int) ($input['goal_target_uzs'] ?? 0));
    if ($goalTitle !== '' || $goalTargetUzs > 0) {
        if ($goalTitle === '') {
            $goalTitle = 'Maqsadli yig\'im';
        }
        if (mb_strlen($goalTitle, 'UTF-8') > 120) {
            jsonError('Maqsad sarlavhasi 120 ta belgidan oshmasligi kerak', 422);
        }
        if ($goalTargetUzs < 1000 || $goalTargetUzs > 50000000) {
            jsonError('Maqsadli donat summasi 1 000 dan 50 000 000 so\'mgacha bo\'lishi kerak', 422);
        }
        if (($badWord = findBannedWordInText($pdo, $goalTitle)) !== null) {
            jsonError("Maqsad sarlavhasida taqiqlangan so'z topildi ({$badWord})", 422);
        }
    } else {
        $goalTitle     = null;
        $goalTargetUzs = 0;
    }

    // Ko'rinish rejimi va Viktorina (Quiz)
    $visibility = strtolower(trim((string) ($input['visibility'] ?? 'public')));
    if (!in_array($visibility, ['public', 'close_friends', 'vip', 'archived'], true)) {
        $visibility = 'public';
    }
    if ($visibility === 'vip') {
        enforceFeatureEnabled($pdo, 'vip_enabled');
    }
    if ($visibility === 'close_friends') {
        enforceFeatureEnabled($pdo, 'stories_enabled');
    }
    $quizQ   = trim((string) ($input['quiz_question'] ?? ''));
    $quizRaw = $input['quiz_options'] ?? [];
    if (is_string($quizRaw)) {
        $decQ    = json_decode($quizRaw, true);
        $quizRaw = is_array($decQ) ? $decQ : [];
    }
    $quizOptions = is_array($quizRaw)
        ? array_slice(array_values(array_filter(array_map(static fn ($o): string => mb_substr(trim((string) $o), 0, 100, 'UTF-8'), $quizRaw), static fn (string $s): bool => $s !== '')), 0, 4)
        : [];
    $quizAnsIdx = null;
    $quizCoins  = 0;
    if ($quizQ !== '' || count($quizOptions) > 0) {
        enforceFeatureEnabled($pdo, 'polls_quiz_enabled');
        if ($quizQ === '' || count($quizOptions) < 2) {
            jsonError('Viktorina uchun savol va kamida 2 ta variant kiriting', 422);
        }
        if (mb_strlen($quizQ, 'UTF-8') > 255) {
            jsonError('Viktorina savoli 255 belgidan oshmasligi kerak', 422);
        }
        $rawIdx = (int) ($input['quiz_answer_idx'] ?? 0);
        if ($rawIdx < 0 || $rawIdx >= count($quizOptions)) {
            $rawIdx = 0;
        }
        $quizAnsIdx = $rawIdx;
        $reqCoins   = max(0, min(50, (int) ($input['quiz_reward_coins'] ?? 5)));
        $quizCoins  = $reqCoins;
    } else {
        $quizQ = null;
    }

    if ($content === '' && empty($imageFiles) && !$hasVideo && !$hasAudio && $repostOfId <= 0 && $pollQuestion === '' && $debateTopic === '' && $quizQ === null) {
        jsonError('Post matnini yozing, rasm/ovoz/video tanlang yoki so\'rovnoma/debat/viktorina yarating', 422);
    }
    if ($pollQuestion !== '' || $debateTopic !== '') {
        enforceFeatureEnabled($pdo, 'polls_quiz_enabled');
    }

    $savedImages = [];
    try {
        foreach ($imageFiles as $f) {
            $savedImages[] = saveProcessedImage($f, 'post', 1600);
        }
        $imagePath = $savedImages[0] ?? null;
        $videoPath = $hasVideo ? saveUploadedMedia($_FILES['video'], 'video') : null;
        $audioPath = $hasAudio ? saveUploadedMedia($_FILES['audio'], 'audio') : null;
    } catch (Throwable $e) {
        foreach ($savedImages as $p) deleteUploadedFile($p);
        throw $e;
    }
    $linkPreviewJson = $content !== '' ? fetchSafeLinkPreview($content) : null;

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO posts (
                user_id, content, image_path, video_path, audio_path, repost_of_id, remix_of_id, remix_mode, community_id,
                thread_order, status, scheduled_at, expires_at, max_views, link_preview_json,
                unlock_question, unlock_answer_hash, unlock_secret_text,
                price_uzs, teaser_text, goal_title, goal_target_uzs,
                visibility, quiz_question, quiz_options_json, quiz_answer_idx, quiz_reward_coins
             )
             VALUES (
                :user_id, :content, :image_path, :video_path, :audio_path, :repost_of_id, :remix_of_id, :remix_mode, :comm_id,
                1, :status, :sched, :exp, :maxv, :lp, :uq, :uah, :ust,
                :price_uzs, :teaser_text, :goal_title, :goal_target_uzs,
                :visibility, :quiz_q, :quiz_opts, :quiz_ans, :quiz_coins
             )'
        );
        $stmt->execute([
            ':user_id'         => (int) $user['id'],
            ':content'         => $content,
            ':image_path'      => $imagePath,
            ':video_path'      => $videoPath,
            ':audio_path'      => $audioPath,
            ':repost_of_id'    => $repostOfId > 0 ? $repostOfId : null,
            ':remix_of_id'     => $remixOfId > 0 ? $remixOfId : null,
            ':remix_mode'      => $remixMode,
            ':comm_id'         => $communityId > 0 ? $communityId : null,
            ':status'          => $status,
            ':sched'           => $scheduledSql,
            ':exp'             => $expiresSql,
            ':maxv'            => $maxViewsSql,
            ':lp'              => $linkPreviewJson,
            ':uq'              => $unlockQ,
            ':uah'             => $unlockHash,
            ':ust'             => $unlockSec,
            ':price_uzs'       => $priceUzs,
            ':teaser_text'     => $teaserText !== '' ? $teaserText : null,
            ':goal_title'      => $goalTitle,
            ':goal_target_uzs' => $goalTargetUzs,
            ':visibility'      => $visibility,
            ':quiz_q'          => $quizQ,
            ':quiz_opts'       => $quizQ !== null ? json_encode($quizOptions, JSON_UNESCAPED_UNICODE) : null,
            ':quiz_ans'        => $quizAnsIdx,
            ':quiz_coins'      => $quizCoins,
        ]);

        $postId = (int) $pdo->lastInsertId();

        if (!empty($threadParts)) {
            $pdo->prepare('UPDATE posts SET thread_root_id = :rid WHERE id = :pid')
                ->execute([':rid' => $postId, ':pid' => $postId]);
            $tIns = $pdo->prepare(
                'INSERT INTO posts (user_id, content, community_id, thread_root_id, thread_order, status, scheduled_at, expires_at)
                 VALUES (:uid, :cnt, :cid, :rid, :ord, :st, :sc, :ex)'
            );
            foreach ($threadParts as $idx => $partTxt) {
                $tIns->execute([
                    ':uid' => (int) $user['id'],
                    ':cnt' => mb_substr($partTxt, 0, 2000, 'UTF-8'),
                    ':cid' => $communityId > 0 ? $communityId : null,
                    ':rid' => $postId,
                    ':ord' => $idx + 2,
                    ':st'  => $status,
                    ':sc'  => $scheduledSql,
                    ':ex'  => $expiresSql,
                ]);
            }
        }

        if (!empty($savedImages)) {
            $mIns = $pdo->prepare('INSERT INTO post_media (post_id, file_path, sort_order) VALUES (:pid, :fp, :ord)');
            foreach ($savedImages as $ord => $fp) {
                $mIns->execute([':pid' => $postId, ':fp' => $fp, ':ord' => $ord]);
            }
        }

        if ($pollQuestion !== '') {
            $pIns = $pdo->prepare('INSERT INTO polls (post_id, question) VALUES (:pid, :q)');
            $pIns->execute([':pid' => $postId, ':q' => $pollQuestion]);
            $pollId = (int) $pdo->lastInsertId();

            $oIns = $pdo->prepare('INSERT INTO poll_options (poll_id, option_text) VALUES (:plid, :txt)');
            foreach ($pollOptions as $optTxt) {
                $oIns->execute([':plid' => $pollId, ':txt' => mb_substr($optTxt, 0, 100, 'UTF-8')]);
            }
        }

        if ($debateTopic !== '') {
            $pdo->prepare(
                'INSERT INTO post_debates (post_id, topic, side_a_label, side_b_label) VALUES (:pid, :top, :sa, :sb)'
            )->execute([
                ':pid' => $postId,
                ':top' => $debateTopic,
                ':sa'  => mb_substr($debateSideA, 0, 80, 'UTF-8'),
                ':sb'  => mb_substr($debateSideB, 0, 80, 'UTF-8'),
            ]);
        }

        $pdo->commit();

        if ($status === 'published') {
            recordUserActivityKarma($pdo, (int) $user['id'], 3);
            if ($priceUzs === 0) {
                syncPostHashtags($pdo, $postId, $content);
                notifyMentions($pdo, (int) $user['id'], $postId, $content);
            }
            if ($origPost !== null) {
                createNotification($pdo, (int) $origPost['user_id'], (int) $user['id'], 'repost', $postId);
            }
        }

        $post = fetchPostById($pdo, $postId, (int) $user['id']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($savedImages as $p) deleteUploadedFile($p);
        deleteUploadedFile($videoPath ?? null);
        deleteUploadedFile($audioPath ?? null);
        throw $e;
    }

    $msg = $repostOfId > 0 ? 'Post ulashildi'
        : ($status === 'draft' ? 'Qoralama saqlandi'
            : ($status === 'scheduled' ? 'Post rejalashtirildi' : 'Post muvaffaqiyatli joylandi'));

    jsonResponse([
        'success' => true,
        'message' => $msg,
        'post'    => $post,
    ], 201);
}

function handleUpdatePost(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceFeatureEnabled($pdo, 'posts_create_enabled');
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $postId = (int) ($input['post_id'] ?? $input['id'] ?? $_GET['id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id ko\'rsatilishi shart', 422);
    }

    $stmt = $pdo->prepare('SELECT id, user_id, content, image_path, repost_of_id, price_uzs FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $existing = $stmt->fetch();

    if (!$existing) {
        jsonError('Post topilmadi', 404);
    }
    if ((int) $existing['user_id'] !== (int) $user['id']) {
        jsonError('Siz faqat o\'z postingizni tahrirlashingiz mumkin', 403);
    }

    $content = trim((string) ($input['content'] ?? $existing['content']));
    if (mb_strlen($content, 'UTF-8') > 2000) {
        jsonError('Post matni 2000 ta belgidan oshmasligi kerak', 422);
    }
    if ($content !== '' && ($badWord = findBannedWordInText($pdo, $content)) !== null) {
        jsonError("Post matnida taqiqlangan so'z topildi ({$badWord})", 422);
    }

    $removeImage = !empty($input['remove_image']) && $input['remove_image'] !== '0' && $input['remove_image'] !== 'false';
    $hasNewImage = isset($_FILES['image'])
        && is_array($_FILES['image'])
        && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    $newImagePath = $existing['image_path'];
    $uploadedNow  = null;

    if ($hasNewImage) {
        $uploadedNow  = saveProcessedImage($_FILES['image'], 'post', 1600);
        $newImagePath = $uploadedNow;
    } elseif ($removeImage) {
        $newImagePath = null;
    }

    if ($content === '' && $newImagePath === null && $existing['repost_of_id'] === null) {
        deleteUploadedFile($uploadedNow);
        jsonError('Post bo\'sh bo\'lishi mumkin emas', 422);
    }

    try {
        $upd = $pdo->prepare(
            'UPDATE posts SET content = :content, image_path = :image_path, updated_at = NOW() WHERE id = :id'
        );
        $upd->execute([
            ':content'    => $content,
            ':image_path' => $newImagePath,
            ':id'         => $postId,
        ]);

        if ((int) ($existing['price_uzs'] ?? 0) === 0) {
            syncPostHashtags($pdo, $postId, $content);
        }

        if (($hasNewImage || $removeImage) && $existing['image_path'] !== $newImagePath) {
            deleteUploadedFile($existing['image_path']);
        }
    } catch (Throwable $e) {
        deleteUploadedFile($uploadedNow);
        throw $e;
    }

    jsonResponse([
        'success' => true,
        'message' => 'Post yangilandi',
        'post'    => fetchPostById($pdo, $postId, (int) $user['id']),
    ]);
}

function handleDeletePost(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 30, 60);

    $postId = (int) ($input['post_id'] ?? $input['id'] ?? $_GET['id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id ko\'rsatilishi shart', 422);
    }

    $stmt = $pdo->prepare('SELECT id, user_id, image_path, video_path, audio_path FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $existing = $stmt->fetch();

    if (!$existing) {
        jsonError('Post topilmadi', 404);
    }
    if ((int) $existing['user_id'] !== (int) $user['id'] && ($user['role'] ?? 'user') !== 'admin') {
        jsonError('Siz faqat o\'z postingizni o\'chirishingiz mumkin', 403);
    }

    $mStmt = $pdo->prepare('SELECT file_path FROM post_media WHERE post_id = :pid');
    $mStmt->execute([':pid' => $postId]);
    $extraMedia = $mStmt->fetchAll(PDO::FETCH_COLUMN);

    $pdo->prepare('UPDATE users SET pinned_post_id = NULL WHERE pinned_post_id = :pid')
        ->execute([':pid' => $postId]);

    $pdo->prepare('DELETE FROM posts WHERE thread_root_id = :rid AND id <> :pid')
        ->execute([':rid' => $postId, ':pid' => $postId]);

    $del = $pdo->prepare('DELETE FROM posts WHERE id = :id');
    $del->execute([':id' => $postId]);

    deleteUploadedFile($existing['image_path'] !== null ? (string) $existing['image_path'] : null);
    deleteUploadedFile(($existing['video_path'] ?? null) !== null ? (string) $existing['video_path'] : null);
    deleteUploadedFile(($existing['audio_path'] ?? null) !== null ? (string) $existing['audio_path'] : null);
    foreach ($extraMedia as $mp) {
        deleteUploadedFile((string) $mp);
    }

    jsonResponse([
        'success' => true,
        'message' => 'Post o\'chirildi',
        'post_id' => $postId,
    ]);
}

function handleVotePoll(PDO $pdo, array $input): never
{
    $user = getAuthUser(true);
    enforceFeatureEnabled($pdo, 'polls_quiz_enabled');
    enforceRateLimit($pdo, 'write', (string) $user['id'], 40, 60);

    $optionId = (int) ($input['option_id'] ?? 0);
    if ($optionId <= 0) {
        jsonError('To\'g\'ri option_id kerak', 422);
    }

    $stmt = $pdo->prepare(
        'SELECT po.id, po.poll_id, pl.post_id, p.user_id AS post_owner_id, p.price_uzs
         FROM poll_options po
         INNER JOIN polls pl ON pl.id = po.poll_id
         INNER JOIN posts p ON p.id = pl.post_id
         WHERE po.id = :oid LIMIT 1'
    );
    $stmt->execute([':oid' => $optionId]);
    $opt = $stmt->fetch();
    if (!$opt) {
        jsonError('So\'rovnoma varianti topilmadi', 404);
    }
    if (!hasPaidPostAccess($pdo, (int) $opt['post_id'], (int) $opt['post_owner_id'], (int) ($opt['price_uzs'] ?? 0), (int) $user['id'])) {
        jsonError('Pullik post so\'rovnomasida ovoz berish uchun avval postni oching', 402);
    }

    $pdo->prepare(
        'INSERT INTO poll_votes (poll_id, user_id, option_id) VALUES (:plid, :uid, :oid)
         ON DUPLICATE KEY UPDATE option_id = VALUES(option_id)'
    )->execute([
        ':plid' => (int) $opt['poll_id'],
        ':uid'  => (int) $user['id'],
        ':oid'  => $optionId,
    ]);

    $post = fetchPostById($pdo, (int) $opt['post_id'], (int) $user['id']);

    jsonResponse([
        'success' => true,
        'post_id' => (int) $opt['post_id'],
        'poll'    => $post ? $post['poll'] : null,
    ]);
}

function handleTogglePinPost(PDO $pdo, array $input): never
{
    $user   = getAuthUser(true);
    $userId = (int) $user['id'];
    $postId = (int) ($input['post_id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id kerak', 422);
    }

    $pStmt = $pdo->prepare("SELECT id, user_id, status FROM posts WHERE id = :pid LIMIT 1");
    $pStmt->execute([':pid' => $postId]);
    $post = $pStmt->fetch();
    if (!$post || (int) $post['user_id'] !== $userId || $post['status'] !== 'published') {
        jsonError('Faqat o\'z e\'lon qilingan postingizni qaday olasiz', 403);
    }

    $curPinned = ($user['pinned_post_id'] ?? null) !== null ? (int) $user['pinned_post_id'] : null;
    $newPinned = ($curPinned === $postId) ? null : $postId;

    $pdo->prepare('UPDATE users SET pinned_post_id = :pin WHERE id = :uid')
        ->execute([':pin' => $newPinned, ':uid' => $userId]);

    jsonResponse([
        'success'        => true,
        'pinned_post_id' => $newPinned,
        'is_pinned'      => $newPinned === $postId,
        'message'        => $newPinned === $postId ? 'Post profil boshiga qadaldi' : 'Post qadalishdan olib tashlandi',
    ]);
}

function handleTrackPostViews(PDO $pdo, array $input): never
{
    $rawIds = $input['post_ids'] ?? ($input['post_id'] ?? []);
    if (!is_array($rawIds)) {
        $rawIds = [$rawIds];
    }
    $ids = array_slice(array_values(array_unique(array_filter(
        array_map(static fn ($v): int => (int) $v, $rawIds),
        static fn (int $n): bool => $n > 0
    ))), 0, 25);

    if (!empty($ids)) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("UPDATE posts SET views_count = views_count + 1 WHERE status = 'published' AND id IN ({$ph})");
        $stmt->execute($ids);
    }
    jsonResponse(['success' => true]);
}

function handlePublishDraft(PDO $pdo, array $input): never
{
    $user   = getAuthUser(true);
    $userId = (int) $user['id'];
    $postId = (int) ($input['post_id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, user_id, content, status FROM posts WHERE id = :pid LIMIT 1');
    $st->execute([':pid' => $postId]);
    $row = $st->fetch();
    if (!$row || (int) $row['user_id'] !== $userId) {
        jsonError('Post topilmadi', 404);
    }

    $pdo->prepare("UPDATE posts SET status = 'published', scheduled_at = NULL, created_at = NOW() WHERE id = :pid OR thread_root_id = :rid")
        ->execute([':pid' => $postId, ':rid' => $postId]);

    recordUserActivityKarma($pdo, $userId, 3);
    syncPostHashtags($pdo, $postId, (string) $row['content']);
    notifyMentions($pdo, $userId, $postId, (string) $row['content']);

    jsonResponse([
        'success' => true,
        'message' => 'Post nashr qilindi!',
        'post'    => fetchPostById($pdo, $postId, $userId),
    ]);
}

function handleUnlockPost(PDO $pdo, array $input): never
{
    $user   = getAuthUser(true);
    $userId = (int) $user['id'];
    enforceRateLimit($pdo, 'unlock_post', (string) $userId, 20, 60);

    $postId = (int) ($input['post_id'] ?? 0);
    $answer = mb_strtolower(trim((string) ($input['answer'] ?? '')), 'UTF-8');
    if ($postId <= 0 || $answer === '') {
        jsonError('post_id va javob kiritilishi shart', 422);
    }

    $st = $pdo->prepare('SELECT id, user_id, price_uzs, unlock_answer_hash, unlock_secret_text FROM posts WHERE id = :pid LIMIT 1');
    $st->execute([':pid' => $postId]);
    $row = $st->fetch();
    if (!$row || empty($row['unlock_answer_hash'])) {
        jsonError('Qulflangan post topilmadi', 404);
    }
    if (!hasPaidPostAccess($pdo, $postId, (int) $row['user_id'], (int) ($row['price_uzs'] ?? 0), $userId)) {
        jsonError('Avval pullik postni to\'lab oching', 402);
    }

    if ((int) $row['user_id'] !== $userId && !password_verify($answer, (string) $row['unlock_answer_hash'])) {
        jsonError('Javob noto\'g\'ri! Yana urinib ko\'ring.', 422);
    }

    $ins = $pdo->prepare('INSERT IGNORE INTO post_unlocks (post_id, user_id) VALUES (:pid, :uid)');
    $ins->execute([':pid' => $postId, ':uid' => $userId]);
    if ($ins->rowCount() > 0 && (int) $row['user_id'] !== $userId) {
        recordUserActivityKarma($pdo, $userId, 2);
    }

    jsonResponse([
        'success'            => true,
        'post_id'            => $postId,
        'is_unlocked'        => true,
        'unlock_secret_text' => (string) ($row['unlock_secret_text'] ?? ''),
        'message'            => 'Sirli Subtext ochildi!',
    ]);
}

function handleVoteDebate(PDO $pdo, array $input): never
{
    $user     = getAuthUser(true);
    enforceFeatureEnabled($pdo, 'polls_quiz_enabled');
    $userId   = (int) $user['id'];
    $postId   = (int) ($input['post_id'] ?? 0);
    $side     = strtoupper(trim((string) ($input['side'] ?? '')));
    $argument = trim((string) ($input['argument'] ?? ''));

    if ($postId <= 0 || !in_array($side, ['A', 'B'], true)) {
        jsonError('To\'g\'ri post_id va side (A/B) kerak', 422);
    }
    if (mb_strlen($argument, 'UTF-8') > 280) {
        jsonError('Dalil matni 280 belgidan oshmasligi kerak', 422);
    }

    $dChk = $pdo->prepare(
        'SELECT pd.post_id, p.user_id, p.price_uzs
         FROM post_debates pd
         INNER JOIN posts p ON p.id = pd.post_id
         WHERE pd.post_id = :pid LIMIT 1'
    );
    $dChk->execute([':pid' => $postId]);
    $debRow = $dChk->fetch();
    if (!$debRow) {
        jsonError('Debat topilmadi', 404);
    }
    if (!hasPaidPostAccess($pdo, $postId, (int) $debRow['user_id'], (int) ($debRow['price_uzs'] ?? 0), $userId)) {
        jsonError('Pullik post debatida qatnashish uchun avval postni oching', 402);
    }

    $pdo->prepare(
        'INSERT INTO post_debate_entries (post_id, user_id, side, argument_text)
         VALUES (:pid, :uid, :side, :arg)
         ON DUPLICATE KEY UPDATE side = VALUES(side), argument_text = COALESCE(NULLIF(VALUES(argument_text), \'\'), argument_text)'
    )->execute([
        ':pid'  => $postId,
        ':uid'  => $userId,
        ':side' => $side,
        ':arg'  => $argument !== '' ? $argument : null,
    ]);

    recordUserActivityKarma($pdo, $userId, 1);

    $post = fetchPostById($pdo, $postId, $userId);
    jsonResponse([
        'success' => true,
        'post_id' => $postId,
        'debate'  => $post ? $post['debate'] : null,
        'message' => 'Pozitsiyangiz saqlandi!',
    ]);
}

function handleSetPostVisibility(PDO $pdo, array $input): never
{
    $user   = getAuthUser(true);
    $userId = (int) $user['id'];
    $postId = (int) ($input['post_id'] ?? 0);
    $vis    = strtolower(trim((string) ($input['visibility'] ?? 'archived')));
    if ($postId <= 0 || !in_array($vis, ['public', 'close_friends', 'vip', 'archived'], true)) {
        jsonError('To\'g\'ri post_id va visibility kerak', 422);
    }

    $st = $pdo->prepare('SELECT user_id FROM posts WHERE id = :id LIMIT 1');
    $st->execute([':id' => $postId]);
    if ((int) ($st->fetchColumn() ?: 0) !== $userId) {
        jsonError('Faqat o\'z postingiz ko\'rinishini o\'zgartira olasiz', 403);
    }

    $pdo->prepare('UPDATE posts SET visibility = :v WHERE id = :id')->execute([':v' => $vis, ':id' => $postId]);
    jsonResponse([
        'success'    => true,
        'post_id'    => $postId,
        'visibility' => $vis,
        'message'    => $vis === 'archived' ? 'Post arxivga olindi' : 'Post arxivdan qaytarildi',
    ]);
}

function handleAnswerQuiz(PDO $pdo, array $input): never
{
    $user        = getAuthUser(true);
    enforceFeatureEnabled($pdo, 'polls_quiz_enabled');
    $userId      = (int) $user['id'];
    $postId      = (int) ($input['post_id'] ?? 0);
    $selectedIdx = (int) ($input['selected_idx'] ?? -1);
    if ($postId <= 0 || $selectedIdx < 0 || $selectedIdx > 10) {
        jsonError('To\'g\'ri post_id va javob varianti kerak', 422);
    }

    $pdo->beginTransaction();
    try {
        $pSt = $pdo->prepare('SELECT id, user_id, quiz_question, quiz_options_json, quiz_answer_idx, quiz_reward_coins FROM posts WHERE id = :id LIMIT 1');
        $pSt->execute([':id' => $postId]);
        $p = $pSt->fetch();
        if (!$p || empty($p['quiz_question'])) {
            throw new RuntimeException('Viktorina topilmadi');
        }
        $opts = json_decode((string) ($p['quiz_options_json'] ?? '[]'), true) ?: [];
        if ($selectedIdx >= count($opts)) {
            throw new RuntimeException('Noto\'g\'ri javob varianti');
        }

        $chk = $pdo->prepare('SELECT id FROM quiz_answers WHERE post_id = :pid AND user_id = :uid LIMIT 1 FOR UPDATE');
        $chk->execute([':pid' => $postId, ':uid' => $userId]);
        if ($chk->fetchColumn()) {
            throw new RuntimeException('Bu viktorinada allaqachon qatnashgansiz');
        }

        $isCorrect = ((int) $p['quiz_answer_idx'] === $selectedIdx) ? 1 : 0;
        $reward    = ($isCorrect === 1 && (int) $p['user_id'] !== $userId) ? (int) ($p['quiz_reward_coins'] ?? 0) : 0;

        $pdo->prepare(
            'INSERT INTO quiz_answers (post_id, user_id, selected_idx, is_correct, reward_coins)
             VALUES (:pid, :uid, :idx, :cor, :rew)'
        )->execute([
            ':pid' => $postId,
            ':uid' => $userId,
            ':idx' => $selectedIdx,
            ':cor' => $isCorrect,
            ':rew' => $reward,
        ]);

        if ($reward > 0) {
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance + :r WHERE id = :uid')
                ->execute([':r' => $reward, ':uid' => $userId]);
        }
        if ($isCorrect === 1) {
            recordUserActivityKarma($pdo, $userId, 2);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e->getMessage(), 422);
    }

    $post = fetchPostById($pdo, $postId, $userId);
    $newCoins = (int) $pdo->query("SELECT coins_balance FROM users WHERE id = {$userId}")->fetchColumn();
    jsonResponse([
        'success'       => true,
        'post_id'       => $postId,
        'quiz'          => $post ? $post['quiz'] : null,
        'coins_balance' => $newCoins,
        'message'       => $isCorrect ? ($reward > 0 ? "To'g'ri javob! +{$reward} Tanga!" : "To'g'ri javob!") : "Noto'g'ri javob!",
    ]);
}
