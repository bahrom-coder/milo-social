<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$admin  = requireAdmin();
$adminId = (int) $admin['id'];
$input  = $method === 'POST' ? getRequestData() : [];
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'dashboard')));

try {
    $pdo = getDB();

    if ($method === 'GET') {
        switch ($action) {
            case 'dashboard':
                handleAdminDashboard($pdo);
                break;
            case 'reports':
                handleAdminListReports($pdo);
                break;
            case 'users':
                handleAdminListUsers($pdo);
                break;
            case 'posts':
                handleAdminListPosts($pdo);
                break;
            case 'comments':
                handleAdminListComments($pdo);
                break;
            case 'stories':
                handleAdminListStories($pdo);
                break;
            case 'streams':
                handleAdminListStreams($pdo);
                break;
            case 'communities':
                handleAdminListCommunities($pdo);
                break;
            case 'payments':
                handleAdminListPayments($pdo);
                break;
            case 'audit_logs':
                handleAdminListAuditLogs($pdo);
                break;
            case 'user_detail':
                handleAdminUserDetail($pdo);
                break;
            case 'sms_otps':
                handleAdminListSmsOtps($pdo);
                break;
            case 'promos':
                handleAdminListPromos($pdo);
                break;
            case 'global_search':
                handleAdminGlobalSearch($pdo);
                break;
            case 'spam_scan':
                handleAdminSpamScan($pdo);
                break;
            case 'export_csv':
                handleAdminExportCsv($pdo);
                break;
            case 'payouts':
                handleAdminListPayouts($pdo);
                break;
            case 'verification_requests':
                handleAdminListVerificationRequests($pdo);
                break;
            case 'group_messages':
                handleAdminListGroupMessages($pdo);
                break;
            case 'group_overview':
                handleAdminGroupOverview($pdo);
                break;
            case 'settings':
                jsonResponse([
                    'success'             => true,
                    'settings'            => getSiteSettings($pdo),
                    'site_flags'          => getSiteFeatureFlagsMap($pdo),
                    'feature_definitions' => getFeatureFlagDefinitions(),
                ]);
                break;
            default:
                jsonError('Noma\'lum admin GET action', 400);
        }
    }

    switch ($action) {
        case 'resolve_report':
            handleResolveReport($pdo, $adminId, $input);
            break;
        case 'create_user':
            handleAdminCreateUser($pdo, $adminId, $input);
            break;
        case 'reset_user_password':
            handleAdminResetUserPassword($pdo, $adminId, $input);
            break;
        case 'delete_user':
            handleAdminDeleteUser($pdo, $adminId, $input);
            break;
        case 'warn_user':
            handleAdminWarnUser($pdo, $adminId, $input);
            break;
        case 'toggle_ban':
            handleToggleBan($pdo, $adminId, $input);
            break;
        case 'set_role':
            handleSetUserRole($pdo, $adminId, $input);
            break;
        case 'toggle_verify':
            handleToggleVerify($pdo, $adminId, $input);
            break;
        case 'adjust_wallet':
            handleAdjustWallet($pdo, $adminId, $input);
            break;
        case 'revoke_user_sessions':
            handleRevokeUserSessions($pdo, $adminId, $input);
            break;
        case 'set_post_status':
            handleAdminSetPostStatus($pdo, $adminId, $input);
            break;
        case 'delete_post':
            handleAdminDeletePost($pdo, $adminId, $input);
            break;
        case 'delete_comment':
            handleAdminDeleteComment($pdo, $adminId, $input);
            break;
        case 'delete_story':
            handleAdminDeleteStory($pdo, $adminId, $input);
            break;
        case 'end_stream':
            handleAdminEndStream($pdo, $adminId, $input);
            break;
        case 'end_space':
            handleAdminEndSpace($pdo, $adminId, $input);
            break;
        case 'delete_club':
            handleAdminDeleteClub($pdo, $adminId, $input);
            break;
        case 'delete_group':
            handleAdminDeleteGroup($pdo, $adminId, $input);
            break;
        case 'toggle_group_verify':
            handleAdminToggleGroupFlag($pdo, $adminId, $input, 'is_verified');
            break;
        case 'toggle_group_freeze':
            handleAdminToggleGroupFlag($pdo, $adminId, $input, 'is_frozen');
            break;
        case 'delete_group_message':
            handleAdminDeleteGroupMessage($pdo, $adminId, $input);
            break;
        case 'create_official_group':
            handleAdminCreateOfficialGroup($pdo, $adminId, $input);
            break;
        case 'update_group_admin_settings':
            handleAdminUpdateGroupSettings($pdo, $adminId, $input);
            break;
        case 'approve_payment':
            handleAdminApprovePayment($pdo, $adminId, $input);
            break;
        case 'cancel_payment':
            handleAdminCancelPayment($pdo, $adminId, $input);
            break;
        case 'save_settings':
            handleAdminSaveSettings($pdo, $adminId, $input);
            break;
        case 'save_feature_flags':
            handleAdminSaveFeatureFlags($pdo, $adminId, $input);
            break;
        case 'broadcast_notification':
            handleAdminBroadcastNotification($pdo, $adminId, $input);
            break;
        case 'cleanup_system':
            handleAdminCleanupSystem($pdo, $adminId);
            break;
        case 'create_promo':
            handleAdminCreatePromo($pdo, $adminId, $input);
            break;
        case 'toggle_promo':
            handleAdminTogglePromo($pdo, $adminId, $input);
            break;
        case 'delete_promo':
            handleAdminDeletePromo($pdo, $adminId, $input);
            break;
        case 'save_gift_config':
            handleAdminSaveGiftConfig($pdo, $adminId, $input);
            break;
        case 'process_payout':
            handleAdminProcessPayout($pdo, $adminId, $input);
            break;
        case 'review_verification':
            handleAdminReviewVerification($pdo, $adminId, $input);
            break;
        case 'sync_schema':
            require_once __DIR__ . '/schema_sync.php';
            $syncReport = ensureSchemaSynced($pdo);
            recordAdminAudit($pdo, $adminId, 'sync_schema', 'system', 0, $syncReport);
            jsonResponse(['success' => true, 'sync' => $syncReport]);
            break;
        default:
            jsonError('Noma\'lum admin action', 400);
    }
} catch (PDOException $e) {
    error_log('Admin PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function recordAdminAudit(
    PDO $pdo,
    int $adminId,
    string $actionType,
    string $targetType,
    int $targetId = 0,
    array $details = []
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO admin_audit_logs (admin_id, action_type, target_type, target_id, details_json, ip_address)
             VALUES (:aid, :act, :tt, :tid, :det, :ip)'
        );
        $stmt->execute([
            ':aid' => $adminId,
            ':act' => mb_substr($actionType, 0, 60, 'UTF-8'),
            ':tt'  => mb_substr($targetType, 0, 40, 'UTF-8'),
            ':tid' => max(0, $targetId),
            ':det' => !empty($details) ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            ':ip'  => getClientIp(),
        ]);
    } catch (Throwable $e) {
        error_log('Audit log write failed: ' . $e->getMessage());
    }
}

function buildAdminStats(PDO $pdo): array
{
    $soleAdmin = $pdo->query("SELECT username FROM users WHERE role = 'admin' LIMIT 1")->fetchColumn();
    return [
        'users_count'         => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'banned_users_count'  => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_banned = 1')->fetchColumn(),
        'admins_count'        => 1,
        'sole_admin_username' => $soleAdmin !== false ? (string) $soleAdmin : '',
        'active_24h_count'    => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE last_seen_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)')->fetchColumn(),
        'posts_count'         => (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn(),
        'comments_count'      => (int) $pdo->query('SELECT COUNT(*) FROM comments')->fetchColumn(),
        'messages_count'      => (int) $pdo->query('SELECT COUNT(*) FROM messages')->fetchColumn(),
        'open_reports_count'  => (int) $pdo->query("SELECT COUNT(*) FROM reports WHERE status = 'open'")->fetchColumn(),
        'active_streams_count'=> (int) $pdo->query("SELECT COUNT(*) FROM live_streams WHERE status = 'live'")->fetchColumn(),
        'pvp_streams_count'   => (int) $pdo->query("SELECT COUNT(*) FROM live_streams WHERE status = 'live' AND stream_mode = 'pvp'")->fetchColumn(),
        'active_spaces_count' => (int) $pdo->query("SELECT COUNT(*) FROM audio_spaces WHERE status = 'live'")->fetchColumn(),
        'clubs_count'         => (int) $pdo->query('SELECT COUNT(*) FROM communities')->fetchColumn(),
        'groups_count'        => (int) $pdo->query("SELECT COUNT(*) FROM chat_groups WHERE kind = 'group'")->fetchColumn(),
        'channels_count'      => (int) $pdo->query("SELECT COUNT(*) FROM chat_groups WHERE kind = 'channel'")->fetchColumn(),
        'paid_revenue_uzs'      => (int) $pdo->query("SELECT COALESCE(SUM(amount_uzs), 0) FROM payment_transactions WHERE status = 'paid'")->fetchColumn(),
        'donations_total_uzs'   => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM post_donations')->fetchColumn(),
        'paid_posts_total_uzs'  => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM post_purchases')->fetchColumn(),
        'stream_tickets_uzs'    => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM stream_tickets')->fetchColumn(),
        'stream_donations_uzs'  => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM stream_donations')->fetchColumn(),
        'gifts_total_uzs'       => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM stream_gifts')->fetchColumn(),
        'gifts_count'           => (int) $pdo->query('SELECT COUNT(*) FROM stream_gifts')->fetchColumn(),
    ];
}

function queryReports(PDO $pdo, string $status = 'all', string $q = '', int $limit = 50, int $offset = 0): array
{
    $conds  = ['1=1'];
    $params = [];
    if (in_array($status, ['open', 'resolved', 'dismissed'], true)) {
        $conds[]           = 'r.status = :status';
        $params[':status'] = $status;
    }
    if ($q !== '') {
        $pat           = '%' . escapeLike($q) . '%';
        $conds[]       = '(r.reason LIKE :q1 OR u.username LIKE :q2)';
        $params[':q1'] = $pat;
        $params[':q2'] = $pat;
    }
    $where = implode(' AND ', $conds);

    $sql = "SELECT
                r.id, r.target_type, r.target_id, r.reason, r.status, r.created_at, r.resolved_at,
                u.username AS reporter_username,
                CASE
                    WHEN r.target_type = 'post' THEN (SELECT LEFT(p.content, 120) FROM posts p WHERE p.id = r.target_id)
                    WHEN r.target_type = 'comment' THEN (SELECT LEFT(c.content, 120) FROM comments c WHERE c.id = r.target_id)
                    WHEN r.target_type = 'user' THEN (SELECT CONCAT('@', u2.username) FROM users u2 WHERE u2.id = r.target_id)
                    ELSE NULL
                END AS target_preview,
                CASE
                    WHEN r.target_type = 'post' THEN (SELECT p2.user_id FROM posts p2 WHERE p2.id = r.target_id)
                    WHEN r.target_type = 'comment' THEN (SELECT c2.user_id FROM comments c2 WHERE c2.id = r.target_id)
                    WHEN r.target_type = 'user' THEN r.target_id
                    ELSE NULL
                END AS target_owner_id
            FROM reports r
            INNER JOIN users u ON u.id = r.reporter_id
            WHERE {$where}
            ORDER BY FIELD(r.status, 'open', 'resolved', 'dismissed'), r.id DESC
            LIMIT :lim OFFSET :off";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return array_map(static fn (array $r): array => [
        'id'                => (int) $r['id'],
        'target_type'       => (string) $r['target_type'],
        'target_id'         => (int) $r['target_id'],
        'target_owner_id'   => ($r['target_owner_id'] ?? null) !== null ? (int) $r['target_owner_id'] : null,
        'reason'            => (string) $r['reason'],
        'status'            => (string) $r['status'],
        'created_at'        => (string) $r['created_at'],
        'resolved_at'       => ($r['resolved_at'] ?? null) !== null ? (string) $r['resolved_at'] : null,
        'reporter_username' => (string) $r['reporter_username'],
        'target_preview'    => $r['target_preview'] !== null ? (string) $r['target_preview'] : '[O\'chirilgan]',
    ], $stmt->fetchAll());
}

function queryUsers(PDO $pdo, string $filter = 'all', string $q = '', int $limit = 50, int $offset = 0): array
{
    $conds  = ['1=1'];
    $params = [];
    if ($filter === 'admin') {
        $conds[] = "u.role = 'admin'";
    } elseif ($filter === 'banned') {
        $conds[] = 'u.is_banned = 1';
    } elseif ($filter === 'verified') {
        $conds[] = '(u.email_verified = 1 OR u.phone_verified = 1)';
    }
    if ($q !== '') {
        $pat           = '%' . escapeLike(ltrim($q, '@')) . '%';
        $conds[]       = '(u.username LIKE :q1 OR COALESCE(u.email, "") LIKE :q2 OR COALESCE(u.phone, "") LIKE :q3)';
        $params[':q1'] = $pat;
        $params[':q2'] = $pat;
        $params[':q3'] = $pat;
    }
    $where = implode(' AND ', $conds);

    $sql = "SELECT
                u.id, u.username, u.email, u.phone, u.role, u.is_banned, u.ban_reason, u.email_verified, u.phone_verified,
                u.karma_points, u.wallet_balance_uzs, u.coins_balance, u.last_seen_at, u.created_at,
                (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS posts_count,
                (SELECT COUNT(*) FROM user_tokens ut WHERE ut.user_id = u.id AND ut.expires_at > NOW()) AS sessions_count
            FROM users u
            WHERE {$where}
            ORDER BY u.id DESC
            LIMIT :lim OFFSET :off";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return array_map(static fn (array $u): array => [
        'id'                 => (int) $u['id'],
        'username'           => (string) $u['username'],
        'email'              => $u['email'] !== null ? (string) $u['email'] : null,
        'phone'              => ($u['phone'] ?? null) !== null ? (string) $u['phone'] : null,
        'role'               => (string) $u['role'],
        'is_banned'          => (bool) ((int) $u['is_banned']),
        'ban_reason'         => ($u['ban_reason'] ?? null) !== null ? (string) $u['ban_reason'] : null,
        'email_verified'     => (bool) ((int) $u['email_verified']),
        'phone_verified'     => (bool) ((int) ($u['phone_verified'] ?? 0)),
        'karma_points'       => (int) ($u['karma_points'] ?? 0),
        'wallet_balance_uzs' => (int) ($u['wallet_balance_uzs'] ?? 0),
        'coins_balance'      => (int) ($u['coins_balance'] ?? 0),
        'posts_count'        => (int) ($u['posts_count'] ?? 0),
        'sessions_count'     => (int) ($u['sessions_count'] ?? 0),
        'last_seen_at'       => ($u['last_seen_at'] ?? null) !== null ? (string) $u['last_seen_at'] : null,
        'created_at'         => (string) $u['created_at'],
    ], $stmt->fetchAll());
}

