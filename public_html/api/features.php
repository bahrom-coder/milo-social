<?php
declare(strict_types=1);

/**
 * Milo v17.0 — Yaqin do'stlar, Story Highlights, VIP Obuna, Pul yechish (Payouts),
 *              Watch Party va Haftalik TOP Reyting (Leaderboard) API
 */
require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$input  = $method === 'POST' ? (empty($_POST) ? getRequestData() : $_POST) : [];
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'leaderboard')));

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $input, $action): void {
        switch ($action) {
            case 'leaderboard':
                enforceFeatureEnabled($pdo, 'leaderboard_enabled');
                handleLeaderboard($pdo);
                break;

            case 'close_friends':
                enforceFeatureEnabled($pdo, 'stories_enabled');
                $user = getAuthUser(true);
                handleCloseFriends($pdo, (int) $user['id'], $method, $input);
                break;

            case 'highlights':
                enforceFeatureEnabled($pdo, 'stories_enabled');
                handleHighlights($pdo, $method, $input);
                break;

            case 'vip':
                enforceFeatureEnabled($pdo, 'vip_enabled');
                handleVipSubscriptions($pdo, $method, $input);
                break;

            case 'payouts':
                enforceFeatureEnabled($pdo, 'payouts_enabled');
                $user = getAuthUser(true);
                handleUserPayouts($pdo, $user, $method, $input);
                break;

            case 'watch_parties':
                enforceFeatureEnabled($pdo, 'watch_party_enabled');
                $user = getAuthUser(true);
                handleWatchParties($pdo, $user, $method, $input);
                break;

            case 'coin_shop':
                $user = getAuthUser(true);
                handleCoinShop($pdo, $user, $method, $input);
                break;

            case 'coin_wheel':
                $user = getAuthUser(true);
                handleCoinWheel($pdo, $user, $method, $input);
                break;

            case 'referral':
                $user = getAuthUser(true);
                handleReferralInfo($pdo, $user);
                break;

            case 'coupons':
                $user = getAuthUser(true);
                handleDiscountCoupons($pdo, $user, $method, $input);
                break;

            default:
                jsonError('Noma\'lum features action', 400);
        }
    }, 'Features');
} catch (PDOException $e) {
    error_log('Features PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

/* ---------------- 1. Haftalik TOP Reyting (Leaderboard) ---------------- */

function handleLeaderboard(PDO $pdo): never
{
    $karmaStmt = $pdo->query(
        'SELECT id, username, avatar_path, karma_points, streak_days,
                (SELECT COUNT(*) FROM posts p WHERE p.user_id = users.id AND p.status = \'published\') AS posts_count
         FROM users WHERE is_banned = 0
         ORDER BY karma_points DESC, streak_days DESC, id ASC
         LIMIT 15'
    );
    $topKarma = array_map(static fn (array $r): array => [
        'id'           => (int) $r['id'],
        'username'     => (string) $r['username'],
        'avatar_path'  => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'karma_points' => (int) $r['karma_points'],
        'streak_days'  => (int) $r['streak_days'],
        'posts_count'  => (int) $r['posts_count'],
        'level'        => getKarmaLevelTitle((int) $r['karma_points']),
    ], $karmaStmt->fetchAll());

    $pvpStmt = $pdo->query(
        "SELECT u.id, u.username, u.avatar_path,
                COUNT(ls.id) AS pvp_wins,
                COALESCE(SUM(CASE WHEN ls.pvp_winner = 'host' THEN ls.host_score ELSE ls.challenger_score END), 0) AS total_score
         FROM live_streams ls
         INNER JOIN users u ON u.id = CASE
             WHEN ls.pvp_winner = 'host' THEN ls.host_id
             WHEN ls.pvp_winner = 'challenger' THEN ls.challenger_id
             ELSE 0
         END
         WHERE ls.stream_mode = 'pvp' AND ls.pvp_winner IN ('host', 'challenger') AND u.is_banned = 0
         GROUP BY u.id, u.username, u.avatar_path
         ORDER BY pvp_wins DESC, total_score DESC
         LIMIT 10"
    );
    $topPvp = array_map(static fn (array $r): array => [
        'id'          => (int) $r['id'],
        'username'    => (string) $r['username'],
        'avatar_path' => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'pvp_wins'    => (int) $r['pvp_wins'],
        'total_score' => (int) $r['total_score'],
    ], $pvpStmt->fetchAll());

    $donStmt = $pdo->query(
        'SELECT u.id, u.username, u.avatar_path,
                COALESCE((SELECT SUM(pd.amount_uzs) FROM post_donations pd WHERE pd.recipient_id = u.id), 0)
                + COALESCE((SELECT SUM(sg.amount_uzs) FROM stream_gifts sg WHERE sg.recipient_id = u.id), 0)
                + COALESCE((SELECT SUM(sd.amount_uzs) FROM stream_donations sd WHERE sd.recipient_id = u.id), 0) AS total_earned_uzs
         FROM users u
         WHERE u.is_banned = 0
         HAVING total_earned_uzs > 0
         ORDER BY total_earned_uzs DESC, u.id ASC
         LIMIT 10'
    );
    $topCreators = array_map(static fn (array $r): array => [
        'id'               => (int) $r['id'],
        'username'         => (string) $r['username'],
        'avatar_path'      => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
        'total_earned_uzs' => (int) $r['total_earned_uzs'],
    ], $donStmt->fetchAll());

    jsonResponse([
        'success'      => true,
        'top_karma'    => $topKarma,
        'top_pvp'      => $topPvp,
        'top_creators' => $topCreators,
    ]);
}

/* ---------------- 2. Yaqin Do'stlar (Close Friends) ---------------- */

function handleCloseFriends(PDO $pdo, int $userId, string $method, array $input): never
{
    if ($method === 'GET') {
        $st = $pdo->prepare(
            'SELECT u.id, u.username, u.avatar_path, u.bio,
                    EXISTS(SELECT 1 FROM close_friends cf WHERE cf.user_id = :u1 AND cf.friend_id = u.id) AS is_close_friend
             FROM follows f
             INNER JOIN users u ON u.id = f.following_id
             WHERE f.follower_id = :u2 AND u.is_banned = 0
             ORDER BY is_close_friend DESC, u.username ASC
             LIMIT 100'
        );
        $st->execute([':u1' => $userId, ':u2' => $userId]);
        $candidates = array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'username'        => (string) $r['username'],
            'avatar_path'     => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
            'is_close_friend' => (bool) ((int) $r['is_close_friend']),
        ], $st->fetchAll());

        // Also include close_friends added directly even if unfollowed
        $cfSt = $pdo->prepare(
            'SELECT u.id, u.username, u.avatar_path
             FROM close_friends cf INNER JOIN users u ON u.id = cf.friend_id
             WHERE cf.user_id = :uid AND u.is_banned = 0
             ORDER BY cf.created_at DESC'
        );
        $cfSt->execute([':uid' => $userId]);
        $closeList = array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'username'        => (string) $r['username'],
            'avatar_path'     => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
            'is_close_friend' => true,
        ], $cfSt->fetchAll());

        jsonResponse([
            'success'       => true,
            'close_friends' => $closeList,
            'candidates'    => $candidates,
        ]);
    }

    $targetId = (int) ($input['friend_id'] ?? $input['user_id'] ?? 0);
    if ($targetId <= 0 || $targetId === $userId) {
        jsonError('To\'g\'ri foydalanuvchi tanlang', 422);
    }

    $chk = $pdo->prepare('SELECT 1 FROM close_friends WHERE user_id = :u AND friend_id = :f LIMIT 1');
    $chk->execute([':u' => $userId, ':f' => $targetId]);
    if ($chk->fetchColumn()) {
        $pdo->prepare('DELETE FROM close_friends WHERE user_id = :u AND friend_id = :f')->execute([':u' => $userId, ':f' => $targetId]);
        $added = false;
    } else {
        $pdo->prepare('INSERT IGNORE INTO close_friends (user_id, friend_id) VALUES (:u, :f)')->execute([':u' => $userId, ':f' => $targetId]);
        $added = true;
    }

    jsonResponse([
        'success'         => true,
        'friend_id'       => $targetId,
        'is_close_friend' => $added,
        'message'         => $added ? 'Yaqin do\'stlarga qo\'shildi' : 'Yaqin do\'stlardan olib tashlandi',
    ]);
}

