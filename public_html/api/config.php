<?php
declare(strict_types=1);

/**
 * MVP Social Network v3.0 — Markaziy konfiguratsiya, xavfsizlik, rasm, SMTP, Hashtag/Mention va FCM
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

// O'rnatish ustasi (install.php) yaratadigan lokal konfiguratsiyani yuklash
$localConfigPath = __DIR__ . '/config.local.php';
if (is_file($localConfigPath)) {
    require_once $localConfigPath;
}

if (!function_exists('defineDefault')) {
    function defineDefault(string $name, mixed $value): void
    {
        if (!defined($name)) {
            define($name, $value);
        }
    }
}

// Muhit: 'local' (127.0.0.1 testlari uchun dev_code ko'rsatadi) yoki 'prod' (xosting)
defineDefault('APP_ENV', 'local');
defineDefault('APP_NAME', 'Milo');
defineDefault('APP_TAGLINE', 'Muloqot va hamjamiyat maydoni');
defineDefault('APP_URL', '');

// Ma'lumotlar bazasi sozlamalari (xosting ma'lumotlaringizga moslang)
defineDefault('DB_HOST', 'localhost');
defineDefault('DB_PORT', '3306');
defineDefault('DB_NAME', 'social_mvp');
defineDefault('DB_USER', 'social_user');
defineDefault('DB_PASS', 'parol123');
defineDefault('DB_CHARSET', 'utf8mb4');

// SMTP sozlamalari (bo'sh qoldirilsa, local rejimda kod logga yoziladi; xostingda SMTP ni to'ldiring)
defineDefault('SMTP_HOST', '');
defineDefault('SMTP_PORT', 587);
defineDefault('SMTP_USER', '');
defineDefault('SMTP_PASS', '');
defineDefault('MAIL_FROM', 'noreply@milo.uz');
defineDefault('MAIL_FROM_NAME', APP_NAME);

// SMS Gateway sozlamalari (Eskiz.uz / Webhook; bo'sh qoldirilsa local test rejimida ishlaydi)
defineDefault('SMS_PROVIDER', (string) (getenv('SMS_PROVIDER') ?: 'log'));
defineDefault('ESKIZ_EMAIL', (string) (getenv('ESKIZ_EMAIL') ?: ''));
defineDefault('ESKIZ_PASSWORD', (string) (getenv('ESKIZ_PASSWORD') ?: ''));
defineDefault('ESKIZ_FROM', (string) (getenv('ESKIZ_FROM') ?: '4546'));
defineDefault('SMS_WEBHOOK_URL', (string) (getenv('SMS_WEBHOOK_URL') ?: ''));
defineDefault('SMS_WEBHOOK_TOKEN', (string) (getenv('SMS_WEBHOOK_TOKEN') ?: ''));
defineDefault('SMS_OTP_TTL_SEC', 300);
defineDefault('SMS_RESEND_COOLDOWN_SEC', 45);

// Xavfsizlik va yuklash limitlari
defineDefault('ALLOWED_ORIGIN', '*');
defineDefault('MAX_UPLOAD_BYTES', 3 * 1024 * 1024); // 3 MB (rasmlar)
defineDefault('MAX_AUDIO_BYTES', 10 * 1024 * 1024); // 10 MB (ovozli xabar va postlar)
defineDefault('MAX_VIDEO_BYTES', 25 * 1024 * 1024); // 25 MB (qisqa videolar va reels)
defineDefault('MAX_DOC_BYTES', 10 * 1024 * 1024); // 10 MB (hujjat va fayllar)
defineDefault('TOKEN_TTL_DAYS', 30);
defineDefault('UPLOAD_DIR', dirname(__DIR__) . '/uploads');
defineDefault('GEMINI_API_KEY', (string) (getenv('GEMINI_API_KEY') ?: ''));

// Payme & Click To'lov shlyuzlari (xostingda ENV orqali kiriting; bo'sh bo'lsa local Sandbox ishlaydi)
defineDefault('PAYME_MERCHANT_ID', (string) (getenv('PAYME_MERCHANT_ID') ?: ''));
defineDefault('PAYME_SECRET_KEY', (string) (getenv('PAYME_SECRET_KEY') ?: ''));
defineDefault('PAYME_TEST_KEY', (string) (getenv('PAYME_TEST_KEY') ?: ''));
defineDefault('CLICK_MERCHANT_ID', (string) (getenv('CLICK_MERCHANT_ID') ?: ''));
defineDefault('CLICK_SERVICE_ID', (string) (getenv('CLICK_SERVICE_ID') ?: ''));
defineDefault('CLICK_SECRET_KEY', (string) (getenv('CLICK_SECRET_KEY') ?: ''));
defineDefault('PAYMENT_SANDBOX_ENABLED', APP_ENV === 'local');
defineDefault('COIN_PRICE_UZS', 100); // 1 Tanga = 100 UZS

function isSandboxPaymentAllowed(): bool
{
    return APP_ENV === 'local' && PAYMENT_SANDBOX_ENABLED && isLocalDevRequest();
}

// Web Push (VAPID) uchun ixtiyoriy ochiq kalit
defineDefault('VAPID_PUBLIC_KEY', '');

// Firebase Cloud Messaging (HTTP v1)
defineDefault('FCM_SERVICE_ACCOUNT_PATH', dirname(__DIR__, 2) . '/firebase-service-account.json');

// WebRTC STUN/TURN serverlari (4G/5G NAT uchun TURN ma'lumotlarini kiriting)
defineDefault('WEBRTC_TURN_URL', '');
defineDefault('WEBRTC_TURN_USER', '');
defineDefault('WEBRTC_TURN_PASS', '');
define('WEBRTC_ICE_SERVERS', [
    ['urls' => 'stun:stun.l.google.com:19302'],
    ['urls' => 'stun:stun1.l.google.com:19302'],
]);

function getWebRtcIceServers(): array
{
    $servers = WEBRTC_ICE_SERVERS;
    if (WEBRTC_TURN_URL !== '') {
        $turn = ['urls' => WEBRTC_TURN_URL];
        if (WEBRTC_TURN_USER !== '') $turn['username'] = WEBRTC_TURN_USER;
        if (WEBRTC_TURN_PASS !== '') $turn['credential'] = WEBRTC_TURN_PASS;
        $servers[] = $turn;
    }
    return $servers;
}

// CORS, Xavfsizlik va JSON sarlavhalari
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Permissions-Policy: geolocation=(), payment=(), usb=(), camera=(self), microphone=(self)');
header('Access-Control-Allow-Origin: ' . ALLOWED_ORIGIN);
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
header('Access-Control-Max-Age: 86400');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function getDB(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dbHost = DB_HOST;
    $dbPort = defined('DB_PORT') ? (string) DB_PORT : '3306';
    if (str_contains($dbHost, ':') && !str_starts_with($dbHost, '[')) {
        [$parsedHost, $parsedPort] = explode(':', $dbHost, 2);
        if ($parsedHost !== '' && ctype_digit($parsedPort)) {
            $dbHost = $parsedHost;
            $dbPort = $parsedPort;
        }
    }

    $dsn = sprintf(
        'mysql:host=%s;%sdbname=%s;charset=%s',
        $dbHost,
        $dbPort !== '' ? ('port=' . $dbPort . ';') : '',
        DB_NAME,
        DB_CHARSET
    );

    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    } catch (PDOException $e) {
        error_log('DB connection error: ' . $e->getMessage());
        $needsInstall = !is_file(__DIR__ . '/config.local.php') && !is_file(__DIR__ . '/.install.lock');
        if ($needsInstall) {
            jsonResponse([
                'success'       => false,
                'error'         => "Server ma'lumotlar bazasiga ulana olmadi. Xostingda bo'lsangiz, install.php orqali o'rnatishni yakunlang.",
                'needs_install' => true,
            ], 500);
        }
        jsonError('Server ma\'lumotlar bazasiga ulana olmadi', 500);
    }
}

function jsonResponse(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function jsonError(string $message, int $statusCode = 400): never
{
    jsonResponse([
        'success' => false,
        'error'   => $message,
    ], $statusCode);
}

function requireMethod(string ...$allowedMethods): string
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowedMethods, true)) {
        header('Allow: ' . implode(', ', $allowedMethods));
        jsonError('Bu HTTP metodi qo\'llab-quvvatlanmaydi', 405);
    }
    return $method;
}

function getRequestData(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? '';

    if (stripos($contentType, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            jsonError('Noto\'g\'ri JSON formati', 400);
        }
        return $decoded;
    }

    if (!empty($_POST)) {
        return $_POST;
    }

    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return [];
}

function getBearerToken(): ?string
{
    $authHeader = $_SERVER['HTTP_AUTHORIZATION']
        ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
        ?? '';

    if ($authHeader === '' && function_exists('getallheaders')) {
        $headers = getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $key => $value) {
                if (strcasecmp((string) $key, 'Authorization') === 0) {
                    $authHeader = (string) $value;
                    break;
                }
            }
        }
    }

    if ($authHeader === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (is_array($headers)) {
            foreach ($headers as $key => $value) {
                if (strcasecmp((string) $key, 'Authorization') === 0) {
                    $authHeader = (string) $value;
                    break;
                }
            }
        }
    }

    if (preg_match('/^\s*Bearer\s+([a-f0-9]{64})\s*$/i', $authHeader, $matches)) {
        return strtolower($matches[1]);
    }

    return null;
}

function generateToken(): string
{
    return bin2hex(random_bytes(32));
}

function getAuthUser(bool $required = true): ?array
{
    $token = getBearerToken();

    if ($token === null) {
        if ($required) {
            jsonError('Avtorizatsiya talab qilinadi', 401);
        }
        return null;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT u.id, u.username, u.email, u.phone, u.bio, u.avatar_path, u.role, u.is_banned, u.ban_reason,
                u.email_verified, u.phone_verified, u.two_factor_enabled, u.is_private, u.pinned_post_id,
                u.karma_points, u.wallet_balance_uzs, u.coins_balance, u.streak_days,
                u.last_active_date, u.last_seen_at, u.created_at, t.id AS session_id
         FROM user_tokens t
         INNER JOIN users u ON u.id = t.user_id
         WHERE t.token = :token AND t.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([':token' => $token]);
    $user = $stmt->fetch();

    if (!$user) {
        if ($required) {
            jsonError('Token yaroqsiz yoki muddati tugagan', 401);
        }
        return null;
    }

    if ((int) $user['is_banned'] === 1) {
        $del = $pdo->prepare('DELETE FROM user_tokens WHERE token = :token');
        $del->execute([':token' => $token]);
        $reason = trim((string) ($user['ban_reason'] ?? ''));
        jsonError($reason !== '' ? "Hisobingiz moderator tomonidan bloklangan: {$reason}" : 'Hisobingiz moderator tomonidan bloklangan', 403);
    }

    $userId    = (int) $user['id'];
    $sessionId = (int) $user['session_id'];
    // Onlayn holat va sessiya vaqtini yangilash (30 soniyada ko'pi bilan 1 marta)
    $pdo->prepare(
        'UPDATE users SET last_seen_at = NOW()
         WHERE id = :uid AND (last_seen_at IS NULL OR last_seen_at < DATE_SUB(NOW(), INTERVAL 30 SECOND))'
    )->execute([':uid' => $userId]);
    $pdo->prepare(
        'UPDATE user_tokens SET last_used_at = NOW()
         WHERE id = :sid AND (last_used_at IS NULL OR last_used_at < DATE_SUB(NOW(), INTERVAL 60 SECOND))'
    )->execute([':sid' => $sessionId]);

    $user['id']                 = $userId;
    $user['session_id']         = $sessionId;
    $user['email']              = $user['email'] !== null ? (string) $user['email'] : null;
    $user['phone']              = ($user['phone'] ?? null) !== null ? (string) $user['phone'] : null;
    $user['is_banned']          = false;
    $user['email_verified']     = (bool) ((int) $user['email_verified']);
    $user['phone_verified']     = (bool) ((int) ($user['phone_verified'] ?? 0));
    $user['two_factor_enabled'] = (bool) ((int) $user['two_factor_enabled']);
    $user['is_private']         = (bool) ((int) ($user['is_private'] ?? 0));
    $user['pinned_post_id']     = ($user['pinned_post_id'] ?? null) !== null ? (int) $user['pinned_post_id'] : null;
    $user['karma_points']       = (int) ($user['karma_points'] ?? 0);
    $user['streak_days']        = (int) ($user['streak_days'] ?? 0);
    $user['karma_level']        = getKarmaLevelTitle($user['karma_points']);
    return $user;
}

function getKarmaLevelTitle(int $karma): string
{
    if ($karma >= 500) return '👑 Milo Afsonasi';
    if ($karma >= 200) return '🏆 Milo Ustasi';
    if ($karma >= 75) return '🎓 Bilimdon';
    if ($karma >= 20) return '⚡ Faol';
    return '🌱 Boshlovchi';
}

function recordUserActivityKarma(PDO $pdo, int $userId, int $karmaDelta = 0): void
{
    if ($userId <= 0) return;

    $st = $pdo->prepare('SELECT karma_points, streak_days, last_active_date FROM users WHERE id = :uid LIMIT 1');
    $st->execute([':uid' => $userId]);
    $row = $st->fetch();
    if (!$row) return;

    $today     = gmdate('Y-m-d');
    $yesterday = gmdate('Y-m-d', time() - 86400);
    $lastDate  = ($row['last_active_date'] ?? null) !== null ? (string) $row['last_active_date'] : '';
    $streak    = (int) ($row['streak_days'] ?? 0);
    $bonus     = 0;

    if ($lastDate === $today) {
        $newStreak = max(1, $streak);
    } elseif ($lastDate === $yesterday) {
        $newStreak = $streak + 1;
        $bonus = 5;
    } else {
        $newStreak = 1;
        $bonus = 2;
    }

    $addKarma = $karmaDelta + $bonus;
    $upd = $pdo->prepare(
        'UPDATE users
         SET karma_points = GREATEST(0, karma_points + :delta),
             streak_days = :streak,
             last_active_date = :today
         WHERE id = :uid'
    );
    $upd->execute([
        ':delta'  => $addKarma,
        ':streak' => $newStreak,
        ':today'  => $today,
        ':uid'    => $userId,
    ]);
}

function getStickerCatalog(): array
{
    return [
        ['code' => 'fire_yo',      'emoji' => '🔥', 'label' => 'Yondirdiz!',  'bg' => '#fff7ed'],
        ['code' => 'subtext_bulb', 'emoji' => '💡', 'label' => 'Subtext!',     'bg' => '#fefce8'],
        ['code' => 'clap_qoyil',   'emoji' => '👏', 'label' => 'Qoyil!',       'bg' => '#eff6ff'],
        ['code' => 'rocket_go',    'emoji' => '🚀', 'label' => 'Olg\'a!',      'bg' => '#f5f3ff'],
        ['code' => 'coffee_hi',    'emoji' => '☕', 'label' => 'Kofe bormi?',  'bg' => '#fdf4ff'],
        ['code' => 'heart_100',    'emoji' => '💯', 'label' => '100%',         'bg' => '#fff1f2'],
        ['code' => 'handshake',    'emoji' => '🤝', 'label' => 'Kelishdik!',   'bg' => '#ecfdf5'],
        ['code' => 'laugh_lol',    'emoji' => '😂', 'label' => 'Zo\'r hazil!', 'bg' => '#fef3c7'],
    ];
}

function resolveSticker(?string $code): ?array
{
    if ($code === null || $code === '') return null;
    foreach (getStickerCatalog() as $s) {
        if ($s['code'] === $code) {
            return $s;
        }
    }
    return null;
}

function getActivePostFilterSql(string $alias = 'p'): string
{
    return "({$alias}.expires_at IS NULL OR {$alias}.expires_at > NOW()) AND ({$alias}.max_views IS NULL OR {$alias}.views_count < {$alias}.max_views)";
}

function requireAdmin(): array
{
    $user = getAuthUser(true);
    if (($user['role'] ?? 'user') !== 'admin') {
        jsonError('Faqat administratorlar uchun ruxsat etilgan', 403);
    }
    return $user;
}

/**
 * Platformadagi barcha yoqib-o'chiriladigan funksiyalar ro'yxati (Admin Feature Toggles)
 */