function queryAuditLogs(PDO $pdo, int $limit = 50, string $actionType = '', string $q = ''): array
{
    $conds  = ['1=1'];
    $params = [];
    if ($actionType !== '' && $actionType !== 'all') {
        $conds[]          = 'a.action_type = :act';
        $params[':act']   = $actionType;
    }
    if ($q !== '') {
        $pat           = '%' . escapeLike($q) . '%';
        $conds[]       = '(a.action_type LIKE :q1 OR a.target_type LIKE :q2 OR COALESCE(a.details_json, "") LIKE :q3 OR u.username LIKE :q4)';
        $params[':q1'] = $pat;
        $params[':q2'] = $pat;
        $params[':q3'] = $pat;
        $params[':q4'] = $pat;
    }
    $where = implode(' AND ', $conds);

    $stmt = $pdo->prepare(
        "SELECT a.id, a.admin_id, u.username AS admin_username, a.action_type, a.target_type, a.target_id, a.details_json, a.ip_address, a.created_at
         FROM admin_audit_logs a
         INNER JOIN users u ON u.id = a.admin_id
         WHERE {$where}
         ORDER BY a.id DESC
         LIMIT :lim"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();

    return array_map(static fn (array $r): array => [
        'id'             => (int) $r['id'],
        'admin_id'       => (int) $r['admin_id'],
        'admin_username' => (string) $r['admin_username'],
        'action_type'    => (string) $r['action_type'],
        'target_type'    => (string) $r['target_type'],
        'target_id'      => (int) $r['target_id'],
        'details'        => !empty($r['details_json']) ? json_decode((string) $r['details_json'], true) : null,
        'ip_address'     => ($r['ip_address'] ?? null) !== null ? (string) $r['ip_address'] : null,
        'created_at'     => (string) $r['created_at'],
    ], $stmt->fetchAll());
}

function buildAdminAnalytics7d(PDO $pdo): array
{
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = gmdate('Y-m-d', strtotime("-{$i} days"));
        $days[$d] = [
            'date'          => $d,
            'new_users'     => 0,
            'new_posts'     => 0,
            'donations_uzs' => 0,
            'revenue_uzs'   => 0,
        ];
    }

    $since = gmdate('Y-m-d 00:00:00', strtotime('-6 days'));

    $uStmt = $pdo->prepare('SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM users WHERE created_at >= :s GROUP BY DATE(created_at)');
    $uStmt->execute([':s' => $since]);
    foreach ($uStmt->fetchAll() as $r) {
        $k = (string) $r['d'];
        if (isset($days[$k])) $days[$k]['new_users'] = (int) $r['cnt'];
    }

    $pStmt = $pdo->prepare('SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM posts WHERE created_at >= :s GROUP BY DATE(created_at)');
    $pStmt->execute([':s' => $since]);
    foreach ($pStmt->fetchAll() as $r) {
        $k = (string) $r['d'];
        if (isset($days[$k])) $days[$k]['new_posts'] = (int) $r['cnt'];
    }

    $dStmt = $pdo->prepare('SELECT DATE(created_at) AS d, COALESCE(SUM(amount_uzs), 0) AS sum_uzs FROM post_donations WHERE created_at >= :s GROUP BY DATE(created_at)');
    $dStmt->execute([':s' => $since]);
    foreach ($dStmt->fetchAll() as $r) {
        $k = (string) $r['d'];
        if (isset($days[$k])) $days[$k]['donations_uzs'] = (int) $r['sum_uzs'];
    }

    $payStmt = $pdo->prepare("SELECT DATE(created_at) AS d, COALESCE(SUM(amount_uzs), 0) AS sum_uzs FROM payment_transactions WHERE status = 'paid' AND created_at >= :s GROUP BY DATE(created_at)");
    $payStmt->execute([':s' => $since]);
    foreach ($payStmt->fetchAll() as $r) {
        $k = (string) $r['d'];
        if (isset($days[$k])) $days[$k]['revenue_uzs'] = (int) $r['sum_uzs'];
    }

    return array_values($days);
}

function buildAdminTopCreators(PDO $pdo): array
{
    $stmt = $pdo->query(
        'SELECT u.id, u.username, u.role, u.wallet_balance_uzs, u.karma_points,
                (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS posts_count,
                (SELECT COALESCE(SUM(d.amount_uzs), 0) FROM post_donations d WHERE d.recipient_id = u.id) AS donations_uzs,
                (SELECT COALESCE(SUM(sg.amount_uzs), 0) FROM stream_gifts sg WHERE sg.recipient_id = u.id) AS gifts_uzs
         FROM users u
         WHERE u.is_banned = 0
         ORDER BY u.id ASC'
    );

    $creators = array_map(static fn (array $r): array => [
        'id'                 => (int) $r['id'],
        'username'           => (string) $r['username'],
        'role'               => (string) $r['role'],
        'posts_count'        => (int) $r['posts_count'],
        'donations_uzs'      => (int) $r['donations_uzs'],
        'gifts_uzs'          => (int) $r['gifts_uzs'],
        'wallet_balance_uzs' => (int) $r['wallet_balance_uzs'],
        'karma_points'       => (int) $r['karma_points'],
    ], $stmt->fetchAll());

    usort($creators, static function (array $a, array $b): int {
        $scoreA = $a['donations_uzs'] + $a['gifts_uzs'] + $a['posts_count'] * 100 + $a['karma_points'];
        $scoreB = $b['donations_uzs'] + $b['gifts_uzs'] + $b['posts_count'] * 100 + $b['karma_points'];
        return ($scoreB <=> $scoreA) ?: ($a['id'] <=> $b['id']);
    });

    return array_slice($creators, 0, 5);
}

function buildAdminHealth(PDO $pdo): array
{
    $uploadFiles = 0;
    $uploadBytes = 0;
    if (is_dir(UPLOAD_DIR)) {
        try {
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(UPLOAD_DIR, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $uploadFiles++;
                    $uploadBytes += $file->getSize();
                }
            }
        } catch (Throwable $e) {
            // ignore filesystem read errors
        }
    }

    return [
        'php_version'         => PHP_VERSION,
        'mysql_version'       => (string) $pdo->query('SELECT VERSION()')->fetchColumn(),
        'uploads_files_count' => $uploadFiles,
        'uploads_mb'          => round($uploadBytes / (1024 * 1024), 2),
        'active_tokens_count' => (int) $pdo->query('SELECT COUNT(*) FROM user_tokens WHERE expires_at > NOW()')->fetchColumn(),
        'expired_tokens_count'=> (int) $pdo->query('SELECT COUNT(*) FROM user_tokens WHERE expires_at <= NOW()')->fetchColumn(),
        'expired_otps_count'  => (int) $pdo->query('SELECT COUNT(*) FROM sms_otp_codes WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)')->fetchColumn(),
        'payment_sandbox'     => PAYMENT_SANDBOX_ENABLED,
        'payme_configured'    => PAYME_MERCHANT_ID !== '' && PAYME_SECRET_KEY !== '',
        'click_configured'    => CLICK_SERVICE_ID !== '' && CLICK_MERCHANT_ID !== '' && CLICK_SECRET_KEY !== '',
        'sms_provider'        => SMS_PROVIDER,
        'has_sms_gateway'     => hasSmsGatewayConfigured(),
    ];
}

function handleAdminDashboard(PDO $pdo): never
{
    $paymePaid = (int) $pdo->query("SELECT COALESCE(SUM(amount_uzs), 0) FROM payment_transactions WHERE provider = 'payme' AND status = 'paid'")->fetchColumn();
    $clickPaid = (int) $pdo->query("SELECT COALESCE(SUM(amount_uzs), 0) FROM payment_transactions WHERE provider = 'click' AND status = 'paid'")->fetchColumn();

    jsonResponse([
        'success'      => true,
        'stats'        => buildAdminStats($pdo),
        'analytics_7d' => buildAdminAnalytics7d($pdo),
        'top_creators' => buildAdminTopCreators($pdo),
        'health'       => buildAdminHealth($pdo),
        'reports'      => queryReports($pdo, 'all', '', 50, 0),
        'users'        => queryUsers($pdo, 'all', '', 50, 0),
        'audit_logs'          => queryAuditLogs($pdo, 20),
        'settings'            => getSiteSettings($pdo),
        'site_flags'          => getSiteFeatureFlagsMap($pdo),
        'feature_definitions' => getFeatureFlagDefinitions(),
        'finance'      => [
            'payme_paid_uzs' => $paymePaid,
            'click_paid_uzs' => $clickPaid,
        ],
    ]);
}