/* ---------------- 3. Story Highlights (Doimiy albomlar) ---------------- */

function handleHighlights(PDO $pdo, string $method, array $input): never
{
    if ($method === 'GET') {
        $currentUser = getAuthUser(false);
        $targetUid   = (int) ($_GET['user_id'] ?? ($currentUser ? $currentUser['id'] : 0));
        if ($targetUid <= 0) {
            jsonResponse(['success' => true, 'highlights' => []]);
        }
        $hlSt = $pdo->prepare(
            'SELECT id, user_id, title, cover_color, cover_image, created_at
             FROM story_highlights WHERE user_id = :uid ORDER BY id DESC LIMIT 20'
        );
        $hlSt->execute([':uid' => $targetUid]);
        $hls = $hlSt->fetchAll();

        $itemsMap = [];
        if (!empty($hls)) {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $hls);
            $pl  = implode(',', array_fill(0, count($ids), '?'));
            $iSt = $pdo->prepare("SELECT * FROM story_highlight_items WHERE highlight_id IN ({$pl}) ORDER BY id ASC");
            $iSt->execute($ids);
            foreach ($iSt->fetchAll() as $it) {
                $itemsMap[(int) $it['highlight_id']][] = [
                    'id'           => (int) $it['id'],
                    'text_content' => $it['text_content'] !== null ? (string) $it['text_content'] : null,
                    'bg_color'     => (string) $it['bg_color'],
                    'image_path'   => $it['image_path'] !== null ? (string) $it['image_path'] : null,
                    'video_path'   => ($it['video_path'] ?? null) !== null ? (string) $it['video_path'] : null,
                    'created_at'   => (string) $it['created_at'],
                ];
            }
        }

        $out = array_map(static function (array $r) use ($itemsMap): array {
            $hid = (int) $r['id'];
            $its = $itemsMap[$hid] ?? [];
            return [
                'id'          => $hid,
                'user_id'     => (int) $r['user_id'],
                'title'       => (string) $r['title'],
                'cover_color' => (string) $r['cover_color'],
                'cover_image' => $r['cover_image'] !== null ? (string) $r['cover_image'] : ($its[0]['image_path'] ?? null),
                'items'       => $its,
                'items_count' => count($its),
            ];
        }, $hls);

        jsonResponse(['success' => true, 'highlights' => $out]);
    }

    $user   = getAuthUser(true);
    $userId = (int) $user['id'];
    $subAct = strtolower(trim((string) ($input['sub_action'] ?? 'create_from_story')));

    if ($subAct === 'delete') {
        $hid = (int) ($input['highlight_id'] ?? 0);
        $pdo->prepare('DELETE FROM story_highlights WHERE id = :id AND user_id = :uid')->execute([':id' => $hid, ':uid' => $userId]);
        jsonResponse(['success' => true, 'message' => 'Highlight o\'chirildi']);
    }

    $storyId = (int) ($input['story_id'] ?? 0);
    $title   = trim((string) ($input['title'] ?? ''));
    if ($storyId <= 0 || $title === '' || mb_strlen($title, 'UTF-8') > 60) {
        jsonError('Highlight nomi (max 60 belgi) va story_id kerak', 422);
    }

    $st = $pdo->prepare('SELECT * FROM stories WHERE id = :sid AND user_id = :uid LIMIT 1');
    $st->execute([':sid' => $storyId, ':uid' => $userId]);
    $story = $st->fetch();
    if (!$story) {
        jsonError('Sizga tegishli story topilmadi', 404);
    }

    // Reuse existing highlight with same title if present
    $exSt = $pdo->prepare('SELECT id FROM story_highlights WHERE user_id = :uid AND title = :t LIMIT 1');
    $exSt->execute([':uid' => $userId, ':t' => $title]);
    $hid = (int) ($exSt->fetchColumn() ?: 0);

    if ($hid <= 0) {
        $insH = $pdo->prepare(
            'INSERT INTO story_highlights (user_id, title, cover_color, cover_image) VALUES (:uid, :t, :c, :img)'
        );
        $insH->execute([
            ':uid' => $userId,
            ':t'   => $title,
            ':c'   => (string) ($story['bg_color'] ?: '#2563eb'),
            ':img' => $story['image_path'] ?? null,
        ]);
        $hid = (int) $pdo->lastInsertId();
    }

    $pdo->prepare(
        'INSERT INTO story_highlight_items (highlight_id, story_id, text_content, bg_color, image_path, video_path)
         VALUES (:hid, :sid, :txt, :bg, :img, :vid)'
    )->execute([
        ':hid' => $hid,
        ':sid' => $storyId,
        ':txt' => $story['text_content'] ?? null,
        ':bg'  => (string) ($story['bg_color'] ?: '#2563eb'),
        ':img' => $story['image_path'] ?? null,
        ':vid' => $story['video_path'] ?? null,
    ]);

    jsonResponse(['success' => true, 'highlight_id' => $hid, 'message' => 'Highlight albomiga saqlandi!'], 201);
}