function getFeatureFlagDefinitions(): array
{
    return [
        'registration_enabled' => [
            'label'    => 'Yangi ro\'yxatdan o\'tish',
            'group'    => 'Asosiy & Kirish',
            'error'    => 'Hozircha yangi foydalanuvchilarni ro\'yxatdan o\'tkazish admin tomonidan o\'chirilgan',
        ],
        'posts_create_enabled' => [
            'label'    => 'Yangi post yozish & tahrirlash',
            'group'    => 'Kontent & Lenta',
            'error'    => 'Yangi post joylash vaqtincha admin tomonidan o\'chirilgan',
        ],
        'comments_enabled' => [
            'label'    => 'Post ostida izoh yozish',
            'group'    => 'Kontent & Lenta',
            'error'    => 'Izoh yozish funksiyasi admin tomonidan o\'chirilgan',
        ],
        'likes_enabled' => [
            'label'    => 'Layk va reaksiyalar',
            'group'    => 'Kontent & Lenta',
            'error'    => 'Layk va reaksiyalar admin tomonidan o\'chirilgan',
        ],
        'stories_enabled' => [
            'label'    => '24 soatlik Stories & Highlights',
            'group'    => 'Kontent & Lenta',
            'error'    => 'Stories va Highlights admin tomonidan o\'chirilgan',
        ],
        'reels_enabled' => [
            'label'    => 'Reels vertikal video tasmasi',
            'group'    => 'Kontent & Lenta',
            'error'    => 'Reels bo\'limi admin tomonidan o\'chirilgan',
        ],
        'polls_quiz_enabled' => [
            'label'    => 'So\'rovnoma, Debat va Viktorina',
            'group'    => 'Kontent & Lenta',
            'error'    => 'So\'rovnoma, debat va viktorinalar admin tomonidan o\'chirilgan',
        ],
        'messages_enabled' => [
            'label'    => 'Shaxsiy xabarlar, video doira va fayllar',
            'group'    => 'Aloqa & Efir',
            'error'    => 'Shaxsiy xabarlar (DM) admin tomonidan o\'chirilgan',
        ],
        'groups_enabled' => [
            'label'    => 'Guruhlar va Kanallar',
            'group'    => 'Hamjamiyat',
            'error'    => 'Guruhlar va kanallar admin tomonidan o\'chirilgan',
        ],
        'clubs_enabled' => [
            'label'    => 'Qiziqish Klublari',
            'group'    => 'Hamjamiyat',
            'error'    => 'Klublar bo\'limi admin tomonidan o\'chirilgan',
        ],
        'spaces_enabled' => [
            'label'    => 'Audio Xonalar (Spaces)',
            'group'    => 'Aloqa & Efir',
            'error'    => 'Audio xonalar admin tomonidan o\'chirilgan',
        ],
        'watch_party_enabled' => [
            'label'    => 'Watch Party (birga tomosha)',
            'group'    => 'Aloqa & Efir',
            'error'    => 'Watch Party xonalari admin tomonidan o\'chirilgan',
        ],
        'calls_enabled' => [
            'label'    => 'Audio & Video qo\'ng\'iroqlar',
            'group'    => 'Aloqa & Efir',
            'error'    => 'Audio va video qo\'ng\'iroqlar admin tomonidan o\'chirilgan',
        ],
        'live_enabled' => [
            'label'    => 'Jonli Efir va PvP janglar',
            'group'    => 'Aloqa & Efir',
            'error'    => 'Jonli efir va PvP janglar admin tomonidan o\'chirilgan',
        ],
        'donations_enabled' => [
            'label'    => 'Donatlar, Gift stikerlar & Pullik kontent',
            'group'    => 'Monetizatsiya',
            'error'    => 'Donat va pullik kontent tizimi admin tomonidan o\'chirilgan',
        ],
        'vip_enabled' => [
            'label'    => 'Oylik VIP Fan Club obunasi',
            'group'    => 'Monetizatsiya',
            'error'    => 'VIP Fan Club obunalari admin tomonidan o\'chirilgan',
        ],
        'payouts_enabled' => [
            'label'    => 'Kartaga pul yechish (Uzcard/Humo)',
            'group'    => 'Monetizatsiya',
            'error'    => 'Kartaga pul yechish vaqtincha admin tomonidan o\'chirilgan',
        ],
        'leaderboard_enabled' => [
            'label'    => 'Haftalik TOP Reyting',
            'group'    => 'Hamjamiyat',
            'error'    => 'TOP Reyting sahifasi admin tomonidan o\'chirilgan',
        ],
        'ama_enabled' => [
            'label'    => 'Anonim AMA savol-javob',
            'group'    => 'Hamjamiyat',
            'error'    => 'Anonim AMA savollar admin tomonidan o\'chirilgan',
        ],
        'ai_tools_enabled' => [
            'label'    => 'AI Tarjima va TL;DR xulosa',
            'group'    => 'Qo\'shimcha',
            'error'    => 'AI yordamchi vositalari admin tomonidan o\'chirilgan',
        ],
        'search_enabled' => [
            'label'    => 'Qidiruv va Tavsiyalar',
            'group'    => 'Qo\'shimcha',
            'error'    => 'Qidiruv funksiyasi admin tomonidan o\'chirilgan',
        ],
        'market_enabled' => [
            'label'    => 'Milo Market (Do\'kon & Escrow)',
            'group'    => 'Monetizatsiya',
            'error'    => 'Milo Market bo\'limi admin tomonidan o\'chirilgan',
        ],
        'events_enabled' => [
            'label'    => 'Tadbirlar va QR Chiptalar',
            'group'    => 'Hamjamiyat',
            'error'    => 'Tadbirlar bo\'limi admin tomonidan o\'chirilgan',
        ],
        'jobs_enabled' => [
            'label'    => 'Vakansiyalar va Frilans (Milo Jobs)',
            'group'    => 'Hamjamiyat',
            'error'    => 'Ish o\'rinlari bo\'limi admin tomonidan o\'chirilgan',
        ],
    ];
}

function getSiteSettings(PDO $pdo): array
{
    $defaults = [
        'site_announcement'   => '',
        'phone_auth_mode'     => 'direct',
        'maintenance_mode'    => '0',
        'banned_words'        => '',
        'gift_overrides_json' => '{}',
    ];
    foreach (getFeatureFlagDefinitions() as $flagKey => $_meta) {
        $defaults[$flagKey] = '1';
    }
    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM site_settings')->fetchAll();
        foreach ($rows as $r) {
            $k = (string) ($r['setting_key'] ?? '');
            if ($k !== '') {
                $defaults[$k] = (string) ($r['setting_value'] ?? '');
            }
        }
    } catch (Throwable) {
        // Jadval mavjud bo'lmasa standart qiymatlar qaytadi
    }
    return $defaults;
}

function getSiteSetting(PDO $pdo, string $key, string $default = ''): string
{
    $all = getSiteSettings($pdo);
    return array_key_exists($key, $all) ? (string) $all[$key] : $default;
}

function getSiteFeatureFlagsMap(PDO $pdo): array
{
    $settings = getSiteSettings($pdo);
    $flags    = [
        'maintenance_mode' => ($settings['maintenance_mode'] ?? '0') === '1',
    ];
    foreach (getFeatureFlagDefinitions() as $flagKey => $_meta) {
        $flags[$flagKey] = ($settings[$flagKey] ?? '1') === '1';
    }
    return $flags;
}

function isFeatureEnabled(PDO $pdo, string $flagKey): bool
{
    return getSiteSetting($pdo, $flagKey, '1') === '1';
}

function enforceFeatureEnabled(PDO $pdo, string $flagKey, ?string $customMessage = null): void
{
    if (isFeatureEnabled($pdo, $flagKey)) {
        return;
    }
    $defs = getFeatureFlagDefinitions();
    $msg  = $customMessage ?? ($defs[$flagKey]['error'] ?? 'Ushbu funksiya admin tomonidan o\'chirilgan');
    jsonError($msg, 403);
}

function findBannedWordInText(PDO $pdo, string $text): ?string
{
    $raw = trim(getSiteSetting($pdo, 'banned_words', ''));
    if ($raw === '' || trim($text) === '') {
        return null;
    }
    $words = preg_split('/[\r\n,]+/u', $raw) ?: [];
    foreach ($words as $w) {
        $clean = trim((string) $w);
        if (mb_strlen($clean, 'UTF-8') < 2) {
            continue;
        }
        if (mb_stripos($text, $clean, 0, 'UTF-8') !== false) {
            return $clean;
        }
    }
    return null;
}

function enforceNotMaintenanceForWrite(PDO $pdo, array $user): void
{
    if (($user['role'] ?? 'user') === 'admin') {
        return;
    }
    if (getSiteSetting($pdo, 'maintenance_mode', '0') === '1') {
        jsonError('Tizimda texnik ishlar ketmoqda. Hozircha yangi kontent joylash vaqtincha yopiq.', 503);
    }
}

