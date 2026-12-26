<?php
declare(strict_types=1);

/**
 * Web Installer (O'rnatish ustasi) — Xosting va Localhost uchun
 * DB ulanishi, jadvallar importi, sayt nomi, muhit, admin yaratish va config.local.php generatsiyasi.
 */

ini_set('display_errors', '0');
error_reporting(E_ALL);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$apiDir          = __DIR__ . '/api';
$uploadsDir      = __DIR__ . '/uploads';
$lockFile        = $apiDir . '/.install.lock';
$localConfigFile = $apiDir . '/config.local.php';
$manifestFile    = __DIR__ . '/manifest.json';

$isInstalled = is_file($lockFile) || is_file($localConfigFile);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

if (empty($_SESSION['install_csrf'])) {
    $_SESSION['install_csrf'] = bin2hex(random_bytes(24));
}
$csrfToken = (string) $_SESSION['install_csrf'];

function installJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function findSchemaFile(): ?string
{
    $candidates = [
        dirname(__DIR__) . '/database.sql',
        __DIR__ . '/api/schema.sql',
    ];
    foreach ($candidates as $path) {
        if (is_file($path) && is_readable($path)) {
            return $path;
        }
    }
    return null;
}

function parseDbHostPort(string $rawHost, string $rawPort): array
{
    $host = trim($rawHost);
    $port = trim($rawPort);
    if (str_contains($host, ':') && !str_starts_with($host, '[')) {
        [$h, $p] = explode(':', $host, 2);
        if ($h !== '' && ctype_digit($p)) {
            $host = trim($h);
            $port = $p;
        }
    }
    if ($port === '' || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        $port = '3306';
    }
    return [$host, $port];
}

function connectMysql(string $host, string $port, string $dbName, string $user, string $pass, bool $withDb = true): PDO
{
    $dsn = 'mysql:host=' . $host . ';port=' . $port . ($withDb ? ';dbname=' . $dbName : '') . ';charset=utf8mb4';
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET NAMES utf8mb4");
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

/**
 * SQL matnini string literal va kommentariyalarni buzmasdan ; bo'yicha bo'ladi.
 *
 * @return list<string>
 */
function splitSqlStatements(string $sql): array
{
    $statements = [];
    $buf        = '';
    $len        = strlen($sql);
    $inSingle   = false;
    $inDouble   = false;
    $inBacktick = false;
    $inLineComm = false;
    $inBlockCom = false;

    for ($i = 0; $i < $len; $i++) {
        $ch   = $sql[$i];
        $next = $i + 1 < $len ? $sql[$i + 1] : '';

        if ($inLineComm) {
            if ($ch === "\n") {
                $inLineComm = false;
            }
            continue;
        }
        if ($inBlockCom) {
            if ($ch === '*' && $next === '/') {
                $inBlockCom = false;
                $i++;
            }
            continue;
        }

        if (!$inSingle && !$inDouble && !$inBacktick) {
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || $sql[$i + 2] === ' ' || $sql[$i + 2] === "\t" || $sql[$i + 2] === "\r" || $sql[$i + 2] === "\n")) {
                $inLineComm = true;
                $i++;
                continue;
            }
            if ($ch === '#') {
                $inLineComm = true;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockCom = true;
                $i++;
                continue;
            }
        }

        if ($ch === "'" && !$inDouble && !$inBacktick) {
            if ($inSingle && $next === "'") {
                $buf .= "''";
                $i++;
                continue;
            }
            $backslashes = 0;
            for ($k = $i - 1; $k >= 0 && $sql[$k] === '\\'; $k--) {
                $backslashes++;
            }
            if ($backslashes % 2 === 0) {
                $inSingle = !$inSingle;
            }
        } elseif ($ch === '"' && !$inSingle && !$inBacktick) {
            $backslashes = 0;
            for ($k = $i - 1; $k >= 0 && $sql[$k] === '\\'; $k--) {
                $backslashes++;
            }
            if ($backslashes % 2 === 0) {
                $inDouble = !$inDouble;
            }
        } elseif ($ch === '`' && !$inSingle && !$inDouble) {
            $inBacktick = !$inBacktick;
        }

        if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
            $trimmed = trim($buf);
            if ($trimmed !== '') {
                $statements[] = $trimmed;
            }
            $buf = '';
            continue;
        }

        $buf .= $ch;
    }

    $trimmed = trim($buf);
    if ($trimmed !== '') {
        $statements[] = $trimmed;
    }

    return $statements;
}

function normalizeInstallPhone(string $raw): ?string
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

function detectCurrentUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $scheme = $https ? 'https' : 'http';
    $host   = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $dir    = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/install.php'))), '/');
    return $scheme . '://' . $host . ($dir !== '' && $dir !== '.' ? $dir : '');
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'POST') {
    if ($isInstalled) {
        installJson([
            'success' => false,
            'error'   => "Platforma allaqachon o'rnatilgan. Qayta o'rnatish uchun FTP/cPanel orqali api/.install.lock va api/config.local.php fayllarini o'chiring.",
        ], 403);
    }

    $rawBody = file_get_contents('php://input');
    $input   = is_string($rawBody) && trim($rawBody) !== '' ? json_decode($rawBody, true) : $_POST;
    if (!is_array($input)) {
        installJson(['success' => false, 'error' => "Noto'g'ri so'rov formati"], 400);
    }

    $sentCsrf = (string) ($input['csrf_token'] ?? '');
    if ($sentCsrf === '' || !hash_equals($csrfToken, $sentCsrf)) {
        installJson(['success' => false, 'error' => 'Xavfsizlik tokeni (CSRF) eskirgan. Sahifani yangilang.'], 403);
    }

    $action = trim((string) ($input['action'] ?? ''));

    [$dbHost, $dbPort] = parseDbHostPort(
        (string) ($input['db_host'] ?? 'localhost'),
        (string) ($input['db_port'] ?? '3306')
    );
    $dbName   = trim((string) ($input['db_name'] ?? ''));
    $dbUser   = trim((string) ($input['db_user'] ?? ''));
    $dbPass   = (string) ($input['db_pass'] ?? '');
    $createDb = !empty($input['create_db']);

    if ($dbHost === '' || $dbName === '' || $dbUser === '') {
        installJson(['success' => false, 'error' => 'DB Host, Baza nomi va DB foydalanuvchi kiritilishi shart'], 422);
    }
    if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/', $dbName)) {
        installJson(['success' => false, 'error' => "Baza nomi faqat lotin harflari, raqam, _ va - dan iborat bo'lishi kerak"], 422);
    }

    if ($action === 'test_db') {
        try {
            $createdNow = false;
            try {
                $pdo = connectMysql($dbHost, $dbPort, $dbName, $dbUser, $dbPass, true);
            } catch (PDOException $firstEx) {
                if (!$createDb || !str_contains($firstEx->getMessage(), '1049')) {
                    throw $firstEx;
                }
                $tmp = connectMysql($dbHost, $dbPort, '', $dbUser, $dbPass, false);
                $tmp->exec(sprintf('CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $dbName));
                $pdo        = connectMysql($dbHost, $dbPort, $dbName, $dbUser, $dbPass, true);
                $createdNow = true;
            }

            $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
            $tables  = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
            installJson([
                'success'     => true,
                'message'     => sprintf(
                    'Ulanish muvaffaqiyatli! MySQL/MariaDB %s | Mavjud jadvallar: %d ta%s',
                    $version,
                    count($tables),
                    $createdNow ? ' (yangi baza yaratildi)' : ''
                ),
                'table_count' => count($tables),
                'db_version'  => $version,
            ]);
        } catch (Throwable $e) {
            installJson([
                'success' => false,
                'error'   => 'Bazaga ulanib bo\'lmadi: ' . $e->getMessage(),
            ], 422);
        }
    }

    if ($action === 'install') {
        $appName    = trim((string) ($input['app_name'] ?? 'Subtext'));
        $appTagline = trim((string) ($input['app_tagline'] ?? "Satrlar orasidagi ma'no"));
        $appUrl     = rtrim(trim((string) ($input['app_url'] ?? detectCurrentUrl())), '/');
        $appEnv     = ($input['app_env'] ?? 'prod') === 'local' ? 'local' : 'prod';
        $origin     = trim((string) ($input['allowed_origin'] ?? '*')) ?: '*';

        if ($appName === '' || mb_strlen($appName, 'UTF-8') > 40) {
            installJson(['success' => false, 'error' => 'Sayt / tarmoq nomi 1-40 belgi bo\'lishi kerak'], 422);
        }

        $adminUsername = trim((string) ($input['admin_username'] ?? 'admin'));
        $adminEmail    = mb_strtolower(trim((string) ($input['admin_email'] ?? '')), 'UTF-8');
        $adminPhoneRaw = trim((string) ($input['admin_phone'] ?? ''));
        $adminPass     = (string) ($input['admin_password'] ?? '');
        $adminPassConf = (string) ($input['admin_password_confirm'] ?? '');
        $createWelcome = !empty($input['create_welcome_post']);

        if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $adminUsername)) {
            installJson(['success' => false, 'error' => 'Admin username 3-30 ta lotin harfi, raqam yoki _ bo\'lishi kerak'], 422);
        }
        if ($adminEmail !== '' && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) === false) {
            installJson(['success' => false, 'error' => 'Admin email manzili noto\'g\'ri'], 422);
        }
        $adminPhone = null;
        if ($adminPhoneRaw !== '') {
            $adminPhone = normalizeInstallPhone($adminPhoneRaw);
            if ($adminPhone === null) {
                installJson(['success' => false, 'error' => 'Telefon raqami xalqaro formatda bo\'lishi kerak (masalan: +998901234567)'], 422);
            }
        }
        if (mb_strlen($adminPass, 'UTF-8') < 6 || mb_strlen($adminPass, 'UTF-8') > 128) {
            installJson(['success' => false, 'error' => 'Admin paroli 6-128 belgi orasida bo\'lishi kerak'], 422);
        }
        if ($adminPass !== $adminPassConf) {
            installJson(['success' => false, 'error' => 'Admin paroli va tasdiqlash paroli mos emas'], 422);
        }

        $schemaFile = findSchemaFile();
        if ($schemaFile === null) {
            installJson(['success' => false, 'error' => 'Schema fayli topilmadi (api/schema.sql yoki database.sql)'], 500);
        }
        if (!is_dir($apiDir) || !is_writable($apiDir)) {
            installJson(['success' => false, 'error' => 'api/ papkasiga yozish ruxsati (chmod 755/775) yo\'q'], 500);
        }
        if (!is_dir($uploadsDir)) {
            @mkdir($uploadsDir, 0755, true);
        }
        if (!is_dir($uploadsDir) || !is_writable($uploadsDir)) {
            installJson(['success' => false, 'error' => 'uploads/ papkasiga yozish ruxsati (chmod 755/775) yo\'q'], 500);
        }

        try {
            try {
                $pdo = connectMysql($dbHost, $dbPort, $dbName, $dbUser, $dbPass, true);
            } catch (PDOException $firstEx) {
                if (!$createDb || !str_contains($firstEx->getMessage(), '1049')) {
                    throw $firstEx;
                }
                $tmp = connectMysql($dbHost, $dbPort, '', $dbUser, $dbPass, false);
                $tmp->exec(sprintf('CREATE DATABASE IF NOT EXISTS `%s` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', $dbName));
                $pdo = connectMysql($dbHost, $dbPort, $dbName, $dbUser, $dbPass, true);
            }

            $rawSql = (string) file_get_contents($schemaFile);
            $stmts  = splitSqlStatements($rawSql);
            foreach ($stmts as $stmtSql) {
                if (preg_match('/^\s*(CREATE\s+DATABASE|USE|SET\s+NAMES|SET\s+time_zone)\b/i', $stmtSql)) {
                    continue;
                }
                $pdo->exec($stmtSql);
            }

            $phoneMode = ($input['phone_auth_mode'] ?? 'direct') === 'otp' ? 'otp' : 'direct';
            $upsertSet = $pdo->prepare(
                'INSERT INTO site_settings (setting_key, setting_value)
                 VALUES (:k, :v)
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
            );
            foreach ([
                'site_name'       => $appName,
                'site_tagline'    => $appTagline,
                'phone_auth_mode' => $phoneMode,
            ] as $k => $v) {
                $upsertSet->execute([':k' => $k, ':v' => $v]);
            }

            $pdo->beginTransaction();
            try {
                $pdo->exec("UPDATE users SET role = 'user' WHERE role = 'admin'");
                $findStmt = $pdo->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
                $findStmt->execute([':u' => $adminUsername]);
                $existingAdmin = $findStmt->fetch();

                $passHash = password_hash($adminPass, PASSWORD_DEFAULT);
                if ($existingAdmin) {
                    $adminId = (int) $existingAdmin['id'];
                    $upd = $pdo->prepare(
                        "UPDATE users
                         SET password_hash = :ph,
                             role = 'admin',
                             is_banned = 0,
                             ban_reason = NULL,
                             email = COALESCE(:em, email),
                             phone = COALESCE(:pn, phone),
                             email_verified = CASE WHEN COALESCE(:em2, email) IS NOT NULL THEN 1 ELSE email_verified END,
                             phone_verified = CASE WHEN COALESCE(:pn2, phone) IS NOT NULL THEN 1 ELSE phone_verified END
                         WHERE id = :id"
                    );
                    $upd->execute([
                        ':ph'  => $passHash,
                        ':em'  => $adminEmail !== '' ? $adminEmail : null,
                        ':pn'  => $adminPhone,
                        ':em2' => $adminEmail !== '' ? $adminEmail : null,
                        ':pn2' => $adminPhone,
                        ':id'  => $adminId,
                    ]);
                } else {
                    $ins = $pdo->prepare(
                        "INSERT INTO users (username, email, phone, password_hash, role, email_verified, phone_verified)
                         VALUES (:u, :em, :pn, :ph, 'admin', :ev, :pv)"
                    );
                    $ins->execute([
                        ':u'  => $adminUsername,
                        ':em' => $adminEmail !== '' ? $adminEmail : null,
                        ':pn' => $adminPhone,
                        ':ph' => $passHash,
                        ':ev' => $adminEmail !== '' ? 1 : 0,
                        ':pv' => $adminPhone !== null ? 1 : 0,
                    ]);
                    $adminId = (int) $pdo->lastInsertId();
                }

                if ($createWelcome) {
                    $postCnt = (int) $pdo->query('SELECT COUNT(*) FROM posts')->fetchColumn();
                    if ($postCnt === 0) {
                        $welcomeText = sprintf(
                            "Assalomu alaykum! %s platformasiga xush kelibsiz 🎉\n\nBirinchi postingizni yozing, klublarga qo'shiling va do'stlar orttiring. #welcome",
                            $appName
                        );
                        $pdo->prepare("INSERT INTO posts (user_id, content, status) VALUES (:uid, :c, 'published')")
                            ->execute([':uid' => $adminId, ':c' => $welcomeText]);
                    }
                }
                $pdo->commit();
            } catch (Throwable $txEx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txEx;
            }

            $hostDomain = parse_url($appUrl, PHP_URL_HOST) ?: 'example.com';
            $mailFrom   = trim((string) ($input['mail_from'] ?? '')) ?: ('noreply@' . $hostDomain);
            $smtpPort   = (int) ($input['smtp_port'] ?? 587);
            if ($smtpPort <= 0 || $smtpPort > 65535) {
                $smtpPort = 587;
            }
            $smsProvider = in_array((string) ($input['sms_provider'] ?? 'log'), ['log', 'eskiz', 'webhook'], true)
                ? (string) $input['sms_provider']
                : 'log';

            $consts = [
                'APP_ENV'           => $appEnv,
                'APP_NAME'          => $appName,
                'APP_TAGLINE'       => $appTagline,
                'APP_URL'           => $appUrl,
                'DB_HOST'           => $dbHost,
                'DB_PORT'           => $dbPort,
                'DB_NAME'           => $dbName,
                'DB_USER'           => $dbUser,
                'DB_PASS'           => $dbPass,
                'DB_CHARSET'        => 'utf8mb4',
                'ALLOWED_ORIGIN'    => $origin,
                'SMTP_HOST'         => trim((string) ($input['smtp_host'] ?? '')),
                'SMTP_PORT'         => $smtpPort,
                'SMTP_USER'         => trim((string) ($input['smtp_user'] ?? '')),
                'SMTP_PASS'         => (string) ($input['smtp_pass'] ?? ''),
                'MAIL_FROM'         => $mailFrom,
                'MAIL_FROM_NAME'    => $appName,
                'SMS_PROVIDER'      => $smsProvider,
                'ESKIZ_EMAIL'       => trim((string) ($input['eskiz_email'] ?? '')),
                'ESKIZ_PASSWORD'    => (string) ($input['eskiz_password'] ?? ''),
                'ESKIZ_FROM'        => trim((string) ($input['eskiz_from'] ?? '4546')) ?: '4546',
                'SMS_WEBHOOK_URL'   => trim((string) ($input['sms_webhook_url'] ?? '')),
                'SMS_WEBHOOK_TOKEN' => trim((string) ($input['sms_webhook_token'] ?? '')),
                'PAYME_MERCHANT_ID' => trim((string) ($input['payme_merchant_id'] ?? '')),
                'PAYME_SECRET_KEY'  => trim((string) ($input['payme_secret_key'] ?? '')),
                'CLICK_MERCHANT_ID' => trim((string) ($input['click_merchant_id'] ?? '')),
                'CLICK_SERVICE_ID'  => trim((string) ($input['click_service_id'] ?? '')),
                'CLICK_SECRET_KEY'  => trim((string) ($input['click_secret_key'] ?? '')),
                'GEMINI_API_KEY'    => trim((string) ($input['gemini_api_key'] ?? '')),
                'WEBRTC_TURN_URL'   => trim((string) ($input['webrtc_turn_url'] ?? '')),
                'WEBRTC_TURN_USER'  => trim((string) ($input['webrtc_turn_user'] ?? '')),
                'WEBRTC_TURN_PASS'  => (string) ($input['webrtc_turn_pass'] ?? ''),
            ];

            $lines = [
                '<?php',
                'declare(strict_types=1);',
                '',
                "if (basename((string) (\$_SERVER['SCRIPT_FILENAME'] ?? '')) === 'config.local.php') {",
                '    http_response_code(403);',
                '    exit;',
                '}',
                '',
                '// Generated by install.php on ' . gmdate('c'),
            ];
            foreach ($consts as $constName => $constVal) {
                $lines[] = sprintf('define(%s, %s);', var_export($constName, true), var_export($constVal, true));
            }
            $lines[] = '';

            if (file_put_contents($localConfigFile, implode("\n", $lines), LOCK_EX) === false) {
                throw new RuntimeException('api/config.local.php faylini yozib bo\'lmadi');
            }
            @chmod($localConfigFile, 0640);

            if (is_file($manifestFile) && is_writable($manifestFile)) {
                $manifestData = json_decode((string) file_get_contents($manifestFile), true);
                if (is_array($manifestData)) {
                    $manifestData['name']       = $appName . ' — Ijtimoiy tarmoq';
                    $manifestData['short_name'] = mb_substr($appName, 0, 20, 'UTF-8');
                    if ($appTagline !== '') {
                        $manifestData['description'] = $appTagline;
                    }
                    @file_put_contents(
                        $manifestFile,
                        json_encode($manifestData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n",
                        LOCK_EX
                    );
                }
            }

            if (file_put_contents($lockFile, 'installed_at=' . gmdate('c') . "\napp_name=" . $appName . "\n", LOCK_EX) === false) {
                throw new RuntimeException('api/.install.lock faylini yaratib bo\'lmadi');
            }
            @chmod($lockFile, 0640);

            installJson([
                'success'        => true,
                'message'        => "{$appName} muvaffaqiyatli o'rnatildi!",
                'app_name'       => $appName,
                'admin_username' => $adminUsername,
                'redirect'       => 'login.html',
            ]);
        } catch (Throwable $e) {
            installJson([
                'success' => false,
                'error'   => 'O\'rnatish xatoligi: ' . $e->getMessage(),
            ], 500);
        }
    }

    installJson(['success' => false, 'error' => 'Noma\'lum amal'], 400);
}