/* ---------------- 4. Oylik VIP Fan Club Obunasi ---------------- */

function handleVipSubscriptions(PDO $pdo, string $method, array $input): never
{
    $user   = getAuthUser(true);
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $creatorId = (int) ($_GET['creator_id'] ?? $userId);
        $st = $pdo->prepare('SELECT vip_monthly_uzs FROM users WHERE id = :id LIMIT 1');
        $st->execute([':id' => $creatorId]);
        $price = (int) ($st->fetchColumn() ?: 0);

        $subSt = $pdo->prepare(
            'SELECT expires_at FROM creator_subscriptions WHERE subscriber_id = :s AND creator_id = :c AND expires_at > NOW() ORDER BY expires_at DESC LIMIT 1'
        );
        $subSt->execute([':s' => $userId, ':c' => $creatorId]);
        $exp = $subSt->fetchColumn();

        jsonResponse([
            'success'         => true,
            'vip_monthly_uzs' => $price,
            'is_subscribed'   => $exp !== false,
            'expires_at'      => $exp !== false ? (string) $exp : null,
        ]);
    }

    $subAct = strtolower(trim((string) ($input['sub_action'] ?? 'set_price')));
    if ($subAct === 'set_price') {
        $price = max(0, (int) ($input['vip_monthly_uzs'] ?? 0));
        if ($price > 0 && ($price < 5000 || $price > 5000000)) {
            jsonError('VIP obuna narxi 0 (o\'chiq) yoki 5 000 — 5 000 000 so\'m oralig\'ida bo\'lishi kerak', 422);
        }
        $pdo->prepare('UPDATE users SET vip_monthly_uzs = :p WHERE id = :id')->execute([':p' => $price, ':id' => $userId]);
        jsonResponse(['success' => true, 'vip_monthly_uzs' => $price, 'message' => $price > 0 ? 'VIP Fan Club narxi saqlandi' : 'VIP obuna o\'chirildi']);
    }

    $creatorId = (int) ($input['creator_id'] ?? 0);
    if ($creatorId <= 0 || $creatorId === $userId) {
        jsonError('To\'g\'ri creator_id ko\'rsating', 422);
    }

    $pdo->beginTransaction();
    try {
        $cSt = $pdo->prepare('SELECT id, username, vip_monthly_uzs FROM users WHERE id = :id AND is_banned = 0 LIMIT 1 FOR UPDATE');
        $cSt->execute([':id' => $creatorId]);
        $creator = $cSt->fetch();
        if (!$creator || (int) $creator['vip_monthly_uzs'] <= 0) {
            throw new RuntimeException('Ushbu muallif VIP obunani yoqmagan');
        }
        $amount = (int) $creator['vip_monthly_uzs'];

        $mSt = $pdo->prepare('SELECT wallet_balance_uzs FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
        $mSt->execute([':id' => $userId]);
        $myBal = (int) ($mSt->fetchColumn() ?: 0);
        if ($myBal < $amount) {
            throw new RuntimeException('Hamyonda mablag\' yetarli emas (' . number_format($amount, 0, '.', ' ') . ' so\'m kerak)');
        }

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :a WHERE id = :id')
            ->execute([':a' => $amount, ':id' => $userId]);
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :a WHERE id = :id')
            ->execute([':a' => $amount, ':id' => $creatorId]);

        $pdo->prepare(
            'INSERT INTO creator_subscriptions (subscriber_id, creator_id, amount_uzs, expires_at)
             VALUES (:s, :c, :a, DATE_ADD(NOW(), INTERVAL 30 DAY))'
        )->execute([':s' => $userId, ':c' => $creatorId, ':a' => $amount]);

        $pdo->commit();
        createNotification($pdo, $creatorId, $userId, 'mention', null);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e->getMessage(), 422);
    }

    $bal = (int) $pdo->query("SELECT wallet_balance_uzs FROM users WHERE id = {$userId}")->fetchColumn();
    jsonResponse([
        'success'            => true,
        'is_subscribed'      => true,
        'wallet_balance_uzs' => $bal,
        'message'            => '30 kunlik VIP obuna faollashtirildi!',
    ], 201);
}

/* ---------------- 5. Pul Yechib Olish (Uzcard / Humo Payouts) ---------------- */