function getClientIp(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : '0.0.0.0';
}

function isLocalDevRequest(): bool
{
    if (APP_ENV !== 'local') {
        return false;
    }
    $ip = getClientIp();
    return $ip === '127.0.0.1' || $ip === '::1';
}

function getClientDeviceLabel(): string
{
    $ua = trim((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    if ($ua === '') {
        return 'Noma\'lum qurilma';
    }
    if (stripos($ua, 'okhttp') !== false || stripos($ua, 'Android') !== false && stripos($ua, 'Subtext') !== false) {
        return 'Android ilova';
    }
    $browser = 'Brauzer';
    if (stripos($ua, 'Edg') !== false) $browser = 'Edge';
    elseif (stripos($ua, 'Chrome') !== false) $browser = 'Chrome';
    elseif (stripos($ua, 'Firefox') !== false) $browser = 'Firefox';
    elseif (stripos($ua, 'Safari') !== false) $browser = 'Safari';
    elseif (stripos($ua, 'curl') !== false) $browser = 'CLI';

    $os = 'Desktop';
    if (stripos($ua, 'Android') !== false) $os = 'Android';
    elseif (stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false) $os = 'iOS';
    elseif (stripos($ua, 'Windows') !== false) $os = 'Windows';
    elseif (stripos($ua, 'Mac OS') !== false) $os = 'macOS';
    elseif (stripos($ua, 'Linux') !== false) $os = 'Linux';

    return mb_substr("{$browser} • {$os}", 0, 120, 'UTF-8');
}

function publishDueScheduledPosts(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE posts
         SET status = 'published', created_at = COALESCE(scheduled_at, created_at)
         WHERE status = 'scheduled' AND scheduled_at IS NOT NULL AND scheduled_at <= NOW()"
    );
}

function fetchSafeLinkPreview(string $text): ?string
{
    if (!preg_match('/https?:\/\/[^\s<>"\']+/i', $text, $m)) {
        return null;
    }
    $url   = rtrim($m[0], '.,!?)];');
    $parts = @parse_url($url);
    $host  = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
    if ($host === '' || !in_array(strtolower((string) ($parts['scheme'] ?? '')), ['http', 'https'], true)) {
        return null;
    }

    // SSRF himoyasi: lokal va shaxsiy tarmoq IP manzillarini tekshirish
    $safeToFetch = false;
    if ($host !== 'localhost' && !str_ends_with($host, '.local') && !str_ends_with($host, '.internal')) {
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : @gethostbynamel($host);
        if (is_array($ips) && !empty($ips)) {
            $safeToFetch = true;
            foreach ($ips as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    $safeToFetch = false;
                    break;
                }
            }
        }
    }

    $preview = [
        'url'         => $url,
        'domain'      => $host,
        'title'       => $host,
        'description' => '',
    ];

    if ($safeToFetch) {
        $ctx = stream_context_create([
            'http' => [
                'method'          => 'GET',
                'timeout'         => 2,
                'follow_location' => 0,
                'max_redirects'   => 0,
                'ignore_errors'   => true,
                'header'          => "User-Agent: SubtextBot/1.0\r\nAccept: text/html\r\n",
            ],
        ]);
        $html = @file_get_contents($url, false, $ctx, 0, 49152);
        if (is_string($html) && $html !== '') {
            if (preg_match('/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']{1,160})["\']/i', $html, $tm)
                || preg_match('/<title[^>]*>([^<]{1,160})<\/title>/i', $html, $tm)) {
                $preview['title'] = trim(html_entity_decode($tm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
            if (preg_match('/<meta[^>]+(?:property=["\']og:description["\']|name=["\']description["\'])[^>]+content=["\']([^"\']{1,220})["\']/i', $html, $dm)) {
                $preview['description'] = trim(html_entity_decode($dm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
    }

    return json_encode($preview, JSON_UNESCAPED_UNICODE);
}

function enforceRateLimit(PDO $pdo, string $scope, string $identifier, int $maxHits, int $windowSeconds): void
{
    $window  = max(1, $windowSeconds);
    $rawKey  = $scope . ':' . $identifier;
    $rateKey = strlen($rawKey) > 120 ? $scope . ':' . hash('sha256', $rawKey) : $rawKey;

    if (random_int(1, 50) === 1) {
        $pdo->exec('DELETE FROM rate_limits WHERE reset_at <= NOW()');
    }

    $upsert = $pdo->prepare(
        "INSERT INTO rate_limits (rate_key, hits, reset_at)
         VALUES (:rate_key, 1, DATE_ADD(NOW(), INTERVAL {$window} SECOND))
         ON DUPLICATE KEY UPDATE
             hits = IF(reset_at <= NOW(), 1, hits + 1),
             reset_at = IF(reset_at <= NOW(), DATE_ADD(NOW(), INTERVAL {$window} SECOND), reset_at)"
    );
    $upsert->execute([':rate_key' => $rateKey]);

    $check = $pdo->prepare(
        'SELECT hits, GREATEST(1, TIMESTAMPDIFF(SECOND, NOW(), reset_at)) AS retry_after
         FROM rate_limits
         WHERE rate_key = :rate_key
         LIMIT 1'
    );
    $check->execute([':rate_key' => $rateKey]);
    $row = $check->fetch();

    if ($row && (int) $row['hits'] > $maxHits) {
        header('Retry-After: ' . (int) $row['retry_after']);
        jsonError('Juda ko\'p so\'rov yuborildi. Biroz kutib qayta urinib ko\'ring', 429);
    }
}

function escapeLike(string $value): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
}

function isBlockedBetween(PDO $pdo, int $userA, int $userB): bool
{
    if ($userA <= 0 || $userB <= 0 || $userA === $userB) {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM blocks
         WHERE (blocker_id = :a1 AND blocked_id = :b1)
            OR (blocker_id = :b2 AND blocked_id = :a2)
         LIMIT 1'
    );
    $stmt->execute([
        ':a1' => $userA,
        ':b1' => $userB,
        ':b2' => $userB,
        ':a2' => $userA,
    ]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Rasmni tekshirish, GD bilan siqish/resize va EXIF dan tozalash
 */
function saveProcessedImage(array $file, string $prefix = 'post', int $maxDimension = 1600): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        jsonError('Rasm hajmi maksimal 3 MB dan oshmasligi kerak', 413);
    }
    if ($error !== UPLOAD_ERR_OK) {
        jsonError('Rasm yuklashda xatolik yuz berdi (kod: ' . $error . ')', 400);
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        jsonError('Yuklangan fayl haqiqiy emas', 400);
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_UPLOAD_BYTES) {
        jsonError('Rasm hajmi 1 baytdan 3 MB gacha bo\'lishi kerak', 413);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmpName);

    $allowedMimeMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    if (!isset($allowedMimeMap[$mime])) {
        jsonError('Faqat JPG, PNG, WEBP yoki GIF formatdagi rasmlarga ruxsat etiladi', 422);
    }

    $origExt     = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    if ($origExt !== '' && !in_array($origExt, $allowedExts, true)) {
        jsonError('Fayl kengaytmasi ruxsat etilmagan', 422);
    }

    $imgInfo = @getimagesize($tmpName);
    if ($imgInfo === false) {
        jsonError('Yuklangan fayl buzilgan yoki haqiqiy rasm emas', 422);
    }

    if ($mime === 'image/gif') {
        if (($imgInfo[2] ?? 0) !== IMAGETYPE_GIF) {
            jsonError('Yuklangan fayl haqiqiy GIF emas', 422);
        }
        $fh = @fopen($tmpName, 'rb');
        $sig = $fh ? (string) fread($fh, 6) : '';
        if ($fh) fclose($fh);
        if ($sig !== 'GIF87a' && $sig !== 'GIF89a') {
            jsonError('Yaroqsiz GIF sarlavhasi', 422);
        }
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        jsonError('Uploads papkasini yaratib bo\'lmadi', 500);
    }

    $safeExt      = $allowedMimeMap[$mime];
    $fileName     = $prefix . '_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
    $destFullPath = UPLOAD_DIR . '/' . $fileName;

    // Animatsiyali GIF kadrlarini yo'qotmaslik uchun GD qayta kodlamaymiz
    $reencoded = $mime === 'image/gif' ? false : reencodeImageWithGd($tmpName, $destFullPath, $mime, $maxDimension);
    if (!$reencoded && !move_uploaded_file($tmpName, $destFullPath)) {
        jsonError('Rasmni serverga saqlab bo\'lmadi', 500);
    }

    @chmod($destFullPath, 0644);
    return 'uploads/' . $fileName;
}

function reencodeImageWithGd(string $srcPath, string $destPath, string $mime, int $maxDimension): bool
{
    if (!extension_loaded('gd')) {
        return false;
    }

    $srcImg = match ($mime) {
        'image/jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($srcPath) : false,
        'image/png'  => function_exists('imagecreatefrompng') ? @imagecreatefrompng($srcPath) : false,
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
        default      => false,
    };

    if (!$srcImg) {
        return false;
    }

    if ($mime === 'image/jpeg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
        $exif        = @exif_read_data($srcPath);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        $angle       = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle !== 0) {
            $rotated = @imagerotate($srcImg, $angle, 0);
            if ($rotated !== false) {
                imagedestroy($srcImg);
                $srcImg = $rotated;
            }
        }
    }

    $origW = imagesx($srcImg);
    $origH = imagesy($srcImg);

    if ($origW <= 0 || $origH <= 0) {
        imagedestroy($srcImg);
        return false;
    }

    $scale = min(1.0, $maxDimension / max($origW, $origH));
    $newW  = max(1, (int) round($origW * $scale));
    $newH  = max(1, (int) round($origH * $scale));

    $destImg = imagecreatetruecolor($newW, $newH);
    if ($destImg === false) {
        imagedestroy($srcImg);
        return false;
    }

    if ($mime === 'image/png' || $mime === 'image/webp') {
        imagealphablending($destImg, false);
        imagesavealpha($destImg, true);
        $transparent = imagecolorallocatealpha($destImg, 0, 0, 0, 127);
        imagefilledrectangle($destImg, 0, 0, $newW, $newH, $transparent);
    }

    imagecopyresampled($destImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);

    $saved = match ($mime) {
        'image/jpeg' => function_exists('imagejpeg') && imagejpeg($destImg, $destPath, 82),
        'image/png'  => function_exists('imagepng') && imagepng($destImg, $destPath, 6),
        'image/webp' => function_exists('imagewebp') && imagewebp($destImg, $destPath, 82),
        default      => false,
    };

    imagedestroy($srcImg);
    imagedestroy($destImg);

    if (!$saved && is_file($destPath)) {
        @unlink($destPath);
    }

    return $saved;
}

function deleteUploadedFile(?string $relativePath): void
{
    if ($relativePath === null || !str_starts_with($relativePath, 'uploads/')) {
        return;
    }

    $uploadRoot = realpath(UPLOAD_DIR);
    $target     = realpath(dirname(__DIR__) . '/' . $relativePath);

    if (
        $uploadRoot !== false
        && $target !== false
        && str_starts_with($target, $uploadRoot . DIRECTORY_SEPARATOR)
        && is_file($target)
    ) {
        @unlink($target);
    }
}

/**
 * Postlar uchun umumiy SELECT qismi (repost, bookmark, like, comment bilan)
 */
function getPostSelectColumns(string $likeUidParam = ':current_user_id', string $bmUidParam = ':bm_user_id'): string
{
    return "
        p.id,
        p.user_id,
        u.username,
        u.avatar_path AS author_avatar,
        u.is_private AS author_is_private,
        (u.pinned_post_id = p.id) AS is_pinned,
        p.content,
        p.image_path,
        p.video_path,
        p.audio_path,
        p.repost_of_id,
        p.remix_of_id,
        p.remix_mode,
        p.community_id,
        p.thread_root_id,
        p.thread_order,
        cm.name AS community_name,
        cm.icon_emoji AS community_icon,
        p.status,
        p.scheduled_at,
        p.expires_at,
        p.max_views,
        p.views_count,
        p.link_preview_json,
        p.unlock_question,
        p.price_uzs,
        p.teaser_text,
        p.goal_title,
        p.goal_target_uzs,
        (SELECT COUNT(*) FROM post_purchases pp WHERE pp.post_id = p.id) AS paid_buyers_count,
        p.ama_question_text,
        p.visibility,
        p.quiz_question,
        p.quiz_options_json,
        p.quiz_answer_idx,
        p.quiz_reward_coins,
        u.vip_monthly_uzs,
        p.created_at,
        p.updated_at,
        (SELECT COUNT(*) FROM likes l WHERE l.post_id = p.id) AS likes_count,
        (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comments_count,
        (SELECT COUNT(*) FROM posts r2 WHERE r2.repost_of_id = p.id) AS reposts_count,
        EXISTS(
            SELECT 1 FROM likes l2
            WHERE l2.post_id = p.id AND l2.user_id = {$likeUidParam}
        ) AS is_liked,
        EXISTS(
            SELECT 1 FROM bookmarks bm
            WHERE bm.post_id = p.id AND bm.user_id = {$bmUidParam}
        ) AS is_bookmarked,
        rp.user_id AS rp_user_id,
        ru.username AS rp_username,
        ru.avatar_path AS rp_author_avatar,
        rp.content AS rp_content,
        rp.image_path AS rp_image_path,
        rp.video_path AS rp_video_path,
        rp.created_at AS rp_created_at,
        rx.user_id AS rmx_user_id,
        rxu.username AS rmx_username,
        rxu.avatar_path AS rmx_author_avatar,
        rx.content AS rmx_content,
        rx.video_path AS rmx_video_path,
        rx.image_path AS rmx_image_path
    ";
}

function getPostFromJoins(): string
{
    return '
        FROM posts p
        INNER JOIN users u ON u.id = p.user_id
        LEFT JOIN posts rp ON rp.id = p.repost_of_id
        LEFT JOIN users ru ON ru.id = rp.user_id
        LEFT JOIN posts rx ON rx.id = p.remix_of_id
        LEFT JOIN users rxu ON rxu.id = rx.user_id
        LEFT JOIN communities cm ON cm.id = p.community_id
    ';
}

function formatPostRow(array $row, int $currentUserId = 0): array
{
    $authorId   = (int) $row['user_id'];
    $repostOfId = ($row['repost_of_id'] ?? null) !== null ? (int) $row['repost_of_id'] : null;
    $remixOfId  = ($row['remix_of_id'] ?? null) !== null ? (int) $row['remix_of_id'] : null;
    $remixMode  = (string) ($row['remix_mode'] ?? 'none');

    $repostOf = null;
    if ($repostOfId !== null && ($row['rp_username'] ?? null) !== null) {
        $repostOf = [
            'id'            => $repostOfId,
            'user_id'       => (int) $row['rp_user_id'],
            'username'      => (string) $row['rp_username'],
            'author_avatar' => ($row['rp_author_avatar'] ?? null) !== null ? (string) $row['rp_author_avatar'] : null,
            'content'       => (string) ($row['rp_content'] ?? ''),
            'image_path'    => ($row['rp_image_path'] ?? null) !== null ? (string) $row['rp_image_path'] : null,
            'video_path'    => ($row['rp_video_path'] ?? null) !== null ? (string) $row['rp_video_path'] : null,
            'created_at'    => (string) ($row['rp_created_at'] ?? ''),
        ];
    }

    $remixOf = null;
    if ($remixOfId !== null && ($row['rmx_username'] ?? null) !== null) {
        $remixOf = [
            'id'            => $remixOfId,
            'user_id'       => (int) $row['rmx_user_id'],
            'username'      => (string) $row['rmx_username'],
            'author_avatar' => ($row['rmx_author_avatar'] ?? null) !== null ? (string) $row['rmx_author_avatar'] : null,
            'content'       => (string) ($row['rmx_content'] ?? ''),
            'video_path'    => ($row['rmx_video_path'] ?? null) !== null ? (string) $row['rmx_video_path'] : null,
            'image_path'    => ($row['rmx_image_path'] ?? null) !== null ? (string) $row['rmx_image_path'] : null,
        ];
    }

    $linkPreview = null;
    if (!empty($row['link_preview_json'])) {
        $decodedLp = json_decode((string) $row['link_preview_json'], true);
        if (is_array($decodedLp)) {
            $linkPreview = $decodedLp;
        }
    }

    $hasSecret    = !empty($row['unlock_question']);
    $priceUzs     = (int) ($row['price_uzs'] ?? 0);
    $teaserText   = ($row['teaser_text'] ?? null) !== null ? (string) $row['teaser_text'] : null;
    $isOwner      = $currentUserId > 0 && $authorId === $currentUserId;
    $visibility   = (string) ($row['visibility'] ?? 'public');
    $vipPriceUzs  = (int) ($row['vip_monthly_uzs'] ?? 0);
    $isVipPost    = $visibility === 'vip';
    $isVipLocked  = $isVipPost && !$isOwner; // hydratePostsExtras() VIP obunachi uchun ochadi
    $isPaid       = $priceUzs > 0;
    $isPaidLocked = $isPaid && !$isOwner; // hydratePostsExtras() xaridorlar uchun ochib beradi
    $isContentLocked = $isPaidLocked || $isVipLocked;
    $goalTitle    = ($row['goal_title'] ?? null) !== null ? (string) $row['goal_title'] : null;
    $goalTarget   = (int) ($row['goal_target_uzs'] ?? 0);

    return [
        'id'                 => (int) $row['id'],
        'user_id'            => $authorId,
        'username'           => (string) $row['username'],
        'author_avatar'      => ($row['author_avatar'] ?? null) !== null ? (string) $row['author_avatar'] : null,
        'content'            => $isContentLocked ? ($teaserText !== null && $teaserText !== '' ? $teaserText : '') : (string) $row['content'],
        'image_path'         => $isContentLocked ? null : ($row['image_path'] !== null ? (string) $row['image_path'] : null),
        'video_path'         => $isContentLocked ? null : (($row['video_path'] ?? null) !== null ? (string) $row['video_path'] : null),
        'audio_path'         => $isContentLocked ? null : (($row['audio_path'] ?? null) !== null ? (string) $row['audio_path'] : null),
        'repost_of_id'       => $repostOfId,
        'repost_of'          => $repostOf,
        'repost_deleted'     => $repostOfId !== null && $repostOf === null,
        'remix_of_id'        => $remixOfId,
        'remix_mode'         => $remixMode,
        'remix_of'           => $remixOf,
        'community_id'       => ($row['community_id'] ?? null) !== null ? (int) $row['community_id'] : null,
        'community_name'     => ($row['community_name'] ?? null) !== null ? (string) $row['community_name'] : null,
        'community_icon'     => ($row['community_icon'] ?? null) !== null ? (string) $row['community_icon'] : null,
        'thread_root_id'     => ($row['thread_root_id'] ?? null) !== null ? (int) $row['thread_root_id'] : null,
        'thread_order'       => (int) ($row['thread_order'] ?? 1),
        'status'             => (string) ($row['status'] ?? 'published'),
        'visibility'         => $visibility,
        'scheduled_at'       => ($row['scheduled_at'] ?? null) !== null ? (string) $row['scheduled_at'] : null,
        'expires_at'         => ($row['expires_at'] ?? null) !== null ? (string) $row['expires_at'] : null,
        'max_views'          => ($row['max_views'] ?? null) !== null ? (int) $row['max_views'] : null,
        'views_count'        => (int) ($row['views_count'] ?? 0),
        'is_pinned'          => (bool) ((int) ($row['is_pinned'] ?? 0)),
        'link_preview'       => $isContentLocked ? null : $linkPreview,
        'has_unlock_secret'  => $isContentLocked ? false : $hasSecret,
        'unlock_question'    => ($isContentLocked || !$hasSecret) ? null : (string) $row['unlock_question'],
        'is_unlocked'        => $isContentLocked ? false : (!$hasSecret || $isOwner),
        'unlock_secret_text' => null,
        'is_paid'            => $isPaid,
        'price_uzs'          => $priceUzs,
        'teaser_text'        => $teaserText,
        'paid_buyers_count'  => (int) ($row['paid_buyers_count'] ?? 0),
        'is_paid_locked'     => $isPaidLocked,
        'is_paid_unlocked'   => !$isPaidLocked,
        'is_vip'             => $isVipPost,
        'vip_monthly_uzs'    => $vipPriceUzs,
        'is_vip_locked'      => $isVipLocked,
        'quiz'               => (!empty($row['quiz_question']) && !$isContentLocked)
            ? [
                'question'     => (string) $row['quiz_question'],
                'options'      => json_decode((string) ($row['quiz_options_json'] ?? '[]'), true) ?: [],
                'reward_coins' => (int) ($row['quiz_reward_coins'] ?? 0),
                'answer_idx'   => $isOwner && $row['quiz_answer_idx'] !== null ? (int) $row['quiz_answer_idx'] : null,
            ]
            : null,
        'goal_title'         => $goalTitle,
        'goal_target_uzs'    => $goalTarget,
        'goal_percent'       => 0,
        'ama_question_text'  => $isContentLocked ? null : (($row['ama_question_text'] ?? null) !== null ? (string) $row['ama_question_text'] : null),
        'created_at'         => (string) $row['created_at'],
        'updated_at'         => ($row['updated_at'] ?? null) !== null ? (string) $row['updated_at'] : null,
        'likes_count'        => (int) $row['likes_count'],
        'comments_count'     => (int) $row['comments_count'],
        'reposts_count'      => (int) ($row['reposts_count'] ?? 0),
        'is_liked'           => (bool) ((int) $row['is_liked']),
        'is_bookmarked'      => (bool) ((int) ($row['is_bookmarked'] ?? 0)),
        'is_owner'           => $isOwner,
    ];
}

function hasPaidPostAccess(PDO $pdo, int $postId, int $authorId, int $priceUzs, int $currentUserId): bool
{
    if ($priceUzs <= 0) {
        return true;
    }
    if ($currentUserId <= 0) {
        return false;
    }
    if ($authorId === $currentUserId) {
        return true;
    }
    $st = $pdo->prepare('SELECT 1 FROM post_purchases WHERE post_id = :pid AND buyer_id = :uid LIMIT 1');
    $st->execute([':pid' => $postId, ':uid' => $currentUserId]);
    return (bool) $st->fetchColumn();
}

function hasStreamAccess(PDO $pdo, array $stream, int $userId): bool
{
    $ticketPrice = (int) ($stream['ticket_price_uzs'] ?? 0);
    if ($ticketPrice <= 0) {
        return true;
    }
    if ($userId <= 0) {
        return false;
    }
    $hostId       = (int) ($stream['host_id'] ?? 0);
    $challengerId = (int) ($stream['challenger_id'] ?? 0);
    if ($userId === $hostId || ($challengerId > 0 && $userId === $challengerId)) {
        return true;
    }
    $st = $pdo->prepare('SELECT 1 FROM stream_tickets WHERE stream_id = :sid AND buyer_id = :uid LIMIT 1');
    $st->execute([':sid' => (int) $stream['id'], ':uid' => $userId]);
    return (bool) $st->fetchColumn();
}

function fetchPostById(PDO $pdo, int $postId, int $currentUserId): ?array
{
    $sql = 'SELECT ' . getPostSelectColumns(':current_user_id', ':bm_user_id')
        . getPostFromJoins()
        . ' WHERE p.id = :post_id LIMIT 1';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':current_user_id' => $currentUserId,
        ':bm_user_id'      => $currentUserId,
        ':post_id'         => $postId,
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }
    $hydrated = hydratePostsExtras($pdo, [formatPostRow($row, $currentUserId)], $currentUserId);
    return $hydrated[0];
}

/**
 * Audio (ovozli xabar) va Video fayllarni xavfsiz tekshirib saqlash
 */
function saveUploadedMedia(array $file, string $kind = 'audio'): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    $isVideoLike = $kind === 'video' || $kind === 'video_note';
    $maxBytes = $isVideoLike ? MAX_VIDEO_BYTES : MAX_AUDIO_BYTES;

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        jsonError('Fayl hajmi ruxsat etilgan limitdan oshdi', 413);
    }
    if ($error !== UPLOAD_ERR_OK) {
        jsonError('Media yuklashda xatolik (kod: ' . $error . ')', 400);
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        jsonError('Yuklangan fayl haqiqiy emas', 400);
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $maxBytes) {
        $mb = (int) ($maxBytes / (1024 * 1024));
        jsonError("Fayl hajmi {$mb} MB dan oshmasligi kerak", 413);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmpName);

    $allowedMap = $isVideoLike
        ? [
            'video/mp4'       => 'mp4',
            'video/webm'      => 'webm',
            'video/quicktime' => 'mov',
        ]
        : [
            'audio/webm'      => 'webm',
            'video/webm'      => 'webm', // Chrome MediaRecorder audio-only webm
            'audio/ogg'       => 'ogg',
            'application/ogg' => 'ogg',
            'audio/mpeg'      => 'mp3',
            'audio/mp4'       => 'm4a',
            'audio/x-m4a'     => 'm4a',
            'audio/aac'       => 'aac',
            'audio/wav'       => 'wav',
            'audio/x-wav'     => 'wav',
        ];

    if (!isset($allowedMap[$mime])) {
        jsonError($isVideoLike ? 'Faqat MP4/WEBM video ruxsat etiladi' : 'Faqat WEBM/OGG/MP3/M4A/WAV audio ruxsat etiladi', 422);
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        jsonError('Uploads papkasini yaratib bo\'lmadi', 500);
    }

    $prefix   = $kind === 'video_note' ? 'vnote' : ($kind === 'video' ? 'vid' : 'voice');
    $fileName = $prefix . '_' . bin2hex(random_bytes(16)) . '.' . $allowedMap[$mime];
    $destPath = UPLOAD_DIR . '/' . $fileName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        jsonError('Media faylni saqlab bo\'lmadi', 500);
    }

    @chmod($destPath, 0644);
    return 'uploads/' . $fileName;
}

/**
 * Hujjat va umumiy fayllarni (PDF, DOCX, XLSX, ZIP, TXT, CSV, Rasm) xavfsiz yuklash
 */
function saveUploadedDocument(array $file): array
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        jsonError('Fayl hajmi ruxsat etilgan limitdan oshdi', 413);
    }
    if ($error !== UPLOAD_ERR_OK) {
        jsonError('Fayl yuklashda xatolik (kod: ' . $error . ')', 400);
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        jsonError('Yuklangan fayl haqiqiy emas', 400);
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > MAX_DOC_BYTES) {
        jsonError('Hujjat hajmi 10 MB dan oshmasligi kerak', 413);
    }

    $origName = basename((string) ($file['name'] ?? 'hujjat'));
    $origName = preg_replace('/[^\p{L}\p{N}\.\-_ ]+/u', '_', $origName) ?: 'hujjat';
    $origName = mb_substr($origName, 0, 140, 'UTF-8');
    $origExt  = strtolower(pathinfo($origName, PATHINFO_EXTENSION));

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = (string) $finfo->file($tmpName);

    $allowedMimes = [
        'application/pdf'                                                       => 'pdf',
        'text/plain'                                                            => 'txt',
        'text/csv'                                                              => 'csv',
        'application/zip'                                                       => 'zip',
        'application/x-zip-compressed'                                          => 'zip',
        'application/msword'                                                    => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'   => 'docx',
        'application/vnd.ms-excel'                                              => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'         => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
        'image/jpeg'                                                            => 'jpg',
        'image/png'                                                             => 'png',
        'image/webp'                                                            => 'webp',
        'image/gif'                                                             => 'gif',
    ];

    if (!isset($allowedMimes[$mime]) || in_array($origExt, ['php', 'phtml', 'phar', 'sh', 'js', 'html', 'htm', 'svg'], true)) {
        jsonError('Faqat PDF, DOCX, XLSX, PPTX, TXT, CSV, ZIP yoki rasm fayllari ruxsat etiladi', 422);
    }

    $ext = $allowedMimes[$mime];
    if ($ext === 'zip' && in_array($origExt, ['docx', 'xlsx', 'pptx', 'apk'], true)) {
        $ext = $origExt === 'apk' ? 'zip' : $origExt;
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true) && !is_dir(UPLOAD_DIR)) {
        jsonError('Uploads papkasini yaratib bo\'lmadi', 500);
    }

    $storedName = 'doc_' . bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath   = UPLOAD_DIR . '/' . $storedName;

    if (!move_uploaded_file($tmpName, $destPath)) {
        jsonError('Faylni saqlab bo\'lmadi', 500);
    }

    @chmod($destPath, 0644);
    return [
        'path' => 'uploads/' . $storedName,
        'name' => $origName,
        'size' => $size,
    ];
}

