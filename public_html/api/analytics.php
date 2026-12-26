<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

requireMethod('GET');
$user   = getAuthUser(true);
$userId = (int) $user['id'];
$days   = in_array((int) ($_GET['days'] ?? 30), [7, 30], true) ? (int) ($_GET['days'] ?? 30) : 30;

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $userId, $user, $days): void {
        publishDueScheduledPosts($pdo);

        $sumStmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN status = 'published' THEN 1 ELSE 0 END) AS published_count,
                SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) AS drafts_count,
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) AS scheduled_count,
                COALESCE(SUM(CASE WHEN status = 'published' THEN views_count ELSE 0 END), 0) AS total_views
             FROM posts WHERE user_id = :uid"
        );
        $sumStmt->execute([':uid' => $userId]);
        $sum = $sumStmt->fetch() ?: [];

        $engStmt = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM likes l INNER JOIN posts p ON p.id = l.post_id WHERE p.user_id = :u1) AS total_likes,
                (SELECT COUNT(*) FROM comments c INNER JOIN posts p ON p.id = c.post_id WHERE p.user_id = :u2) AS total_comments,
                (SELECT COUNT(*) FROM posts r INNER JOIN posts orig ON orig.id = r.repost_of_id WHERE orig.user_id = :u3) AS total_reposts,
                (SELECT COUNT(*) FROM follows WHERE following_id = :u4) AS followers_count'
        );
        $engStmt->execute([':u1' => $userId, ':u2' => $userId, ':u3' => $userId, ':u4' => $userId]);
        $eng = $engStmt->fetch() ?: [];

        $topStmt = $pdo->prepare(
            "SELECT p.id, LEFT(p.content, 90) AS preview, p.views_count, p.created_at,
                    (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS likes_count,
                    (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count
             FROM posts p
             WHERE p.user_id = :uid AND p.status = 'published'
             ORDER BY p.views_count DESC, likes_count DESC, p.id DESC
             LIMIT 5"
        );
        $topStmt->execute([':uid' => $userId]);

        $topPosts = array_map(static fn (array $r): array => [
            'id'             => (int) $r['id'],
            'preview'        => (string) ($r['preview'] ?: '[Media / So\'rovnoma]'),
            'views_count'    => (int) $r['views_count'],
            'likes_count'    => (int) $r['likes_count'],
            'comments_count' => (int) $r['comments_count'],
            'created_at'     => (string) $r['created_at'],
        ], $topStmt->fetchAll());

        $amaStmt = $pdo->prepare('SELECT COUNT(*) FROM ama_questions WHERE recipient_id = :uid AND is_answered = 1');
        $amaStmt->execute([':uid' => $userId]);
        $amaCount = (int) $amaStmt->fetchColumn();

        // Kunlik faollik grafigi (oxirgi 7 yoki 30 kun)
        $sinceDate = date('Y-m-d 00:00:00', strtotime('-' . ($days - 1) . ' days'));
        $pDailySt  = $pdo->prepare(
            "SELECT DATE(created_at) AS d, COUNT(*) AS cnt, COALESCE(SUM(views_count), 0) AS views
             FROM posts
             WHERE user_id = :uid AND status = 'published' AND created_at >= :since
             GROUP BY DATE(created_at)"
        );
        $pDailySt->execute([':uid' => $userId, ':since' => $sinceDate]);
        $postByDay = [];
        foreach ($pDailySt->fetchAll() as $r) {
            $postByDay[(string) $r['d']] = ['posts' => (int) $r['cnt'], 'views' => (int) $r['views']];
        }

        $lDailySt = $pdo->prepare(
            'SELECT DATE(l.created_at) AS d, COUNT(*) AS cnt
             FROM likes l INNER JOIN posts p ON p.id = l.post_id
             WHERE p.user_id = :uid AND l.created_at >= :since
             GROUP BY DATE(l.created_at)'
        );
        $lDailySt->execute([':uid' => $userId, ':since' => $sinceDate]);
        $likesByDay = [];
        foreach ($lDailySt->fetchAll() as $r) {
            $likesByDay[(string) $r['d']] = (int) $r['cnt'];
        }

        $dailySeries = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $dt = date('Y-m-d', strtotime("-{$i} days"));
            $dailySeries[] = [
                'date'  => $dt,
                'label' => date('d.m', strtotime($dt)),
                'posts' => $postByDay[$dt]['posts'] ?? 0,
                'views' => $postByDay[$dt]['views'] ?? 0,
                'likes' => $likesByDay[$dt] ?? 0,
            ];
        }

        // Daromadlar tahlili
        $revSt = $pdo->prepare(
            "SELECT
                (SELECT COALESCE(SUM(pd.amount_uzs), 0) FROM post_donations pd WHERE pd.recipient_id = :r1) AS post_donates,
                (SELECT COALESCE(SUM(pp.amount_uzs), 0) FROM post_purchases pp WHERE pp.creator_id = :r2) AS paid_posts,
                (SELECT COALESCE(SUM(sd.amount_uzs), 0) FROM stream_donations sd WHERE sd.recipient_id = :r3) AS stream_donates,
                (SELECT COALESCE(SUM(sg.amount_uzs), 0) FROM stream_gifts sg WHERE sg.recipient_id = :r4) AS stream_gifts,
                (SELECT COALESCE(SUM(mo.amount), 0) FROM market_orders mo WHERE mo.seller_id = :r5 AND mo.currency = 'uzs' AND mo.status = 'completed') AS market_uzs,
                (SELECT COALESCE(SUM(et.paid_amount), 0) FROM event_tickets et INNER JOIN events ev ON ev.id = et.event_id WHERE ev.organizer_id = :r6 AND et.currency = 'uzs') AS events_uzs,
                (SELECT COUNT(*) FROM creator_subscriptions cs WHERE cs.creator_id = :r7 AND cs.expires_at > NOW()) AS vip_count"
        );
        $revSt->execute([
            ':r1' => $userId, ':r2' => $userId, ':r3' => $userId,
            ':r4' => $userId, ':r5' => $userId, ':r6' => $userId, ':r7' => $userId,
        ]);
        $revRow        = $revSt->fetch() ?: [];
        $donationsUzs  = (int) ($revRow['post_donates'] ?? 0) + (int) ($revRow['stream_donates'] ?? 0) + (int) ($revRow['stream_gifts'] ?? 0);
        $paidPostsUzs  = (int) ($revRow['paid_posts'] ?? 0);
        $marketUzs     = (int) ($revRow['market_uzs'] ?? 0);
        $eventsUzs     = (int) ($revRow['events_uzs'] ?? 0);
        $vipCount      = (int) ($revRow['vip_count'] ?? 0);
        $totalRevUzs   = $donationsUzs + $paidPostsUzs + $marketUzs + $eventsUzs;

        // Top muxlislar (eng ko'p qo'llab-quvvatlaganlar)
        $supSt = $pdo->prepare(
            "SELECT u.id, u.username, u.avatar_path, SUM(t.amt) AS total_uzs
             FROM (
                 SELECT pd.sender_id AS uid, pd.amount_uzs AS amt FROM post_donations pd WHERE pd.recipient_id = :s1
                 UNION ALL
                 SELECT sd.sender_id AS uid, sd.amount_uzs AS amt FROM stream_donations sd WHERE sd.recipient_id = :s2
                 UNION ALL
                 SELECT sg.sender_id AS uid, sg.amount_uzs AS amt FROM stream_gifts sg WHERE sg.recipient_id = :s3
             ) t
             INNER JOIN users u ON u.id = t.uid
             GROUP BY u.id, u.username, u.avatar_path
             ORDER BY total_uzs DESC
             LIMIT 5"
        );
        $supSt->execute([':s1' => $userId, ':s2' => $userId, ':s3' => $userId]);
        $topSupporters = array_map(static fn (array $r): array => [
            'user_id'     => (int) $r['id'],
            'username'    => (string) $r['username'],
            'avatar_path' => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
            'total_uzs'   => (int) $r['total_uzs'],
        ], $supSt->fetchAll());

        jsonResponse([
            'success'   => true,
            'days'      => $days,
            'analytics' => [
                'published_count'    => (int) ($sum['published_count'] ?? 0),
                'drafts_count'       => (int) ($sum['drafts_count'] ?? 0),
                'scheduled_count'    => (int) ($sum['scheduled_count'] ?? 0),
                'total_views'        => (int) ($sum['total_views'] ?? 0),
                'total_likes'        => (int) ($eng['total_likes'] ?? 0),
                'total_comments'     => (int) ($eng['total_comments'] ?? 0),
                'total_reposts'      => (int) ($eng['total_reposts'] ?? 0),
                'followers_count'    => (int) ($eng['followers_count'] ?? 0),
                'karma_points'       => (int) ($user['karma_points'] ?? 0),
                'streak_days'        => (int) ($user['streak_days'] ?? 0),
                'karma_level'        => (string) ($user['karma_level'] ?? getKarmaLevelTitle(0)),
                'ama_answered_count' => $amaCount,
                'top_posts'          => $topPosts,
                'daily_series'       => $dailySeries,
                'revenue'            => [
                    'total_uzs'      => $totalRevUzs,
                    'donations_uzs'  => $donationsUzs,
                    'paid_posts_uzs' => $paidPostsUzs,
                    'market_uzs'     => $marketUzs,
                    'events_uzs'     => $eventsUzs,
                    'vip_count'      => $vipCount,
                ],
                'top_supporters'     => $topSupporters,
            ],
        ]);
    }, 'Analytics');
} catch (PDOException $e) {
    error_log('Analytics PDO error: ' . $e->getMessage());
    jsonError('Statistikani yuklashda xatolik', 500);
}