function handleUserPayouts(PDO $pdo, array $user, string $method, array $input): never
{
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $st = $pdo->prepare('SELECT * FROM payout_requests WHERE user_id = :uid ORDER BY id DESC LIMIT 30');
        $st->execute([':uid' => $userId]);
        $rows = array_map(static fn (array $r): array => [
            'id'          => (int) $r['id'],
            'amount_uzs'  => (int) $r['amount_uzs'],
            'card_number' => (string) $r['card_number'],
            'card_holder' => (string) $r['card_holder'],
            'status'      => (string) $r['status'],
            'admin_note'  => $r['admin_note'] !== null ? (string) $r['admin_note'] : null,
            'created_at'  => (string) $r['created_at'],
        ], $st->fetchAll());
        jsonResponse(['success' => true, 'payouts' => $rows]);
    }

    enforceRateLimit($pdo, 'write', (string) $userId, 5, 300);

    $amount     = (int) ($input['amount_uzs'] ?? 0);
    $cardRaw    = preg_replace('/\D+/', '', (string) ($input['card_number'] ?? ''));
    $cardHolder = trim((string) ($input['card_holder'] ?? ''));

    if ($amount < 10000 || $amount > 20000000) {
        jsonError('Pul yechish miqdori 10 000 dan 20 000 000 so\'mgacha bo\'lishi kerak', 422);
    }
    if (strlen($cardRaw) !== 16) {
        jsonError('16 xonali Uzcard / Humo karta raqamini kiriting', 422);
    }
    if (mb_strlen($cardHolder, 'UTF-8') < 3 || mb_strlen($cardHolder, 'UTF-8') > 80) {
        jsonError('Karta egasining ism-familiyasini kiriting', 422);
    }

    $masked = substr($cardRaw, 0, 4) . ' •••• •••• ' . substr($cardRaw, -4);

    $pdo->beginTransaction();
    try {
        $uSt = $pdo->prepare('SELECT wallet_balance_uzs FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
        $uSt->execute([':id' => $userId]);
        $bal = (int) ($uSt->fetchColumn() ?: 0);
        if ($bal < $amount) {
            throw new RuntimeException('Hamyonda mablag\' yetarli emas');
        }
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :a WHERE id = :id')
            ->execute([':a' => $amount, ':id' => $userId]);

        $pdo->prepare(
            "INSERT INTO payout_requests (user_id, amount_uzs, card_number, card_holder, status)
             VALUES (:uid, :a, :card, :holder, 'pending')"
        )->execute([
            ':uid'    => $userId,
            ':a'      => $amount,
            ':card'   => $masked,
            ':holder' => $cardHolder,
        ]);
        $pid = (int) $pdo->lastInsertId();
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e->getMessage(), 422);
    }

    $newBal = (int) $pdo->query("SELECT wallet_balance_uzs FROM users WHERE id = {$userId}")->fetchColumn();
    jsonResponse([
        'success'            => true,
        'payout_id'          => $pid,
        'wallet_balance_uzs' => $newBal,
        'message'            => 'So\'rov qabul qilindi! Admin tasdiqlagach kartangizga o\'tkaziladi.',
    ], 201);
}

/* ---------------- 6. Watch Party (Sinxron Video Xonalar) ---------------- */