function handleAdminListReports(PDO $pdo): never
{
    $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
    $q      = trim((string) ($_GET['q'] ?? ''));
    $limit  = max(1, min(100, (int) ($_GET['limit'] ?? 50)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    jsonResponse([
        'success' => true,
        'reports' => queryReports($pdo, $status, $q, $limit, $offset),
    ]);
}

function handleAdminListUsers(PDO $pdo): never
{
    $filter = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
    $q      = trim((string) ($_GET['q'] ?? ''));
    $limit  = max(1, min(100, (int) ($_GET['limit'] ?? 50)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    jsonResponse([
        'success' => true,
        'users'   => queryUsers($pdo, $filter, $q, $limit, $offset),
    ]);
}

function handleAdminListPosts(PDO $pdo): never
{
    $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
    $q      = trim((string) ($_GET['q'] ?? ''));
    $limit  = max(1, min(100, (int) ($_GET['limit'] ?? 40)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    $conds  = ['1=1'];
    $params = [];
    if (in_array($status, ['published', 'scheduled', 'draft'], true)) {
        $conds[]           = 'p.status = :status';
        $params[':status'] = $status;
    }
    if ($q !== '') {
        $pat           = '%' . escapeLike($q) . '%';
        $conds[]       = '(p.content LIKE :q1 OR u.username LIKE :q2)';
        $params[':q1'] = $pat;
        $params[':q2'] = $pat;
    }
    $where = implode(' AND ', $conds);

    $sql = "SELECT
                p.id, p.user_id, u.username, p.content, p.image_path, p.video_path, p.audio_path,
                p.status, p.views_count, p.created_at,
                (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS likes_count,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count,
                (SELECT COALESCE(SUM(d.amount_uzs), 0) FROM post_donations d WHERE d.post_id = p.id) AS donations_total_uzs,
                (SELECT COUNT(*) FROM reports r WHERE r.target_type = 'post' AND r.target_id = p.id AND r.status = 'open') AS open_reports
            FROM posts p
            INNER JOIN users u ON u.id = p.user_id
            WHERE {$where}
            ORDER BY p.id DESC
            LIMIT :lim OFFSET :off";

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $posts = array_map(static fn (array $r): array => [
        'id'                  => (int) $r['id'],
        'user_id'             => (int) $r['user_id'],
        'username'            => (string) $r['username'],
        'content'             => (string) $r['content'],
        'image_path'          => $r['image_path'] !== null ? (string) $r['image_path'] : null,
        'has_video'           => !empty($r['video_path']),
        'has_audio'           => !empty($r['audio_path']),
        'status'              => (string) $r['status'],
        'views_count'         => (int) ($r['views_count'] ?? 0),
        'likes_count'         => (int) ($r['likes_count'] ?? 0),
        'comments_count'      => (int) ($r['comments_count'] ?? 0),
        'donations_total_uzs' => (int) ($r['donations_total_uzs'] ?? 0),
        'open_reports'        => (int) ($r['open_reports'] ?? 0),
        'created_at'          => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse(['success' => true, 'posts' => $posts]);
}

function handleAdminListComments(PDO $pdo): never
{
    $q      = trim((string) ($_GET['q'] ?? ''));
    $limit  = max(1, min(100, (int) ($_GET['limit'] ?? 50)));
    $offset = max(0, (int) ($_GET['offset'] ?? 0));

    $conds  = ['1=1'];
    $params = [];
    if ($q !== '') {
        $pat           = '%' . escapeLike($q) . '%';
        $conds[]       = '(c.content LIKE :q1 OR u.username LIKE :q2)';
        $params[':q1'] = $pat;
        $params[':q2'] = $pat;
    }
    $where = implode(' AND ', $conds);

    $stmt = $pdo->prepare(
        "SELECT c.id, c.post_id, c.user_id, u.username, c.content, c.created_at,
                LEFT(p.content, 80) AS post_preview,
                (SELECT COUNT(*) FROM reports r WHERE r.target_type = 'comment' AND r.target_id = c.id AND r.status = 'open') AS open_reports
         FROM comments c
         INNER JOIN users u ON u.id = c.user_id
         INNER JOIN posts p ON p.id = c.post_id
         WHERE {$where}
         ORDER BY c.id DESC
         LIMIT :lim OFFSET :off"
    );
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, PDO::PARAM_STR);
    }
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
    $stmt->execute();

    $comments = array_map(static fn (array $r): array => [
        'id'           => (int) $r['id'],
        'post_id'      => (int) $r['post_id'],
        'user_id'      => (int) $r['user_id'],
        'username'     => (string) $r['username'],
        'content'      => (string) $r['content'],
        'post_preview' => $r['post_preview'] !== null ? (string) $r['post_preview'] : '',
        'open_reports' => (int) ($r['open_reports'] ?? 0),
        'created_at'   => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse(['success' => true, 'comments' => $comments]);
}

function handleAdminListStories(PDO $pdo): never
{
    $stmt = $pdo->query(
        'SELECT s.id, s.user_id, u.username, s.text_content, s.bg_color, s.image_path, s.expires_at, s.created_at,
                (SELECT COUNT(*) FROM story_views sv WHERE sv.story_id = s.id) AS views_count
         FROM stories s
         INNER JOIN users u ON u.id = s.user_id
         ORDER BY s.id DESC
         LIMIT 50'
    );

    $stories = array_map(static fn (array $r): array => [
        'id'           => (int) $r['id'],
        'user_id'      => (int) $r['user_id'],
        'username'     => (string) $r['username'],
        'text_content' => $r['text_content'] !== null ? (string) $r['text_content'] : '',
        'bg_color'     => (string) $r['bg_color'],
        'image_path'   => $r['image_path'] !== null ? (string) $r['image_path'] : null,
        'views_count'  => (int) ($r['views_count'] ?? 0),
        'is_active'    => strtotime((string) $r['expires_at']) > time(),
        'expires_at'   => (string) $r['expires_at'],
        'created_at'   => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse(['success' => true, 'stories' => $stories]);
}

function handleAdminListStreams(PDO $pdo): never
{
    $stStmt = $pdo->query(
        "SELECT ls.id, ls.host_id, u1.username AS host_username, ls.challenger_id, u2.username AS challenger_username,
                ls.title, ls.stream_mode, ls.pvp_status, ls.host_score, ls.challenger_score, ls.pvp_winner,
                ls.ticket_price_uzs, ls.goal_title, ls.goal_target_uzs, ls.goal_current_uzs,
                (SELECT COUNT(*) FROM stream_tickets st WHERE st.stream_id = ls.id) AS tickets_count,
                ls.status, ls.viewers_count, ls.started_at, ls.ended_at
         FROM live_streams ls
         INNER JOIN users u1 ON u1.id = ls.host_id
         LEFT JOIN users u2 ON u2.id = ls.challenger_id
         ORDER BY FIELD(ls.status, 'live', 'ended'), ls.id DESC
         LIMIT 40"
    );

    $streams = array_map(static fn (array $r): array => [
        'id'                  => (int) $r['id'],
        'host_id'             => (int) $r['host_id'],
        'host_username'       => (string) $r['host_username'],
        'challenger_id'       => $r['challenger_id'] !== null ? (int) $r['challenger_id'] : null,
        'challenger_username' => $r['challenger_username'] !== null ? (string) $r['challenger_username'] : null,
        'title'               => (string) $r['title'],
        'stream_mode'         => (string) $r['stream_mode'],
        'pvp_status'          => (string) $r['pvp_status'],
        'host_score'          => (int) $r['host_score'],
        'challenger_score'    => (int) $r['challenger_score'],
        'pvp_winner'          => (string) $r['pvp_winner'],
        'ticket_price_uzs'    => (int) ($r['ticket_price_uzs'] ?? 0),
        'tickets_count'       => (int) ($r['tickets_count'] ?? 0),
        'goal_title'          => ($r['goal_title'] ?? null) !== null ? (string) $r['goal_title'] : null,
        'goal_target_uzs'     => (int) ($r['goal_target_uzs'] ?? 0),
        'goal_current_uzs'    => (int) ($r['goal_current_uzs'] ?? 0),
        'status'              => (string) $r['status'],
        'viewers_count'       => (int) $r['viewers_count'],
        'started_at'          => (string) $r['started_at'],
        'ended_at'            => $r['ended_at'] !== null ? (string) $r['ended_at'] : null,
    ], $stStmt->fetchAll());

    $spStmt = $pdo->query(
        "SELECT sp.id, sp.host_id, u.username AS host_username, sp.title, sp.status, sp.created_at, sp.ended_at,
                (SELECT COUNT(*) FROM audio_space_participants asp WHERE asp.space_id = sp.id) AS participants_count
         FROM audio_spaces sp
         INNER JOIN users u ON u.id = sp.host_id
         ORDER BY FIELD(sp.status, 'live', 'ended'), sp.id DESC
         LIMIT 40"
    );

    $spaces = array_map(static fn (array $r): array => [
        'id'                 => (int) $r['id'],
        'host_id'            => (int) $r['host_id'],
        'host_username'      => (string) $r['host_username'],
        'title'              => (string) $r['title'],
        'status'             => (string) $r['status'],
        'participants_count' => (int) ($r['participants_count'] ?? 0),
        'created_at'         => (string) $r['created_at'],
        'ended_at'           => $r['ended_at'] !== null ? (string) $r['ended_at'] : null,
    ], $spStmt->fetchAll());

    jsonResponse([
        'success' => true,
        'streams' => $streams,
        'spaces'  => $spaces,
    ]);
}

function handleAdminListCommunities(PDO $pdo): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo): void {
        $q    = trim((string) ($_GET['q'] ?? ''));
        $kind = strtolower(trim((string) ($_GET['kind'] ?? 'all')));
        $pat  = $q !== '' ? '%' . escapeLike($q) . '%' : '';

        if ($pat !== '') {
            $clubStmt = $pdo->prepare(
                "SELECT c.id, c.owner_id, u.username AS owner_username, c.name, c.slug, c.category, c.icon_emoji, c.created_at,
                        (SELECT COUNT(*) FROM community_members cm WHERE cm.community_id = c.id) AS members_count,
                        (SELECT COUNT(*) FROM posts p WHERE p.community_id = c.id) AS posts_count
                 FROM communities c
                 INNER JOIN users u ON u.id = c.owner_id
                 WHERE c.name LIKE :q1 OR u.username LIKE :q2
                 ORDER BY c.id DESC LIMIT 50"
            );
            $clubStmt->execute([':q1' => $pat, ':q2' => $pat]);
        } else {
            $clubStmt = $pdo->query(
                "SELECT c.id, c.owner_id, u.username AS owner_username, c.name, c.slug, c.category, c.icon_emoji, c.created_at,
                        (SELECT COUNT(*) FROM community_members cm WHERE cm.community_id = c.id) AS members_count,
                        (SELECT COUNT(*) FROM posts p WHERE p.community_id = c.id) AS posts_count
                 FROM communities c
                 INNER JOIN users u ON u.id = c.owner_id
                 ORDER BY c.id DESC LIMIT 50"
            );
        }

        $clubs = array_map(static fn (array $r): array => [
            'id'             => (int) $r['id'],
            'owner_id'       => (int) $r['owner_id'],
            'owner_username' => (string) $r['owner_username'],
            'name'           => (string) $r['name'],
            'slug'           => (string) $r['slug'],
            'category'       => (string) $r['category'],
            'icon_emoji'     => (string) $r['icon_emoji'],
            'members_count'  => (int) ($r['members_count'] ?? 0),
            'posts_count'    => (int) ($r['posts_count'] ?? 0),
            'created_at'     => (string) $r['created_at'],
        ], $clubStmt->fetchAll());

        $grpConds  = ['1=1'];
        $grpParams = [];
        if ($pat !== '') {
            $grpConds[]       = '(g.name LIKE :q1 OR u.username LIKE :q2)';
            $grpParams[':q1'] = $pat;
            $grpParams[':q2'] = $pat;
        }
        if (in_array($kind, ['group', 'channel'], true)) {
            $grpConds[]         = 'g.kind = :kind';
            $grpParams[':kind'] = $kind;
        }
        $grpStmt = $pdo->prepare(
            "SELECT g.id, g.owner_id, u.username AS owner_username, g.name, g.description, g.kind, g.invite_token, g.is_verified, g.is_frozen,
                    g.is_private, g.slow_mode_sec, g.avatar_path, g.created_at,
                    (SELECT COUNT(*) FROM chat_group_members m WHERE m.group_id = g.id) AS members_count,
                    (SELECT COUNT(*) FROM chat_group_messages msg WHERE msg.group_id = g.id) AS messages_count,
                    (SELECT COALESCE(SUM(msg2.views_count), 0) FROM chat_group_messages msg2 WHERE msg2.group_id = g.id) AS total_views,
                    (SELECT COUNT(*) FROM chat_group_bans b WHERE b.group_id = g.id) AS bans_count,
                    (SELECT COUNT(*) FROM chat_group_join_requests jr WHERE jr.group_id = g.id AND jr.status = 'pending') AS pending_requests_count
             FROM chat_groups g
             INNER JOIN users u ON u.id = g.owner_id
             WHERE " . implode(' AND ', $grpConds) . '
             ORDER BY g.id DESC LIMIT 60'
        );
        $grpStmt->execute($grpParams);

        $groups = array_map(static fn (array $r): array => [
            'id'                     => (int) $r['id'],
            'owner_id'               => (int) $r['owner_id'],
            'owner_username'         => (string) $r['owner_username'],
            'name'                   => (string) $r['name'],
            'description'            => $r['description'] !== null ? (string) $r['description'] : '',
            'kind'                   => (string) $r['kind'],
            'invite_token'           => ($r['invite_token'] ?? null) !== null ? (string) $r['invite_token'] : null,
            'is_verified'            => (bool) ((int) ($r['is_verified'] ?? 0)),
            'is_frozen'              => (bool) ((int) ($r['is_frozen'] ?? 0)),
            'is_private'             => (bool) ((int) ($r['is_private'] ?? 0)),
            'slow_mode_sec'          => (int) ($r['slow_mode_sec'] ?? 0),
            'avatar_path'            => ($r['avatar_path'] ?? null) !== null ? (string) $r['avatar_path'] : null,
            'members_count'          => (int) ($r['members_count'] ?? 0),
            'messages_count'         => (int) ($r['messages_count'] ?? 0),
            'total_views'            => (int) ($r['total_views'] ?? 0),
            'bans_count'             => (int) ($r['bans_count'] ?? 0),
            'pending_requests_count' => (int) ($r['pending_requests_count'] ?? 0),
            'created_at'             => (string) $r['created_at'],
        ], $grpStmt->fetchAll());

        jsonResponse([
            'success' => true,
            'clubs'   => $clubs,
            'groups'  => $groups,
        ]);
    }, 'AdminCommunities');
}

function handleAdminListPayments(PDO $pdo): never
{
    $provider = strtolower(trim((string) ($_GET['provider'] ?? 'all')));
    $status   = strtolower(trim((string) ($_GET['status'] ?? 'all')));
    $q        = trim((string) ($_GET['q'] ?? ''));

    $conds  = ['1=1'];
    $params = [];
    if (in_array($provider, ['payme', 'click', 'wallet'], true)) {
        $conds[]             = 'pt.provider = :prov';
        $params[':prov']     = $provider;
    }
    if (in_array($status, ['pending', 'prepared', 'paid', 'cancelled', 'failed'], true)) {
        $conds[]             = 'pt.status = :st';
        $params[':st']       = $status;
    }
    if ($q !== '') {
        $pat           = '%' . escapeLike($q) . '%';
        $conds[]       = '(pt.order_code LIKE :q1 OR u.username LIKE :q2)';
        $params[':q1'] = $pat;
        $params[':q2'] = $pat;
    }
    $where = implode(' AND ', $conds);

    $txStmt = $pdo->prepare(
        "SELECT pt.*, u.username AS payer_username, r.username AS recipient_username
         FROM payment_transactions pt
         INNER JOIN users u ON u.id = pt.user_id
         LEFT JOIN users r ON r.id = pt.recipient_id
         WHERE {$where}
         ORDER BY pt.id DESC
         LIMIT 60"
    );
    $txStmt->execute($params);
    $transactions = array_map(static fn (array $r): array => [
        'id'                 => (int) $r['id'],
        'order_code'         => (string) $r['order_code'],
        'user_id'            => (int) $r['user_id'],
        'payer_username'     => (string) $r['payer_username'],
        'recipient_username' => $r['recipient_username'] !== null ? (string) $r['recipient_username'] : null,
        'provider'           => (string) $r['provider'],
        'purpose'            => (string) $r['purpose'],
        'target_post_id'     => $r['target_post_id'] !== null ? (int) $r['target_post_id'] : null,
        'amount_uzs'         => (int) $r['amount_uzs'],
        'status'             => (string) $r['status'],
        'external_trans_id'  => $r['external_trans_id'] !== null ? (string) $r['external_trans_id'] : null,
        'created_at'         => (string) $r['created_at'],
        'paid_at'            => $r['paid_at'] !== null ? (string) $r['paid_at'] : null,
    ], $txStmt->fetchAll());

    $donRaw = $pdo->query(
        'SELECT d.id, d.post_id, d.provider, d.amount_uzs, d.message, d.gift_code, d.gift_emoji, d.gift_name, d.created_at,
                s.username AS sender_username, r.username AS recipient_username
         FROM post_donations d
         INNER JOIN users s ON s.id = d.sender_id
         INNER JOIN users r ON r.id = d.recipient_id
         ORDER BY d.id DESC LIMIT 30'
    )->fetchAll();
    $donRows = array_map(static function (array $d): array {
        $gCode = ($d['gift_code'] ?? null) !== null ? (string) $d['gift_code'] : null;
        return [
            'id'                 => (int) $d['id'],
            'post_id'            => (int) $d['post_id'],
            'provider'           => (string) $d['provider'],
            'amount_uzs'         => (int) $d['amount_uzs'],
            'message'            => $d['message'] !== null ? (string) $d['message'] : null,
            'gift_code'          => $gCode,
            'gift_emoji'         => $d['gift_emoji'] !== null ? (string) $d['gift_emoji'] : null,
            'gift_name'          => $d['gift_name'] !== null ? (string) $d['gift_name'] : null,
            'gif_url'            => giftMediaUrlByCode($gCode),
            'created_at'         => (string) $d['created_at'],
            'sender_username'    => (string) $d['sender_username'],
            'recipient_username' => (string) $d['recipient_username'],
        ];
    }, $donRaw);

    $giftRaw = $pdo->query(
        'SELECT sg.id, sg.stream_id, sg.pvp_side, sg.gift_code, sg.gift_emoji, sg.gift_name, sg.coins_cost, sg.amount_uzs, sg.quantity, sg.created_at,
                s.username AS sender_username, r.username AS recipient_username
         FROM stream_gifts sg
         INNER JOIN users s ON s.id = sg.sender_id
         INNER JOIN users r ON r.id = sg.recipient_id
         ORDER BY sg.id DESC LIMIT 30'
    )->fetchAll();
    $giftRows = array_map(static fn (array $g): array => [
        'id'                 => (int) $g['id'],
        'stream_id'          => (int) $g['stream_id'],
        'pvp_side'           => (string) $g['pvp_side'],
        'gift_code'          => (string) $g['gift_code'],
        'gift_emoji'         => (string) $g['gift_emoji'],
        'gift_name'          => (string) $g['gift_name'],
        'gif_url'            => giftMediaUrlByCode((string) $g['gift_code']),
        'coins_cost'         => (int) $g['coins_cost'],
        'amount_uzs'         => (int) $g['amount_uzs'],
        'quantity'           => (int) $g['quantity'],
        'created_at'         => (string) $g['created_at'],
        'sender_username'    => (string) $g['sender_username'],
        'recipient_username' => (string) $g['recipient_username'],
    ], $giftRaw);

    $summary = [
        'total_paid_uzs'    => (int) $pdo->query("SELECT COALESCE(SUM(amount_uzs), 0) FROM payment_transactions WHERE status = 'paid'")->fetchColumn(),
        'payme_paid_uzs'    => (int) $pdo->query("SELECT COALESCE(SUM(amount_uzs), 0) FROM payment_transactions WHERE provider = 'payme' AND status = 'paid'")->fetchColumn(),
        'click_paid_uzs'    => (int) $pdo->query("SELECT COALESCE(SUM(amount_uzs), 0) FROM payment_transactions WHERE provider = 'click' AND status = 'paid'")->fetchColumn(),
        'pending_count'     => (int) $pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE status IN ('pending', 'prepared')")->fetchColumn(),
        'donations_sum_uzs' => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM post_donations')->fetchColumn(),
        'gifts_sum_uzs'     => (int) $pdo->query('SELECT COALESCE(SUM(amount_uzs), 0) FROM stream_gifts')->fetchColumn(),
    ];

    jsonResponse([
        'success'      => true,
        'summary'      => $summary,
        'transactions' => $transactions,
        'donations'    => $donRows,
        'gifts'        => $giftRows,
    ]);
}

function handleAdminListAuditLogs(PDO $pdo): never
{
    $limit      = max(1, min(200, (int) ($_GET['limit'] ?? 80)));
    $actionType = trim((string) ($_GET['action_type'] ?? 'all'));
    $q          = trim((string) ($_GET['q'] ?? ''));
    jsonResponse([
        'success'    => true,
        'audit_logs' => queryAuditLogs($pdo, $limit, $actionType, $q),
    ]);
}

function handleAdminUserDetail(PDO $pdo): never
{
    $targetId = (int) ($_GET['user_id'] ?? 0);
    if ($targetId <= 0) {
        jsonError('To\'g\'ri user_id kerak', 422);
    }

    $st = $pdo->prepare(
        'SELECT u.id, u.username, u.email, u.phone, u.bio, u.avatar_path, u.role, u.is_banned, u.ban_reason,
                u.email_verified, u.phone_verified, u.two_factor_enabled, u.is_private,
                u.karma_points, u.wallet_balance_uzs, u.coins_balance, u.streak_days, u.last_seen_at, u.created_at,
                (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id) AS posts_count,
                (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id) AS comments_count,
                (SELECT COUNT(*) FROM follows f WHERE f.following_id = u.id) AS followers_count,
                (SELECT COUNT(*) FROM follows f WHERE f.follower_id = u.id) AS following_count,
                (SELECT COALESCE(SUM(d.amount_uzs), 0) FROM post_donations d WHERE d.sender_id = u.id) AS donations_sent_uzs,
                (SELECT COALESCE(SUM(d.amount_uzs), 0) FROM post_donations d WHERE d.recipient_id = u.id) AS donations_received_uzs,
                (SELECT COALESCE(SUM(sg.amount_uzs), 0) FROM stream_gifts sg WHERE sg.recipient_id = u.id) AS gifts_received_uzs,
                (SELECT COUNT(*) FROM user_tokens ut WHERE ut.user_id = u.id AND ut.expires_at > NOW()) AS sessions_count
         FROM users u
         WHERE u.id = :id LIMIT 1'
    );
    $st->execute([':id' => $targetId]);
    $u = $st->fetch();
    if (!$u) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }

    $postsSt = $pdo->prepare('SELECT id, LEFT(content, 100) AS content, status, created_at FROM posts WHERE user_id = :id ORDER BY id DESC LIMIT 5');
    $postsSt->execute([':id' => $targetId]);

    $txSt = $pdo->prepare('SELECT id, order_code, provider, purpose, amount_uzs, status, created_at FROM payment_transactions WHERE user_id = :id ORDER BY id DESC LIMIT 5');
    $txSt->execute([':id' => $targetId]);

    $sessSt = $pdo->prepare('SELECT id, device_label, ip_address, last_used_at, expires_at FROM user_tokens WHERE user_id = :id AND expires_at > NOW() ORDER BY id DESC LIMIT 5');
    $sessSt->execute([':id' => $targetId]);

    jsonResponse([
        'success' => true,
        'user'    => [
            'id'                     => (int) $u['id'],
            'username'               => (string) $u['username'],
            'email'                  => $u['email'] !== null ? (string) $u['email'] : null,
            'phone'                  => $u['phone'] !== null ? (string) $u['phone'] : null,
            'bio'                    => $u['bio'] !== null ? (string) $u['bio'] : '',
            'avatar_path'            => $u['avatar_path'] !== null ? (string) $u['avatar_path'] : null,
            'role'                   => (string) $u['role'],
            'is_banned'              => (bool) ((int) $u['is_banned']),
            'ban_reason'             => $u['ban_reason'] !== null ? (string) $u['ban_reason'] : null,
            'email_verified'         => (bool) ((int) $u['email_verified']),
            'phone_verified'         => (bool) ((int) $u['phone_verified']),
            'two_factor_enabled'     => (bool) ((int) $u['two_factor_enabled']),
            'is_private'             => (bool) ((int) $u['is_private']),
            'karma_points'           => (int) $u['karma_points'],
            'wallet_balance_uzs'     => (int) $u['wallet_balance_uzs'],
            'coins_balance'          => (int) $u['coins_balance'],
            'streak_days'            => (int) $u['streak_days'],
            'posts_count'            => (int) $u['posts_count'],
            'comments_count'         => (int) $u['comments_count'],
            'followers_count'        => (int) $u['followers_count'],
            'following_count'        => (int) $u['following_count'],
            'donations_sent_uzs'     => (int) $u['donations_sent_uzs'],
            'donations_received_uzs' => (int) $u['donations_received_uzs'],
            'gifts_received_uzs'     => (int) $u['gifts_received_uzs'],
            'sessions_count'         => (int) $u['sessions_count'],
            'last_seen_at'           => $u['last_seen_at'] !== null ? (string) $u['last_seen_at'] : null,
            'created_at'             => (string) $u['created_at'],
        ],
        'recent_posts'        => $postsSt->fetchAll(),
        'recent_transactions' => $txSt->fetchAll(),
        'active_sessions'     => $sessSt->fetchAll(),
    ]);
}

function handleAdminListSmsOtps(PDO $pdo): never
{
    $limit = max(1, min(60, (int) ($_GET['limit'] ?? 25)));
    $stmt  = $pdo->prepare(
        'SELECT id, phone, user_id, purpose, attempts, consumed, ip_address, expires_at, created_at
         FROM sms_otp_codes
         ORDER BY id DESC
         LIMIT :lim'
    );
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $now = time();
    $rows = array_map(static function (array $r) use ($now): array {
        $consumed = (int) $r['consumed'] === 1;
        $expired  = strtotime((string) $r['expires_at']) <= $now;
        return [
            'id'         => (int) $r['id'],
            'phone'      => (string) $r['phone'],
            'user_id'    => $r['user_id'] !== null ? (int) $r['user_id'] : null,
            'purpose'    => (string) $r['purpose'],
            'attempts'   => (int) $r['attempts'],
            'status'     => $consumed ? 'consumed' : ($expired ? 'expired' : 'active'),
            'ip_address' => $r['ip_address'] !== null ? (string) $r['ip_address'] : null,
            'expires_at' => (string) $r['expires_at'],
            'created_at' => (string) $r['created_at'],
        ];
    }, $stmt->fetchAll());

    jsonResponse(['success' => true, 'otps' => $rows]);
}

function handleAdminExportCsv(PDO $pdo): never
{
    $type = strtolower(trim((string) ($_GET['type'] ?? 'payments')));
    $fp   = fopen('php://temp', 'r+');
    fwrite($fp, "\xEF\xBB\xBF");

    if ($type === 'users') {
        fputcsv($fp, ['ID', 'Username', 'Email', 'Phone', 'Role', 'Banned', 'Verified', 'Wallet_UZS', 'Coins', 'Karma', 'Created']);
        foreach (queryUsers($pdo, 'all', '', 500, 0) as $u) {
            fputcsv($fp, [
                $u['id'],
                $u['username'],
                $u['email'] ?? '',
                $u['phone'] ?? '',
                $u['role'],
                $u['is_banned'] ? 'yes' : 'no',
                ($u['email_verified'] || $u['phone_verified']) ? 'yes' : 'no',
                $u['wallet_balance_uzs'],
                $u['coins_balance'],
                $u['karma_points'],
                $u['created_at'],
            ]);
        }
        $filename = 'subtext_users_' . gmdate('Ymd_His') . '.csv';
    } elseif ($type === 'audit') {
        fputcsv($fp, ['ID', 'Admin', 'Action', 'Target_Type', 'Target_ID', 'IP', 'Details', 'Created']);
        foreach (queryAuditLogs($pdo, 300) as $a) {
            fputcsv($fp, [
                $a['id'],
                $a['admin_username'],
                $a['action_type'],
                $a['target_type'],
                $a['target_id'],
                $a['ip_address'] ?? '',
                $a['details'] ? json_encode($a['details'], JSON_UNESCAPED_UNICODE) : '',
                $a['created_at'],
            ]);
        }
        $filename = 'subtext_audit_' . gmdate('Ymd_His') . '.csv';
    } else {
        fputcsv($fp, ['ID', 'Order_Code', 'Payer', 'Provider', 'Purpose', 'Amount_UZS', 'Gift_Code', 'Status', 'Created', 'Paid_At']);
        $rows = $pdo->query(
            'SELECT pt.id, pt.order_code, u.username, pt.provider, pt.purpose, pt.amount_uzs, pt.gift_code, pt.status, pt.created_at, pt.paid_at
             FROM payment_transactions pt INNER JOIN users u ON u.id = pt.user_id ORDER BY pt.id DESC LIMIT 500'
        )->fetchAll();
        foreach ($rows as $r) {
            fputcsv($fp, [
                $r['id'],
                $r['order_code'],
                $r['username'],
                $r['provider'],
                $r['purpose'],
                $r['amount_uzs'],
                $r['gift_code'] ?? '',
                $r['status'],
                $r['created_at'],
                $r['paid_at'] ?? '',
            ]);
        }
        $filename = 'subtext_payments_' . gmdate('Ymd_His') . '.csv';
    }

    rewind($fp);
    $csv = stream_get_contents($fp);
    fclose($fp);

    jsonResponse([
        'success'  => true,
        'filename' => $filename,
        'csv'      => $csv,
    ]);
}

function handleResolveReport(PDO $pdo, int $adminId, array $input): never
{
    $reportId = (int) ($input['report_id'] ?? 0);
    $status   = strtolower(trim((string) ($input['status'] ?? 'resolved')));

    if ($reportId <= 0 || !in_array($status, ['resolved', 'dismissed', 'open'], true)) {
        jsonError('To\'g\'ri report_id va status (open|resolved|dismissed) kerak', 422);
    }

    $upd = $pdo->prepare(
        "UPDATE reports
         SET status = :status, resolved_at = CASE WHEN :s2 = 'open' THEN NULL ELSE NOW() END
         WHERE id = :id"
    );
    $upd->execute([':status' => $status, ':s2' => $status, ':id' => $reportId]);

    recordAdminAudit($pdo, $adminId, 'resolve_report', 'report', $reportId, ['status' => $status]);
    jsonResponse(['success' => true, 'message' => 'Shikoyat holati yangilandi']);
}

function handleAdminCreateUser(PDO $pdo, int $adminId, array $input): never
{
    $username = trim((string) ($input['username'] ?? ''));
    $email    = mb_strtolower(trim((string) ($input['email'] ?? '')), 'UTF-8');
    $phoneRaw = trim((string) ($input['phone'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    $verified = !empty($input['verified']);
    $wallet   = max(0, min(50000000, (int) ($input['wallet_uzs'] ?? 0)));
    $coins    = max(0, min(500000, (int) ($input['coins'] ?? 0)));

    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        jsonError('Username 3-30 belgi (harf, raqam, _) bo\'lishi kerak', 422);
    }
    if (mb_strlen($password, 'UTF-8') < 6) {
        jsonError('Parol kamida 6 ta belgidan iborat bo\'lishi kerak', 422);
    }

    $phone = null;
    if ($phoneRaw !== '') {
        $phone = normalizePhoneNumber($phoneRaw);
        if ($phone === null) {
            jsonError('Telefon raqam noto\'g\'ri formatda (masalan +998901234567)', 422);
        }
    }
    if ($email !== '' && (mb_strlen($email, 'UTF-8') > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
        jsonError('Email manzili noto\'g\'ri', 422);
    }
    if ($email === '' && $phone === null) {
        jsonError('Kamida email yoki telefon raqamini kiriting', 422);
    }

    $dup = $pdo->prepare(
        'SELECT id FROM users WHERE username = :u OR (:e <> \'\' AND email = :e2) OR (:p <> \'\' AND phone = :p2) LIMIT 1'
    );
    $dup->execute([
        ':u'  => $username,
        ':e'  => $email,
        ':e2' => $email,
        ':p'  => $phone ?? '',
        ':p2' => $phone ?? '',
    ]);
    if ($dup->fetch()) {
        jsonError('Bu username, email yoki telefon allaqachon ro\'yxatdan o\'tgan', 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $ins  = $pdo->prepare(
        'INSERT INTO users (username, email, phone, password_hash, role, email_verified, phone_verified, wallet_balance_uzs, coins_balance)
         VALUES (:u, :e, :p, :h, \'user\', :ev, :pv, :w, :c)'
    );
    $ins->execute([
        ':u'  => $username,
        ':e'  => $email !== '' ? $email : null,
        ':p'  => $phone,
        ':h'  => $hash,
        ':ev' => ($verified && $email !== '') ? 1 : 0,
        ':pv' => ($verified && $phone !== null) ? 1 : 0,
        ':w'  => $wallet,
        ':c'  => $coins,
    ]);
    $newId = (int) $pdo->lastInsertId();

    recordAdminAudit($pdo, $adminId, 'create_user', 'user', $newId, [
        'username' => $username,
        'verified' => $verified,
        'wallet'   => $wallet,
        'coins'    => $coins,
    ]);

    jsonResponse([
        'success' => true,
        'user_id' => $newId,
        'message' => "@{$username} foydalanuvchisi yaratildi",
    ], 201);
}

function handleAdminResetUserPassword(PDO $pdo, int $adminId, array $input): never
{
    $targetId    = (int) ($input['user_id'] ?? 0);
    $newPassword = (string) ($input['new_password'] ?? '');
    if ($targetId <= 0 || $targetId === $adminId) {
        jsonError('Boshqa foydalanuvchi ID sini kiriting', 422);
    }
    if (mb_strlen($newPassword, 'UTF-8') < 6 || mb_strlen($newPassword, 'UTF-8') > 128) {
        jsonError('Yangi parol 6-128 belgi bo\'lishi kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, username, role FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $targetId]);
    $u = $st->fetch();
    if (!$u) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    if ($u['role'] === 'admin') {
        jsonError('Administrator parolini bu yerdan tiklab bo\'lmaydi', 403);
    }

    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE users SET password_hash = :h WHERE id = :id')->execute([':h' => $hash, ':id' => $targetId]);
    $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :id')->execute([':id' => $targetId]);

    recordAdminAudit($pdo, $adminId, 'reset_password', 'user', $targetId, ['username' => (string) $u['username']]);
    jsonResponse(['success' => true, 'message' => "@{$u['username']} paroli yangilandi va eski seanslar uzildi"]);
}

function handleAdminDeleteUser(PDO $pdo, int $adminId, array $input): never
{
    $targetId = (int) ($input['user_id'] ?? 0);
    if ($targetId <= 0 || $targetId === $adminId) {
        jsonError('O\'zingizni o\'chira olmaysiz', 422);
    }

    $st = $pdo->prepare('SELECT id, username, role, avatar_path FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $targetId]);
    $u = $st->fetch();
    if (!$u) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    if ($u['role'] === 'admin') {
        jsonError('Bosh administratorni o\'chirib bo\'lmaydi', 403);
    }

    $pMedia = $pdo->prepare('SELECT image_path, video_path, audio_path FROM posts WHERE user_id = :id');
    $pMedia->execute([':id' => $targetId]);
    $mediaRows = $pMedia->fetchAll();

    $pdo->prepare('DELETE FROM users WHERE id = :id')->execute([':id' => $targetId]);

    if (!empty($u['avatar_path'])) {
        deleteUploadedFile((string) $u['avatar_path']);
    }
    foreach ($mediaRows as $mr) {
        foreach (['image_path', 'video_path', 'audio_path'] as $col) {
            if (!empty($mr[$col])) deleteUploadedFile((string) $mr[$col]);
        }
    }

    recordAdminAudit($pdo, $adminId, 'delete_user', 'user', $targetId, ['username' => (string) $u['username']]);
    jsonResponse(['success' => true, 'message' => "@{$u['username']} akkaunti butunlay o'chirildi"]);
}

function handleAdminWarnUser(PDO $pdo, int $adminId, array $input): never
{
    $targetId = (int) ($input['user_id'] ?? 0);
    $reason   = trim((string) ($input['reason'] ?? ''));
    $reportId = (int) ($input['report_id'] ?? 0);

    if ($targetId <= 0 || $targetId === $adminId) {
        jsonError('To\'g\'ri foydalanuvchi ID kerak', 422);
    }
    if (mb_strlen($reason, 'UTF-8') < 3 || mb_strlen($reason, 'UTF-8') > 250) {
        jsonError('Ogohlantirish sababi 3-250 belgi bo\'lishi kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, username FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $targetId]);
    $u = $st->fetch();
    if (!$u) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }

    $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, post_id) VALUES (:uid, :aid, 'system', NULL)")
        ->execute([':uid' => $targetId, ':aid' => $adminId]);

    if ($reportId > 0) {
        $pdo->prepare("UPDATE reports SET status = 'resolved', resolved_at = NOW() WHERE id = :id")
            ->execute([':id' => $reportId]);
    }

    recordAdminAudit($pdo, $adminId, 'warn_user', 'user', $targetId, [
        'username'  => (string) $u['username'],
        'reason'    => $reason,
        'report_id' => $reportId > 0 ? $reportId : null,
    ]);
    jsonResponse(['success' => true, 'message' => "@{$u['username']} ga rasmiy ogohlantirish yuborildi"]);
}

function handleToggleBan(PDO $pdo, int $adminId, array $input): never
{
    $targetId = (int) ($input['user_id'] ?? 0);
    $reason   = trim((string) ($input['reason'] ?? ''));
    if ($targetId <= 0 || $targetId === $adminId) {
        jsonError('O\'zingizni bloklay olmaysiz', 422);
    }
    if ($reason !== '' && mb_strlen($reason, 'UTF-8') > 255) {
        jsonError('Sabab 255 belgidan oshmasligi kerak', 422);
    }

    $stmt = $pdo->prepare('SELECT id, username, role, is_banned FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $targetId]);
    $user = $stmt->fetch();
    if (!$user) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }
    if ($user['role'] === 'admin') {
        jsonError('Boshqa administratorni bloklab bo\'lmaydi', 403);
    }

    $newBan = (int) $user['is_banned'] === 1 ? 0 : 1;
    $pdo->prepare('UPDATE users SET is_banned = :ban, ban_reason = :reason WHERE id = :id')
        ->execute([
            ':ban'    => $newBan,
            ':reason' => $newBan === 1 ? ($reason !== '' ? $reason : null) : null,
            ':id'     => $targetId,
        ]);
    if ($newBan === 1) {
        $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :id')->execute([':id' => $targetId]);
    }

    recordAdminAudit($pdo, $adminId, $newBan === 1 ? 'ban_user' : 'unban_user', 'user', $targetId, [
        'username' => (string) $user['username'],
        'reason'   => $reason,
    ]);

    jsonResponse([
        'success'   => true,
        'user_id'   => $targetId,
        'is_banned' => $newBan === 1,
        'message'   => $newBan === 1 ? 'Foydalanuvchi bloklandi' : 'Blokdan chiqarildi',
    ]);
}

function handleSetUserRole(PDO $pdo, int $adminId, array $input): never
{
    jsonError('Platformada faqat bitta bosh administrator ruxsat etilgan', 403);
}

function handleToggleVerify(PDO $pdo, int $adminId, array $input): never
{
    $targetId = (int) ($input['user_id'] ?? 0);
    if ($targetId <= 0) {
        jsonError('To\'g\'ri user_id kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, username, email_verified FROM users WHERE id = :id LIMIT 1');
    $st->execute([':id' => $targetId]);
    $user = $st->fetch();
    if (!$user) {
        jsonError('Foydalanuvchi topilmadi', 404);
    }

    $next = (int) $user['email_verified'] === 1 ? 0 : 1;
    $vStatus = $next === 1 ? 'verified' : 'none';
    $pdo->prepare('UPDATE users SET email_verified = :v, verification_status = :vs WHERE id = :id')
        ->execute([':v' => $next, ':vs' => $vStatus, ':id' => $targetId]);
    recordAdminAudit($pdo, $adminId, $next === 1 ? 'verify_user' : 'unverify_user', 'user', $targetId, [
        'username' => (string) $user['username'],
    ]);

    jsonResponse([
        'success'        => true,
        'user_id'        => $targetId,
        'email_verified' => $next === 1,
        'message'        => $next === 1 ? 'Tasdiq belgisi berildi' : 'Tasdiq belgisi olib tashlandi',
    ]);
}

function handleAdjustWallet(PDO $pdo, int $adminId, array $input): never
{
    $targetId   = (int) ($input['user_id'] ?? 0);
    $uzsDelta   = (int) ($input['uzs_delta'] ?? 0);
    $coinsDelta = (int) ($input['coins_delta'] ?? 0);
    $karmaDelta = (int) ($input['karma_delta'] ?? 0);
    $note       = trim((string) ($input['note'] ?? ''));

    if ($targetId <= 0) {
        jsonError('To\'g\'ri user_id kerak', 422);
    }
    if ($uzsDelta === 0 && $coinsDelta === 0 && $karmaDelta === 0) {
        jsonError('Kamida bitta o\'zgartirish qiymati kiriting', 422);
    }
    if (abs($uzsDelta) > 5000000 || abs($coinsDelta) > 50000 || abs($karmaDelta) > 5000) {
        jsonError('Bir martalik tuzatish limiti oshib ketdi', 422);
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id, username, wallet_balance_uzs, coins_balance, karma_points FROM users WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $targetId]);
        $u = $st->fetch();
        if (!$u) {
            $pdo->rollBack();
            jsonError('Foydalanuvchi topilmadi', 404);
        }

        $nextUzs   = max(0, (int) $u['wallet_balance_uzs'] + $uzsDelta);
        $nextCoins = max(0, (int) $u['coins_balance'] + $coinsDelta);
        $nextKarma = (int) $u['karma_points'] + $karmaDelta;

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = :w, coins_balance = :c, karma_points = :k WHERE id = :id')
            ->execute([
                ':w'  => $nextUzs,
                ':c'  => $nextCoins,
                ':k'  => $nextKarma,
                ':id' => $targetId,
            ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    recordAdminAudit($pdo, $adminId, 'adjust_wallet', 'user', $targetId, [
        'username'    => (string) $u['username'],
        'uzs_delta'   => $uzsDelta,
        'coins_delta' => $coinsDelta,
        'karma_delta' => $karmaDelta,
        'note'        => $note,
    ]);

    jsonResponse([
        'success'            => true,
        'user_id'            => $targetId,
        'wallet_balance_uzs' => $nextUzs,
        'coins_balance'      => $nextCoins,
        'karma_points'       => $nextKarma,
        'message'            => "@{$u['username']} balansi/karmasi yangilandi",
    ]);
}

function handleRevokeUserSessions(PDO $pdo, int $adminId, array $input): never
{
    $targetId = (int) ($input['user_id'] ?? 0);
    if ($targetId <= 0 || $targetId === $adminId) {
        jsonError('Boshqa foydalanuvchi ID sini kiriting', 422);
    }

    $del = $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :id');
    $del->execute([':id' => $targetId]);
    $count = $del->rowCount();

    recordAdminAudit($pdo, $adminId, 'revoke_sessions', 'user', $targetId, ['revoked_count' => $count]);
    jsonResponse(['success' => true, 'message' => "Faol seanslar uzildi ({$count} ta)"]);
}

function handleAdminSetPostStatus(PDO $pdo, int $adminId, array $input): never
{
    $postId = (int) ($input['post_id'] ?? 0);
    $status = strtolower(trim((string) ($input['status'] ?? '')));
    if ($postId <= 0 || !in_array($status, ['published', 'draft'], true)) {
        jsonError('To\'g\'ri post_id va status (published|draft) kerak', 422);
    }

    $upd = $pdo->prepare('UPDATE posts SET status = :st WHERE id = :id');
    $upd->execute([':st' => $status, ':id' => $postId]);
    recordAdminAudit($pdo, $adminId, 'set_post_status', 'post', $postId, ['status' => $status]);
    jsonResponse([
        'success' => true,
        'status'  => $status,
        'message' => $status === 'published' ? 'Post nashr holatiga o\'tkazildi' : 'Post yashirildi (qoralama)',
    ]);
}

function handleAdminDeletePost(PDO $pdo, int $adminId, array $input): never
{
    $postId = (int) ($input['post_id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id kerak', 422);
    }

    $stmt = $pdo->prepare('SELECT user_id, image_path, video_path, audio_path FROM posts WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $postId]);
    $row = $stmt->fetch();

    $mediaPaths = [];
    if ($row) {
        $pm = $pdo->prepare('SELECT file_path FROM post_media WHERE post_id = :pid');
        $pm->execute([':pid' => $postId]);
        $mediaPaths = $pm->fetchAll(PDO::FETCH_COLUMN);

        $pdo->prepare('DELETE FROM posts WHERE id = :id')->execute([':id' => $postId]);
        foreach (['image_path', 'video_path', 'audio_path'] as $col) {
            if (!empty($row[$col])) {
                deleteUploadedFile((string) $row[$col]);
            }
        }
        foreach ($mediaPaths as $mp) {
            deleteUploadedFile((string) $mp);
        }
    }

    recordAdminAudit($pdo, $adminId, 'delete_post', 'post', $postId, [
        'owner_id' => $row ? (int) $row['user_id'] : null,
    ]);
    jsonResponse(['success' => true, 'message' => 'Post moderator tomonidan o\'chirildi']);
}

function handleAdminDeleteComment(PDO $pdo, int $adminId, array $input): never
{
    $commentId = (int) ($input['comment_id'] ?? 0);
    if ($commentId <= 0) {
        jsonError('To\'g\'ri comment_id kerak', 422);
    }

    $pdo->prepare('DELETE FROM comments WHERE id = :id')->execute([':id' => $commentId]);
    recordAdminAudit($pdo, $adminId, 'delete_comment', 'comment', $commentId);
    jsonResponse(['success' => true, 'message' => 'Izoh moderator tomonidan o\'chirildi']);
}

function handleAdminDeleteStory(PDO $pdo, int $adminId, array $input): never
{
    $storyId = (int) ($input['story_id'] ?? 0);
    if ($storyId <= 0) {
        jsonError('To\'g\'ri story_id kerak', 422);
    }

    $st = $pdo->prepare('SELECT image_path FROM stories WHERE id = :id LIMIT 1');
    $st->execute([':id' => $storyId]);
    $row = $st->fetch();
    if ($row) {
        $pdo->prepare('DELETE FROM stories WHERE id = :id')->execute([':id' => $storyId]);
        if (!empty($row['image_path'])) {
            deleteUploadedFile((string) $row['image_path']);
        }
    }

    recordAdminAudit($pdo, $adminId, 'delete_story', 'story', $storyId);
    jsonResponse(['success' => true, 'message' => 'Story o\'chirildi']);
}

function handleAdminEndStream(PDO $pdo, int $adminId, array $input): never
{
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('To\'g\'ri stream_id kerak', 422);
    }

    $pdo->prepare(
        "UPDATE live_streams
         SET status = 'ended',
             ended_at = NOW(),
             pvp_status = CASE WHEN pvp_status IN ('waiting', 'active') THEN 'finished' ELSE pvp_status END
         WHERE id = :id"
    )->execute([':id' => $streamId]);

    recordAdminAudit($pdo, $adminId, 'end_stream', 'live_stream', $streamId);
    jsonResponse(['success' => true, 'message' => 'Jonli efir administrator tomonidan yakunlandi']);
}

function handleAdminEndSpace(PDO $pdo, int $adminId, array $input): never
{
    $spaceId = (int) ($input['space_id'] ?? 0);
    if ($spaceId <= 0) {
        jsonError('To\'g\'ri space_id kerak', 422);
    }

    $pdo->prepare("UPDATE audio_spaces SET status = 'ended', ended_at = NOW() WHERE id = :id")
        ->execute([':id' => $spaceId]);

    recordAdminAudit($pdo, $adminId, 'end_space', 'audio_space', $spaceId);
    jsonResponse(['success' => true, 'message' => 'Audio xona yopildi']);
}

function handleAdminDeleteClub(PDO $pdo, int $adminId, array $input): never
{
    $clubId = (int) ($input['club_id'] ?? 0);
    if ($clubId <= 0) {
        jsonError('To\'g\'ri club_id kerak', 422);
    }

    $pdo->prepare('DELETE FROM communities WHERE id = :id')->execute([':id' => $clubId]);
    recordAdminAudit($pdo, $adminId, 'delete_club', 'community', $clubId);
    jsonResponse(['success' => true, 'message' => 'Klub o\'chirildi']);
}

function handleAdminDeleteGroup(PDO $pdo, int $adminId, array $input): never
{
    $groupId = (int) ($input['group_id'] ?? 0);
    if ($groupId <= 0) {
        jsonError('To\'g\'ri group_id kerak', 422);
    }

    $mStmt = $pdo->prepare('SELECT image_path, audio_path, file_path FROM chat_group_messages WHERE group_id = :gid');
    $mStmt->execute([':gid' => $groupId]);
    $mediaRows = $mStmt->fetchAll();

    $gAvSt = $pdo->prepare('SELECT avatar_path FROM chat_groups WHERE id = :id LIMIT 1');
    $gAvSt->execute([':id' => $groupId]);
    $gAvPath = $gAvSt->fetchColumn();

    $pdo->prepare('DELETE FROM chat_groups WHERE id = :id')->execute([':id' => $groupId]);
    if ($gAvPath) deleteUploadedFile((string) $gAvPath);
    foreach ($mediaRows as $mr) {
        if (!empty($mr['image_path'])) deleteUploadedFile((string) $mr['image_path']);
        if (!empty($mr['audio_path'])) deleteUploadedFile((string) $mr['audio_path']);
        if (!empty($mr['file_path'])) deleteUploadedFile((string) $mr['file_path']);
    }

    recordAdminAudit($pdo, $adminId, 'delete_group', 'chat_group', $groupId);
    jsonResponse(['success' => true, 'message' => 'Guruh/Kanal o\'chirildi']);
}

function handleAdminToggleGroupFlag(PDO $pdo, int $adminId, array $input, string $column): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo, $adminId, $input, $column): void {
        if (!in_array($column, ['is_verified', 'is_frozen'], true)) {
            jsonError('Noto\'g\'ri ustun', 400);
        }
        $groupId = (int) ($input['group_id'] ?? 0);
        if ($groupId <= 0) jsonError('group_id kerak', 422);

        $st = $pdo->prepare("SELECT id, name, {$column} FROM chat_groups WHERE id = :id LIMIT 1");
        $st->execute([':id' => $groupId]);
        $g = $st->fetch();
        if (!$g) jsonError('Guruh/kanal topilmadi', 404);

        $next = ((int) ($g[$column] ?? 0) === 1) ? 0 : 1;
        $pdo->prepare("UPDATE chat_groups SET {$column} = :v WHERE id = :id")->execute([':v' => $next, ':id' => $groupId]);
        recordAdminAudit($pdo, $adminId, 'group_' . $column . '_' . $next, 'chat_group', $groupId, ['name' => (string) $g['name']]);

        $msg = $column === 'is_verified'
            ? ($next === 1 ? '✓ Guruh/kanal tasdiqlandi!' : 'Tasdiq belgisi olindi')
            : ($next === 1 ? '🔒 Guruh/kanal vaqtincha muzlatildi' : '🔓 Guruh/kanal muzlatishdan chiqarildi');
        jsonResponse(['success' => true, $column => $next === 1, 'message' => $msg]);
    }, 'AdminGroupFlag');
}

function handleAdminListGroupMessages(PDO $pdo): never
{
    $groupId = (int) ($_GET['group_id'] ?? 0);
    if ($groupId <= 0) jsonError('group_id kerak', 422);

    $st = $pdo->prepare(
        'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.file_name, gm.is_pinned, gm.created_at
         FROM chat_group_messages gm
         INNER JOIN users u ON u.id = gm.sender_id
         WHERE gm.group_id = :gid
         ORDER BY gm.id DESC LIMIT 50'
    );
    $st->execute([':gid' => $groupId]);
    $messages = array_map(static fn (array $r): array => [
        'id'         => (int) $r['id'],
        'sender_id'  => (int) $r['sender_id'],
        'username'   => (string) $r['username'],
        'content'    => (string) $r['content'],
        'file_name'  => $r['file_name'] !== null ? (string) $r['file_name'] : null,
        'is_pinned'  => (bool) ((int) $r['is_pinned']),
        'created_at' => (string) $r['created_at'],
    ], $st->fetchAll());

    jsonResponse(['success' => true, 'messages' => $messages]);
}

function handleAdminDeleteGroupMessage(PDO $pdo, int $adminId, array $input): never
{
    $msgId = (int) ($input['message_id'] ?? 0);
    if ($msgId <= 0) jsonError('message_id kerak', 422);

    $st = $pdo->prepare('SELECT id, group_id, image_path, audio_path, file_path FROM chat_group_messages WHERE id = :id LIMIT 1');
    $st->execute([':id' => $msgId]);
    $m = $st->fetch();
    if (!$m) jsonError('Xabar topilmadi', 404);

    $pdo->prepare('DELETE FROM chat_group_messages WHERE id = :id')->execute([':id' => $msgId]);
    deleteUploadedFile($m['image_path'] ?? null);
    deleteUploadedFile($m['audio_path'] ?? null);
    deleteUploadedFile($m['file_path'] ?? null);
    recordAdminAudit($pdo, $adminId, 'delete_group_message', 'chat_group_message', $msgId, ['group_id' => (int) $m['group_id']]);

    jsonResponse(['success' => true, 'message' => 'Xabar admin tomonidan o\'chirildi']);
}

function handleAdminCreateOfficialGroup(PDO $pdo, int $adminId, array $input): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo, $adminId, $input): void {
        $name = trim((string) ($input['name'] ?? ''));
        $desc = trim((string) ($input['description'] ?? ''));
        $kind = strtolower(trim((string) ($input['kind'] ?? 'channel')));
        if (!in_array($kind, ['group', 'channel'], true)) $kind = 'channel';
        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
            jsonError('Nomi 2-80 belgi bo\'lishi kerak', 422);
        }

        $token = strtoupper(bin2hex(random_bytes(5)));
        $pdo->beginTransaction();
        $pdo->prepare(
            'INSERT INTO chat_groups (owner_id, name, description, kind, invite_token, is_verified)
             VALUES (:oid, :n, :d, :k, :tok, 1)'
        )->execute([
            ':oid' => $adminId,
            ':n'   => $name,
            ':d'   => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null,
            ':k'   => $kind,
            ':tok' => $token,
        ]);
        $gid = (int) $pdo->lastInsertId();
        $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'owner')")
            ->execute([':gid' => $gid, ':uid' => $adminId]);
        $pdo->commit();

        recordAdminAudit($pdo, $adminId, 'create_official_group', 'chat_group', $gid, ['name' => $name, 'kind' => $kind]);
        jsonResponse([
            'success'      => true,
            'group_id'     => $gid,
            'invite_token' => $token,
            'message'      => "✓ Rasmiy " . ($kind === 'channel' ? 'kanal' : 'guruh') . " yaratildi!",
        ], 201);
    }, 'AdminCreateGroup');
}

function handleAdminGroupOverview(PDO $pdo): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo): void {
        $groupId = (int) ($_GET['group_id'] ?? 0);
        if ($groupId <= 0) jsonError('group_id kerak', 422);

        $gSt = $pdo->prepare(
            'SELECT g.*, u.username AS owner_username
             FROM chat_groups g
             INNER JOIN users u ON u.id = g.owner_id
             WHERE g.id = :id LIMIT 1'
        );
        $gSt->execute([':id' => $groupId]);
        $g = $gSt->fetch();
        if (!$g) jsonError('Guruh/kanal topilmadi', 404);

        $memSt = $pdo->prepare(
            "SELECT m.user_id, m.role, m.muted_until, m.joined_at, u.username, u.email_verified
             FROM chat_group_members m INNER JOIN users u ON u.id = m.user_id
             WHERE m.group_id = :gid ORDER BY FIELD(m.role,'owner','admin','member'), m.joined_at ASC LIMIT 80"
        );
        $memSt->execute([':gid' => $groupId]);

        $banSt = $pdo->prepare(
            'SELECT b.user_id, b.reason, b.created_at, u.username
             FROM chat_group_bans b INNER JOIN users u ON u.id = b.user_id
             WHERE b.group_id = :gid ORDER BY b.created_at DESC LIMIT 50'
        );
        $banSt->execute([':gid' => $groupId]);

        $logSt = $pdo->prepare(
            'SELECT l.id, l.action_type, l.details, l.created_at, a.username AS actor_username, tu.username AS target_username
             FROM chat_group_logs l
             INNER JOIN users a ON a.id = l.actor_id
             LEFT JOIN users tu ON tu.id = l.target_user_id
             WHERE l.group_id = :gid ORDER BY l.id DESC LIMIT 40'
        );
        $logSt->execute([':gid' => $groupId]);

        $msgSt = $pdo->prepare(
            'SELECT gm.id, gm.sender_id, u.username, gm.content, gm.file_name, gm.views_count, gm.is_pinned, gm.created_at
             FROM chat_group_messages gm INNER JOIN users u ON u.id = gm.sender_id
             WHERE gm.group_id = :gid ORDER BY gm.id DESC LIMIT 50'
        );
        $msgSt->execute([':gid' => $groupId]);

        jsonResponse([
            'success' => true,
            'group'   => [
                'id'             => (int) $g['id'],
                'owner_id'       => (int) $g['owner_id'],
                'owner_username' => (string) $g['owner_username'],
                'name'           => (string) $g['name'],
                'description'    => $g['description'] !== null ? (string) $g['description'] : '',
                'kind'           => (string) $g['kind'],
                'invite_token'   => $g['invite_token'] !== null ? (string) $g['invite_token'] : null,
                'is_verified'    => (bool) ((int) ($g['is_verified'] ?? 0)),
                'is_frozen'      => (bool) ((int) ($g['is_frozen'] ?? 0)),
                'is_private'     => (bool) ((int) ($g['is_private'] ?? 0)),
                'slow_mode_sec'  => (int) ($g['slow_mode_sec'] ?? 0),
                'rules_text'     => ($g['rules_text'] ?? null) !== null ? (string) $g['rules_text'] : '',
                'banned_words'   => ($g['banned_words'] ?? null) !== null ? (string) $g['banned_words'] : '',
                'avatar_path'    => ($g['avatar_path'] ?? null) !== null ? (string) $g['avatar_path'] : null,
                'created_at'     => (string) $g['created_at'],
            ],
            'members'  => array_map(static fn (array $r): array => [
                'user_id'     => (int) $r['user_id'],
                'username'    => (string) $r['username'],
                'role'        => (string) $r['role'],
                'muted_until' => ($r['muted_until'] ?? null) !== null ? (string) $r['muted_until'] : null,
                'joined_at'   => (string) $r['joined_at'],
            ], $memSt->fetchAll()),
            'bans'     => array_map(static fn (array $r): array => [
                'user_id'    => (int) $r['user_id'],
                'username'   => (string) $r['username'],
                'reason'     => ($r['reason'] ?? null) !== null ? (string) $r['reason'] : null,
                'created_at' => (string) $r['created_at'],
            ], $banSt->fetchAll()),
            'logs'     => array_map(static fn (array $r): array => [
                'id'              => (int) $r['id'],
                'action_type'     => (string) $r['action_type'],
                'actor_username'  => (string) $r['actor_username'],
                'target_username' => ($r['target_username'] ?? null) !== null ? (string) $r['target_username'] : null,
                'details'         => ($r['details'] ?? null) !== null ? (string) $r['details'] : null,
                'created_at'      => (string) $r['created_at'],
            ], $logSt->fetchAll()),
            'messages' => array_map(static fn (array $r): array => [
                'id'          => (int) $r['id'],
                'sender_id'   => (int) $r['sender_id'],
                'username'    => (string) $r['username'],
                'content'     => (string) $r['content'],
                'file_name'   => $r['file_name'] !== null ? (string) $r['file_name'] : null,
                'views_count' => (int) ($r['views_count'] ?? 0),
                'is_pinned'   => (bool) ((int) $r['is_pinned']),
                'created_at'  => (string) $r['created_at'],
            ], $msgSt->fetchAll()),
        ]);
    }, 'AdminGroupOverview');
}

function handleAdminUpdateGroupSettings(PDO $pdo, int $adminId, array $input): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo, $adminId, $input): void {
        $groupId = (int) ($input['group_id'] ?? 0);
        if ($groupId <= 0) jsonError('group_id kerak', 422);

        $st = $pdo->prepare('SELECT * FROM chat_groups WHERE id = :id LIMIT 1');
        $st->execute([':id' => $groupId]);
        $g = $st->fetch();
        if (!$g) jsonError('Guruh/kanal topilmadi', 404);

        $name       = trim((string) ($input['name'] ?? $g['name']));
        $desc       = array_key_exists('description', $input) ? trim((string) ($input['description'] ?? '')) : (string) ($g['description'] ?? '');
        $kind       = in_array(($input['kind'] ?? $g['kind']), ['group', 'channel'], true) ? (string) ($input['kind'] ?? $g['kind']) : (string) $g['kind'];
        $isVerified = array_key_exists('is_verified', $input) ? (!empty($input['is_verified']) ? 1 : 0) : (int) ($g['is_verified'] ?? 0);
        $isFrozen   = array_key_exists('is_frozen', $input) ? (!empty($input['is_frozen']) ? 1 : 0) : (int) ($g['is_frozen'] ?? 0);
        $isPrivate  = array_key_exists('is_private', $input) ? (!empty($input['is_private']) ? 1 : 0) : (int) ($g['is_private'] ?? 0);
        $slowMode   = array_key_exists('slow_mode_sec', $input) ? max(0, min(3600, (int) $input['slow_mode_sec'])) : (int) ($g['slow_mode_sec'] ?? 0);
        $rulesText  = array_key_exists('rules_text', $input) ? mb_substr(trim((string) ($input['rules_text'] ?? '')), 0, 1500, 'UTF-8') : (string) ($g['rules_text'] ?? '');
        $bannedW    = array_key_exists('banned_words', $input) ? mb_substr(trim((string) ($input['banned_words'] ?? '')), 0, 480, 'UTF-8') : (string) ($g['banned_words'] ?? '');

        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 80) {
            jsonError('Nomi 2-80 belgi bo\'lishi kerak', 422);
        }

        $newOwnerId = (int) $g['owner_id'];
        $transferUser = ltrim(trim((string) ($input['transfer_owner_username'] ?? '')), '@');
        if ($transferUser !== '') {
            $uSt = $pdo->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
            $uSt->execute([':u' => $transferUser]);
            $foundId = (int) ($uSt->fetchColumn() ?: 0);
            if ($foundId <= 0) jsonError("@{$transferUser} topilmadi", 404);
            $newOwnerId = $foundId;
        }

        $pdo->beginTransaction();
        $pdo->prepare(
            'UPDATE chat_groups
             SET owner_id = :oid, name = :n, description = :d, kind = :k,
                 is_verified = :iv, is_frozen = :ifz, is_private = :ipr,
                 slow_mode_sec = :sm, rules_text = :rt, banned_words = :bw
             WHERE id = :id'
        )->execute([
            ':oid' => $newOwnerId,
            ':n'   => $name,
            ':d'   => $desc !== '' ? mb_substr($desc, 0, 250, 'UTF-8') : null,
            ':k'   => $kind,
            ':iv'  => $isVerified,
            ':ifz' => $isFrozen,
            ':ipr' => $isPrivate,
            ':sm'  => $slowMode,
            ':rt'  => $rulesText !== '' ? $rulesText : null,
            ':bw'  => $bannedW !== '' ? $bannedW : null,
            ':id'  => $groupId,
        ]);

        if ($newOwnerId !== (int) $g['owner_id']) {
            $pdo->prepare("UPDATE chat_group_members SET role = 'admin' WHERE group_id = :gid AND user_id = :old AND role = 'owner'")
                ->execute([':gid' => $groupId, ':old' => (int) $g['owner_id']]);
            $pdo->prepare("INSERT INTO chat_group_members (group_id, user_id, role) VALUES (:gid, :uid, 'owner') ON DUPLICATE KEY UPDATE role = 'owner'")
                ->execute([':gid' => $groupId, ':uid' => $newOwnerId]);
        }
        $pdo->prepare("INSERT INTO chat_group_logs (group_id, actor_id, action_type, details) VALUES (:gid, :aid, 'platform_admin_update', :det)")
            ->execute([':gid' => $groupId, ':aid' => $adminId, ':det' => "Sozlamalar platforma administratori tomonidan yangilandi"]);
        $pdo->commit();

        recordAdminAudit($pdo, $adminId, 'update_group_settings', 'chat_group', $groupId, ['name' => $name, 'new_owner_id' => $newOwnerId]);
        jsonResponse(['success' => true, 'message' => 'Guruh/kanal admin sozlamalari saqlandi!']);
    }, 'AdminUpdateGroupSettings');
}

function handleAdminApprovePayment(PDO $pdo, int $adminId, array $input): never
{
    $txId = (int) ($input['transaction_id'] ?? 0);
    if ($txId <= 0) {
        jsonError('To\'g\'ri transaction_id kerak', 422);
    }

    try {
        $done = fulfillPaidTransaction($pdo, $txId, 'ADMIN_MANUAL_' . $txId);
    } catch (RuntimeException $e) {
        jsonError($e->getMessage(), 422);
    }

    recordAdminAudit($pdo, $adminId, 'approve_payment', 'payment_transaction', $txId, [
        'order_code' => (string) ($done['order_code'] ?? ''),
        'amount_uzs' => (int) ($done['amount_uzs'] ?? 0),
    ]);
    jsonResponse(['success' => true, 'message' => 'To\'lov qo\'lda tasdiqlandi va balans/donat o\'tkazildi']);
}

function handleAdminCancelPayment(PDO $pdo, int $adminId, array $input): never
{
    $txId = (int) ($input['transaction_id'] ?? 0);
    if ($txId <= 0) {
        jsonError('To\'g\'ri transaction_id kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, order_code, status FROM payment_transactions WHERE id = :id LIMIT 1');
    $st->execute([':id' => $txId]);
    $tx = $st->fetch();
    if (!$tx) {
        jsonError('Tranzaksiya topilmadi', 404);
    }
    if (!in_array((string) $tx['status'], ['pending', 'prepared'], true)) {
        jsonError('Faqat kutilayotgan (pending/prepared) tranzaksiyani bekor qilish mumkin', 422);
    }

    $cancelMs = (int) round(microtime(true) * 1000);
    $pdo->prepare(
        "UPDATE payment_transactions
         SET status = 'cancelled', provider_state = -1, provider_cancel_time = :ct, cancel_reason = 99, updated_at = NOW()
         WHERE id = :id AND status IN ('pending', 'prepared')"
    )->execute([':ct' => $cancelMs, ':id' => $txId]);

    recordAdminAudit($pdo, $adminId, 'cancel_payment', 'payment_transaction', $txId, [
        'order_code' => (string) $tx['order_code'],
    ]);
    jsonResponse(['success' => true, 'message' => 'Kutilayotgan to\'lov bekor qilindi']);
}

function upsertSiteSetting(PDO $pdo, string $key, string $value, int $adminId): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO site_settings (setting_key, setting_value, updated_by)
         VALUES (:k, :v, :aid)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
    );
    $stmt->execute([':k' => $key, ':v' => $value, ':aid' => $adminId]);
}

function handleAdminSaveSettings(PDO $pdo, int $adminId, array $input): never
{
    $regOn     = !empty($input['registration_enabled']) ? '1' : '0';
    $donOn     = !empty($input['donations_enabled']) ? '1' : '0';
    $liveOn    = !empty($input['live_enabled']) ? '1' : '0';
    $maintOn   = !empty($input['maintenance_mode']) ? '1' : '0';
    $phoneMode = strtolower(trim((string) ($input['phone_auth_mode'] ?? 'direct')));
    if (!in_array($phoneMode, ['direct', 'otp'], true)) {
        $phoneMode = 'direct';
    }
    $banner = trim((string) ($input['site_announcement'] ?? ''));
    if (mb_strlen($banner, 'UTF-8') > 300) {
        jsonError('E\'lon matni 300 belgidan oshmasligi kerak', 422);
    }
    $bannedWords = trim((string) ($input['banned_words'] ?? ''));
    if (mb_strlen($bannedWords, 'UTF-8') > 1500) {
        jsonError('Taqiqlangan so\'zlar ro\'yxati 1500 belgidan oshmasligi kerak', 422);
    }

    upsertSiteSetting($pdo, 'registration_enabled', $regOn, $adminId);
    upsertSiteSetting($pdo, 'donations_enabled', $donOn, $adminId);
    upsertSiteSetting($pdo, 'live_enabled', $liveOn, $adminId);
    upsertSiteSetting($pdo, 'maintenance_mode', $maintOn, $adminId);
    upsertSiteSetting($pdo, 'phone_auth_mode', $phoneMode, $adminId);
    upsertSiteSetting($pdo, 'site_announcement', $banner, $adminId);
    upsertSiteSetting($pdo, 'banned_words', $bannedWords, $adminId);

    recordAdminAudit($pdo, $adminId, 'save_settings', 'site_settings', 0, [
        'registration_enabled' => $regOn === '1',
        'donations_enabled'    => $donOn === '1',
        'live_enabled'         => $liveOn === '1',
        'maintenance_mode'     => $maintOn === '1',
        'phone_auth_mode'      => $phoneMode,
        'site_announcement'    => $banner,
    ]);

    jsonResponse([
        'success'    => true,
        'settings'   => getSiteSettings($pdo),
        'site_flags' => getSiteFeatureFlagsMap($pdo),
        'message'    => 'Tizim sozlamalari saqlandi',
    ]);
}

function handleAdminSaveFeatureFlags(PDO $pdo, int $adminId, array $input): never
{
    $defs  = getFeatureFlagDefinitions();
    $flags = $input['flags'] ?? [];
    if (!is_array($flags) || empty($flags)) {
        jsonError('Kamida bitta funksiya holati ko\'rsatilishi kerak', 422);
    }

    $changed = [];
    foreach ($flags as $key => $val) {
        $k = trim((string) $key);
        if (!isset($defs[$k])) {
            continue;
        }
        $v = !empty($val) && $val !== '0' && $val !== 'false' ? '1' : '0';
        upsertSiteSetting($pdo, $k, $v, $adminId);
        $changed[$k] = ($v === '1');
    }

    if (empty($changed)) {
        jsonError('To\'g\'ri funksiya kalitlari topilmadi', 422);
    }

    recordAdminAudit($pdo, $adminId, 'save_feature_flags', 'site_settings', 0, $changed);

    jsonResponse([
        'success'             => true,
        'settings'            => getSiteSettings($pdo),
        'site_flags'          => getSiteFeatureFlagsMap($pdo),
        'feature_definitions' => $defs,
        'message'             => count($changed) === 1 ? 'Funksiya holati yangilandi' : 'Barcha funksiyalar holati saqlandi',
    ]);
}

function handleAdminBroadcastNotification(PDO $pdo, int $adminId, array $input): never
{
    $message        = trim((string) ($input['message'] ?? ''));
    $setBanner      = !empty($input['set_banner']);
    $targetUsername = ltrim(trim((string) ($input['target_username'] ?? '')), '@');

    $len = mb_strlen($message, 'UTF-8');
    if ($len < 3 || $len > 300) {
        jsonError('Xabar 3-300 belgi bo\'lishi kerak', 422);
    }

    $sent = 0;
    if ($targetUsername !== '') {
        $uSt = $pdo->prepare('SELECT id, username FROM users WHERE username = :u AND is_banned = 0 LIMIT 1');
        $uSt->execute([':u' => $targetUsername]);
        $targetUser = $uSt->fetch();
        if (!$targetUser) {
            jsonError("@{$targetUsername} foydalanuvchisi topilmadi", 404);
        }
        $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, post_id) VALUES (:uid, :aid, 'system', NULL)")
            ->execute([':uid' => (int) $targetUser['id'], ':aid' => $adminId]);
        $sent = 1;
    } else {
        if ($setBanner) {
            upsertSiteSetting($pdo, 'site_announcement', $message, $adminId);
        }

        $uids = $pdo->query('SELECT id FROM users WHERE is_banned = 0 ORDER BY id DESC LIMIT 1000')->fetchAll(PDO::FETCH_COLUMN);
        $ins  = $pdo->prepare("INSERT INTO notifications (user_id, actor_id, type, post_id) VALUES (:uid, :aid, 'system', NULL)");
        foreach ($uids as $uid) {
            $uidInt = (int) $uid;
            if ($uidInt > 0 && $uidInt !== $adminId) {
                $ins->execute([':uid' => $uidInt, ':aid' => $adminId]);
                $sent++;
            }
        }
    }

    recordAdminAudit($pdo, $adminId, 'broadcast_notification', 'system', 0, [
        'message'         => $message,
        'set_banner'      => $setBanner && $targetUsername === '',
        'target_username' => $targetUsername !== '' ? $targetUsername : 'all',
        'sent_count'      => $sent,
    ]);

    jsonResponse([
        'success'    => true,
        'sent_count' => $sent,
        'message'    => $targetUsername !== ''
            ? "Xabar @{$targetUsername} ga yuborildi"
            : "Rasmiy xabar {$sent} ta foydalanuvchiga yuborildi",
    ]);
}

function handleAdminCleanupSystem(PDO $pdo, int $adminId): never
{
    $tokDel = $pdo->exec('DELETE FROM user_tokens WHERE expires_at <= NOW()');
    $otpDel = $pdo->exec('DELETE FROM sms_otp_codes WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    $stDel  = $pdo->exec('DELETE FROM stories WHERE expires_at < DATE_SUB(NOW(), INTERVAL 7 DAY)');
    $rlDel  = $pdo->exec('DELETE FROM rate_limits WHERE reset_at < NOW()');

    $summary = [
        'tokens_purged'      => (int) $tokDel,
        'otps_purged'        => (int) $otpDel,
        'stories_purged'     => (int) $stDel,
        'rate_limits_purged' => (int) $rlDel,
    ];
    recordAdminAudit($pdo, $adminId, 'cleanup_system', 'system', 0, $summary);

    jsonResponse([
        'success' => true,
        'cleaned' => $summary,
        'message' => "Tozalandi: {$summary['tokens_purged']} seans, {$summary['otps_purged']} OTP, {$summary['stories_purged']} eski story",
    ]);
}

function handleAdminListPromos(PDO $pdo): never
{
    $stmt = $pdo->query(
        'SELECT p.*, u.username AS creator_username
         FROM promo_codes p
         LEFT JOIN users u ON u.id = p.created_by
         ORDER BY p.id DESC
         LIMIT 60'
    );
    $promos = array_map(static fn (array $r): array => [
        'id'               => (int) $r['id'],
        'code'             => (string) $r['code'],
        'reward_uzs'       => (int) $r['reward_uzs'],
        'reward_coins'     => (int) $r['reward_coins'],
        'max_uses'         => (int) $r['max_uses'],
        'used_count'       => (int) $r['used_count'],
        'is_active'        => (bool) ((int) $r['is_active']),
        'note'             => $r['note'] !== null ? (string) $r['note'] : '',
        'expires_at'       => $r['expires_at'] !== null ? (string) $r['expires_at'] : null,
        'creator_username' => $r['creator_username'] !== null ? (string) $r['creator_username'] : null,
        'created_at'       => (string) $r['created_at'],
    ], $stmt->fetchAll());

    jsonResponse([
        'success'      => true,
        'promos'       => $promos,
        'donate_gifts' => getDonateGiftCatalog($pdo, true),
        'live_gifts'   => getLiveGiftCatalog($pdo, true),
    ]);
}

function handleAdminCreatePromo(PDO $pdo, int $adminId, array $input): never
{
    $code        = strtoupper(trim((string) ($input['code'] ?? '')));
    $rewardUzs   = max(0, min(5000000, (int) ($input['reward_uzs'] ?? 0)));
    $rewardCoins = max(0, min(50000, (int) ($input['reward_coins'] ?? 0)));
    $maxUses     = max(1, min(100000, (int) ($input['max_uses'] ?? 100)));
    $daysValid   = max(0, min(365, (int) ($input['days_valid'] ?? 30)));
    $note        = trim((string) ($input['note'] ?? ''));

    if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
        jsonError('Promo kod 3-32 belgi (A-Z, 0-9, -, _) bo\'lishi kerak', 422);
    }
    if ($rewardUzs === 0 && $rewardCoins === 0) {
        jsonError('Kamida UZS yoki Tanga (Coins) mukofotini kiriting', 422);
    }

    $chk = $pdo->prepare('SELECT id FROM promo_codes WHERE code = :c LIMIT 1');
    $chk->execute([':c' => $code]);
    if ($chk->fetch()) {
        jsonError('Bu promo kod allaqachon mavjud', 409);
    }

    $expiresAt = $daysValid > 0 ? gmdate('Y-m-d H:i:s', time() + $daysValid * 86400) : null;
    $ins = $pdo->prepare(
        'INSERT INTO promo_codes (code, reward_uzs, reward_coins, max_uses, note, expires_at, created_by)
         VALUES (:c, :u, :co, :m, :n, :exp, :aid)'
    );
    $ins->execute([
        ':c'   => $code,
        ':u'   => $rewardUzs,
        ':co'  => $rewardCoins,
        ':m'   => $maxUses,
        ':n'   => $note !== '' ? mb_substr($note, 0, 120, 'UTF-8') : null,
        ':exp' => $expiresAt,
        ':aid' => $adminId,
    ]);
    $promoId = (int) $pdo->lastInsertId();

    recordAdminAudit($pdo, $adminId, 'create_promo', 'promo_code', $promoId, [
        'code'         => $code,
        'reward_uzs'   => $rewardUzs,
        'reward_coins' => $rewardCoins,
        'max_uses'     => $maxUses,
    ]);

    jsonResponse([
        'success'  => true,
        'promo_id' => $promoId,
        'message'  => "Promo kod {$code} yaratildi!",
    ], 201);
}

function handleAdminTogglePromo(PDO $pdo, int $adminId, array $input): never
{
    $promoId = (int) ($input['promo_id'] ?? 0);
    if ($promoId <= 0) {
        jsonError('To\'g\'ri promo_id kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, code, is_active FROM promo_codes WHERE id = :id LIMIT 1');
    $st->execute([':id' => $promoId]);
    $p = $st->fetch();
    if (!$p) {
        jsonError('Promo kod topilmadi', 404);
    }

    $next = (int) $p['is_active'] === 1 ? 0 : 1;
    $pdo->prepare('UPDATE promo_codes SET is_active = :a WHERE id = :id')->execute([':a' => $next, ':id' => $promoId]);

    recordAdminAudit($pdo, $adminId, 'toggle_promo', 'promo_code', $promoId, [
        'code'      => (string) $p['code'],
        'is_active' => $next === 1,
    ]);
    jsonResponse([
        'success'   => true,
        'is_active' => $next === 1,
        'message'   => $next === 1 ? "{$p['code']} faollashtirildi" : "{$p['code']} to'xtatildi",
    ]);
}

function handleAdminDeletePromo(PDO $pdo, int $adminId, array $input): never
{
    $promoId = (int) ($input['promo_id'] ?? 0);
    if ($promoId <= 0) {
        jsonError('To\'g\'ri promo_id kerak', 422);
    }
    $pdo->prepare('DELETE FROM promo_codes WHERE id = :id')->execute([':id' => $promoId]);
    recordAdminAudit($pdo, $adminId, 'delete_promo', 'promo_code', $promoId);
    jsonResponse(['success' => true, 'message' => 'Promo kod o\'chirildi']);
}

function handleAdminSaveGiftConfig(PDO $pdo, int $adminId, array $input): never
{
    $code = strtolower(trim((string) ($input['code'] ?? '')));
    if (!findDonateGiftByCode($code, $pdo, false) && !findLiveGiftByCode($code, $pdo, false)) {
        jsonError('Noma\'lum gift kodi', 422);
    }

    $ov = getGiftOverridesMap($pdo);
    $entry = is_array($ov[$code] ?? null) ? $ov[$code] : [];

    if (array_key_exists('donate_uzs', $input)) {
        $entry['donate_uzs'] = max(500, min(5000000, (int) $input['donate_uzs']));
    }
    if (array_key_exists('coins', $input)) {
        $entry['coins'] = max(1, min(50000, (int) $input['coins']));
    }
    if (array_key_exists('enabled', $input)) {
        $entry['enabled'] = (bool) $input['enabled'];
    }

    $ov[$code] = $entry;
    $json = json_encode($ov, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    upsertSiteSetting($pdo, 'gift_overrides_json', $json ?: '{}', $adminId);

    recordAdminAudit($pdo, $adminId, 'save_gift_config', 'gift_catalog', 0, [
        'code'  => $code,
        'entry' => $entry,
    ]);

    jsonResponse([
        'success'      => true,
        'message'      => "Sovg'a ({$code}) sozlamasi saqlandi",
        'donate_gifts' => getDonateGiftCatalog($pdo, true),
        'live_gifts'   => getLiveGiftCatalog($pdo, true),
    ]);
}

function handleAdminGlobalSearch(PDO $pdo): never
{
    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q, 'UTF-8') < 2) {
        jsonError('Kamida 2 ta belgi kiriting', 422);
    }
    $pat = '%' . escapeLike(ltrim($q, '@')) . '%';

    $uSt = $pdo->prepare(
        'SELECT id, username, role, is_banned, wallet_balance_uzs FROM users
         WHERE username LIKE :q1 OR COALESCE(email, "") LIKE :q2 OR COALESCE(phone, "") LIKE :q3
         ORDER BY id DESC LIMIT 6'
    );
    $uSt->execute([':q1' => $pat, ':q2' => $pat, ':q3' => $pat]);

    $pSt = $pdo->prepare(
        'SELECT p.id, p.user_id, u.username, LEFT(p.content, 100) AS content, p.status
         FROM posts p INNER JOIN users u ON u.id = p.user_id
         WHERE p.content LIKE :q1 OR u.username LIKE :q2
         ORDER BY p.id DESC LIMIT 6'
    );
    $pSt->execute([':q1' => $pat, ':q2' => $pat]);

    $tSt = $pdo->prepare(
        'SELECT pt.id, pt.order_code, pt.provider, pt.amount_uzs, pt.status, u.username
         FROM payment_transactions pt INNER JOIN users u ON u.id = pt.user_id
         WHERE pt.order_code LIKE :q1 OR u.username LIKE :q2
         ORDER BY pt.id DESC LIMIT 6'
    );
    $tSt->execute([':q1' => $pat, ':q2' => $pat]);

    $prSt = $pdo->prepare(
        'SELECT id, code, reward_uzs, reward_coins, used_count, max_uses, is_active
         FROM promo_codes WHERE code LIKE :q1 ORDER BY id DESC LIMIT 5'
    );
    $prSt->execute([':q1' => $pat]);

    jsonResponse([
        'success' => true,
        'users'   => $uSt->fetchAll(),
        'posts'   => $pSt->fetchAll(),
        'orders'  => $tSt->fetchAll(),
        'promos'  => $prSt->fetchAll(),
    ]);
}

function handleAdminSpamScan(PDO $pdo): never
{
    $raw   = trim(getSiteSetting($pdo, 'banned_words', ''));
    $words = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/u', $raw) ?: []), static fn ($w) => mb_strlen($w, 'UTF-8') >= 2));

    if (empty($words)) {
        jsonResponse([
            'success' => true,
            'words'   => [],
            'matches' => [],
            'message' => 'Taqiqlangan so\'zlar ro\'yxati bo\'sh. Avval Tizim & Audit bo\'limidan kiriting.',
        ]);
    }

    $matches = [];
    $posts   = $pdo->query(
        'SELECT p.id, p.user_id, u.username, p.content, p.created_at
         FROM posts p INNER JOIN users u ON u.id = p.user_id
         ORDER BY p.id DESC LIMIT 200'
    )->fetchAll();
    foreach ($posts as $p) {
        foreach ($words as $w) {
            if (mb_stripos((string) $p['content'], $w, 0, 'UTF-8') !== false) {
                $matches[] = [
                    'kind'       => 'post',
                    'id'         => (int) $p['id'],
                    'user_id'    => (int) $p['user_id'],
                    'username'   => (string) $p['username'],
                    'matched'    => $w,
                    'excerpt'    => mb_substr((string) $p['content'], 0, 140, 'UTF-8'),
                    'created_at' => (string) $p['created_at'],
                ];
                break;
            }
        }
    }

    $cmts = $pdo->query(
        'SELECT c.id, c.user_id, u.username, c.content, c.created_at
         FROM comments c INNER JOIN users u ON u.id = c.user_id
         ORDER BY c.id DESC LIMIT 200'
    )->fetchAll();
    foreach ($cmts as $c) {
        foreach ($words as $w) {
            if (mb_stripos((string) $c['content'], $w, 0, 'UTF-8') !== false) {
                $matches[] = [
                    'kind'       => 'comment',
                    'id'         => (int) $c['id'],
                    'user_id'    => (int) $c['user_id'],
                    'username'   => (string) $c['username'],
                    'matched'    => $w,
                    'excerpt'    => mb_substr((string) $c['content'], 0, 140, 'UTF-8'),
                    'created_at' => (string) $c['created_at'],
                ];
                break;
            }
        }
    }

    jsonResponse([
        'success' => true,
        'words'   => $words,
        'matches' => $matches,
    ]);
}

function handleAdminListPayouts(PDO $pdo): never
{
    $status = strtolower(trim((string) ($_GET['status'] ?? 'all')));
    $where  = in_array($status, ['pending', 'approved', 'rejected'], true) ? 'WHERE pr.status = :st' : '';
    $st     = $pdo->prepare(
        "SELECT pr.*, u.username, u.wallet_balance_uzs
         FROM payout_requests pr
         INNER JOIN users u ON u.id = pr.user_id
         {$where}
         ORDER BY FIELD(pr.status, 'pending', 'approved', 'rejected'), pr.id DESC
         LIMIT 100"
    );
    if ($where !== '') {
        $st->execute([':st' => $status]);
    } else {
        $st->execute();
    }

    $pendingRow = $pdo->query(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(amount_uzs), 0) AS sum_uzs FROM payout_requests WHERE status = 'pending'"
    )->fetch();

    $rows = array_map(static fn (array $r): array => [
        'id'                 => (int) $r['id'],
        'user_id'            => (int) $r['user_id'],
        'username'           => (string) $r['username'],
        'wallet_balance_uzs' => (int) $r['wallet_balance_uzs'],
        'amount_uzs'         => (int) $r['amount_uzs'],
        'card_number'        => (string) $r['card_number'],
        'card_holder'        => (string) $r['card_holder'],
        'status'             => (string) $r['status'],
        'admin_note'         => $r['admin_note'] !== null ? (string) $r['admin_note'] : null,
        'created_at'         => (string) $r['created_at'],
        'processed_at'       => $r['processed_at'] !== null ? (string) $r['processed_at'] : null,
    ], $st->fetchAll());

    jsonResponse([
        'success'           => true,
        'payouts'           => $rows,
        'pending_count'     => (int) ($pendingRow['cnt'] ?? 0),
        'pending_total_uzs' => (int) ($pendingRow['sum_uzs'] ?? 0),
    ]);
}