/**
 * Kontekst izohlarni foydali ovozlar farqi bo'yicha tartiblash (MariaDB va MySQL uchun universal)
 */
function sortContextNotesByHelpfulness(array &$notes): void
{
    usort($notes, static function (array $a, array $b): int {
        $scoreA = (int) ($a['helpful_count'] ?? 0) - (int) ($a['unhelpful_count'] ?? 0);
        $scoreB = (int) ($b['helpful_count'] ?? 0) - (int) ($b['unhelpful_count'] ?? 0);
        return ($scoreB <=> $scoreA) ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0));
    });
}

/**
 * Postlar ro'yxatiga emoji reaksiyalar va so'rovnoma (poll) ma'lumotlarini qo'shish
 */
function hydratePostsExtras(PDO $pdo, array $posts, int $currentUserId = 0): array
{
    if (empty($posts)) {
        return [];
    }

    // 0. Pullik post xaridlari (faqat to'lagan xaridorlar uchun to'liq tarkibni tiklash)
    $paidLockedIds = [];
    foreach ($posts as $p) {
        if (!empty($p['is_paid']) && !empty($p['is_paid_locked'])) {
            $paidLockedIds[] = (int) $p['id'];
        }
    }
    if ($currentUserId > 0 && !empty($paidLockedIds)) {
        $plPlace = implode(',', array_fill(0, count($paidLockedIds), '?'));
        $ppSt = $pdo->prepare("SELECT post_id FROM post_purchases WHERE buyer_id = ? AND post_id IN ({$plPlace})");
        $ppSt->execute(array_merge([$currentUserId], $paidLockedIds));
        $purchasedIds = array_map(static fn ($x): int => (int) $x, $ppSt->fetchAll(PDO::FETCH_COLUMN));
        if (!empty($purchasedIds)) {
            $uPlace = implode(',', array_fill(0, count($purchasedIds), '?'));
            $fullSt = $pdo->prepare(
                "SELECT id, content, image_path, video_path, audio_path, link_preview_json, unlock_question, ama_question_text
                 FROM posts WHERE id IN ({$uPlace})"
            );
            $fullSt->execute($purchasedIds);
            $restoredMap = [];
            foreach ($fullSt->fetchAll() as $fr) {
                $restoredMap[(int) $fr['id']] = $fr;
            }
            foreach ($posts as &$pRef) {
                $pidRef = (int) $pRef['id'];
                if (isset($restoredMap[$pidRef])) {
                    $orig = $restoredMap[$pidRef];
                    $lp   = !empty($orig['link_preview_json']) ? json_decode((string) $orig['link_preview_json'], true) : null;
                    $hasQ = !empty($orig['unlock_question']);
                    $pRef['content']           = (string) $orig['content'];
                    $pRef['image_path']        = $orig['image_path'] !== null ? (string) $orig['image_path'] : null;
                    $pRef['video_path']        = ($orig['video_path'] ?? null) !== null ? (string) $orig['video_path'] : null;
                    $pRef['audio_path']        = ($orig['audio_path'] ?? null) !== null ? (string) $orig['audio_path'] : null;
                    $pRef['link_preview']      = is_array($lp) ? $lp : null;
                    $pRef['has_unlock_secret'] = $hasQ;
                    $pRef['unlock_question']   = $hasQ ? (string) $orig['unlock_question'] : null;
                    $pRef['is_unlocked']       = !$hasQ;
                    $pRef['ama_question_text'] = ($orig['ama_question_text'] ?? null) !== null ? (string) $orig['ama_question_text'] : null;
                    $pRef['is_paid_locked']    = false;
                    $pRef['is_paid_unlocked']  = true;
                }
            }
            unset($pRef);
        }
    }

    // 0b. VIP obuna orqali ochiladigan postlar (visibility = 'vip')
    $vipLockedCreators = [];
    foreach ($posts as $p) {
        if (!empty($p['is_vip_locked'])) {
            $vipLockedCreators[(int) $p['user_id']] = true;
        }
    }
    if ($currentUserId > 0 && !empty($vipLockedCreators)) {
        $vcIds   = array_keys($vipLockedCreators);
        $vcPlace = implode(',', array_fill(0, count($vcIds), '?'));
        $vipSt   = $pdo->prepare(
            "SELECT creator_id FROM creator_subscriptions WHERE subscriber_id = ? AND creator_id IN ({$vcPlace}) AND expires_at > NOW()"
        );
        $vipSt->execute(array_merge([$currentUserId], $vcIds));
        $subCreators = array_flip(array_map(static fn ($x): int => (int) $x, $vipSt->fetchAll(PDO::FETCH_COLUMN)));
        $vipPostIds  = [];
        foreach ($posts as $p) {
            if (!empty($p['is_vip_locked']) && isset($subCreators[(int) $p['user_id']]) && empty($p['is_paid_locked'])) {
                $vipPostIds[] = (int) $p['id'];
            }
        }
        if (!empty($vipPostIds)) {
            $vpPlace = implode(',', array_fill(0, count($vipPostIds), '?'));
            $fullSt  = $pdo->prepare(
                "SELECT id, content, image_path, video_path, audio_path, link_preview_json, unlock_question, ama_question_text,
                        quiz_question, quiz_options_json, quiz_reward_coins
                 FROM posts WHERE id IN ({$vpPlace})"
            );
            $fullSt->execute($vipPostIds);
            $vMap = [];
            foreach ($fullSt->fetchAll() as $fr) $vMap[(int) $fr['id']] = $fr;
            foreach ($posts as &$pRef) {
                $pidRef = (int) $pRef['id'];
                if (isset($vMap[$pidRef])) {
                    $orig = $vMap[$pidRef];
                    $lp   = !empty($orig['link_preview_json']) ? json_decode((string) $orig['link_preview_json'], true) : null;
                    $hasQ = !empty($orig['unlock_question']);
                    $pRef['content']           = (string) $orig['content'];
                    $pRef['image_path']        = $orig['image_path'] !== null ? (string) $orig['image_path'] : null;
                    $pRef['video_path']        = ($orig['video_path'] ?? null) !== null ? (string) $orig['video_path'] : null;
                    $pRef['audio_path']        = ($orig['audio_path'] ?? null) !== null ? (string) $orig['audio_path'] : null;
                    $pRef['link_preview']      = is_array($lp) ? $lp : null;
                    $pRef['has_unlock_secret'] = $hasQ;
                    $pRef['unlock_question']   = $hasQ ? (string) $orig['unlock_question'] : null;
                    $pRef['is_unlocked']       = !$hasQ;
                    $pRef['ama_question_text'] = ($orig['ama_question_text'] ?? null) !== null ? (string) $orig['ama_question_text'] : null;
                    $pRef['is_vip_locked']     = false;
                    if (!empty($orig['quiz_question'])) {
                        $pRef['quiz'] = [
                            'question'     => (string) $orig['quiz_question'],
                            'options'      => json_decode((string) ($orig['quiz_options_json'] ?? '[]'), true) ?: [],
                            'reward_coins' => (int) ($orig['quiz_reward_coins'] ?? 0),
                            'answer_idx'   => null,
                        ];
                    }
                }
            }
            unset($pRef);
        }
    }

    $postIds = array_map(static fn (array $p): int => (int) $p['id'], $posts);
    $placeholders = implode(',', array_fill(0, count($postIds), '?'));

    // 1. Reaksiyalar
    $reactMap = [];
    $myReactMap = [];
    $rStmt = $pdo->prepare(
        "SELECT post_id, reaction, COUNT(*) AS cnt FROM post_reactions WHERE post_id IN ({$placeholders}) GROUP BY post_id, reaction"
    );
    $rStmt->execute($postIds);
    foreach ($rStmt->fetchAll() as $row) {
        $pid = (int) $row['post_id'];
        $reactMap[$pid][(string) $row['reaction']] = (int) $row['cnt'];
    }

    if ($currentUserId > 0) {
        $myStmt = $pdo->prepare(
            "SELECT post_id, reaction FROM post_reactions WHERE user_id = ? AND post_id IN ({$placeholders})"
        );
        $myStmt->execute(array_merge([$currentUserId], $postIds));
        foreach ($myStmt->fetchAll() as $row) {
            $myReactMap[(int) $row['post_id']] = (string) $row['reaction'];
        }
    }

    // 2. So'rovnomalar (Polls)
    $pollByPost = [];
    $pStmt = $pdo->prepare("SELECT id, post_id, question FROM polls WHERE post_id IN ({$placeholders})");
    $pStmt->execute($postIds);
    $pollIds = [];
    foreach ($pStmt->fetchAll() as $row) {
        $pollId = (int) $row['id'];
        $pollIds[] = $pollId;
        $pollByPost[(int) $row['post_id']] = [
            'id'                   => $pollId,
            'question'             => (string) $row['question'],
            'total_votes'          => 0,
            'user_voted_option_id' => null,
            'options'              => [],
        ];
    }

    if (!empty($pollIds)) {
        $pPlace = implode(',', array_fill(0, count($pollIds), '?'));
        $optStmt = $pdo->prepare(
            "SELECT po.id, po.poll_id, po.option_text, COUNT(pv.user_id) AS votes_count
             FROM poll_options po
             LEFT JOIN poll_votes pv ON pv.option_id = po.id
             WHERE po.poll_id IN ({$pPlace})
             GROUP BY po.id, po.poll_id, po.option_text
             ORDER BY po.id ASC"
        );
        $optStmt->execute($pollIds);

        $optsByPoll = [];
        $totalsByPoll = [];
        foreach ($optStmt->fetchAll() as $opt) {
            $plId = (int) $opt['poll_id'];
            $vc   = (int) $opt['votes_count'];
            $totalsByPoll[$plId] = ($totalsByPoll[$plId] ?? 0) + $vc;
            $optsByPoll[$plId][] = [
                'id'          => (int) $opt['id'],
                'text'        => (string) $opt['option_text'],
                'votes_count' => $vc,
                'percentage'  => 0,
            ];
        }

        $myVotes = [];
        if ($currentUserId > 0) {
            $vStmt = $pdo->prepare(
                "SELECT poll_id, option_id FROM poll_votes WHERE user_id = ? AND poll_id IN ({$pPlace})"
            );
            $vStmt->execute(array_merge([$currentUserId], $pollIds));
            foreach ($vStmt->fetchAll() as $vr) {
                $myVotes[(int) $vr['poll_id']] = (int) $vr['option_id'];
            }
        }

        foreach ($pollByPost as $pid => &$poll) {
            $plId  = $poll['id'];
            $total = $totalsByPoll[$plId] ?? 0;
            $opts  = $optsByPoll[$plId] ?? [];
            foreach ($opts as &$o) {
                $o['percentage'] = $total > 0 ? (int) round(($o['votes_count'] * 100) / $total) : 0;
            }
            unset($o);
            $poll['total_votes']          = $total;
            $poll['user_voted_option_id'] = $myVotes[$plId] ?? null;
            $poll['options']              = $opts;
        }
        unset($poll);
    }

    // 3. Ko'p rasmli galereya (post_media)
    $mediaMap = [];
    $mStmt = $pdo->prepare(
        "SELECT post_id, file_path FROM post_media WHERE post_id IN ({$placeholders}) ORDER BY sort_order ASC, id ASC"
    );
    $mStmt->execute($postIds);
    foreach ($mStmt->fetchAll() as $mr) {
        $mediaMap[(int) $mr['post_id']][] = (string) $mr['file_path'];
    }

    // 4. Context Notes ("Subtext")
    $notesMap = [];
    $nStmt = $pdo->prepare(
        "SELECT n.id, n.post_id, n.author_id, u.username, n.note_text, n.created_at,
                SUM(CASE WHEN v.is_helpful = 1 THEN 1 ELSE 0 END) AS helpful_count,
                SUM(CASE WHEN v.is_helpful = 0 THEN 1 ELSE 0 END) AS unhelpful_count
         FROM post_context_notes n
         INNER JOIN users u ON u.id = n.author_id
         LEFT JOIN context_note_votes v ON v.note_id = n.id
         WHERE n.post_id IN ({$placeholders}) AND u.is_banned = 0
         GROUP BY n.id, n.post_id, n.author_id, u.username, n.note_text, n.created_at
         ORDER BY n.id ASC"
    );
    $nStmt->execute($postIds);
    $noteRows = $nStmt->fetchAll();
    $myNoteVotes = [];
    if ($currentUserId > 0 && !empty($noteRows)) {
        $noteIds = array_map(static fn (array $r): int => (int) $r['id'], $noteRows);
        $nPlace  = implode(',', array_fill(0, count($noteIds), '?'));
        $nvStmt  = $pdo->prepare("SELECT note_id, is_helpful FROM context_note_votes WHERE user_id = ? AND note_id IN ({$nPlace})");
        $nvStmt->execute(array_merge([$currentUserId], $noteIds));
        foreach ($nvStmt->fetchAll() as $vr) {
            $myNoteVotes[(int) $vr['note_id']] = ((int) $vr['is_helpful'] === 1) ? 'helpful' : 'unhelpful';
        }
    }
    foreach ($noteRows as $nr) {
        $nid = (int) $nr['id'];
        $hc  = (int) ($nr['helpful_count'] ?? 0);
        $uc  = (int) ($nr['unhelpful_count'] ?? 0);
        $notesMap[(int) $nr['post_id']][] = [
            'id'              => $nid,
            'post_id'         => (int) $nr['post_id'],
            'author_id'       => (int) $nr['author_id'],
            'username'        => (string) $nr['username'],
            'note_text'       => (string) $nr['note_text'],
            'helpful_count'   => $hc,
            'unhelpful_count' => $uc,
            'my_vote'         => $myNoteVotes[$nid] ?? null,
            'is_promoted'     => $hc >= 1 && $hc >= $uc,
            'is_owner'        => $currentUserId > 0 && (int) $nr['author_id'] === $currentUserId,
            'created_at'      => (string) $nr['created_at'],
        ];
    }
    foreach ($notesMap as &$noteList) {
        sortContextNotesByHelpfulness($noteList);
    }
    unset($noteList);

    // 5. Savolli Qulf (post_unlocks) + yashirin matn faqat egasiga yoki ochgan foydalanuvchiga
    $secretIds = [];
    foreach ($posts as $p) {
        if (!empty($p['has_unlock_secret'])) {
            $secretIds[] = (int) $p['id'];
        }
    }
    $unlockedByMe = [];
    if ($currentUserId > 0 && !empty($secretIds)) {
        $sPlace = implode(',', array_fill(0, count($secretIds), '?'));
        $uStmt  = $pdo->prepare("SELECT post_id FROM post_unlocks WHERE user_id = ? AND post_id IN ({$sPlace})");
        $uStmt->execute(array_merge([$currentUserId], $secretIds));
        foreach ($uStmt->fetchAll(PDO::FETCH_COLUMN) as $upid) {
            $unlockedByMe[(int) $upid] = true;
        }
    }
    $secretMap = [];
    if (!empty($secretIds)) {
        $sPlace = implode(',', array_fill(0, count($secretIds), '?'));
        $secSt  = $pdo->prepare("SELECT id, unlock_secret_text FROM posts WHERE id IN ({$sPlace})");
        $secSt->execute($secretIds);
        foreach ($secSt->fetchAll() as $sr) {
            $secretMap[(int) $sr['id']] = (string) ($sr['unlock_secret_text'] ?? '');
        }
    }

    // 6. Thread seriyasi (thread_items)
    $threadMap = [];
    $thStmt    = $pdo->prepare(
        "SELECT id, thread_root_id, thread_order, content, created_at
         FROM posts
         WHERE thread_root_id IN ({$placeholders}) AND thread_order > 1 AND status = 'published'
         ORDER BY thread_order ASC, id ASC"
    );
    $thStmt->execute($postIds);
    foreach ($thStmt->fetchAll() as $tr) {
        $rootId = (int) $tr['thread_root_id'];
        $threadMap[$rootId][] = [
            'id'           => (int) $tr['id'],
            'thread_order' => (int) $tr['thread_order'],
            'content'      => (string) $tr['content'],
            'created_at'   => (string) $tr['created_at'],
        ];
    }

    // 7. Tarafma-taraf Debatlar (post_debates + post_debate_entries)
    $debateMap = [];
    $dStmt     = $pdo->prepare("SELECT post_id, topic, side_a_label, side_b_label FROM post_debates WHERE post_id IN ({$placeholders})");
    $dStmt->execute($postIds);
    foreach ($dStmt->fetchAll() as $dr) {
        $debateMap[(int) $dr['post_id']] = [
            'topic'        => (string) $dr['topic'],
            'side_a_label' => (string) $dr['side_a_label'],
            'side_b_label' => (string) $dr['side_b_label'],
            'side_a_count' => 0,
            'side_b_count' => 0,
            'my_side'      => null,
            'my_argument'  => null,
            'recent_a'     => [],
            'recent_b'     => [],
        ];
    }
    if (!empty($debateMap)) {
        $debIds   = array_keys($debateMap);
        $dPlace   = implode(',', array_fill(0, count($debIds), '?'));
        $deStmt   = $pdo->prepare(
            "SELECT e.post_id, e.user_id, u.username, e.side, e.argument_text
             FROM post_debate_entries e
             INNER JOIN users u ON u.id = e.user_id
             WHERE e.post_id IN ({$dPlace}) AND u.is_banned = 0
             ORDER BY e.id DESC"
        );
        $deStmt->execute($debIds);
        foreach ($deStmt->fetchAll() as $er) {
            $pid  = (int) $er['post_id'];
            $side = (string) $er['side'];
            $arg  = trim((string) ($er['argument_text'] ?? ''));
            if ($side === 'A') {
                $debateMap[$pid]['side_a_count']++;
                if ($arg !== '' && count($debateMap[$pid]['recent_a']) < 4) {
                    $debateMap[$pid]['recent_a'][] = ['username' => (string) $er['username'], 'argument' => $arg];
                }
            } else {
                $debateMap[$pid]['side_b_count']++;
                if ($arg !== '' && count($debateMap[$pid]['recent_b']) < 4) {
                    $debateMap[$pid]['recent_b'][] = ['username' => (string) $er['username'], 'argument' => $arg];
                }
            }
            if ($currentUserId > 0 && (int) $er['user_id'] === $currentUserId) {
                $debateMap[$pid]['my_side']     = $side;
                $debateMap[$pid]['my_argument'] = $arg !== '' ? $arg : null;
            }
        }
    }

    // 8. Post Donatlari (post_donations)
    $donTotalMap = [];
    $donCountMap = [];
    $donListMap  = [];
    $donGiftsMap = [];
    $dnStmt      = $pdo->prepare(
        "SELECT d.post_id, d.amount_uzs, d.provider, d.message, d.gift_code, d.gift_emoji, d.gift_name, d.created_at, u.username
         FROM post_donations d
         INNER JOIN users u ON u.id = d.sender_id
         WHERE d.post_id IN ({$placeholders}) AND u.is_banned = 0
         ORDER BY d.id DESC"
    );
    $dnStmt->execute($postIds);
    foreach ($dnStmt->fetchAll() as $dr) {
        $pid = (int) $dr['post_id'];
        $amt = (int) $dr['amount_uzs'];
        $gCode = ($dr['gift_code'] ?? null) !== null ? (string) $dr['gift_code'] : null;
        $gEmoji = ($dr['gift_emoji'] ?? null) !== null ? (string) $dr['gift_emoji'] : null;
        $gName = ($dr['gift_name'] ?? null) !== null ? (string) $dr['gift_name'] : null;
        $gifUrl = giftMediaUrlByCode($gCode);
        $donTotalMap[$pid] = ($donTotalMap[$pid] ?? 0) + $amt;
        $donCountMap[$pid] = ($donCountMap[$pid] ?? 0) + 1;
        if (!isset($donListMap[$pid]) || count($donListMap[$pid]) < 3) {
            $donListMap[$pid][] = [
                'username'   => (string) $dr['username'],
                'amount_uzs' => $amt,
                'provider'   => (string) $dr['provider'],
                'message'    => ($dr['message'] ?? null) !== null ? (string) $dr['message'] : null,
                'gift_code'  => $gCode,
                'gift_emoji' => $gEmoji,
                'gift_name'  => $gName,
                'gif_url'    => $gifUrl,
            ];
        }
        if ($gCode !== null && $gCode !== '') {
            if (!isset($donGiftsMap[$pid][$gCode])) {
                $donGiftsMap[$pid][$gCode] = [
                    'code'    => $gCode,
                    'emoji'   => $gEmoji ?: '🎁',
                    'name'    => $gName ?: $gCode,
                    'gif_url' => $gifUrl,
                    'count'   => 0,
                ];
            }
            $donGiftsMap[$pid][$gCode]['count']++;
        }
    }

    foreach ($posts as &$post) {
        $pid = (int) $post['id'];
        $lockedPaid = !empty($post['is_paid_locked']) || !empty($post['is_vip_locked']);

        $post['reactions_summary']   = $reactMap[$pid] ?? new stdClass();
        $post['my_reaction']         = $myReactMap[$pid] ?? ($post['is_liked'] ? 'like' : null);
        $post['poll']                = $lockedPaid ? null : ($pollByPost[$pid] ?? null);
        $post['images']              = $lockedPaid
            ? []
            : (!empty($mediaMap[$pid])
                ? $mediaMap[$pid]
                : ($post['image_path'] !== null ? [$post['image_path']] : []));
        $post['context_notes']       = $lockedPaid ? [] : ($notesMap[$pid] ?? []);
        $unlocked                    = !$lockedPaid && (!empty($post['is_unlocked']) || isset($unlockedByMe[$pid]));
        $post['is_unlocked']         = $unlocked;
        $post['unlock_secret_text']  = (!$lockedPaid && !empty($post['has_unlock_secret']) && $unlocked) ? ($secretMap[$pid] ?? null) : null;
        $post['thread_items']        = $lockedPaid ? [] : ($threadMap[$pid] ?? []);
        $post['debate']              = $lockedPaid ? null : ($debateMap[$pid] ?? null);
        $donTotal                    = (int) ($donTotalMap[$pid] ?? 0);
        $goalTarget                  = (int) ($post['goal_target_uzs'] ?? 0);
        $post['donations_total_uzs'] = $donTotal;
        $post['donations_count']     = (int) ($donCountMap[$pid] ?? 0);
        $post['recent_donors']       = $donListMap[$pid] ?? [];
        $post['gift_badges']         = isset($donGiftsMap[$pid]) ? array_values($donGiftsMap[$pid]) : [];
        $post['goal_percent']        = $goalTarget > 0
            ? ($donTotal >= $goalTarget ? 100 : ($donTotal > 0 ? max(1, min(99, (int) round(($donTotal * 100) / $goalTarget))) : 0))
            : 0;
    }
    unset($post);

    // 9. Viktorina (Prize Quiz) javob holatlari
    $quizPostIds = [];
    foreach ($posts as $p) {
        if (!empty($p['quiz'])) {
            $quizPostIds[] = (int) $p['id'];
        }
    }
    if (!empty($quizPostIds)) {
        $qPlace = implode(',', array_fill(0, count($quizPostIds), '?'));
        $qCntSt = $pdo->prepare("SELECT post_id, COUNT(*) AS cnt FROM quiz_answers WHERE post_id IN ({$qPlace}) GROUP BY post_id");
        $qCntSt->execute($quizPostIds);
        $qCounts = [];
        foreach ($qCntSt->fetchAll() as $qr) $qCounts[(int) $qr['post_id']] = (int) $qr['cnt'];

        $myQuiz = [];
        if ($currentUserId > 0) {
            $qmSt = $pdo->prepare(
                "SELECT qa.post_id, qa.selected_idx, qa.is_correct, qa.reward_coins, p.quiz_answer_idx
                 FROM quiz_answers qa
                 INNER JOIN posts p ON p.id = qa.post_id
                 WHERE qa.user_id = ? AND qa.post_id IN ({$qPlace})"
            );
            $qmSt->execute(array_merge([$currentUserId], $quizPostIds));
            foreach ($qmSt->fetchAll() as $qmr) {
                $myQuiz[(int) $qmr['post_id']] = $qmr;
            }
        }
        foreach ($posts as &$pRef) {
            $pidRef = (int) $pRef['id'];
            if (!empty($pRef['quiz'])) {
                $pRef['quiz']['total_answers'] = $qCounts[$pidRef] ?? 0;
                $mineQ = $myQuiz[$pidRef] ?? null;
                $pRef['quiz']['user_selected_idx'] = $mineQ ? (int) $mineQ['selected_idx'] : null;
                $pRef['quiz']['is_correct']        = $mineQ ? (bool) ((int) $mineQ['is_correct']) : null;
                if ($mineQ && $mineQ['quiz_answer_idx'] !== null) {
                    $pRef['quiz']['answer_idx'] = (int) $mineQ['quiz_answer_idx'];
                }
            }
        }
        unset($pRef);
    }

    // 10. Foydalanuvchilarning Tanga Do'koni ramka va nishonlari
    try {
        $authorIds = array_values(array_unique(array_filter(array_map(
            static fn (array $p): int => (int) ($p['user_id'] ?? 0),
            $posts
        ))));
        if (!empty($authorIds)) {
            $aPlace = implode(',', array_fill(0, count($authorIds), '?'));
            $eqSt   = $pdo->prepare("SELECT id, equipped_frame, equipped_badge FROM users WHERE id IN ({$aPlace})");
            $eqSt->execute($authorIds);
            $eqMap = [];
            foreach ($eqSt->fetchAll() as $eqr) {
                $eqMap[(int) $eqr['id']] = [
                    'frame' => ($eqr['equipped_frame'] ?? null) !== null ? (string) $eqr['equipped_frame'] : null,
                    'badge' => ($eqr['equipped_badge'] ?? null) !== null ? (string) $eqr['equipped_badge'] : null,
                ];
            }
            foreach ($posts as &$pEq) {
                $aid = (int) ($pEq['user_id'] ?? 0);
                $pEq['equipped_frame'] = $eqMap[$aid]['frame'] ?? null;
                $pEq['equipped_badge'] = $eqMap[$aid]['badge'] ?? null;
            }
            unset($pEq);
        }
    } catch (Throwable $ignore) {
    }

    return $posts;
}

