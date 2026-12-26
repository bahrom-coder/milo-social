<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "CLI only\n";
    exit(1);
}

require_once __DIR__ . '/public_html/api/config.php';

$username = trim((string) ($argv[1] ?? ''));
if ($username === '') {
    fwrite(STDERR, "Foydalanish: php make_admin.php <username>\n");
    fwrite(STDERR, "Izoh: Platformada faqat bitta Bosh Admin bo'ladi; eski admin avtomatik oddiy 'user' bo'ladi.\n");
    exit(1);
}

$pdo = getDB();
$st  = $pdo->prepare('SELECT id, username, role FROM users WHERE username = :u LIMIT 1');
$st->execute([':u' => $username]);
$user = $st->fetch();

if (!$user) {
    fwrite(STDERR, "Foydalanuvchi topilmadi: {$username}\n");
    exit(1);
}

$pdo->beginTransaction();
try {
    // Avval boshqa barcha adminlarni oddiy userga tushiramiz (faqat 1 ta admin qoidalari)
    $pdo->exec("UPDATE users SET role = 'user' WHERE role = 'admin'");
    $upd = $pdo->prepare("UPDATE users SET role = 'admin', is_banned = 0, ban_reason = NULL WHERE id = :id");
    $upd->execute([':id' => (int) $user['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Xatolik: " . $e->getMessage() . "\n");
    exit(1);
}

echo "OK: @{$user['username']} tizimning YAGONA bosh administratori etib tayinlandi.\n";