function handleAdminProcessPayout(PDO $pdo, int $adminId, array $input): never
{
    $payoutId = (int) ($input['payout_id'] ?? 0);
    $decision = strtolower(trim((string) ($input['decision'] ?? '')));
    $note     = trim((string) ($input['admin_note'] ?? ''));

    if ($payoutId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
        jsonError('payout_id va decision (approve|reject) kerak', 422);
    }
    if (mb_strlen($note, 'UTF-8') > 200) {
        $note = mb_substr($note, 0, 200, 'UTF-8');
    }

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM payout_requests WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $payoutId]);
        $pr = $st->fetch();
        if (!$pr) {
            throw new RuntimeException('Pul yechish so\'rovi topilmadi');
        }
        if ((string) $pr['status'] !== 'pending') {
            throw new RuntimeException('Ushbu so\'rov allaqachon ko\'rib chiqilgan');
        }

        $targetUid = (int) $pr['user_id'];
        $amount    = (int) $pr['amount_uzs'];
        $newStatus = $decision === 'approve' ? 'approved' : 'rejected';

        $pdo->prepare(
            'UPDATE payout_requests SET status = :st, admin_note = :note, processed_at = NOW() WHERE id = :id'
        )->execute([
            ':st'   => $newStatus,
            ':note' => $note !== '' ? $note : null,
            ':id'   => $payoutId,
        ]);

        if ($decision === 'reject') {
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :a WHERE id = :uid')
                ->execute([':a' => $amount, ':uid' => $targetUid]);
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonError($e->getMessage(), 422);
    }

    createNotification($pdo, (int) $pr['user_id'], $adminId, 'system', null);
    recordAdminAudit($pdo, $adminId, 'payout_' . $newStatus, 'payout_request', $payoutId, [
        'user_id'    => (int) $pr['user_id'],
        'amount_uzs' => (int) $pr['amount_uzs'],
        'card'       => (string) $pr['card_number'],
        'note'       => $note,
    ]);

    jsonResponse([
        'success' => true,
        'status'  => $newStatus,
        'message' => $decision === 'approve'
            ? 'To\'lov tasdiqlandi!'
            : 'So\'rov rad etildi va mablag\' foydalanuvchi hamyoniga qaytarildi.',
    ]);
}