/**
 * Post matnidan #hashtag larni ajratib bog'lash
 */
function syncPostHashtags(PDO $pdo, int $postId, string $content): void
{
    $del = $pdo->prepare('DELETE FROM post_hashtags WHERE post_id = :post_id');
    $del->execute([':post_id' => $postId]);

    if (!preg_match_all('/#([\p{L}\p{N}_]{2,50})/u', $content, $matches)) {
        return;
    }

    $tags = array_slice(array_unique(array_map(
        static fn (string $t): string => mb_strtolower($t, 'UTF-8'),
        $matches[1]
    )), 0, 15);

    $insTag = $pdo->prepare('INSERT IGNORE INTO hashtags (tag) VALUES (:tag)');
    $getTag = $pdo->prepare('SELECT id FROM hashtags WHERE tag = :tag LIMIT 1');
    $link   = $pdo->prepare('INSERT IGNORE INTO post_hashtags (post_id, hashtag_id) VALUES (:pid, :tid)');

    foreach ($tags as $tag) {
        $insTag->execute([':tag' => $tag]);
        $getTag->execute([':tag' => $tag]);
        $tagId = (int) $getTag->fetchColumn();
        if ($tagId > 0) {
            $link->execute([':pid' => $postId, ':tid' => $tagId]);
        }
    }
}

