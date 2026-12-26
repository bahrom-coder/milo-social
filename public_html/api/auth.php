<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$input  = $method === 'POST' ? getRequestData() : [];
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? '')));

try {
    $pdo = getDB();

    switch ($action) {
        case 'config':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            $flags = getSiteSettings($pdo);
            $phoneMode = ($flags['phone_auth_mode'] ?? 'direct') === 'otp' ? 'otp' : 'direct';
            $appName = trim((string) ($flags['site_name'] ?? '')) ?: APP_NAME;
            $appTagline = trim((string) ($flags['site_tagline'] ?? '')) ?: APP_TAGLINE;
            jsonResponse([
                'success'                  => true,
                'app_name'                 => $appName,
                'app_tagline'              => $appTagline,
                'registration_enabled'     => ($flags['registration_enabled'] ?? '1') === '1',
                'site_flags'               => getSiteFeatureFlagsMap($pdo),
                'phone_auth_mode'          => $phoneMode,
                'sms_required_on_register' => $phoneMode === 'otp',
                'has_sms_gateway'          => hasSmsGatewayConfigured(),
                'virtual_sms_available'    => isLocalDevRequest() && !hasSmsGatewayConfigured(),
            ]);
            break;

        case 'register':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'auth', getClientIp(), 10, 300);
            handleRegister($pdo, $input);
            break;

        case 'send_sms_code':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            if (in_array(strtolower(trim((string) ($input['purpose'] ?? 'register'))), ['register', 'login'], true)
                && getSiteSetting($pdo, 'phone_auth_mode', 'direct') !== 'otp') {
                jsonError('SMS tasdiqlash kodi vaqtincha o\'chirilgan. Parol bilan davom eting.', 403);
            }
            enforceRateLimit($pdo, 'sms_send', getClientIp(), 15, 300);
            handleSendSmsCode($pdo, $input);
            break;

        case 'register_phone':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'auth', getClientIp(), 10, 300);
            handleRegisterPhone($pdo, $input);
            break;

        case 'login_sms':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'auth', getClientIp(), 10, 300);
            handleLoginSms($pdo, $input);
            break;

        case 'verify_phone':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            $user = getAuthUser(true);
            enforceRateLimit($pdo, 'verify_phone', (string) $user['id'], 10, 600);
            handleVerifyPhone($pdo, $user, $input);
            break;

        case 'login':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'auth', getClientIp(), 10, 300);
            handleLogin($pdo, $input);
            break;

        case 'me':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            $user  = getAuthUser(true);
            $flags = getSiteSettings($pdo);
            $appName = trim((string) ($flags['site_name'] ?? '')) ?: APP_NAME;
            $appTagline = trim((string) ($flags['site_tagline'] ?? '')) ?: APP_TAGLINE;
            jsonResponse([
                'success'           => true,
                'app_name'          => $appName,
                'app_tagline'       => $appTagline,
                'user'              => $user,
                'site_announcement' => (string) ($flags['site_announcement'] ?? ''),
                'site_flags'        => getSiteFeatureFlagsMap($pdo),
            ]);
            break;

        case 'logout':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleLogout($pdo);
            break;

        case 'verify_2fa':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'auth', getClientIp(), 10, 300);
            handleVerify2FA($pdo, $input);
            break;

        case 'toggle_2fa':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            $user = getAuthUser(true);
            handleToggle2FA($pdo, $user);
            break;

        case 'toggle_private':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            $user = getAuthUser(true);
            handleTogglePrivate($pdo, $user);
            break;

        case 'sessions':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            $user = getAuthUser(true);
            handleListSessions($pdo, $user);
            break;

        case 'revoke_session':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            $user = getAuthUser(true);
            handleRevokeSession($pdo, $user, $input);
            break;

        case 'export_data':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            $user = getAuthUser(true);
            handleExportUserData($pdo, $user);
            break;

        case 'forgot_password':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'pw_reset', getClientIp(), 5, 600);
            handleForgotPassword($pdo, $input);
            break;

        case 'reset_password':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            enforceRateLimit($pdo, 'pw_reset', getClientIp(), 10, 600);
            handleResetPassword($pdo, $input);
            break;

        case 'send_verification':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            $user = getAuthUser(true);
            enforceRateLimit($pdo, 'verify_email', (string) $user['id'], 5, 600);
            handleSendVerification($pdo, $user);
            break;

        case 'verify_email':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            $user = getAuthUser(true);
            enforceRateLimit($pdo, 'verify_email', (string) $user['id'], 10, 600);
            handleVerifyEmail($pdo, $user, $input);
            break;

        case 'verification_request':
            $user = getAuthUser(true);
            executeWithSchemaSync($pdo, static function () use ($pdo, $user, $method, $input): void {
                handleVerificationRequest($pdo, $user, $method, $input);
            }, 'AuthVerification');
            break;

        default:
            jsonError('Noma\'lum action', 400);
    }
} catch (PDOException $e) {
    error_log('Auth PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleRegister(PDO $pdo, array $input): never
{
    if (getSiteSetting($pdo, 'registration_enabled', '1') !== '1') {
        jsonError('Yangi ro\'yxatdan o\'tish vaqtincha administrator tomonidan to\'xtatilgan', 403);
    }

    $username = trim((string) ($input['username'] ?? ''));
    $email    = mb_strtolower(trim((string) ($input['email'] ?? '')), 'UTF-8');
    $password = (string) ($input['password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        jsonError('Username 3-30 belgi bo\'lishi va faqat harf, raqam yoki _ dan iborat bo\'lishi kerak', 422);
    }

    if ($email === '' || mb_strlen($email, 'UTF-8') > 191 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        jsonError('To\'g\'ri email manzilini kiriting', 422);
    }

    $passLen = mb_strlen($password, 'UTF-8');
    if ($passLen < 6 || $passLen > 128) {
        jsonError('Parol kamida 6 ta, ko\'pi bilan 128 ta belgidan iborat bo\'lishi kerak', 422);
    }

    $checkStmt = $pdo->prepare(
        'SELECT username, email FROM users WHERE username = :username OR email = :email LIMIT 1'
    );
    $checkStmt->execute([':username' => $username, ':email' => $email]);
    $existing = $checkStmt->fetch();

    if ($existing) {
        if (strcasecmp((string) $existing['username'], $username) === 0) {
            jsonError('Bu username allaqachon band', 409);
        }
        jsonError('Bu email allaqachon ro\'yxatdan o\'tgan', 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $token        = generateToken();
    $refCode      = trim((string) ($input['referral_code'] ?? $input['ref'] ?? ''));
    $refBonus     = null;

    try {
        $pdo->beginTransaction();

        $insertUser = $pdo->prepare(
            'INSERT INTO users (username, email, password_hash) VALUES (:username, :email, :password_hash)'
        );
        $insertUser->execute([
            ':username'      => $username,
            ':email'         => $email,
            ':password_hash' => $passwordHash,
        ]);

        $userId = (int) $pdo->lastInsertId();

        $insertToken = $pdo->prepare(
            'INSERT INTO user_tokens (user_id, token, device_label, ip_address, last_used_at, expires_at)
             VALUES (:user_id, :token, :dev, :ip, NOW(), DATE_ADD(NOW(), INTERVAL ' . (int) TOKEN_TTL_DAYS . ' DAY))'
        );
        $insertToken->execute([
            ':user_id' => $userId,
            ':token'   => $token,
            ':dev'     => getClientDeviceLabel(),
            ':ip'      => getClientIp(),
        ]);

        $pdo->commit();
        if ($refCode !== '') {
            $refBonus = grantReferralBonusIfEligible($pdo, $userId, $refCode);
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string) $e->getCode() === '23000') {
            jsonError('Bu username yoki email allaqachon mavjud', 409);
        }
        throw $e;
    }

    jsonResponse([
        'success'          => true,
        'message'          => $refBonus !== null
            ? "Muvaffaqiyatli ro'yxatdan o'tdingiz! Taklif bonusi: +{$refBonus['bonus_coins']} tanga"
            : 'Muvaffaqiyatli ro\'yxatdan o\'tdingiz',
        'token'            => $token,
        'referral_applied' => $refBonus,
        'user'    => formatAuthUserPayload([
            'id'                 => $userId,
            'username'           => $username,
            'email'              => $email,
            'phone'              => null,
            'bio'                => null,
            'avatar_path'        => null,
            'role'               => 'user',
            'email_verified'     => 0,
            'phone_verified'     => 0,
            'two_factor_enabled' => 0,
            'is_private'         => 0,
        ]),
    ], 201);
}

function formatAuthUserPayload(array $u): array
{
    return [
        'id'                 => (int) $u['id'],
        'username'           => (string) $u['username'],
        'email'              => ($u['email'] ?? null) !== null ? (string) $u['email'] : null,
        'phone'              => ($u['phone'] ?? null) !== null ? (string) $u['phone'] : null,
        'bio'                => ($u['bio'] ?? null) !== null ? (string) $u['bio'] : null,
        'avatar_path'        => ($u['avatar_path'] ?? null) !== null ? (string) $u['avatar_path'] : null,
        'role'               => (string) ($u['role'] ?? 'user'),
        'email_verified'     => (bool) ((int) ($u['email_verified'] ?? 0)),
        'phone_verified'     => (bool) ((int) ($u['phone_verified'] ?? 0)),
        'two_factor_enabled' => (bool) ((int) ($u['two_factor_enabled'] ?? 0)),
        'is_private'         => (bool) ((int) ($u['is_private'] ?? 0)),
    ];
}

function issueUserSessionToken(PDO $pdo, int $userId): string
{
    $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :user_id AND expires_at <= NOW()')
        ->execute([':user_id' => $userId]);
    $token = generateToken();
    $pdo->prepare(
        'INSERT INTO user_tokens (user_id, token, device_label, ip_address, last_used_at, expires_at)
         VALUES (:user_id, :token, :dev, :ip, NOW(), DATE_ADD(NOW(), INTERVAL ' . (int) TOKEN_TTL_DAYS . ' DAY))'
    )->execute([
        ':user_id' => $userId,
        ':token'   => $token,
        ':dev'     => getClientDeviceLabel(),
        ':ip'      => getClientIp(),
    ]);
    return $token;
}

function verifyAndConsumeSmsOtp(PDO $pdo, string $phone, string $purpose, string $code): array
{
    if (!preg_match('/^\d{6}$/', $code)) {
        jsonError('6 xonali SMS kodini kiriting', 422);
    }

    $st = $pdo->prepare(
        'SELECT id, user_id, code_hash, attempts
         FROM sms_otp_codes
         WHERE phone = :phone AND purpose = :purpose AND consumed = 0 AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $st->execute([':phone' => $phone, ':purpose' => $purpose]);
    $row = $st->fetch();

    if (!$row) {
        jsonError('SMS kodi topilmadi yoki muddati tugagan. Qayta kod so\'rang', 400);
    }
    if ((int) $row['attempts'] >= 5) {
        $pdo->prepare('UPDATE sms_otp_codes SET consumed = 1 WHERE id = :id')->execute([':id' => (int) $row['id']]);
        jsonError('Juda ko\'p noto\'g\'ri urinish. Yangi SMS kod oling', 429);
    }

    $expectedHash = (string) $row['code_hash'];
    $actualHash   = hash('sha256', $code);
    if (!hash_equals($expectedHash, $actualHash)) {
        $pdo->prepare('UPDATE sms_otp_codes SET attempts = attempts + 1 WHERE id = :id')->execute([':id' => (int) $row['id']]);
        jsonError('SMS tasdiqlash kodi noto\'g\'ri', 400);
    }

    $cons = $pdo->prepare('UPDATE sms_otp_codes SET consumed = 1 WHERE id = :id AND consumed = 0');
    $cons->execute([':id' => (int) $row['id']]);
    if ($cons->rowCount() !== 1) {
        jsonError('SMS kodi allaqachon ishlatilgan', 400);
    }

    return $row;
}

function handleSendSmsCode(PDO $pdo, array $input): never
{
    $phone   = normalizePhoneNumber((string) ($input['phone'] ?? ''));
    $purpose = strtolower(trim((string) ($input['purpose'] ?? 'register')));

    if ($phone === null) {
        jsonError('To\'g\'ri telefon raqamini kiriting (masalan: +998901234567)', 422);
    }
    if (!in_array($purpose, ['register', 'login', 'verify_phone', 'reset_password'], true)) {
        jsonError('Noto\'g\'ri SMS maqsadi', 422);
    }

    enforceRateLimit($pdo, 'sms_phone_' . $purpose, $phone, 5, 300);

    $cd = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_sec
         FROM sms_otp_codes
         WHERE phone = :p AND purpose = :purp AND consumed = 0 AND created_at > DATE_SUB(NOW(), INTERVAL ' . (int) SMS_RESEND_COOLDOWN_SEC . ' SECOND)
         ORDER BY id DESC LIMIT 1'
    );
    $cd->execute([':p' => $phone, ':purp' => $purpose]);
    $recentAge = $cd->fetchColumn();
    if ($recentAge !== false) {
        $wait = max(1, (int) SMS_RESEND_COOLDOWN_SEC - (int) $recentAge);
        jsonError("Yangi SMS kod so'rash uchun {$wait} soniya kuting", 429);
    }

    $userId = null;
    if ($purpose === 'register') {
        if (getSiteSetting($pdo, 'registration_enabled', '1') !== '1') {
            jsonError('Yangi ro\'yxatdan o\'tish vaqtincha administrator tomonidan to\'xtatilgan', 403);
        }
        $chk = $pdo->prepare('SELECT id FROM users WHERE phone = :p LIMIT 1');
        $chk->execute([':p' => $phone]);
        if ($chk->fetch()) {
            jsonError('Bu telefon raqam allaqachon ro\'yxatdan o\'tgan', 409);
        }
    } elseif ($purpose === 'login') {
        $chk = $pdo->prepare('SELECT id, is_banned FROM users WHERE phone = :p LIMIT 1');
        $chk->execute([':p' => $phone]);
        $u = $chk->fetch();
        if (!$u) {
            jsonError('Bu telefon raqam bilan hisob topilmadi', 404);
        }
        if ((int) $u['is_banned'] === 1) {
            jsonError('Hisobingiz moderator tomonidan bloklangan', 403);
        }
        $userId = (int) $u['id'];
    } elseif ($purpose === 'verify_phone') {
        $authUser = getAuthUser(true);
        $userId   = (int) $authUser['id'];
        $chk      = $pdo->prepare('SELECT id FROM users WHERE phone = :p AND id != :uid LIMIT 1');
        $chk->execute([':p' => $phone, ':uid' => $userId]);
        if ($chk->fetch()) {
            jsonError('Bu telefon raqam boshqa hisobga biriktirilgan', 409);
        }
    } elseif ($purpose === 'reset_password') {
        $chk = $pdo->prepare('SELECT id FROM users WHERE phone = :p AND is_banned = 0 LIMIT 1');
        $chk->execute([':p' => $phone]);
        $u = $chk->fetch();
        if ($u) {
            $userId = (int) $u['id'];
        }
    }

    $code     = (string) random_int(100000, 999999);
    $codeHash = hash('sha256', $code);
    $devCode  = null;

    if ($purpose !== 'reset_password' || $userId !== null) {
        $pdo->prepare('UPDATE sms_otp_codes SET consumed = 1 WHERE phone = :p AND purpose = :purp AND consumed = 0')
            ->execute([':p' => $phone, ':purp' => $purpose]);

        $pdo->prepare(
            'INSERT INTO sms_otp_codes (phone, user_id, purpose, code_hash, ip_address, expires_at)
             VALUES (:p, :uid, :purp, :ch, :ip, DATE_ADD(NOW(), INTERVAL ' . (int) SMS_OTP_TTL_SEC . ' SECOND))'
        )->execute([
            ':p'    => $phone,
            ':uid'  => $userId,
            ':purp' => $purpose,
            ':ch'   => $codeHash,
            ':ip'   => getClientIp(),
        ]);

        sendAppSms($phone, APP_NAME . " tasdiqlash kodingiz: {$code}. Kod 5 daqiqa amal qiladi.");
        if (isLocalDevRequest()) {
            $devCode = $code;
        }
    }

    $resp = [
        'success'        => true,
        'phone'          => $phone,
        'purpose'        => $purpose,
        'expires_in_sec' => (int) SMS_OTP_TTL_SEC,
        'message'        => "6 xonali SMS kod {$phone} raqamiga yuborildi",
    ];
    if ($devCode !== null) {
        $resp['dev_code'] = $devCode;
    }
    jsonResponse($resp);
}

function handleRegisterPhone(PDO $pdo, array $input): never
{
    if (getSiteSetting($pdo, 'registration_enabled', '1') !== '1') {
        jsonError('Yangi ro\'yxatdan o\'tish vaqtincha administrator tomonidan to\'xtatilgan', 403);
    }

    $username = trim((string) ($input['username'] ?? ''));
    $phone    = normalizePhoneNumber((string) ($input['phone'] ?? ''));
    $smsCode  = trim((string) ($input['sms_code'] ?? $input['code'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        jsonError('Username 3-30 belgi bo\'lishi va faqat harf, raqam yoki _ dan iborat bo\'lishi kerak', 422);
    }
    if ($phone === null) {
        jsonError('To\'g\'ri telefon raqamini kiriting (masalan: +998901234567)', 422);
    }
    $passLen = mb_strlen($password, 'UTF-8');
    if ($passLen < 6 || $passLen > 128) {
        jsonError('Parol kamida 6 ta, ko\'pi bilan 128 ta belgidan iborat bo\'lishi kerak', 422);
    }

    $checkStmt = $pdo->prepare('SELECT username, phone FROM users WHERE username = :u OR phone = :p LIMIT 1');
    $checkStmt->execute([':u' => $username, ':p' => $phone]);
    $existing = $checkStmt->fetch();
    if ($existing) {
        if ($existing['username'] !== null && strcasecmp((string) $existing['username'], $username) === 0) {
            jsonError('Bu username allaqachon band', 409);
        }
        jsonError('Bu telefon raqam allaqachon ro\'yxatdan o\'tgan', 409);
    }

    $phoneAuthMode = getSiteSetting($pdo, 'phone_auth_mode', 'direct') === 'otp' ? 'otp' : 'direct';
    $smsVerified   = 0;
    if ($phoneAuthMode === 'otp' || $smsCode !== '') {
        verifyAndConsumeSmsOtp($pdo, $phone, 'register', $smsCode);
        $smsVerified = 1;
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    $token        = generateToken();
    $refCode      = trim((string) ($input['referral_code'] ?? $input['ref'] ?? ''));
    $refBonus     = null;

    try {
        $pdo->beginTransaction();
        $ins = $pdo->prepare(
            'INSERT INTO users (username, email, phone, password_hash, phone_verified)
             VALUES (:username, NULL, :phone, :ph, :pv)'
        );
        $ins->execute([
            ':username' => $username,
            ':phone'    => $phone,
            ':ph'       => $passwordHash,
            ':pv'       => $smsVerified,
        ]);
        $userId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO user_tokens (user_id, token, device_label, ip_address, last_used_at, expires_at)
             VALUES (:uid, :tok, :dev, :ip, NOW(), DATE_ADD(NOW(), INTERVAL ' . (int) TOKEN_TTL_DAYS . ' DAY))'
        )->execute([
            ':uid' => $userId,
            ':tok' => $token,
            ':dev' => getClientDeviceLabel(),
            ':ip'  => getClientIp(),
        ]);
        $pdo->commit();
        if ($refCode !== '') {
            $refBonus = grantReferralBonusIfEligible($pdo, $userId, $refCode);
        }
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string) $e->getCode() === '23000') {
            jsonError('Bu username yoki telefon raqam allaqachon mavjud', 409);
        }
        throw $e;
    }

    jsonResponse([
        'success'          => true,
        'message'          => $refBonus !== null
            ? "Telefon orqali ro'yxatdan o'tdingiz! Taklif bonusi: +{$refBonus['bonus_coins']} tanga"
            : 'Telefon raqami orqali muvaffaqiyatli ro\'yxatdan o\'tdingiz',
        'token'            => $token,
        'referral_applied' => $refBonus,
        'user'    => formatAuthUserPayload([
            'id'             => $userId,
            'username'       => $username,
            'email'          => null,
            'phone'          => $phone,
            'phone_verified' => $smsVerified,
        ]),
    ], 201);
}

function handleLoginSms(PDO $pdo, array $input): never
{
    if (getSiteSetting($pdo, 'phone_auth_mode', 'direct') !== 'otp') {
        jsonError('SMS kod orqali kirish vaqtincha o\'chirilgan. Parol bilan kiring.', 403);
    }

    $phone   = normalizePhoneNumber((string) ($input['phone'] ?? ''));
    $smsCode = trim((string) ($input['sms_code'] ?? $input['code'] ?? ''));

    if ($phone === null) {
        jsonError('To\'g\'ri telefon raqamini kiriting', 422);
    }

    $stmt = $pdo->prepare(
        'SELECT id, username, email, phone, bio, avatar_path, role, is_banned, ban_reason, email_verified, phone_verified, two_factor_enabled, is_private
         FROM users WHERE phone = :p LIMIT 1'
    );
    $stmt->execute([':p' => $phone]);
    $user = $stmt->fetch();

    if (!$user) {
        jsonError('Bu telefon raqam bilan hisob topilmadi', 404);
    }
    if ((int) $user['is_banned'] === 1) {
        $reason = trim((string) ($user['ban_reason'] ?? ''));
        jsonError($reason !== '' ? "Hisobingiz moderator tomonidan bloklangan: {$reason}" : 'Hisobingiz moderator tomonidan bloklangan', 403);
    }

    verifyAndConsumeSmsOtp($pdo, $phone, 'login', $smsCode);

    if ((int) ($user['phone_verified'] ?? 0) === 0) {
        $pdo->prepare('UPDATE users SET phone_verified = 1 WHERE id = :id')->execute([':id' => (int) $user['id']]);
        $user['phone_verified'] = 1;
    }

    $token = issueUserSessionToken($pdo, (int) $user['id']);
    jsonResponse([
        'success' => true,
        'message' => 'SMS kod tasdiqlandi, xush kelibsiz',
        'token'   => $token,
        'user'    => formatAuthUserPayload($user),
    ]);
}

function handleVerifyPhone(PDO $pdo, array $user, array $input): never
{
    $phone   = normalizePhoneNumber((string) ($input['phone'] ?? ($user['phone'] ?? '')));
    $smsCode = trim((string) ($input['sms_code'] ?? $input['code'] ?? ''));

    if ($phone === null) {
        jsonError('To\'g\'ri telefon raqamini kiriting', 422);
    }

    $userId = (int) $user['id'];
    $chk    = $pdo->prepare('SELECT id FROM users WHERE phone = :p AND id != :uid LIMIT 1');
    $chk->execute([':p' => $phone, ':uid' => $userId]);
    if ($chk->fetch()) {
        jsonError('Bu telefon raqam boshqa hisobga biriktirilgan', 409);
    }

    verifyAndConsumeSmsOtp($pdo, $phone, 'verify_phone', $smsCode);

    $pdo->prepare('UPDATE users SET phone = :p, phone_verified = 1 WHERE id = :uid')
        ->execute([':p' => $phone, ':uid' => $userId]);

    jsonResponse([
        'success'        => true,
        'phone'          => $phone,
        'phone_verified' => true,
        'message'        => 'Telefon raqamingiz SMS orqali tasdiqlandi',
    ]);
}

function handleLogin(PDO $pdo, array $input): never
{
    $login    = trim((string) ($input['login'] ?? $input['email'] ?? $input['username'] ?? $input['phone'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if ($login === '' || $password === '') {
        jsonError('Login (username/email/telefon) va parol kiritilishi shart', 422);
    }

    enforceRateLimit($pdo, 'login_acct', mb_strtolower($login, 'UTF-8'), 10, 300);

    $normPhone = normalizePhoneNumber($login);
    $stmt = $pdo->prepare(
        'SELECT id, username, email, phone, bio, avatar_path, role, is_banned, ban_reason, email_verified, phone_verified, two_factor_enabled, is_private, password_hash
         FROM users
         WHERE email = :email OR username = :username OR (:phone IS NOT NULL AND phone = :phone_eq)
         LIMIT 1'
    );
    $stmt->execute([
        ':email'    => mb_strtolower($login, 'UTF-8'),
        ':username' => $login,
        ':phone'    => $normPhone,
        ':phone_eq' => $normPhone ?? '',
    ]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        jsonError('Login yoki parol noto\'g\'ri', 401);
    }

    if ((int) $user['is_banned'] === 1) {
        $reason = trim((string) ($user['ban_reason'] ?? ''));
        jsonError($reason !== '' ? "Hisobingiz moderator tomonidan bloklangan: {$reason}" : 'Hisobingiz moderator tomonidan bloklangan', 403);
    }

    $userId = (int) $user['id'];

    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $rehashStmt->execute([
            ':hash' => password_hash($password, PASSWORD_DEFAULT),
            ':id'   => $userId,
        ]);
    }

    $cleanupStmt = $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :user_id AND expires_at <= NOW()');
    $cleanupStmt->execute([':user_id' => $userId]);

    if ((int) $user['two_factor_enabled'] === 1) {
        $pdo->prepare('DELETE FROM two_factor_codes WHERE user_id = :uid AND (used = 1 OR expires_at <= NOW())')
            ->execute([':uid' => $userId]);

        $tempToken = generateToken();
        $code      = (string) random_int(100000, 999999);
        $pdo->prepare(
            'INSERT INTO two_factor_codes (user_id, temp_token, code_hash, expires_at)
             VALUES (:uid, :tt, :ch, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
        )->execute([
            ':uid' => $userId,
            ':tt'  => $tempToken,
            ':ch'  => hash('sha256', $code),
        ]);

        if (!empty($user['email'])) {
            sendAppEmail(
                (string) $user['email'],
                APP_NAME . ' — 2FA kirish kodi',
                "Salom, @{$user['username']}!\nKirishni tasdiqlash kodingiz: {$code}\nKod 10 daqiqa amal qiladi."
            );
            $twoFaMsg = '2FA tasdiqlash kodi email manzilingizga yuborildi';
        } elseif (!empty($user['phone'])) {
            sendAppSms((string) $user['phone'], APP_NAME . " 2FA kirish kodingiz: {$code}. Kod 10 daqiqa amal qiladi.");
            $twoFaMsg = '2FA tasdiqlash kodi SMS orqali yuborildi';
        } else {
            $twoFaMsg = '2FA tasdiqlash kodi yuborildi';
        }

        $resp2fa = [
            'success'      => true,
            'requires_2fa' => true,
            'temp_token'   => $tempToken,
            'message'      => $twoFaMsg,
        ];
        if (isLocalDevRequest()) {
            $resp2fa['dev_code'] = $code;
        }
        jsonResponse($resp2fa);
    }

    $token = issueUserSessionToken($pdo, $userId);

    jsonResponse([
        'success' => true,
        'message' => 'Tizimga muvaffaqiyatli kirdingiz',
        'token'   => $token,
        'user'    => formatAuthUserPayload($user),
    ]);
}

function handleLogout(PDO $pdo): never
{
    $token = getBearerToken();
    if ($token !== null) {
        $stmt = $pdo->prepare('DELETE FROM user_tokens WHERE token = :token');
        $stmt->execute([':token' => $token]);
    }

    jsonResponse([
        'success' => true,
        'message' => 'Tizimdan chiqdingiz',
    ]);
}

function handleForgotPassword(PDO $pdo, array $input): never
{
    $phoneRaw = trim((string) ($input['phone'] ?? ''));
    if ($phoneRaw !== '') {
        handleSendSmsCode($pdo, ['phone' => $phoneRaw, 'purpose' => 'reset_password']);
    }

    $email = mb_strtolower(trim((string) ($input['email'] ?? '')), 'UTF-8');
    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        jsonError('To\'g\'ri email manzili yoki telefon raqamini kiriting', 422);
    }

    $stmt = $pdo->prepare('SELECT id, username FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    $devCode = null;
    if ($user) {
        $userId = (int) $user['id'];
        $pdo->prepare('DELETE FROM password_resets WHERE user_id = :uid AND (used = 1 OR expires_at <= NOW())')
            ->execute([':uid' => $userId]);

        $code     = (string) random_int(100000, 999999);
        $codeHash = hash('sha256', $code);

        $ins = $pdo->prepare(
            'INSERT INTO password_resets (user_id, code_hash, expires_at)
             VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
        );
        $ins->execute([':uid' => $userId, ':hash' => $codeHash]);

        sendAppEmail(
            $email,
            APP_NAME . ' — Parolni tiklash kodi',
            "Salom, @{$user['username']}!\nParolni tiklash kodingiz: {$code}\nKod 15 daqiqa amal qiladi."
        );

        if (isLocalDevRequest()) {
            $devCode = $code;
        }
    }

    $resp = [
        'success' => true,
        'message' => 'Agar email ro\'yxatdan o\'tgan bo\'lsa, 6 xonali tiklash kodi yuborildi',
    ];
    if ($devCode !== null) {
        $resp['dev_code'] = $devCode;
    }

    jsonResponse($resp);
}

function handleResetPassword(PDO $pdo, array $input): never
{
    $phoneRaw    = trim((string) ($input['phone'] ?? ''));
    $code        = trim((string) ($input['code'] ?? $input['sms_code'] ?? ''));
    $newPassword = (string) ($input['new_password'] ?? '');

    if ($phoneRaw !== '') {
        $phone = normalizePhoneNumber($phoneRaw);
        if ($phone === null) {
            jsonError('To\'g\'ri telefon raqamini kiriting', 422);
        }
        $len = mb_strlen($newPassword, 'UTF-8');
        if ($len < 6 || $len > 128) {
            jsonError('Yangi parol 6-128 belgi bo\'lishi kerak', 422);
        }
        $uStmt = $pdo->prepare('SELECT id FROM users WHERE phone = :p LIMIT 1');
        $uStmt->execute([':p' => $phone]);
        $uRow = $uStmt->fetch();
        if (!$uRow) {
            jsonError('Kod noto\'g\'ri yoki muddati tugagan', 400);
        }
        verifyAndConsumeSmsOtp($pdo, $phone, 'reset_password', $code);

        $uid = (int) $uRow['id'];
        $pdo->prepare('UPDATE users SET password_hash = :ph WHERE id = :uid')
            ->execute([':ph' => password_hash($newPassword, PASSWORD_DEFAULT), ':uid' => $uid]);
        $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :uid')->execute([':uid' => $uid]);

        jsonResponse([
            'success' => true,
            'message' => 'Parolingiz SMS kod orqali muvaffaqiyatli yangilandi. Endi kirishingiz mumkin',
        ]);
    }

    $email = mb_strtolower(trim((string) ($input['email'] ?? '')), 'UTF-8');

    if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        jsonError('To\'g\'ri email kiriting', 422);
    }
    if (!preg_match('/^\d{6}$/', $code)) {
        jsonError('6 xonali kodni kiriting', 422);
    }
    $len = mb_strlen($newPassword, 'UTF-8');
    if ($len < 6 || $len > 128) {
        jsonError('Yangi parol 6-128 belgi bo\'lishi kerak', 422);
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();
    if (!$user) {
        jsonError('Kod noto\'g\'ri yoki muddati tugagan', 400);
    }

    $userId   = (int) $user['id'];
    $codeHash = hash('sha256', $code);

    $find = $pdo->prepare(
        'SELECT id FROM password_resets
         WHERE user_id = :uid AND code_hash = :hash AND used = 0 AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $find->execute([':uid' => $userId, ':hash' => $codeHash]);
    $resetRow = $find->fetch();

    if (!$resetRow) {
        jsonError('Kod noto\'g\'ri yoki muddati tugagan', 400);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE users SET password_hash = :ph WHERE id = :uid')
            ->execute([':ph' => password_hash($newPassword, PASSWORD_DEFAULT), ':uid' => $userId]);
        $pdo->prepare('UPDATE password_resets SET used = 1 WHERE id = :id')
            ->execute([':id' => (int) $resetRow['id']]);
        $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :uid')
            ->execute([':uid' => $userId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    jsonResponse([
        'success' => true,
        'message' => 'Parolingiz muvaffaqiyatli yangilandi. Endi kirishingiz mumkin',
    ]);
}

function handleSendVerification(PDO $pdo, array $user): never
{
    if (!empty($user['email_verified'])) {
        jsonResponse(['success' => true, 'message' => 'Email allaqachon tasdiqlangan']);
    }
    if (empty($user['email'])) {
        jsonError('Hisobingizga email biriktirilmagan', 422);
    }

    $userId   = (int) $user['id'];
    $code     = (string) random_int(100000, 999999);
    $codeHash = hash('sha256', $code);

    $pdo->prepare('DELETE FROM email_verifications WHERE user_id = :uid')->execute([':uid' => $userId]);
    $pdo->prepare(
        'INSERT INTO email_verifications (user_id, code_hash, expires_at)
         VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
    )->execute([':uid' => $userId, ':hash' => $codeHash]);

    sendAppEmail(
        (string) $user['email'],
        APP_NAME . ' — Emailni tasdiqlash kodi',
        "Salom, @{$user['username']}!\nEmail tasdiqlash kodingiz: {$code}\nKod 30 daqiqa amal qiladi."
    );

    $resp = [
        'success' => true,
        'message' => 'Tasdiqlash kodi email manzilingizga yuborildi',
    ];
    if (isLocalDevRequest()) {
        $resp['dev_code'] = $code;
    }
    jsonResponse($resp);
}

function handleVerifyEmail(PDO $pdo, array $user, array $input): never
{
    $code = trim((string) ($input['code'] ?? ''));
    if (!preg_match('/^\d{6}$/', $code)) {
        jsonError('6 xonali tasdiqlash kodini kiriting', 422);
    }

    $userId   = (int) $user['id'];
    $codeHash = hash('sha256', $code);

    $stmt = $pdo->prepare(
        'SELECT id FROM email_verifications
         WHERE user_id = :uid AND code_hash = :hash AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([':uid' => $userId, ':hash' => $codeHash]);
    if (!$stmt->fetch()) {
        jsonError('Tasdiqlash kodi noto\'g\'ri yoki muddati tugagan', 400);
    }

    $pdo->prepare('UPDATE users SET email_verified = 1 WHERE id = :uid')->execute([':uid' => $userId]);
    $pdo->prepare('DELETE FROM email_verifications WHERE user_id = :uid')->execute([':uid' => $userId]);

    jsonResponse([
        'success'        => true,
        'message'        => 'Email muvaffaqiyatli tasdiqlandi',
        'email_verified' => true,
    ]);
}

function handleVerify2FA(PDO $pdo, array $input): never
{
    $tempToken = trim((string) ($input['temp_token'] ?? ''));
    $code      = trim((string) ($input['code'] ?? ''));

    if (!preg_match('/^[a-f0-9]{64}$/i', $tempToken) || !preg_match('/^\d{6}$/', $code)) {
        jsonError('To\'g\'ri temp_token va 6 xonali kod kerak', 422);
    }

    enforceRateLimit($pdo, 'verify_2fa_tok', strtolower($tempToken), 10, 300);

    $stmt = $pdo->prepare(
        'SELECT tf.id AS code_id, u.id, u.username, u.email, u.phone, u.bio, u.avatar_path, u.role, u.is_banned,
                u.email_verified, u.phone_verified, u.two_factor_enabled, u.is_private
         FROM two_factor_codes tf
         INNER JOIN users u ON u.id = tf.user_id
         WHERE tf.temp_token = :tt AND tf.code_hash = :ch AND tf.used = 0 AND tf.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([
        ':tt' => strtolower($tempToken),
        ':ch' => hash('sha256', $code),
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        jsonError('2FA kodi noto\'g\'ri yoki muddati tugagan', 401);
    }
    if ((int) $row['is_banned'] === 1) {
        jsonError('Hisobingiz moderator tomonidan bloklangan', 403);
    }

    $userId = (int) $row['id'];
    $pdo->prepare('UPDATE two_factor_codes SET used = 1 WHERE id = :id')->execute([':id' => (int) $row['code_id']]);
    $token = issueUserSessionToken($pdo, $userId);

    jsonResponse([
        'success' => true,
        'message' => '2FA tasdiqlandi, xush kelibsiz',
        'token'   => $token,
        'user'    => formatAuthUserPayload($row),
    ]);
}

function handleToggle2FA(PDO $pdo, array $user): never
{
    $userId  = (int) $user['id'];
    $enabled = !empty($user['two_factor_enabled']) ? 0 : 1;

    $pdo->prepare('UPDATE users SET two_factor_enabled = :val WHERE id = :uid')
        ->execute([':val' => $enabled, ':uid' => $userId]);

    jsonResponse([
        'success'            => true,
        'two_factor_enabled' => $enabled === 1,
        'message'            => $enabled === 1 ? '2FA himoyasi yoqildi' : '2FA himoyasi o\'chirildi',
    ]);
}

function handleTogglePrivate(PDO $pdo, array $user): never
{
    $userId    = (int) $user['id'];
    $isPrivate = !empty($user['is_private']) ? 0 : 1;

    $pdo->prepare('UPDATE users SET is_private = :val WHERE id = :uid')
        ->execute([':val' => $isPrivate, ':uid' => $userId]);

    jsonResponse([
        'success'    => true,
        'is_private' => $isPrivate === 1,
        'message'    => $isPrivate === 1 ? 'Profil yopiq rejimga o\'tkazildi' : 'Profil ochiq rejimga o\'tkazildi',
    ]);
}

function handleListSessions(PDO $pdo, array $user): never
{
    $userId    = (int) $user['id'];
    $currentId = (int) ($user['session_id'] ?? 0);

    $stmt = $pdo->prepare(
        'SELECT id, device_label, ip_address, created_at, last_used_at, expires_at
         FROM user_tokens
         WHERE user_id = :uid AND expires_at > NOW()
         ORDER BY (id = :cur) DESC, COALESCE(last_used_at, created_at) DESC'
    );
    $stmt->execute([':uid' => $userId, ':cur' => $currentId]);

    $sessions = array_map(static fn (array $r): array => [
        'id'           => (int) $r['id'],
        'device_label' => $r['device_label'] ?: 'Veb / Mobil sessiya',
        'ip_address'   => $r['ip_address'] ?: '—',
        'created_at'   => (string) $r['created_at'],
        'last_used_at' => $r['last_used_at'] ?: $r['created_at'],
        'expires_at'   => (string) $r['expires_at'],
        'is_current'   => (int) $r['id'] === $currentId,
    ], $stmt->fetchAll());

    jsonResponse([
        'success'  => true,
        'sessions' => $sessions,
    ]);
}

function handleRevokeSession(PDO $pdo, array $user, array $input): never
{
    $userId    = (int) $user['id'];
    $currentId = (int) ($user['session_id'] ?? 0);
    $otherOnly = !empty($input['other_only']);
    $sessionId = (int) ($input['session_id'] ?? 0);

    if ($otherOnly) {
        $pdo->prepare('DELETE FROM user_tokens WHERE user_id = :uid AND id <> :cur')
            ->execute([':uid' => $userId, ':cur' => $currentId]);
        jsonResponse(['success' => true, 'message' => 'Barcha boshqa qurilmalardan chiqildi']);
    }

    if ($sessionId <= 0 || $sessionId === $currentId) {
        jsonError('Joriy sessiyani bu yerdan o\'chirib bo\'lmaydi (Chiqish tugmasidan foydalaning)', 422);
    }

    $del = $pdo->prepare('DELETE FROM user_tokens WHERE id = :sid AND user_id = :uid');
    $del->execute([':sid' => $sessionId, ':uid' => $userId]);

    jsonResponse(['success' => true, 'message' => 'Sessiya yopildi']);
}

function handleExportUserData(PDO $pdo, array $user): never
{
    $userId = (int) $user['id'];

    $postsSt = $pdo->prepare('SELECT id, content, image_path, video_path, status, visibility, views_count, created_at FROM posts WHERE user_id = :uid ORDER BY id DESC LIMIT 200');
    $postsSt->execute([':uid' => $userId]);

    $comSt = $pdo->prepare('SELECT id, post_id, content, created_at FROM comments WHERE user_id = :uid ORDER BY id DESC LIMIT 300');
    $comSt->execute([':uid' => $userId]);

    $bmSt = $pdo->prepare('SELECT b.post_id, p.content, b.created_at FROM bookmarks b INNER JOIN posts p ON p.id = b.post_id WHERE b.user_id = :uid ORDER BY b.id DESC LIMIT 200');
    $bmSt->execute([':uid' => $userId]);

    $sesSt = $pdo->prepare('SELECT id, device_label, ip_address, created_at, last_used_at, expires_at FROM user_tokens WHERE user_id = :uid ORDER BY id DESC');
    $sesSt->execute([':uid' => $userId]);

    jsonResponse([
        'success' => true,
        'export'  => [
            'exported_at' => date('c'),
            'profile'     => [
                'id'           => $userId,
                'username'     => (string) $user['username'],
                'email'        => $user['email'],
                'phone'        => $user['phone'],
                'bio'          => $user['bio'],
                'karma_points' => (int) ($user['karma_points'] ?? 0),
                'wallet_uzs'   => (int) ($user['wallet_balance_uzs'] ?? 0),
                'coins'        => (int) ($user['coins_balance'] ?? 0),
                'created_at'   => (string) $user['created_at'],
            ],
            'posts'     => $postsSt->fetchAll(),
            'comments'  => $comSt->fetchAll(),
            'bookmarks' => $bmSt->fetchAll(),
            'sessions'  => $sesSt->fetchAll(),
        ],
    ]);
}

function handleVerificationRequest(PDO $pdo, array $user, string $method, array $input): never
{
    $userId = (int) $user['id'];

    if ($method === 'GET') {
        $uSt = $pdo->prepare('SELECT email_verified, verification_status FROM users WHERE id = :id LIMIT 1');
        $uSt->execute([':id' => $userId]);
        $uRow = $uSt->fetch() ?: [];

        $rqSt = $pdo->prepare(
            'SELECT id, full_name, category, reason, social_link, status, admin_note, reviewed_at, created_at
             FROM verification_requests WHERE user_id = :uid ORDER BY id DESC LIMIT 1'
        );
        $rqSt->execute([':uid' => $userId]);
        $latest = $rqSt->fetch() ?: null;

        jsonResponse([
            'success'             => true,
            'email_verified'      => (bool) ((int) ($uRow['email_verified'] ?? 0)),
            'verification_status' => (string) ($uRow['verification_status'] ?? 'none'),
            'latest_request'      => $latest,
        ]);
    }

    if ((int) ($user['email_verified'] ?? 0) === 1) {
        jsonError('Hisobingiz allaqachon tasdiqlangan (Ko\'k belgi mavjud)', 409);
    }

    $pendingChk = $pdo->prepare("SELECT id FROM verification_requests WHERE user_id = :uid AND status = 'pending' LIMIT 1");
    $pendingChk->execute([':uid' => $userId]);
    if ($pendingChk->fetch()) {
        jsonError('Sizda ko\'rib chiqilayotgan ariza allaqachon mavjud', 409);
    }

    $fullName   = trim((string) ($input['full_name'] ?? ''));
    $category   = trim((string) ($input['category'] ?? 'Creator')) ?: 'Creator';
    $reason     = trim((string) ($input['reason'] ?? ''));
    $socialLink = trim((string) ($input['social_link'] ?? ''));

    if (mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 120) {
        jsonError('To\'liq ism yoki loyiha nomi 2-120 belgi bo\'lishi kerak', 422);
    }
    if (mb_strlen($reason, 'UTF-8') < 10 || mb_strlen($reason, 'UTF-8') > 500) {
        jsonError('Sabab va faoliyat haqida 10-500 belgi yozing', 422);
    }
    if ($socialLink !== '' && !filter_var($socialLink, FILTER_VALIDATE_URL)) {
        jsonError('Ijtimoiy tarmoq havolasi https:// bilan to\'g\'ri formatda bo\'lishi kerak', 422);
    }

    $pdo->prepare(
        'INSERT INTO verification_requests (user_id, full_name, category, reason, social_link)
         VALUES (:uid, :fn, :cat, :rsn, :lnk)'
    )->execute([
        ':uid' => $userId,
        ':fn'  => $fullName,
        ':cat' => mb_substr($category, 0, 60, 'UTF-8'),
        ':rsn' => $reason,
        ':lnk' => $socialLink !== '' ? mb_substr($socialLink, 0, 255, 'UTF-8') : null,
    ]);
    $reqId = (int) $pdo->lastInsertId();

    $pdo->prepare("UPDATE users SET verification_status = 'pending' WHERE id = :id")
        ->execute([':id' => $userId]);

    jsonResponse([
        'success'             => true,
        'request_id'          => $reqId,
        'verification_status' => 'pending',
        'message'             => 'Verifikatsiya arizangiz adminga yuborildi!',
    ], 201);
}