function handleAdminListVerificationRequests(PDO $pdo): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo): void {
        $status = strtolower(trim((string) ($_GET['status'] ?? 'pending')));
        $where  = in_array($status, ['pending', 'approved', 'rejected'], true) ? 'WHERE vr.status = :st' : '';
        $st     = $pdo->prepare(
            "SELECT vr.id, vr.user_id, vr.full_name, vr.category, vr.reason, vr.social_link,
                    vr.status, vr.admin_note, vr.reviewed_at, vr.created_at,
                    u.username, u.avatar_path, u.email_verified, u.karma_points,
                    (SELECT COUNT(*) FROM follows f WHERE f.following_id = u.id) AS followers_count
             FROM verification_requests vr
             INNER JOIN users u ON u.id = vr.user_id
             {$where}
             ORDER BY FIELD(vr.status, 'pending', 'approved', 'rejected'), vr.id DESC
             LIMIT 60"
        );
        if ($where !== '') {
            $st->execute([':st' => $status]);
        } else {
            $st->execute();
        }

        $cntSt = $pdo->query("SELECT COUNT(*) FROM verification_requests WHERE status = 'pending'");
        $pendingCount = (int) $cntSt->fetchColumn();

        $requests = array_map(static fn (array $r): array => [
            'id'              => (int) $r['id'],
            'user_id'         => (int) $r['user_id'],
            'username'        => (string) $r['username'],
            'avatar_path'     => $r['avatar_path'] !== null ? (string) $r['avatar_path'] : null,
            'full_name'       => (string) $r['full_name'],
            'category'        => (string) $r['category'],
            'reason'          => (string) $r['reason'],
            'social_link'     => $r['social_link'] !== null ? (string) $r['social_link'] : null,
            'status'          => (string) $r['status'],
            'admin_note'      => $r['admin_note'] !== null ? (string) $r['admin_note'] : null,
            'followers_count' => (int) $r['followers_count'],
            'karma_points'    => (int) $r['karma_points'],
            'email_verified'  => (bool) ((int) $r['email_verified']),
            'reviewed_at'     => $r['reviewed_at'],
            'created_at'      => (string) $r['created_at'],
        ], $st->fetchAll());

        jsonResponse([
            'success'       => true,
            'pending_count' => $pendingCount,
            'requests'      => $requests,
        ]);
    }, 'AdminVerificationList');
}