/**
 * Matndagi @username mention larni topib bildirishnoma yuborish
 */
function notifyMentions(PDO $pdo, int $actorId, int $postId, string $content): void
{
    if (!preg_match_all('/(?:^|\s)@([a-zA-Z0-9_]{3,30})\b/', $content, $matches)) {
        return;
    }

    $usernames = array_slice(array_unique($matches[1]), 0, 10);
    $findUser  = $pdo->prepare('SELECT id, is_banned FROM users WHERE username = :username LIMIT 1');

    foreach ($usernames as $uname) {
        $findUser->execute([':username' => $uname]);
        $target = $findUser->fetch();
        if ($target && (int) $target['is_banned'] === 0) {
            $targetId = (int) $target['id'];
            if (!isBlockedBetween($pdo, $actorId, $targetId)) {
                createNotification($pdo, $targetId, $actorId, 'mention', $postId);
            }
        }
    }
}

function getUserNotificationPrefs(PDO $pdo, int $userId): array
{
    $defaults = [
        'likes'    => true,
        'comments' => true,
        'follows'  => true,
        'messages' => true,
        'live'     => true,
        'market'   => true,
        'dnd'      => false,
    ];
    try {
        $st = $pdo->prepare('SELECT notif_prefs FROM users WHERE id = :id LIMIT 1');
        $st->execute([':id' => $userId]);
        $raw = $st->fetchColumn();
        if (is_string($raw) && $raw !== '') {
            $parsed = json_decode($raw, true);
            if (is_array($parsed)) {
                foreach ($defaults as $k => $v) {
                    if (array_key_exists($k, $parsed)) {
                        $defaults[$k] = (bool) $parsed[$k];
                    }
                }
            }
        }
    } catch (Throwable $ignore) {
    }
    return $defaults;
}