$schemaFound = findSchemaFile() !== null;
$apiWritable = is_dir($apiDir) && is_writable($apiDir);
$uploadsWritable = is_dir($uploadsDir) ? is_writable($uploadsDir) : is_writable(__DIR__);
$phpOk = version_compare(PHP_VERSION, '8.0.0', '>=');
$reqExts = [
    'pdo'       => extension_loaded('pdo'),
    'pdo_mysql' => extension_loaded('pdo_mysql'),
    'json'      => extension_loaded('json'),
    'mbstring'  => extension_loaded('mbstring'),
    'fileinfo'  => extension_loaded('fileinfo'),
];
$allReady = $phpOk && $schemaFound && $apiWritable && $uploadsWritable && !in_array(false, $reqExts, true);
$defaultUrl = detectCurrentUrl();
$isLocalHost = str_contains($defaultUrl, 'localhost') || str_contains($defaultUrl, '127.0.0.1');
?>
<!DOCTYPE html>
<html lang="uz">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>O'rnatish ustasi (Installer) — Ijtimoiy Tarmoq</title>
    <link rel="icon" href="icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="style.css?v=31">
    <style>
        .install-wrap {
            min-height: 100dvh;
            padding: 28px 14px 48px;
            display: flex;
            align-items: flex-start;
            justify-content: center;
        }
        .install-card {
            width: 100%;
            max-width: 720px;
            padding: 26px 24px;
            display: flex;
            flex-direction: column;
            gap: 18px;
        }
        .install-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .install-brand {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .install-checks {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 8px;
        }
        .check-pill {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            padding: 8px 11px;
            border-radius: var(--radius-xs);
            border: 1px solid var(--border);
            background: var(--surface-soft);
            font-size: 0.82rem;
            font-weight: 600;
        }
        .check-pill.ok {
            border-color: rgba(16, 185, 129, 0.35);
            background: var(--success-soft);
            color: var(--success-text);
        }
        .check-pill.fail {
            border-color: rgba(225, 29, 72, 0.35);
            background: var(--danger-soft);
            color: var(--danger);
        }
        .install-section {
            padding: 16px;
            border-radius: var(--radius-sm);
            background: var(--surface-soft);
            border: 1px solid var(--border);
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .install-section h2 {
            margin: 0;
            font-size: 1rem;
            font-weight: 800;
        }
        .install-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }
        .install-grid .full {
            grid-column: 1 / -1;
        }
        .install-section select {
            width: 100%;
            min-height: 40px;
            padding: 8px 12px;
            border: 1px solid var(--border-strong);
            border-radius: var(--radius-sm);
            background: var(--surface);
            color: var(--text);
            font: inherit;
            font-size: 0.92rem;
        }
        .install-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
        }
        .install-details {
            border: 1px dashed var(--border-strong);
            border-radius: var(--radius-sm);
            padding: 12px 14px;
            background: var(--surface);
        }
        .install-details summary {
            cursor: pointer;
            font-weight: 700;
            font-size: 0.92rem;
            color: var(--primary);
        }
        .install-details[open] summary {
            margin-bottom: 12px;
        }
        @media (max-width: 600px) {
            .install-card {
                padding: 18px 14px;
            }
            .install-grid {
                grid-template-columns: 1fr;
            }
            .install-actions .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
    <main class="install-wrap">
        <section class="card install-card">
            <div class="install-head">
                <div class="install-brand">
                    <span class="brand-logo" id="previewLogo">S</span>
                    <div>
                        <h1 style="margin:0;font-size:1.35rem;font-weight:800;" id="previewTitle">O'rnatish ustasi</h1>
                        <div class="muted" style="font-size:0.86rem;">Xosting va Localhost uchun tezkor sozlash</div>
                    </div>
                </div>
                <button type="button" id="installThemeBtn" class="btn btn-secondary btn-sm">Mavzu</button>
            </div>

<?php if ($isInstalled): ?>
            <div class="alert success" style="margin-bottom:0;">
                <strong>Platforma allaqachon o'rnatilgan!</strong><br>
                Xavfsizlik sababli <code>install.php</code> bloklangan. Agar qayta sozlamoqchi bo'lsangiz, hosting fayl menejeridan
                <code>api/.install.lock</code> va <code>api/config.local.php</code> fayllarini o'chiring.
            </div>
            <div class="install-actions">
                <a href="login.html" class="btn btn-secondary">Kirish sahifasi</a>
                <a href="index.html" class="btn btn-primary">Asosiy lentaga o'tish</a>
            </div>
<?php else: ?>
            <div class="install-checks">
                <div class="check-pill <?= $phpOk ? 'ok' : 'fail' ?>"><span>PHP <?= htmlspecialchars(PHP_VERSION, ENT_QUOTES, 'UTF-8') ?></span><span><?= $phpOk ? 'OK' : '8.0+' ?></span></div>
                <?php foreach ($reqExts as $extName => $loaded): ?>
                    <div class="check-pill <?= $loaded ? 'ok' : 'fail' ?>"><span>ext: <?= htmlspecialchars($extName, ENT_QUOTES, 'UTF-8') ?></span><span><?= $loaded ? 'OK' : 'Yo\'q' ?></span></div>
                <?php endforeach; ?>
                <div class="check-pill <?= $apiWritable ? 'ok' : 'fail' ?>"><span>api/ yozish</span><span><?= $apiWritable ? 'OK' : 'Ruxsat yo\'q' ?></span></div>
                <div class="check-pill <?= $uploadsWritable ? 'ok' : 'fail' ?>"><span>uploads/</span><span><?= $uploadsWritable ? 'OK' : 'Ruxsat yo\'q' ?></span></div>
                <div class="check-pill <?= $schemaFound ? 'ok' : 'fail' ?>"><span>SQL sxema</span><span><?= $schemaFound ? 'OK' : 'Topilmadi' ?></span></div>
            </div>

            <div id="installAlert" class="alert hidden"></div>

            <form id="installForm" class="auth-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">

                <div class="install-section">
                    <h2>1. Sayt va tarmoq nomi</h2>
                    <div class="install-grid">
                        <div class="field">
                            <label for="appName">Ijtimoiy tarmoq nomi</label>
                            <input type="text" id="appName" name="app_name" maxlength="40" value="Subtext" required placeholder="Masalan: Muloqot, Tarmoq, Subtext">
                        </div>
                        <div class="field">
                            <label for="appTagline">Qisqa shior (Tagline)</label>
                            <input type="text" id="appTagline" name="app_tagline" maxlength="120" value="Satrlar orasidagi ma'no" placeholder="Platforma shiori">
                        </div>
                        <div class="field">
                            <label for="appUrl">Sayt manzili (URL)</label>
                            <input type="text" id="appUrl" name="app_url" value="<?= htmlspecialchars($defaultUrl, ENT_QUOTES, 'UTF-8') ?>" placeholder="https://saytingiz.uz">
                        </div>
                        <div class="field">
                            <label for="appEnv">Ishlash muhiti</label>
                            <select id="appEnv" name="app_env">
                                <option value="prod" <?= $isLocalHost ? '' : 'selected' ?>>prod — Xosting (Xavfsiz jonli rejim)</option>
                                <option value="local" <?= $isLocalHost ? 'selected' : '' ?>>local — Localhost (Test &amp; Virtual SMS/Pay sandbox)</option>
                            </select>
                        </div>
                        <div class="field full">
                            <label for="allowedOrigin">CORS ruxsat etilgan domen (Mobile ilova uchun * qoldiring)</label>
                            <input type="text" id="allowedOrigin" name="allowed_origin" value="*" placeholder="* yoki https://saytingiz.uz">
                        </div>
                    </div>
                </div>

                <div class="install-section">
                    <h2>2. Ma'lumotlar bazasi (MySQL / MariaDB)</h2>
                    <div class="install-grid">
                        <div class="field">
                            <label for="dbHost">DB Host (Xostingda odatda localhost)</label>
                            <input type="text" id="dbHost" name="db_host" value="localhost" required placeholder="localhost yoki 127.0.0.1">
                        </div>
                        <div class="field">
                            <label for="dbPort">DB Port</label>
                            <input type="text" id="dbPort" name="db_port" value="3306" required placeholder="3306">
                        </div>
                        <div class="field">
                            <label for="dbName">Baza nomi (Database Name)</label>
                            <input type="text" id="dbName" name="db_name" value="social_mvp" required placeholder="cpanel_user_db">
                        </div>
                        <div class="field">
                            <label for="dbUser">Baza foydalanuvchisi (DB User)</label>
                            <input type="text" id="dbUser" name="db_user" value="<?= $isLocalHost ? 'social_user' : '' ?>" required placeholder="cpanel_user">
                        </div>
                        <div class="field full">
                            <label for="dbPass">Baza paroli (DB Password)</label>
                            <input type="password" id="dbPass" name="db_pass" autocomplete="new-password" placeholder="MySQL paroli">
                        </div>
                    </div>
                    <label class="admin-check-row">
                        <input type="checkbox" id="createDbChk" name="create_db" <?= $isLocalHost ? 'checked' : '' ?>>
                        <span>Baza mavjud bo'lmasa avtomatik yaratish (localhost / VPS uchun; cPanel da belgilamang)</span>
                    </label>
                    <div class="install-actions">
                        <button type="button" id="testDbBtn" class="btn btn-secondary btn-sm">Ulanishni tekshirish</button>
                        <span id="testDbStatus" class="muted" style="font-size:0.84rem;"></span>
                    </div>
                </div>

                <div class="install-section">
                    <h2>3. Bosh Administrator (Yagona Admin)</h2>
                    <div class="install-grid">
                        <div class="field">
                            <label for="adminUsername">Admin Username</label>
                            <input type="text" id="adminUsername" name="admin_username" value="admin" maxlength="30" required placeholder="admin">
                        </div>
                        <div class="field">
                            <label for="adminEmail">Admin Email (ixtiyoriy)</label>
                            <input type="email" id="adminEmail" name="admin_email" placeholder="admin@sayt.uz">
                        </div>
                        <div class="field">
                            <label for="adminPhone">Admin Telefon (ixtiyoriy)</label>
                            <input type="tel" id="adminPhone" name="admin_phone" placeholder="+998901234567">
                        </div>
                        <div class="field">
                            <label for="phoneAuthMode">Telefon ro'yxatdan o'tish rejimi</label>
                            <select id="phoneAuthMode" name="phone_auth_mode">
                                <option value="direct">API-siz (Telefon + Parol)</option>
                                <option value="otp">SMS OTP tasdiqlash kodi</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="adminPassword">Admin Paroli (min 6 belgi)</label>
                            <input type="password" id="adminPassword" name="admin_password" autocomplete="new-password" minlength="6" required placeholder="Kamida 6 belgi">
                        </div>
                        <div class="field">
                            <label for="adminPasswordConfirm">Parolni tasdiqlash</label>
                            <input type="password" id="adminPasswordConfirm" name="admin_password_confirm" autocomplete="new-password" minlength="6" required placeholder="Parolni qayta kiriting">
                        </div>
                    </div>
                    <label class="admin-check-row">
                        <input type="checkbox" id="welcomePostChk" name="create_welcome_post" checked>
                        <span>Agar lenta bo'sh bo'lsa, birinchi tabrik postini avtomatik joylash</span>
                    </label>
                </div>

                <details class="install-details">
                    <summary>4. Qo'shimcha sozlamalar (SMTP Email, SMS Gateway, Payme/Click, Gemini AI, WebRTC TURN)</summary>
                    <div class="install-grid">
                        <div class="field">
                            <label for="mailFrom">Mail From (Yuboruvchi email)</label>
                            <input type="email" id="mailFrom" name="mail_from" placeholder="noreply@saytingiz.uz">
                        </div>
                        <div class="field">
                            <label for="smtpHost">SMTP Host</label>
                            <input type="text" id="smtpHost" name="smtp_host" placeholder="smtp.gmail.com yoki mail.sayt.uz">
                        </div>
                        <div class="field">
                            <label for="smtpPort">SMTP Port</label>
                            <input type="number" id="smtpPort" name="smtp_port" value="587">
                        </div>
                        <div class="field">
                            <label for="smtpUser">SMTP Login</label>
                            <input type="text" id="smtpUser" name="smtp_user" placeholder="noreply@sayt.uz">
                        </div>
                        <div class="field full">
                            <label for="smtpPass">SMTP Parol</label>
                            <input type="password" id="smtpPass" name="smtp_pass" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="smsProvider">SMS Provayder</label>
                            <select id="smsProvider" name="sms_provider">
                                <option value="log">log — Test / API-siz</option>
                                <option value="eskiz">eskiz — Eskiz.uz SMS API</option>
                                <option value="webhook">webhook — Maxsus SMS Webhook</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="eskizFrom">Eskiz From (Nik)</label>
                            <input type="text" id="eskizFrom" name="eskiz_from" value="4546">
                        </div>
                        <div class="field">
                            <label for="eskizEmail">Eskiz Email</label>
                            <input type="email" id="eskizEmail" name="eskiz_email">
                        </div>
                        <div class="field">
                            <label for="eskizPass">Eskiz Parol</label>
                            <input type="password" id="eskizPass" name="eskiz_password" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="smsWebhookUrl">SMS Webhook URL</label>
                            <input type="text" id="smsWebhookUrl" name="sms_webhook_url">
                        </div>
                        <div class="field">
                            <label for="smsWebhookToken">SMS Webhook Token</label>
                            <input type="password" id="smsWebhookToken" name="sms_webhook_token" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="paymeMerchant">Payme Merchant ID</label>
                            <input type="text" id="paymeMerchant" name="payme_merchant_id">
                        </div>
                        <div class="field">
                            <label for="paymeSecret">Payme Secret Key</label>
                            <input type="password" id="paymeSecret" name="payme_secret_key" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="clickMerchant">Click Merchant ID</label>
                            <input type="text" id="clickMerchant" name="click_merchant_id">
                        </div>
                        <div class="field">
                            <label for="clickService">Click Service ID</label>
                            <input type="text" id="clickService" name="click_service_id">
                        </div>
                        <div class="field">
                            <label for="clickSecret">Click Secret Key</label>
                            <input type="password" id="clickSecret" name="click_secret_key" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="geminiKey">Gemini AI API Key</label>
                            <input type="password" id="geminiKey" name="gemini_api_key" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="turnUrl">WebRTC TURN URL</label>
                            <input type="text" id="turnUrl" name="webrtc_turn_url" placeholder="turn:turn.sayt.uz:3478">
                        </div>
                        <div class="field">
                            <label for="turnUser">TURN Username</label>
                            <input type="text" id="turnUser" name="webrtc_turn_user">
                        </div>
                        <div class="field full">
                            <label for="turnPass">TURN Credential</label>
                            <input type="password" id="turnPass" name="webrtc_turn_pass" autocomplete="off">
                        </div>
                    </div>
                </details>

                <div class="install-actions">
                    <span class="muted" style="font-size:0.82rem;">O'rnatishdan keyin <code>api/config.local.php</code> va <code>api/.install.lock</code> avtomatik yaratiladi.</span>
                    <button type="submit" id="installSubmitBtn" class="btn btn-primary" <?= $allReady ? '' : 'disabled' ?>>O'rnatishni boshlash</button>
                </div>
            </form>

            <div id="installDoneBox" class="install-section hidden">
                <h2 style="color:var(--success-text);">O'rnatish muvaffaqiyatli yakunlandi!</h2>
                <p id="installDoneSummary" style="margin:0;font-size:0.92rem;"></p>
                <div class="alert" style="background:var(--amber-soft);color:var(--text);border-color:rgba(245,158,11,0.35);margin:0;">
                    Xavfsizlik tavsiyasi: <code>install.php</code> avtomatik bloklandi. Istasangiz hosting fayl menejeridan <code>install.php</code> ni o'chirib tashlashingiz mumkin.
                </div>
                <div class="install-actions">
                    <a href="login.html" class="btn btn-primary">Kirish sahifasiga o'tish</a>
                    <a href="index.html" class="btn btn-secondary">Asosiy lenta</a>
                </div>
            </div>
<?php endif; ?>
        </section>
    </main>

    <script>
    (function () {
        const savedTheme = localStorage.getItem('social_mvp_theme');
        if (savedTheme === 'dark' || savedTheme === 'light') {
            document.documentElement.dataset.theme = savedTheme;
        }
        const themeBtn = document.getElementById('installThemeBtn');
        if (themeBtn) {
            themeBtn.addEventListener('click', () => {
                const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
                document.documentElement.dataset.theme = next;
                localStorage.setItem('social_mvp_theme', next);
            });
        }

        const nameInput = document.getElementById('appName');
        const logoEl = document.getElementById('previewLogo');
        const titleEl = document.getElementById('previewTitle');
        if (nameInput && logoEl && titleEl) {
            const syncPreview = () => {
                const val = nameInput.value.trim() || 'Subtext';
                logoEl.textContent = val.slice(0, 1).toUpperCase();
                titleEl.textContent = `${val} — O'rnatish`;
            };
            nameInput.addEventListener('input', syncPreview);
            syncPreview();
        }

        const form = document.getElementById('installForm');
        const alertBox = document.getElementById('installAlert');
        const testBtn = document.getElementById('testDbBtn');
        const testStatus = document.getElementById('testDbStatus');
        const submitBtn = document.getElementById('installSubmitBtn');
        const doneBox = document.getElementById('installDoneBox');
        const doneSummary = document.getElementById('installDoneSummary');

        if (!form) return;

        const collectPayload = (actionName) => {
            const fd = new FormData(form);
            const data = { action: actionName };
            fd.forEach((val, key) => { data[key] = String(val); });
            data.create_db = document.getElementById('createDbChk')?.checked ? 1 : 0;
            data.create_welcome_post = document.getElementById('welcomePostChk')?.checked ? 1 : 0;
            return data;
        };

        const showAlert = (msg, ok = false) => {
            if (!alertBox) return;
            alertBox.textContent = msg;
            alertBox.classList.remove('hidden', 'success');
            if (ok) alertBox.classList.add('success');
        };

        if (testBtn) {
            testBtn.addEventListener('click', async () => {
                testBtn.disabled = true;
                if (testStatus) testStatus.textContent = 'Tekshirilmoqda...';
                try {
                    const res = await fetch('install.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        body: JSON.stringify(collectPayload('test_db')),
                    });
                    const json = await res.json();
                    if (!res.ok || !json.success) {
                        throw new Error(json.error || `Xatolik (${res.status})`);
                    }
                    if (testStatus) {
                        testStatus.textContent = json.message;
                        testStatus.style.color = 'var(--success-text)';
                    }
                    if (alertBox) alertBox.classList.add('hidden');
                } catch (err) {
                    if (testStatus) {
                        testStatus.textContent = err.message;
                        testStatus.style.color = 'var(--danger)';
                    }
                } finally {
                    testBtn.disabled = false;
                }
            });
        }

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = "O'rnatilmoqda...";
            }
            if (alertBox) alertBox.classList.add('hidden');

            try {
                const res = await fetch('install.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify(collectPayload('install')),
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    throw new Error(json.error || `Xatolik (${res.status})`);
                }

                localStorage.setItem('social_mvp_app_name', json.app_name || 'Subtext');
                const taglineVal = document.getElementById('appTagline')?.value?.trim() || '';
                if (taglineVal) localStorage.setItem('social_mvp_app_tagline', taglineVal);

                form.classList.add('hidden');
                if (doneSummary) {
                    doneSummary.textContent = `"${json.app_name}" tarmog'i yaratildi. Bosh admin: @${json.admin_username}`;
                }
                if (doneBox) doneBox.classList.remove('hidden');
            } catch (err) {
                showAlert(err.message, false);
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = "O'rnatishni boshlash";
                }
            }
        });
    })();
    </script>
</body>
</html>