function handleAdminReviewVerification(PDO $pdo, int $adminId, array $input): never
{
    executeWithSchemaSync($pdo, static function () use ($pdo, $adminId, $input): void {
        $requestId = (int) ($input['request_id'] ?? 0);
        $decision  = strtolower(trim((string) ($input['decision'] ?? '')));
        $note      = mb_substr(trim((string) ($input['admin_note'] ?? '')), 0, 255, 'UTF-8');

        if ($requestId <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
            jsonError('request_id va decision (approve/reject) kerak', 422);
        }

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM verification_requests WHERE id = :id LIMIT 1 FOR UPDATE');
            $st->execute([':id' => $requestId]);
            $req = $st->fetch();
            if (!$req) {
                throw new RuntimeException('Ariza topilmadi');
            }
            if ($req['status'] !== 'pending') {
                throw new RuntimeException('Bu ariza allaqachon ko\'rib chiqilgan');
            }

            $newReqStatus  = $decision === 'approve' ? 'approved' : 'rejected';
            $newUserStatus = $decision === 'approve' ? 'verified' : 'rejected';
            $targetUid     = (int) $req['user_id'];

            $pdo->prepare(
                'UPDATE verification_requests SET status = :st, admin_note = :note, reviewed_at = NOW() WHERE id = :id'
            )->execute([
                ':st'   => $newReqStatus,
                ':note' => $note !== '' ? $note : null,
                ':id'   => $requestId,
            ]);

            if ($decision === 'approve') {
                $pdo->prepare("UPDATE users SET email_verified = 1, verification_status = 'verified' WHERE id = :uid")
                    ->execute([':uid' => $targetUid]);
            } else {
                $pdo->prepare("UPDATE users SET verification_status = 'rejected' WHERE id = :uid")
                    ->execute([':uid' => $targetUid]);
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            jsonError($e->getMessage(), 422);
        }

        createNotification($pdo, (int) $req['user_id'], $adminId, 'system', null);
        recordAdminAudit($pdo, $adminId, 'verification_' . $newReqStatus, 'verification_request', $requestId, [
            'user_id' => (int) $req['user_id'],
            'note'    => $note,
        ]);

        jsonResponse([
            'success' => true,
            'status'  => $newReqStatus,
            'message' => $decision === 'approve'
                ? 'Foydalanuvchiga "Ko\'k belgi ✓" berildi!'
                : 'Verifikatsiya arizasi rad etildi.',
        ]);
    }, 'AdminReviewVerification');
}