function handleWatchParties(PDO $pdo, array $user, string $method, array $input): never
{
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $partyId = (int) ($_GET['party_id'] ?? 0);
        if ($partyId > 0) {
            $pSt = $pdo->prepare(
                'SELECT wp.*, u.username AS host_username, u.avatar_path AS host_avatar
                 FROM watch_parties wp INNER JOIN users u ON u.id = wp.host_id
                 WHERE wp.id = :id LIMIT 1'
            );
            $pSt->execute([':id' => $partyId]);
            $p = $pSt->fetch();
            if (!$p) jsonError('Watch Party topilmadi', 404);

            $afterCid = max(0, (int) ($_GET['after_id'] ?? 0));
            $mSt = $pdo->prepare(
                'SELECT m.id, m.user_id, u.username, m.content, m.created_at
                 FROM watch_party_messages m INNER JOIN users u ON u.id = m.user_id
                 WHERE m.party_id = :pid AND m.id > :aid ORDER BY m.id ASC LIMIT 50'
            );
            $mSt->bindValue(':pid', $partyId, PDO::PARAM_INT);
            $mSt->bindValue(':aid', $afterCid, PDO::PARAM_INT);
            $mSt->execute();
            $msgs = array_map(static fn (array $r): array => [
                'id'         => (int) $r['id'],
                'user_id'    => (int) $r['user_id'],
                'username'   => (string) $r['username'],
                'content'    => (string) $r['content'],
                'created_at' => (string) $r['created_at'],
            ], $mSt->fetchAll());

            jsonResponse([
                'success' => true,
                'party'   => [
                    'id'            => (int) $p['id'],
                    'host_id'       => (int) $p['host_id'],
                    'host_username' => (string) $p['host_username'],
                    'title'         => (string) $p['title'],
                    'media_url'     => $p['media_path'] ?: ($p['media_url'] ?: ''),
                    'is_playing'    => (bool) ((int) $p['is_playing']),
                    'playback_time' => (float) $p['playback_time'],
                    'status'        => (string) $p['status'],
                    'is_host'       => (int) $p['host_id'] === $userId,
                ],
                'messages' => $msgs,
            ]);
        }

        $listSt = $pdo->query(
            "SELECT wp.*, u.username AS host_username
             FROM watch_parties wp INNER JOIN users u ON u.id = wp.host_id
             WHERE wp.status = 'active' AND u.is_banned = 0
             ORDER BY wp.id DESC LIMIT 20"
        );
        $list = array_map(static fn (array $p): array => [
            'id'            => (int) $p['id'],
            'host_id'       => (int) $p['host_id'],
            'host_username' => (string) $p['host_username'],
            'title'         => (string) $p['title'],
            'media_url'     => $p['media_path'] ?: ($p['media_url'] ?: ''),
            'is_playing'    => (bool) ((int) $p['is_playing']),
            'is_host'       => (int) $p['host_id'] === $userId,
            'created_at'    => (string) $p['created_at'],
        ], $listSt->fetchAll());
        jsonResponse(['success' => true, 'parties' => $list]);
    }

    $subAct = strtolower(trim((string) ($input['sub_action'] ?? 'create')));
    if ($subAct === 'create') {
        $title = trim((string) ($input['title'] ?? ''));
        $url   = trim((string) ($input['media_url'] ?? ''));
        if ($title === '' || mb_strlen($title, 'UTF-8') > 140) {
            jsonError('Xona sarlavhasi (max 140 belgi) kerak', 422);
        }
        $hasVid = isset($_FILES['video']) && is_array($_FILES['video']) && (int) ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasVid && $url === '') {
            jsonError('MP4/WEBM video fayl yuklang yoki to\'g\'ridan-to\'g\'ri video havolasini kiriting', 422);
        }
        if ($url !== '' && !preg_match('#^(https?://|uploads/)#i', $url)) {
            jsonError('Noto\'g\'ri video havolasi', 422);
        }
        $vidPath = $hasVid ? saveUploadedMedia($_FILES['video'], 'video') : null;
        $pdo->prepare(
            "INSERT INTO watch_parties (host_id, title, media_url, media_path, status) VALUES (:hid, :t, :u, :p, 'active')"
        )->execute([
            ':hid' => $userId,
            ':t'   => $title,
            ':u'   => $url !== '' ? mb_substr($url, 0, 500, 'UTF-8') : null,
            ':p'   => $vidPath,
        ]);
        jsonResponse(['success' => true, 'party_id' => (int) $pdo->lastInsertId()], 201);
    }

    $partyId = (int) ($input['party_id'] ?? 0);
    if ($partyId <= 0) jsonError('party_id kerak', 422);

    if ($subAct === 'sync') {
        $playing = !empty($input['is_playing']) ? 1 : 0;
        $timeSec = max(0, (float) ($input['playback_time'] ?? 0));
        $st = $pdo->prepare('SELECT host_id FROM watch_parties WHERE id = :id LIMIT 1');
        $st->execute([':id' => $partyId]);
        if ((int) $st->fetchColumn() !== $userId) jsonError('Faqat xona egasi videoni boshqara oladi', 403);
        $pdo->prepare('UPDATE watch_parties SET is_playing = :pl, playback_time = :tm WHERE id = :id')
            ->execute([':pl' => $playing, ':tm' => $timeSec, ':id' => $partyId]);
        jsonResponse(['success' => true]);
    }

    if ($subAct === 'comment') {
        $txt = trim((string) ($input['content'] ?? ''));
        if ($txt === '' || mb_strlen($txt, 'UTF-8') > 400) jsonError('Xabar 1-400 belgi bo\'lishi kerak', 422);
        $pdo->prepare('INSERT INTO watch_party_messages (party_id, user_id, content) VALUES (:pid, :uid, :cnt)')
            ->execute([':pid' => $partyId, ':uid' => $userId, ':cnt' => $txt]);
        jsonResponse(['success' => true], 201);
    }

    if ($subAct === 'end') {
        $pdo->prepare("UPDATE watch_parties SET status = 'ended' WHERE id = :id AND host_id = :hid")
            ->execute([':id' => $partyId, ':hid' => $userId]);
        jsonResponse(['success' => true]);
    }

    jsonError('Noma\'lum watch_parties sub_action', 400);
}

/* ---------------- 7. Tanga Do'koni (Coin Shop) ---------------- */