function shouldDeliverNotification(PDO $pdo, int $recipientId, int $actorId, string $type): bool
{
    if ($type === 'system') {
        return true;
    }
    $prefs = getUserNotificationPrefs($pdo, $recipientId);
    if (!empty($prefs['dnd'])) {
        return false;
    }
    $prefKey = match ($type) {
        'like'             => 'likes',
        'comment', 'mention', 'repost' => 'comments',
        'follow', 'follow_request'     => 'follows',
        'message', 'call'  => 'messages',
        'live'             => 'live',
        'donate', 'gift'   => 'market',
        default            => null,
    };
    if ($prefKey !== null && array_key_exists($prefKey, $prefs) && !$prefs[$prefKey]) {
        return false;
    }
    if ($type === 'message' || $type === 'call') {
        try {
            $st = $pdo->prepare('SELECT is_muted FROM conversation_prefs WHERE user_id = :u AND partner_id = :p LIMIT 1');
            $st->execute([':u' => $recipientId, ':p' => $actorId]);
            if ((int) ($st->fetchColumn() ?: 0) === 1) {
                return false;
            }
        } catch (Throwable $ignore) {
        }
    }
    return true;
}

function createNotification(PDO $pdo, int $recipientId, int $actorId, string $type, ?int $postId = null): void
{
    if ($recipientId <= 0 || $recipientId === $actorId) {
        return;
    }

    if (!in_array($type, ['like', 'comment', 'follow', 'mention', 'repost', 'message', 'call', 'live', 'follow_request', 'donate', 'gift', 'system'], true)) {
        return;
    }

    if (!shouldDeliverNotification($pdo, $recipientId, $actorId, $type)) {
        return;
    }

    if ($type === 'like' || $type === 'follow') {
        $del = $pdo->prepare(
            'DELETE FROM notifications
             WHERE user_id = :user_id AND actor_id = :actor_id AND type = :type AND (post_id <=> :post_id)'
        );
        $del->execute([
            ':user_id'  => $recipientId,
            ':actor_id' => $actorId,
            ':type'     => $type,
            ':post_id'  => $postId,
        ]);
    }

    $ins = $pdo->prepare(
        'INSERT INTO notifications (user_id, actor_id, type, post_id)
         VALUES (:user_id, :actor_id, :type, :post_id)'
    );
    $ins->execute([
        ':user_id'  => $recipientId,
        ':actor_id' => $actorId,
        ':type'     => $type,
        ':post_id'  => $postId,
    ]);

    try {
        sendFcmPushForNotification($pdo, $recipientId, $actorId, $type, $postId);
    } catch (Throwable $e) {
        error_log('FCM push error: ' . $e->getMessage());
    }
}

function sendFcmPushForNotification(PDO $pdo, int $recipientId, int $actorId, string $type, ?int $postId): void
{
    if (!function_exists('curl_init') || !is_file(FCM_SERVICE_ACCOUNT_PATH) || !is_readable(FCM_SERVICE_ACCOUNT_PATH)) {
        return;
    }

    $tokenStmt = $pdo->prepare(
        "SELECT fcm_token FROM device_tokens WHERE user_id = :user_id AND platform = 'android'"
    );
    $tokenStmt->execute([':user_id' => $recipientId]);
    $tokens = $tokenStmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($tokens)) {
        return;
    }

    $actorStmt = $pdo->prepare('SELECT username FROM users WHERE id = :id LIMIT 1');
    $actorStmt->execute([':id' => $actorId]);
    $actorName = (string) ($actorStmt->fetchColumn() ?: 'Foydalanuvchi');

    $body = match ($type) {
        'like'    => "@{$actorName} postingizga layk bosdi",
        'comment' => "@{$actorName} postingizga izoh qoldirdi",
        'follow'  => "@{$actorName} sizga obuna bo'ldi",
        'mention' => "@{$actorName} sizni post/izohda belgiladi",
        'repost'  => "@{$actorName} postingizni ulashdi",
        'message' => "@{$actorName} sizga shaxsiy xabar yubordi",
        'call'           => "@{$actorName} sizga qo'ng'iroq qilmoqda",
        'live'           => "@{$actorName} jonli efir boshladi",
        'follow_request' => "@{$actorName} sizga obuna bo'lishga so'rov yubordi",
        'ama'            => "@{$actorName} sizga savol yo'lladi",
        'club'           => "@{$actorName} klubda faollik qildi",
        'donate'         => "@{$actorName} postingizga donat yubordi",
        'gift'           => "@{$actorName} jonli efirda sovg'a yubordi",
        'system'         => "Administrator tomonidan rasmiy xabar",
        default          => "Yangi bildirishnoma",
    };

    $sa = json_decode((string) file_get_contents(FCM_SERVICE_ACCOUNT_PATH), true);
    if (!is_array($sa) || empty($sa['project_id']) || empty($sa['client_email']) || empty($sa['private_key'])) {
        return;
    }

    $accessToken = getGoogleOAuthToken($sa['client_email'], $sa['private_key']);
    if ($accessToken === null) {
        return;
    }

    $endpoint = sprintf(
        'https://fcm.googleapis.com/v1/projects/%s/messages:send',
        rawurlencode((string) $sa['project_id'])
    );

    foreach ($tokens as $fcmToken) {
        $payload = [
            'message' => [
                'token' => (string) $fcmToken,
                'notification' => [
                    'title' => 'Subtext',
                    'body'  => $body,
                ],
                'data' => [
                    'type'     => $type,
                    'post_id'  => $postId !== null ? (string) $postId : '',
                    'actor_id' => (string) $actorId,
                ],
            ],
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 2,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $accessToken,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 404 || ($code === 400 && is_string($resp) && str_contains($resp, 'UNREGISTERED'))) {
            $delToken = $pdo->prepare('DELETE FROM device_tokens WHERE fcm_token = :tok');
            $delToken->execute([':tok' => (string) $fcmToken]);
        }
    }
}

