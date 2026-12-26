<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST', 'PUT', 'PATCH');

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method): void {
        if ($method === 'GET') {
            handleGetProfile($pdo);
        }

        handleUpdateProfile($pdo);
    }, 'Profile');
} catch (PDOException $e) {
    error_log('Profile PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleGetProfile(PDO $pdo): never
{
    publishDueScheduledPosts($pdo);
    $currentUser   = getAuthUser(false);
    $currentUserId = $currentUser ? (int) $currentUser['id'] : 0;

    $targetId       = (int) ($_GET['user_id'] ?? 0);
    $targetUsername = trim((string) ($_GET['username'] ?? ''));

    if ($targetId <= 0 && $targetUsername === '') {
        if ($currentUserId <= 0) {
            jsonError('Profilni ko\'rish uchun user_id, username yoki avtorizatsiya kerak', 401);
        }
        $targetId = $currentUserId;
    }

    if ($targetId > 0) {
        $userStmt = $pdo->prepare(
            'SELECT id, username, email, phone, bio, avatar_path, cover_path, vip_monthly_uzs, role, is_banned, email_verified, phone_verified,
                    verification_status, two_factor_enabled, is_private, pinned_post_id, karma_points, wallet_balance_uzs, coins_balance,
                    streak_days, created_at
             FROM users WHERE id = :id LIMIT 1'
        );
        $userStmt->execute([':id' => $targetId]);
    } else {
        $userStmt = $pdo->prepare(
            'SELECT id, username, email, phone, bio, avatar_path, cover_path, vip_monthly_uzs, role, is_banned, email_verified, phone_verified,
                    verification_status, two_factor_enabled, is_private, pinned_post_id, karma_points, wallet_balance_uzs, coins_balance,
                    streak_days, created_at
             FROM users WHERE username = :username LIMIT 1'
        );
        $userStmt->execute([':username' => $targetUsername]);
    }

    $profileUser = $userStmt->fetch();
    if (!$profileUser || (int) $profileUser['is_banned'] === 1) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }

    $profileId    = (int) $profileUser['id'];
    $isSelf       = $currentUserId > 0 && $currentUserId === $profileId;
    $isPrivate    = (bool) ((int) ($profileUser['is_private'] ?? 0));
    $pinnedPostId = ($profileUser['pinned_post_id'] ?? null) !== null ? (int) $profileUser['pinned_post_id'] : 0;

    $statsStmt = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM posts WHERE user_id = :u1 AND status = 'published') AS posts_count,
            (SELECT COUNT(*) FROM follows WHERE following_id = :u2) AS followers_count,
            (SELECT COUNT(*) FROM follows WHERE follower_id = :u3) AS following_count,
            (SELECT COALESCE(SUM(views_count), 0) FROM posts WHERE user_id = :u6 AND status = 'published') AS total_views,
            EXISTS(SELECT 1 FROM follows WHERE follower_id = :me1 AND following_id = :u4) AS is_following,
            EXISTS(SELECT 1 FROM blocks WHERE blocker_id = :me2 AND blocked_id = :u5) AS is_blocked,
            EXISTS(SELECT 1 FROM follow_requests WHERE requester_id = :me3 AND target_id = :u7) AS has_pending_request"
    );
    $statsStmt->execute([
        ':u1'  => $profileId,
        ':u2'  => $profileId,
        ':u3'  => $profileId,
        ':u6'  => $profileId,
        ':me1' => $currentUserId,
        ':u4'  => $profileId,
        ':me2' => $currentUserId,
        ':u5'  => $profileId,
        ':me3' => $currentUserId,
        ':u7'  => $profileId,
    ]);
    $stats = $statsStmt->fetch();

    $isFollowing  = (bool) ((int) $stats['is_following']);
    $canViewPosts = $isSelf || !$isPrivate || $isFollowing;
    $tab          = strtolower(trim((string) ($_GET['tab'] ?? 'posts')));
    if (!in_array($tab, ['posts', 'media', 'saved', 'archived'], true)) {
        $tab = 'posts';
    }

    $limit  = max(1, min(50, (int) ($_GET['limit'] ?? 10)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $total  = $canViewPosts ? (int) $stats['posts_count'] : 0;

    $savedCollection = trim((string) ($_GET['collection'] ?? ''));
    $bookmarkCollections = [];

    $posts = [];
    if ($canViewPosts) {
        $activeFilter = getActivePostFilterSql('p');
        $extraWhere   = '';
        $hasSavedColParam = false;
        if ($tab === 'archived' && $isSelf) {
            $extraWhere = " AND p.visibility = 'archived'";
        } else {
            $extraWhere = " AND p.visibility <> 'archived'";
            if ($tab === 'media') {
                $extraWhere .= " AND ((p.image_path IS NOT NULL AND p.image_path <> '') OR (p.video_path IS NOT NULL AND p.video_path <> '') OR EXISTS(SELECT 1 FROM post_media pm WHERE pm.post_id = p.id))";
            } elseif ($tab === 'saved' && $isSelf) {
                $colClause = '';
                if ($savedCollection !== '' && strcasecmp($savedCollection, 'all') !== 0) {
                    if (strcasecmp($savedCollection, 'Umumiy') === 0) {
                        $colClause = " AND (bm3.collection_name IS NULL OR TRIM(bm3.collection_name) = '' OR LOWER(TRIM(bm3.collection_name)) = 'umumiy')";
                    } else {
                        $colClause = ' AND LOWER(TRIM(bm3.collection_name)) = :saved_col';
                        $hasSavedColParam = true;
                    }
                }
                $extraWhere = " AND p.visibility <> 'archived' AND EXISTS(SELECT 1 FROM bookmarks bm3 WHERE bm3.post_id = p.id AND bm3.user_id = :saved_uid{$colClause})";
            }
        }
        $ownerFilter = ($tab === 'saved' && $isSelf) ? '1=1' : 'p.user_id = :profile_id';
        $bmColSelect = ($tab === 'saved' && $isSelf)
            ? ", (SELECT COALESCE(NULLIF(TRIM(bm4.collection_name), ''), 'Umumiy') FROM bookmarks bm4 WHERE bm4.post_id = p.id AND bm4.user_id = :bm_col_uid LIMIT 1) AS bookmark_collection"
            : '';
        $sql = 'SELECT ' . getPostSelectColumns(':current_user_id', ':bm_user_id')
            . $bmColSelect
            . getPostFromJoins()
            . " WHERE {$ownerFilter} AND p.status = 'published' AND p.thread_order = 1 AND {$activeFilter}{$extraWhere}
                ORDER BY (p.id = :pinned_id) DESC, p.created_at DESC, p.id DESC
                LIMIT :limit OFFSET :offset";

        $postsStmt = $pdo->prepare($sql);
        $postsStmt->bindValue(':current_user_id', $currentUserId, PDO::PARAM_INT);
        $postsStmt->bindValue(':bm_user_id', $currentUserId, PDO::PARAM_INT);
        if ($ownerFilter !== '1=1') {
            $postsStmt->bindValue(':profile_id', $profileId, PDO::PARAM_INT);
        }
        if ($tab === 'saved' && $isSelf) {
            $postsStmt->bindValue(':saved_uid', $currentUserId, PDO::PARAM_INT);
            $postsStmt->bindValue(':bm_col_uid', $currentUserId, PDO::PARAM_INT);
            if ($hasSavedColParam) {
                $postsStmt->bindValue(':saved_col', mb_strtolower($savedCollection, 'UTF-8'), PDO::PARAM_STR);
            }
            $colSt = $pdo->prepare(
                "SELECT COALESCE(NULLIF(TRIM(collection_name), ''), 'Umumiy') AS name, COUNT(*) AS cnt
                 FROM bookmarks WHERE user_id = :uid
                 GROUP BY COALESCE(NULLIF(TRIM(collection_name), ''), 'Umumiy')
                 ORDER BY cnt DESC, name ASC"
            );
            $colSt->execute([':uid' => $currentUserId]);
            $bookmarkCollections = array_map(static fn (array $r): array => [
                'name'  => (string) $r['name'],
                'count' => (int) $r['cnt'],
            ], $colSt->fetchAll());
        }
        $postsStmt->bindValue(':pinned_id', $pinnedPostId, PDO::PARAM_INT);
        $postsStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $postsStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $postsStmt->execute();

        $rawRows = $postsStmt->fetchAll();
        foreach ($rawRows as $row) {
            $fmt = formatPostRow($row, $currentUserId);
            if (array_key_exists('bookmark_collection', $row)) {
                $fmt['collection_name'] = (string) ($row['bookmark_collection'] ?? 'Umumiy');
            }
            $posts[] = $fmt;
        }
        $posts = hydratePostsExtras($pdo, $posts, $currentUserId);
    }

    $pendingReqCount    = 0;
    $unansweredAmaCount = 0;
    if ($isSelf) {
        $rcStmt = $pdo->prepare('SELECT COUNT(*) FROM follow_requests WHERE target_id = :uid');
        $rcStmt->execute([':uid' => $profileId]);
        $pendingReqCount = (int) $rcStmt->fetchColumn();

        $amaInStmt = $pdo->prepare('SELECT COUNT(*) FROM ama_questions WHERE recipient_id = :uid AND is_answered = 0');
        $amaInStmt->execute([':uid' => $profileId]);
        $unansweredAmaCount = (int) $amaInStmt->fetchColumn();
    }

    $karma  = (int) ($profileUser['karma_points'] ?? 0);
    $streak = (int) ($profileUser['streak_days'] ?? 0);

    $badges = [];
    if ((int) $profileUser['email_verified'] === 1 || (int) ($profileUser['phone_verified'] ?? 0) === 1) {
        $badges[] = '✓ Tasdiqlangan';
    }
    $equippedFrame = null;
    $equippedBadge = null;
    try {
        $eqSt = $pdo->prepare('SELECT equipped_frame, equipped_badge FROM users WHERE id = :id LIMIT 1');
        $eqSt->execute([':id' => $profileId]);
        $eqRow = $eqSt->fetch();
        if ($eqRow) {
            $equippedFrame = ($eqRow['equipped_frame'] ?? null) !== null ? (string) $eqRow['equipped_frame'] : null;
            $equippedBadge = ($eqRow['equipped_badge'] ?? null) !== null ? (string) $eqRow['equipped_badge'] : null;
        }
    } catch (Throwable $ignore) {
    }
    if ((string) $profileUser['role'] === 'admin') $badges[] = '🛡 Moderator';
    if ((int) $stats['followers_count'] >= 5) $badges[] = '⭐ Mashhur';
    if ((int) $stats['total_views'] >= 50) $badges[] = '🔥 Top Muallif';
    if ((int) ($profileUser['two_factor_enabled'] ?? 0) === 1) $badges[] = '🔐 2FA';
    if ($streak >= 2) $badges[] = "🔥 {$streak} kun streak";
    if ($karma >= 10) $badges[] = "✨ {$karma} Karma";

    $isVipSubscribed = false;
    $isCloseFriend   = false;
    if ($currentUserId > 0 && !$isSelf) {
        $vSt = $pdo->prepare('SELECT 1 FROM creator_subscriptions WHERE subscriber_id = :s AND creator_id = :c AND expires_at > NOW() LIMIT 1');
        $vSt->execute([':s' => $currentUserId, ':c' => $profileId]);
        $isVipSubscribed = (bool) $vSt->fetchColumn();

        $cfSt = $pdo->prepare('SELECT 1 FROM close_friends WHERE user_id = :u AND friend_id = :f LIMIT 1');
        $cfSt->execute([':u' => $currentUserId, ':f' => $profileId]);
        $isCloseFriend = (bool) $cfSt->fetchColumn();
    }

    $userData = [
        'id'                 => $profileId,
        'username'           => (string) $profileUser['username'],
        'bio'                => $profileUser['bio'] !== null ? (string) $profileUser['bio'] : null,
        'avatar_path'        => $profileUser['avatar_path'] !== null ? (string) $profileUser['avatar_path'] : null,
        'cover_path'         => ($profileUser['cover_path'] ?? null) !== null ? (string) $profileUser['cover_path'] : null,
        'vip_monthly_uzs'    => (int) ($profileUser['vip_monthly_uzs'] ?? 0),
        'is_vip_subscribed'  => $isVipSubscribed,
        'is_close_friend'    => $isCloseFriend,
        'role'               => (string) $profileUser['role'],
        'email_verified'     => (bool) ((int) $profileUser['email_verified']),
        'phone_verified'     => (bool) ((int) ($profileUser['phone_verified'] ?? 0)),
        'verification_status'=> (string) ($profileUser['verification_status'] ?? 'none'),
        'is_verified'        => ((int) $profileUser['email_verified'] === 1) || ((string) ($profileUser['verification_status'] ?? '') === 'verified'),
        'two_factor_enabled' => $isSelf ? (bool) ($currentUser['two_factor_enabled'] ?? false) : false,
        'is_private'         => $isPrivate,
        'pinned_post_id'     => $pinnedPostId > 0 ? $pinnedPostId : null,
        'karma_points'       => $karma,
        'streak_days'        => $streak,
        'karma_level'        => getKarmaLevelTitle($karma),
        'badges'             => $badges,
        'equipped_frame'     => $equippedFrame,
        'equipped_badge'     => $equippedBadge,
        'created_at'         => (string) $profileUser['created_at'],
    ];
    if ($isSelf) {
        $userData['email'] = $profileUser['email'] !== null ? (string) $profileUser['email'] : null;
        $userData['phone'] = ($profileUser['phone'] ?? null) !== null ? (string) $profileUser['phone'] : null;
        $userData['wallet_balance_uzs'] = (int) ($profileUser['wallet_balance_uzs'] ?? 0);
        $userData['coins_balance']      = (int) ($profileUser['coins_balance'] ?? 0);
    }

    jsonResponse([
        'success' => true,
        'user'    => $userData,
        'stats'   => [
            'posts_count'            => (int) $stats['posts_count'],
            'followers_count'        => (int) $stats['followers_count'],
            'following_count'        => (int) $stats['following_count'],
            'is_following'           => $isFollowing,
            'has_pending_request'    => (bool) ((int) $stats['has_pending_request']),
            'pending_requests_count' => $pendingReqCount,
            'unanswered_amas_count'  => $unansweredAmaCount,
            'can_view_posts'         => $canViewPosts,
            'is_blocked'             => (bool) ((int) $stats['is_blocked']),
            'is_self'                => $isSelf,
        ],
        'posts'                => $posts,
        'bookmark_collections' => $bookmarkCollections,
        'pagination' => [
            'limit'    => $limit,
            'offset'   => $offset,
            'total'    => $total,
            'has_more' => ($offset + count($posts)) < $total,
        ],
    ]);
}

function handleUpdateProfile(PDO $pdo): never
{
    $user = getAuthUser(true);
    enforceRateLimit($pdo, 'write', (string) $user['id'], 20, 60);

    $input = empty($_POST) ? getRequestData() : $_POST;
    $bio   = array_key_exists('bio', $input)
        ? trim((string) $input['bio'])
        : (string) ($user['bio'] ?? '');

    if (mb_strlen($bio, 'UTF-8') > 300) {
        jsonError('Bio 300 ta belgidan oshmasligi kerak', 422);
    }

    $removeAvatar = !empty($input['remove_avatar']) && $input['remove_avatar'] !== '0' && $input['remove_avatar'] !== 'false';
    $hasAvatar    = isset($_FILES['avatar'])
        && is_array($_FILES['avatar'])
        && (int) ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    $oldAvatar   = $user['avatar_path'] !== null ? (string) $user['avatar_path'] : null;
    $newAvatar   = $oldAvatar;
    $uploadedNow = null;

    $removeCover  = !empty($input['remove_cover']) && $input['remove_cover'] !== '0' && $input['remove_cover'] !== 'false';
    $hasCover     = isset($_FILES['cover'])
        && is_array($_FILES['cover'])
        && (int) ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $oldCover     = ($user['cover_path'] ?? null) !== null ? (string) $user['cover_path'] : null;
    $newCover     = $oldCover;
    $coverNow     = null;

    if ($hasAvatar) {
        $uploadedNow = saveProcessedImage($_FILES['avatar'], 'avatar', 512);
        $newAvatar   = $uploadedNow;
    } elseif ($removeAvatar) {
        $newAvatar = null;
    }

    if ($hasCover) {
        $coverNow = saveProcessedImage($_FILES['cover'], 'cover', 1600);
        $newCover = $coverNow;
    } elseif ($removeCover) {
        $newCover = null;
    }

    try {
        $upd = $pdo->prepare('UPDATE users SET bio = :bio, avatar_path = :avatar_path, cover_path = :cover_path WHERE id = :id');
        $upd->execute([
            ':bio'         => $bio !== '' ? $bio : null,
            ':avatar_path' => $newAvatar,
            ':cover_path'  => $newCover,
            ':id'          => (int) $user['id'],
        ]);

        if (($hasAvatar || $removeAvatar) && $oldAvatar !== $newAvatar) {
            deleteUploadedFile($oldAvatar);
        }
        if (($hasCover || $removeCover) && $oldCover !== $newCover) {
            deleteUploadedFile($oldCover);
        }
    } catch (Throwable $e) {
        deleteUploadedFile($uploadedNow);
        deleteUploadedFile($coverNow);
        throw $e;
    }

    jsonResponse([
        'success' => true,
        'message' => 'Profil yangilandi',
        'user'    => [
            'id'             => (int) $user['id'],
            'username'       => (string) $user['username'],
            'email'          => $user['email'] !== null ? (string) $user['email'] : null,
            'phone'          => ($user['phone'] ?? null) !== null ? (string) $user['phone'] : null,
            'bio'            => $bio !== '' ? $bio : null,
            'avatar_path'    => $newAvatar,
            'cover_path'     => $newCover,
            'avatar_path'    => $newAvatar,
            'role'           => (string) $user['role'],
            'email_verified' => (bool) $user['email_verified'],
            'phone_verified' => (bool) ($user['phone_verified'] ?? false),
        ],
    ]);
}