function ensureCoinShopReady(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `coin_shop_items` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `code` VARCHAR(40) NOT NULL,
            `title` VARCHAR(80) NOT NULL,
            `description` VARCHAR(200) NOT NULL DEFAULT '',
            `category` ENUM('frame', 'badge') NOT NULL DEFAULT 'badge',
            `emoji` VARCHAR(16) NOT NULL DEFAULT '✨',
            `accent_color` VARCHAR(16) NOT NULL DEFAULT '#007AFF',
            `price_coins` INT UNSIGNED NOT NULL DEFAULT 50,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_shop_code` (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `user_shop_inventory` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id` INT UNSIGNED NOT NULL,
            `item_code` VARCHAR(40) NOT NULL,
            `is_equipped` TINYINT(1) NOT NULL DEFAULT 0,
            `purchased_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_user_shop_item` (`user_id`, `item_code`),
            KEY `idx_usi_user` (`user_id`, `is_equipped`),
            CONSTRAINT `fk_usi_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    foreach (['equipped_frame', 'equipped_badge'] as $col) {
        try {
            $chk = $pdo->prepare("SHOW COLUMNS FROM `users` LIKE :c");
            $chk->execute([':c' => $col]);
            if (!$chk->fetch()) {
                $pdo->exec("ALTER TABLE `users` ADD COLUMN `{$col}` VARCHAR(40) NULL DEFAULT NULL");
            }
        } catch (Throwable $e) {
            error_log('Coin shop column sync warning: ' . $e->getMessage());
        }
    }

    $seed = [
        ['frame_gold',   'Oltin ramka',      'Avatar atrofida oltin gradient halqa',      'frame', '👑', '#F59E0B', 80],
        ['frame_neon',   'Neon ko\'k ramka', 'Zamonaviy ko\'k neon profil halqasi',       'frame', '💎', '#007AFF', 120],
        ['frame_fire',   'Olovli aura',      'Issiq qizil-olov gradient ramka',           'frame', '🔥', '#FF3B30', 150],
        ['frame_royal',  'Qirollik auras',   'Binafsha premium profil halqasi',           'frame', '🌌', '#7C3AED', 220],
        ['badge_star',   'Yulduz nishoni',   'Nik yonida yulduzli belgisi chiqadi',       'badge', '✨', '#EAB308', 90],
        ['badge_bolt',   'Chaqmoq Pro',      'Faol mualliflar uchun chaqmoq nishoni',     'badge', '⚡', '#0EA5E9', 160],
        ['badge_trophy', 'Chempion kubogi',  'G\'oliblar uchun maxsus kubok nishoni',     'badge', '🏆', '#F97316', 240],
        ['badge_crown',  'Afsona toji',      'Eng nufuzli toj nishoni nik yonida',        'badge', '👑', '#EC4899', 350],
    ];
    $ins = $pdo->prepare(
        'INSERT IGNORE INTO coin_shop_items (code, title, description, category, emoji, accent_color, price_coins)
         VALUES (:code, :title, :descr, :cat, :emoji, :accent, :price)'
    );
    foreach ($seed as $it) {
        $ins->execute([
            ':code'   => $it[0],
            ':title'  => $it[1],
            ':descr'  => $it[2],
            ':cat'    => $it[3],
            ':emoji'  => $it[4],
            ':accent' => $it[5],
            ':price'  => $it[6],
        ]);
    }
}

function formatShopCatalogPayload(PDO $pdo, int $userId): array
{
    $uSt = $pdo->prepare('SELECT coins_balance, equipped_frame, equipped_badge FROM users WHERE id = :uid LIMIT 1');
    $uSt->execute([':uid' => $userId]);
    $uRow = $uSt->fetch() ?: [];

    $invSt = $pdo->prepare('SELECT item_code, is_equipped FROM user_shop_inventory WHERE user_id = :uid');
    $invSt->execute([':uid' => $userId]);
    $invMap = [];
    foreach ($invSt->fetchAll() as $ir) {
        $invMap[(string) $ir['item_code']] = (bool) ((int) $ir['is_equipped']);
    }

    $catSt = $pdo->query('SELECT * FROM coin_shop_items WHERE is_active = 1 ORDER BY category ASC, price_coins ASC, id ASC');
    $items = array_map(static function (array $r) use ($invMap, $uRow): array {
        $code  = (string) $r['code'];
        $cat   = (string) $r['category'];
        $owned = array_key_exists($code, $invMap);
        $eqCol = $cat === 'frame' ? (string) ($uRow['equipped_frame'] ?? '') : (string) ($uRow['equipped_badge'] ?? '');
        $eq    = $owned && ($eqCol === $code || !empty($invMap[$code]));
        return [
            'id'           => (int) $r['id'],
            'code'         => $code,
            'title'        => (string) $r['title'],
            'description'  => (string) $r['description'],
            'category'     => $cat,
            'emoji'        => (string) $r['emoji'],
            'accent_color' => (string) $r['accent_color'],
            'price_coins'  => (int) $r['price_coins'],
            'owned'        => $owned,
            'equipped'     => $eq,
        ];
    }, $catSt->fetchAll());

    return [
        'coins_balance'  => (int) ($uRow['coins_balance'] ?? 0),
        'equipped_frame' => ($uRow['equipped_frame'] ?? null) !== null ? (string) $uRow['equipped_frame'] : null,
        'equipped_badge' => ($uRow['equipped_badge'] ?? null) !== null ? (string) $uRow['equipped_badge'] : null,
        'items'          => $items,
    ];
}

function handleCoinShop(PDO $pdo, array $user, string $method, array $input): never
{
    ensureCoinShopReady($pdo);
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $payload = formatShopCatalogPayload($pdo, $userId);
        jsonResponse(['success' => true] + $payload);
    }

    $subAct   = strtolower(trim((string) ($input['sub_action'] ?? 'buy')));
    $itemCode = trim((string) ($input['item_code'] ?? ''));
    if ($itemCode === '') {
        jsonError('item_code kerak', 422);
    }

    $itSt = $pdo->prepare('SELECT * FROM coin_shop_items WHERE code = :c AND is_active = 1 LIMIT 1');
    $itSt->execute([':c' => $itemCode]);
    $item = $itSt->fetch();
    if (!$item) {
        jsonError('Do\'kon mahsuloti topilmadi', 404);
    }

    $col = ((string) $item['category'] === 'frame') ? 'equipped_frame' : 'equipped_badge';
    $cat = (string) $item['category'];

    if ($subAct === 'buy') {
        $pdo->beginTransaction();
        try {
            $ownSt = $pdo->prepare('SELECT 1 FROM user_shop_inventory WHERE user_id = :u AND item_code = :c LIMIT 1 FOR UPDATE');
            $ownSt->execute([':u' => $userId, ':c' => $itemCode]);
            if ($ownSt->fetchColumn()) {
                throw new RuntimeException('Bu mahsulot sizda allaqachon bor');
            }

            $uSt = $pdo->prepare('SELECT coins_balance FROM users WHERE id = :u LIMIT 1 FOR UPDATE');
            $uSt->execute([':u' => $userId]);
            $coins = (int) ($uSt->fetchColumn() ?: 0);
            $price = (int) $item['price_coins'];
            if ($coins < $price) {
                throw new RuntimeException("Tangalar yetarli emas ({$price} tanga kerak)");
            }

            $pdo->prepare('UPDATE users SET coins_balance = coins_balance - :p WHERE id = :u')
                ->execute([':p' => $price, ':u' => $userId]);
            $pdo->prepare('INSERT INTO user_shop_inventory (user_id, item_code, is_equipped) VALUES (:u, :c, 1)')
                ->execute([':u' => $userId, ':c' => $itemCode]);

            // Unequip same-category items and equip new purchase
            $pdo->prepare(
                "UPDATE user_shop_inventory ui
                 INNER JOIN coin_shop_items cs ON cs.code = ui.item_code
                 SET ui.is_equipped = IF(ui.item_code = :c, 1, 0)
                 WHERE ui.user_id = :u AND cs.category = :cat"
            )->execute([':c' => $itemCode, ':u' => $userId, ':cat' => $cat]);

            $pdo->prepare("UPDATE users SET `{$col}` = :c WHERE id = :u")
                ->execute([':c' => $itemCode, ':u' => $userId]);

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError($e->getMessage(), 422);
        }

        $payload = formatShopCatalogPayload($pdo, $userId);
        jsonResponse([
            'success' => true,
            'message' => "{$item['emoji']} {$item['title']} sotib olindi va taqildi!",
        ] + $payload, 201);
    }

    if ($subAct === 'equip' || $subAct === 'unequip') {
        $ownSt = $pdo->prepare('SELECT 1 FROM user_shop_inventory WHERE user_id = :u AND item_code = :c LIMIT 1');
        $ownSt->execute([':u' => $userId, ':c' => $itemCode]);
        if (!$ownSt->fetchColumn()) {
            jsonError('Avval ushbu mahsulotni tangaga sotib oling', 403);
        }
        $equipping = ($subAct === 'equip');
        $pdo->prepare(
            "UPDATE user_shop_inventory ui
             INNER JOIN coin_shop_items cs ON cs.code = ui.item_code
             SET ui.is_equipped = 0
             WHERE ui.user_id = :u AND cs.category = :cat"
        )->execute([':u' => $userId, ':cat' => $cat]);
        if ($equipping) {
            $pdo->prepare('UPDATE user_shop_inventory SET is_equipped = 1 WHERE user_id = :u AND item_code = :c')
                ->execute([':u' => $userId, ':c' => $itemCode]);
        }
        $pdo->prepare("UPDATE users SET `{$col}` = :val WHERE id = :u")
            ->execute([':val' => $equipping ? $itemCode : null, ':u' => $userId]);

        $payload = formatShopCatalogPayload($pdo, $userId);
        jsonResponse([
            'success' => true,
            'message' => $equipping ? "{$item['emoji']} {$item['title']} taqildi!" : 'Yechib qo\'yildi',
        ] + $payload);
    }

    jsonError('Noma\'lum coin_shop sub_action', 400);
}

/* ---------------- 8. Omad Barabani (Coin Wheel Mini-Game) ---------------- */

function ensureCoinWheelReady(PDO $pdo): void
{
    try {
        $chk = $pdo->query("SHOW COLUMNS FROM `users` LIKE 'last_wheel_spin_at'");
        if (!$chk->fetch()) {
            $pdo->exec('ALTER TABLE `users` ADD COLUMN `last_wheel_spin_at` DATETIME NULL DEFAULT NULL');
        }
    } catch (Throwable $e) {
        error_log('Coin wheel column sync warning: ' . $e->getMessage());
    }
}

function handleCoinWheel(PDO $pdo, array $user, string $method, array $input): never
{
    ensureCoinWheelReady($pdo);
    $userId      = (int) $user['id'];
    $rewards     = [5, 10, 15, 20, 25, 35, 50];
    $cooldownSec = 86400;

    if ($method === 'GET') {
        $st = $pdo->prepare(
            'SELECT coins_balance, last_wheel_spin_at,
                    IF(last_wheel_spin_at IS NULL, 999999, TIMESTAMPDIFF(SECOND, last_wheel_spin_at, NOW())) AS elapsed_sec
             FROM users WHERE id = :uid LIMIT 1'
        );
        $st->execute([':uid' => $userId]);
        $row       = $st->fetch() ?: [];
        $elapsed   = (int) ($row['elapsed_sec'] ?? 999999);
        $remaining = max(0, $cooldownSec - $elapsed);
        jsonResponse([
            'success'            => true,
            'can_spin'           => $remaining === 0,
            'seconds_until_next' => $remaining,
            'coins_balance'      => (int) ($row['coins_balance'] ?? 0),
            'rewards'            => $rewards,
        ]);
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'SELECT coins_balance, last_wheel_spin_at,
                    IF(last_wheel_spin_at IS NULL, 999999, TIMESTAMPDIFF(SECOND, last_wheel_spin_at, NOW())) AS elapsed_sec
             FROM users WHERE id = :uid LIMIT 1 FOR UPDATE'
        );
        $st->execute([':uid' => $userId]);
        $row       = $st->fetch() ?: [];
        $elapsed   = (int) ($row['elapsed_sec'] ?? 999999);
        $remaining = max(0, $cooldownSec - $elapsed);
        if ($remaining > 0) {
            $hrs = intdiv($remaining, 3600);
            $min = intdiv($remaining % 3600, 60);
            throw new RuntimeException("Keyingi aylantirishga {$hrs} soat {$min} daqiqa qoldi");
        }

        // Weighted random among [5, 10, 15, 20, 25, 35, 50]
        $weights = [24, 22, 18, 15, 10, 7, 4];
        $roll    = random_int(1, 100);
        $acc     = 0;
        $wonIdx  = 0;
        foreach ($weights as $idx => $w) {
            $acc += $w;
            if ($roll <= $acc) {
                $wonIdx = $idx;
                break;
            }
        }
        $wonCoins = $rewards[$wonIdx];

        $pdo->prepare(
            'UPDATE users SET coins_balance = coins_balance + :c, last_wheel_spin_at = NOW() WHERE id = :uid'
        )->execute([':c' => $wonCoins, ':uid' => $userId]);

        $newBal = (int) $row['coins_balance'] + $wonCoins;
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($e->getMessage(), 422);
    }

    jsonResponse([
        'success'            => true,
        'reward_coins'       => $wonCoins,
        'reward_index'       => $wonIdx,
        'coins_balance'      => $newBal,
        'can_spin'           => false,
        'seconds_until_next' => $cooldownSec,
        'rewards'            => $rewards,
        'message'            => "🎡 Omad barabanidan +{$wonCoins} tanga yutdingiz!",
    ]);
}

function handleReferralInfo(PDO $pdo, array $user): never
{
    $userId = (int) $user['id'];
    $refSt  = $pdo->prepare('SELECT COUNT(*) FROM users WHERE referred_by_id = :u');
    $refSt->execute([':u' => $userId]);
    $refCount = (int) $refSt->fetchColumn();

    $balSt = $pdo->prepare('SELECT coins_balance, streak_days, karma_points FROM users WHERE id = :u LIMIT 1');
    $balSt->execute([':u' => $userId]);
    $uStats = $balSt->fetch() ?: [];

    jsonResponse([
        'success'       => true,
        'coins_balance' => (int) ($uStats['coins_balance'] ?? 0),
        'streak_days'   => (int) ($uStats['streak_days'] ?? 0),
        'karma_points'  => (int) ($uStats['karma_points'] ?? 0),
        'referral'      => [
            'code'             => (string) $user['username'],
            'invited_count'    => $refCount,
            'inviter_bonus'    => 30,
            'friend_bonus'     => 20,
            'earned_coins_est' => $refCount * 30,
        ],
    ]);
}

function handleDiscountCoupons(PDO $pdo, array $user, string $method, array $input): never
{
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $validateCode = strtoupper(trim((string) ($_GET['validate'] ?? '')));
        if ($validateCode !== '') {
            $creatorId  = (int) ($_GET['creator_id'] ?? 0);
            $targetType = strtolower(trim((string) ($_GET['target_type'] ?? 'market')));
            $basePrice  = max(0, (int) ($_GET['price'] ?? 0));

            $st = $pdo->prepare('SELECT * FROM discount_coupons WHERE code = :c AND is_active = 1 LIMIT 1');
            $st->execute([':c' => $validateCode]);
            $c = $st->fetch();
            if (!$c || ($creatorId > 0 && (int) $c['creator_id'] !== $creatorId)) {
                jsonError('Promo-kod topilmadi yoki ushbu sotuvchi uchun mos emas', 404);
            }
            if ($c['target_type'] !== 'all' && $c['target_type'] !== $targetType) {
                jsonError('Promo-kod ushbu bo\'lim uchun emas', 422);
            }
            if ($c['expires_at'] !== null && strtotime((string) $c['expires_at']) < time()) {
                jsonError('Promo-kod muddati tugagan', 410);
            }
            if ((int) $c['max_uses'] > 0 && (int) $c['used_count'] >= (int) $c['max_uses']) {
                jsonError('Promo-kod limiti tugagan', 409);
            }
            $pct = max(1, min(80, (int) $c['discount_percent']));
            $disc = $basePrice > 0 ? min(max(0, $basePrice - 1), (int) floor($basePrice * $pct / 100)) : 0;
            jsonResponse([
                'success'          => true,
                'code'             => (string) $c['code'],
                'discount_percent' => $pct,
                'discount_amount'  => $disc,
                'final_price'      => max(0, $basePrice - $disc),
            ]);
        }

        $st = $pdo->prepare('SELECT * FROM discount_coupons WHERE creator_id = :u ORDER BY id DESC LIMIT 40');
        $st->execute([':u' => $userId]);
        $coupons = array_map(static fn (array $r): array => [
            'id'               => (int) $r['id'],
            'code'             => (string) $r['code'],
            'target_type'      => (string) $r['target_type'],
            'discount_percent' => (int) $r['discount_percent'],
            'max_uses'         => (int) $r['max_uses'],
            'used_count'       => (int) $r['used_count'],
            'is_active'        => (bool) ((int) $r['is_active']),
            'expires_at'       => $r['expires_at'],
            'created_at'       => (string) $r['created_at'],
        ], $st->fetchAll());
        jsonResponse(['success' => true, 'coupons' => $coupons]);
    }

    $subAct = strtolower(trim((string) ($input['sub_action'] ?? 'create')));
    if ($subAct === 'toggle') {
        $cid = (int) ($input['coupon_id'] ?? 0);
        if ($cid <= 0) jsonError('coupon_id kerak', 422);
        $pdo->prepare('UPDATE discount_coupons SET is_active = 1 - is_active WHERE id = :id AND creator_id = :u')
            ->execute([':id' => $cid, ':u' => $userId]);
        jsonResponse(['success' => true, 'message' => 'Kupon holati yangilandi']);
    }
    if ($subAct === 'delete') {
        $cid = (int) ($input['coupon_id'] ?? 0);
        if ($cid <= 0) jsonError('coupon_id kerak', 422);
        $pdo->prepare('DELETE FROM discount_coupons WHERE id = :id AND creator_id = :u')
            ->execute([':id' => $cid, ':u' => $userId]);
        jsonResponse(['success' => true, 'message' => 'Promo-kod o\'chirildi']);
    }

    $code = strtoupper(trim((string) ($input['code'] ?? '')));
    if (!preg_match('/^[A-Z0-9_-]{3,24}$/', $code)) {
        jsonError('Promo-kod 3-24 belgi (A-Z, 0-9, -, _) bo\'lishi kerak', 422);
    }
    $targetType = strtolower(trim((string) ($input['target_type'] ?? 'all')));
    if (!in_array($targetType, ['all', 'market', 'event'], true)) {
        $targetType = 'all';
    }
    $pct = max(5, min(80, (int) ($input['discount_percent'] ?? 10)));
    $maxUses = max(0, min(100000, (int) ($input['max_uses'] ?? 0)));
    $expDays = max(0, min(365, (int) ($input['expires_days'] ?? 30)));
    $expiresAt = $expDays > 0 ? date('Y-m-d H:i:s', time() + $expDays * 86400) : null;

    try {
        $pdo->prepare(
            'INSERT INTO discount_coupons (creator_id, code, target_type, discount_percent, max_uses, expires_at)
             VALUES (:uid, :c, :tt, :pct, :mu, :exp)'
        )->execute([
            ':uid' => $userId,
            ':c'   => $code,
            ':tt'  => $targetType,
            ':pct' => $pct,
            ':mu'  => $maxUses,
            ':exp' => $expiresAt,
        ]);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '23000') {
            jsonError('Bu promo-kod allaqachon band', 409);
        }
        throw $e;
    }

    jsonResponse([
        'success'   => true,
        'coupon_id' => (int) $pdo->lastInsertId(),
        'code'      => $code,
        'message'   => "Promo-kod ({$code} — {$pct}% chegirma) yaratildi!",
    ], 201);
}