function getGoogleOAuthToken(string $clientEmail, string $privateKey): ?string
{
    $now = time();
    $b64 = static fn (string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');

    $header = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = $b64((string) json_encode([
        'iss'   => $clientEmail,
        'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    ]));

    $signingInput = $header . '.' . $claims;
    $signature    = '';
    if (!openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
        return null;
    }

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 2,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $signingInput . '.' . $b64($signature),
        ]),
    ]);
    $raw = curl_exec($ch);
    curl_close($ch);

    $data = is_string($raw) ? json_decode($raw, true) : null;
    return is_array($data) && !empty($data['access_token']) ? (string) $data['access_token'] : null;
}

/**
 * Email yuborish (SMTP sozlangan bo'lsa soket SMTP, aks holda mail() yoki local log)
 */
function sendAppEmail(string $to, string $subject, string $body): bool
{
    if (SMTP_HOST !== '' && SMTP_USER !== '' && SMTP_PASS !== '') {
        return sendSmtpEmail($to, $subject, $body);
    }

    if (APP_ENV === 'local') {
        error_log(sprintf('[LOCAL MAIL] To: %s | Subject: %s | Body: %s', $to, $subject, $body));
        return true;
    }

    $headers = sprintf(
        "From: %s <%s>\r\nContent-Type: text/plain; charset=UTF-8\r\n",
        MAIL_FROM_NAME,
        MAIL_FROM
    );
    return @mail($to, $subject, $body, $headers);
}

function sendSmtpEmail(string $to, string $subject, string $body): bool
{
    $scheme = SMTP_PORT === 465 ? 'ssl://' : 'tcp://';
    $socket = @stream_socket_client($scheme . SMTP_HOST . ':' . SMTP_PORT, $errno, $errstr, 5);
    if (!$socket) {
        error_log("SMTP connect error: {$errstr} ({$errno})");
        return false;
    }

    $read = static function () use ($socket): string {
        $resp = '';
        while (($line = fgets($socket, 515)) !== false) {
            $resp .= $line;
            if (strlen($line) >= 4 && $line[3] === ' ') {
                break;
            }
        }
        return $resp;
    };
    $cmd = static function (string $command) use ($socket, $read): string {
        fwrite($socket, $command . "\r\n");
        return $read();
    };

    $read();
    $cmd('EHLO localhost');
    if (SMTP_PORT === 587) {
        $cmd('STARTTLS');
        @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $cmd('EHLO localhost');
    }

    $cmd('AUTH LOGIN');
    $cmd(base64_encode(SMTP_USER));
    $authResp = $cmd(base64_encode(SMTP_PASS));
    if (!str_starts_with($authResp, '235')) {
        fclose($socket);
        return false;
    }

    $cmd('MAIL FROM:<' . MAIL_FROM . '>');
    $cmd('RCPT TO:<' . $to . '>');
    $cmd('DATA');
    $msg = "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n"
        . "To: <{$to}>\r\n"
        . "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
        . $body . "\r\n.";
    $dataResp = $cmd($msg);
    $cmd('QUIT');
    fclose($socket);

    return str_starts_with($dataResp, '250');
}

function normalizePhoneNumber(string $raw): ?string
{
    $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', trim($raw));
    if ($cleaned === null || $cleaned === '') {
        return null;
    }
    if (str_starts_with($cleaned, '00')) {
        $cleaned = '+' . substr($cleaned, 2);
    }
    if (preg_match('/^\d{9}$/', $cleaned)) {
        $cleaned = '+998' . $cleaned;
    } elseif (preg_match('/^998\d{9}$/', $cleaned)) {
        $cleaned = '+' . $cleaned;
    }
    return preg_match('/^\+[1-9]\d{8,14}$/', $cleaned) ? $cleaned : null;
}

function hasSmsGatewayConfigured(): bool
{
    if (SMS_PROVIDER === 'eskiz' && ESKIZ_EMAIL !== '' && ESKIZ_PASSWORD !== '') {
        return true;
    }
    if (SMS_PROVIDER === 'webhook' && SMS_WEBHOOK_URL !== '') {
        return true;
    }
    return false;
}

function sendAppSms(string $phone, string $message): array
{
    if (SMS_PROVIDER === 'eskiz' && ESKIZ_EMAIL !== '' && ESKIZ_PASSWORD !== '' && function_exists('curl_init')) {
        $authCh = curl_init('https://notify.eskiz.uz/api/auth/login');
        curl_setopt_array($authCh, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_POSTFIELDS     => ['email' => ESKIZ_EMAIL, 'password' => ESKIZ_PASSWORD],
        ]);
        $authRaw = curl_exec($authCh);
        curl_close($authCh);
        $authJson = is_string($authRaw) ? json_decode($authRaw, true) : null;
        $eskizToken = (string) ($authJson['data']['token'] ?? '');
        if ($eskizToken !== '') {
            $smsCh = curl_init('https://notify.eskiz.uz/api/message/sms/send');
            curl_setopt_array($smsCh, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $eskizToken],
                CURLOPT_POSTFIELDS     => [
                    'mobile_phone' => ltrim($phone, '+'),
                    'message'      => $message,
                    'from'         => ESKIZ_FROM,
                ],
            ]);
            $smsRaw = curl_exec($smsCh);
            $code   = (int) curl_getinfo($smsCh, CURLINFO_HTTP_CODE);
            curl_close($smsCh);
            return ['ok' => $code >= 200 && $code < 300, 'driver' => 'eskiz', 'raw' => $smsRaw];
        }
    }

    if (SMS_PROVIDER === 'webhook' && SMS_WEBHOOK_URL !== '' && function_exists('curl_init')) {
        $headers = ['Content-Type: application/json'];
        if (SMS_WEBHOOK_TOKEN !== '') {
            $headers[] = 'Authorization: Bearer ' . SMS_WEBHOOK_TOKEN;
        }
        $ch = curl_init(SMS_WEBHOOK_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 5,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_POSTFIELDS     => json_encode(['phone' => $phone, 'message' => $message], JSON_UNESCAPED_UNICODE),
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['ok' => $code >= 200 && $code < 300, 'driver' => 'webhook', 'raw' => $raw];
    }

    error_log(sprintf('[LOCAL SMS] To: %s | Message: %s', $phone, $message));
    return ['ok' => true, 'driver' => 'local'];
}

function isSchemaDriftException(PDOException $e): bool
{
    $state = (string) $e->getCode();
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    return $state === '42S22' || $state === '42S02' || $driverCode === 1054 || $driverCode === 1146;
}

function tryAutoSyncSchemaOnError(PDO $pdo, PDOException $e): bool
{
    static $attempted = false;
    if ($attempted || !isSchemaDriftException($e)) {
        return false;
    }
    $attempted = true;
    $syncFile = __DIR__ . '/schema_sync.php';
    if (!is_file($syncFile)) {
        return false;
    }
    require_once $syncFile;
    try {
        ensureSchemaSynced($pdo);
        return true;
    } catch (Throwable $syncErr) {
        error_log('Schema auto-sync failed: ' . $syncErr->getMessage());
        return false;
    }
}

function executeWithSchemaSync(PDO $pdo, callable $fn, string $logPrefix = 'PDO'): never
{
    try {
        $fn();
        exit;
    } catch (PDOException $e) {
        if (tryAutoSyncSchemaOnError($pdo, $e)) {
            try {
                $fn();
                exit;
            } catch (PDOException $retryEx) {
                $e = $retryEx;
            }
        }
        error_log($logPrefix . ' PDO error: ' . $e->getMessage());
        jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
    }
}

function grantReferralBonusIfEligible(PDO $pdo, int $newUserId, string $refCode): ?array
{
    $cleanRef = ltrim(trim($refCode), '@');
    if ($cleanRef === '' || !preg_match('/^[a-zA-Z0-9_]{3,30}$/', $cleanRef)) {
        return null;
    }
    try {
        $st = $pdo->prepare('SELECT id, username FROM users WHERE username = :u AND is_banned = 0 LIMIT 1');
        $st->execute([':u' => $cleanRef]);
        $inviter = $st->fetch();
        if (!$inviter || (int) $inviter['id'] === $newUserId) {
            return null;
        }
        $inviterId = (int) $inviter['id'];
        $pdo->prepare('UPDATE users SET referred_by_id = :inv, coins_balance = coins_balance + 20 WHERE id = :me AND referred_by_id IS NULL')
            ->execute([':inv' => $inviterId, ':me' => $newUserId]);
        $pdo->prepare('UPDATE users SET coins_balance = coins_balance + 30 WHERE id = :inv')
            ->execute([':inv' => $inviterId]);
        createNotification($pdo, $inviterId, $newUserId, 'system', null);
        return ['inviter_id' => $inviterId, 'inviter_username' => (string) $inviter['username'], 'bonus_coins' => 20, 'inviter_bonus' => 30];
    } catch (Throwable $e) {
        error_log('Referral bonus warning: ' . $e->getMessage());
        return null;
    }
}

function applyDiscountCoupon(PDO $pdo, int $creatorId, string $rawCode, string $targetType, int $basePrice): array
{
    $code = strtoupper(trim($rawCode));
    if ($code === '' || $basePrice <= 0) {
        return ['final_price' => $basePrice, 'discount_amount' => 0, 'coupon_code' => null, 'discount_percent' => 0];
    }

    $st = $pdo->prepare('SELECT * FROM discount_coupons WHERE code = :c LIMIT 1 FOR UPDATE');
    $st->execute([':c' => $code]);
    $coupon = $st->fetch();
    if (!$coupon || (int) $coupon['is_active'] !== 1) {
        throw new RuntimeException('Promo-kod topilmadi yoki faol emas');
    }
    if ((int) $coupon['creator_id'] !== $creatorId) {
        throw new RuntimeException('Bu promo-kod ushbu sotuvchi / tashkilotchi uchun amal qilmaydi');
    }
    if ($coupon['target_type'] !== 'all' && $coupon['target_type'] !== $targetType) {
        throw new RuntimeException('Promo-kod ushbu bo\'lim uchun emas');
    }
    if ($coupon['expires_at'] !== null && strtotime((string) $coupon['expires_at']) < time()) {
        throw new RuntimeException('Promo-kod muddati tugagan');
    }
    $maxUses  = (int) $coupon['max_uses'];
    $usedCnt  = (int) $coupon['used_count'];
    if ($maxUses > 0 && $usedCnt >= $maxUses) {
        throw new RuntimeException('Promo-kod ishlatish limiti tugagan');
    }

    $pct = max(1, min(80, (int) $coupon['discount_percent']));
    $discount = (int) floor($basePrice * $pct / 100);
    if ($discount >= $basePrice) {
        $discount = max(0, $basePrice - 1);
    }
    $finalPrice = max(1, $basePrice - $discount);

    $pdo->prepare('UPDATE discount_coupons SET used_count = used_count + 1 WHERE id = :id')
        ->execute([':id' => (int) $coupon['id']]);

    return [
        'final_price'      => $finalPrice,
        'discount_amount'  => $discount,
        'coupon_code'      => $code,
        'discount_percent' => $pct,
    ];
}

require_once __DIR__ . '/payments_lib.php';
