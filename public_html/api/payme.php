<?php
declare(strict_types=1);

/**
 * Payme Merchant JSON-RPC 2.0 Webhook Endpoint
 * Qo'llab-quvvatlanadigan metodlar:
 *   CheckPerformTransaction, CreateTransaction, PerformTransaction,
 *   CancelTransaction, CheckTransaction, GetStatement
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payments_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    paymeError(null, -32300, 'Method not allowed');
}

$raw = (string) file_get_contents('php://input');
$req = json_decode($raw, true);
$rpcId = is_array($req) && array_key_exists('id', $req) ? $req['id'] : null;

if (!is_array($req) || empty($req['method'])) {
    paymeError($rpcId, -32700, 'Parse error');
}

verifyPaymeAuthorization($rpcId);

$method = (string) $req['method'];
$params = is_array($req['params'] ?? null) ? $req['params'] : [];

try {
    $pdo = getDB();

    switch ($method) {
        case 'CheckPerformTransaction':
            handlePaymeCheckPerform($pdo, $rpcId, $params);
            break;

        case 'CreateTransaction':
            handlePaymeCreate($pdo, $rpcId, $params);
            break;

        case 'PerformTransaction':
            handlePaymePerform($pdo, $rpcId, $params);
            break;

        case 'CancelTransaction':
            handlePaymeCancel($pdo, $rpcId, $params);
            break;

        case 'CheckTransaction':
            handlePaymeCheck($pdo, $rpcId, $params);
            break;

        case 'GetStatement':
            handlePaymeGetStatement($pdo, $rpcId, $params);
            break;

        default:
            paymeError($rpcId, -32601, 'Method not found');
    }
} catch (Throwable $e) {
    error_log('Payme RPC error: ' . $e->getMessage());
    paymeError($rpcId, -32400, 'System error');
}

function paymeResult($rpcId, array $result): never
{
    jsonResponse([
        'jsonrpc' => '2.0',
        'id'      => $rpcId,
        'result'  => $result,
    ]);
}

function paymeError($rpcId, int $code, string $message, ?string $data = null): never
{
    $err = [
        'code'    => $code,
        'message' => [
            'ru' => $message,
            'uz' => $message,
            'en' => $message,
        ],
    ];
    if ($data !== null) {
        $err['data'] = $data;
    }
    jsonResponse([
        'jsonrpc' => '2.0',
        'id'      => $rpcId,
        'error'   => $err,
    ]);
}

function verifyPaymeAuthorization($rpcId): void
{
    $expectedKeys = array_values(array_filter([PAYME_SECRET_KEY, PAYME_TEST_KEY], static fn (string $k): bool => $k !== ''));
    if (empty($expectedKeys)) {
        paymeError($rpcId, -32504, 'Payme merchant key is not configured on server');
    }

    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (!str_starts_with($header, 'Basic ')) {
        paymeError($rpcId, -32504, 'Insufficient privilege to perform this method');
    }

    $decoded = base64_decode(substr($header, 6), true);
    if (!is_string($decoded) || !str_contains($decoded, ':')) {
        paymeError($rpcId, -32504, 'Invalid authorization credentials');
    }

    [$login, $secret] = explode(':', $decoded, 2);
    if (!hash_equals('Paycom', $login)) {
        paymeError($rpcId, -32504, 'Invalid merchant login');
    }

    $matched = false;
    foreach ($expectedKeys as $k) {
        if (hash_equals($k, $secret)) {
            $matched = true;
            break;
        }
    }
    if (!$matched) {
        paymeError($rpcId, -32504, 'Invalid secret key');
    }
}

function handlePaymeCheckPerform(PDO $pdo, $rpcId, array $params): never
{
    $orderCode = trim((string) ($params['account']['order_id'] ?? ''));
    $amountTiyin = (int) ($params['amount'] ?? 0);
    if ($orderCode === '') {
        paymeError($rpcId, -31050, 'Buyurtma topilmadi', 'order_id');
    }

    $st = $pdo->prepare("SELECT * FROM payment_transactions WHERE order_code = :oc AND provider = 'payme' LIMIT 1");
    $st->execute([':oc' => $orderCode]);
    $tx = $st->fetch();
    if (!$tx) {
        paymeError($rpcId, -31050, 'Buyurtma topilmadi', 'order_id');
    }
    if (((int) $tx['amount_uzs'] * 100) !== $amountTiyin) {
        paymeError($rpcId, -31001, 'Noto\'g\'ri summa', 'amount');
    }
    if ($tx['status'] !== 'pending' && $tx['status'] !== 'prepared') {
        paymeError($rpcId, -31051, 'Buyurtma holati to\'lovga ruxsat bermaydi');
    }

    paymeResult($rpcId, ['allow' => true]);
}

function handlePaymeCreate(PDO $pdo, $rpcId, array $params): never
{
    $paymeId     = trim((string) ($params['id'] ?? ''));
    $timeMs      = (int) ($params['time'] ?? round(microtime(true) * 1000));
    $amountTiyin = (int) ($params['amount'] ?? 0);
    $orderCode   = trim((string) ($params['account']['order_id'] ?? ''));

    if ($paymeId === '' || $orderCode === '') {
        paymeError($rpcId, -31050, 'Buyurtma topilmadi', 'order_id');
    }

    $byPayme = $pdo->prepare("SELECT * FROM payment_transactions WHERE external_trans_id = :eid AND provider = 'payme' LIMIT 1");
    $byPayme->execute([':eid' => $paymeId]);
    $existing = $byPayme->fetch();

    if ($existing) {
        if ((int) $existing['provider_state'] !== 1) {
            paymeError($rpcId, -31008, 'Tranzaksiya bajarib bo\'lmaydigan holatda');
        }
        paymeResult($rpcId, [
            'create_time' => (int) $existing['provider_create_time'],
            'transaction' => (string) $existing['id'],
            'state'       => 1,
        ]);
    }

    $st = $pdo->prepare("SELECT * FROM payment_transactions WHERE order_code = :oc AND provider = 'payme' LIMIT 1");
    $st->execute([':oc' => $orderCode]);
    $tx = $st->fetch();
    if (!$tx) {
        paymeError($rpcId, -31050, 'Buyurtma topilmadi', 'order_id');
    }
    if (((int) $tx['amount_uzs'] * 100) !== $amountTiyin) {
        paymeError($rpcId, -31001, 'Noto\'g\'ri summa', 'amount');
    }
    if ($tx['status'] === 'paid' || ((int) $tx['provider_state'] !== 0 && $tx['external_trans_id'] !== $paymeId)) {
        paymeError($rpcId, -31099, 'Buyurtma boshqa tranzaksiya bilan band');
    }

    $pdo->prepare(
        "UPDATE payment_transactions
         SET external_trans_id = :eid,
             provider_state = 1,
             provider_create_time = :ctime,
             status = 'prepared',
             updated_at = NOW()
         WHERE id = :id"
    )->execute([
        ':eid'   => $paymeId,
        ':ctime' => $timeMs,
        ':id'    => (int) $tx['id'],
    ]);

    paymeResult($rpcId, [
        'create_time' => $timeMs,
        'transaction' => (string) $tx['id'],
        'state'       => 1,
    ]);
}

function handlePaymePerform(PDO $pdo, $rpcId, array $params): never
{
    $paymeId = trim((string) ($params['id'] ?? ''));
    $st = $pdo->prepare("SELECT * FROM payment_transactions WHERE external_trans_id = :eid AND provider = 'payme' LIMIT 1");
    $st->execute([':eid' => $paymeId]);
    $tx = $st->fetch();
    if (!$tx) {
        paymeError($rpcId, -31003, 'Tranzaksiya topilmadi');
    }

    $state = (int) $tx['provider_state'];
    if ($state === 2) {
        paymeResult($rpcId, [
            'transaction'  => (string) $tx['id'],
            'perform_time' => (int) ($tx['provider_perform_time'] ?? 0),
            'state'        => 2,
        ]);
    }
    if ($state !== 1) {
        paymeError($rpcId, -31008, 'Tranzaksiyani tasdiqlab bo\'lmaydi');
    }

    $nowMs = (int) round(microtime(true) * 1000);
    $done  = fulfillPaidTransaction($pdo, (int) $tx['id'], $paymeId, $nowMs);

    paymeResult($rpcId, [
        'transaction'  => (string) $done['id'],
        'perform_time' => (int) ($done['provider_perform_time'] ?? $nowMs),
        'state'        => 2,
    ]);
}

function handlePaymeCancel(PDO $pdo, $rpcId, array $params): never
{
    $paymeId = trim((string) ($params['id'] ?? ''));
    $reason  = (int) ($params['reason'] ?? 1);
    $st = $pdo->prepare("SELECT * FROM payment_transactions WHERE external_trans_id = :eid AND provider = 'payme' LIMIT 1");
    $st->execute([':eid' => $paymeId]);
    $tx = $st->fetch();
    if (!$tx) {
        paymeError($rpcId, -31003, 'Tranzaksiya topilmadi');
    }

    $state = (int) $tx['provider_state'];
    if ($state === -1 || $state === -2) {
        paymeResult($rpcId, [
            'transaction' => (string) $tx['id'],
            'cancel_time' => (int) ($tx['provider_cancel_time'] ?? 0),
            'state'       => $state,
        ]);
    }

    if ($state === 2) {
        // Bajarilgan to'lovni qaytarish uchun foydalanuvchi balansini tekshiramiz
        paymeError($rpcId, -31007, 'Bajarilgan xizmatni bekor qilib bo\'lmaydi');
    }

    $nowMs = (int) round(microtime(true) * 1000);
    $pdo->prepare(
        "UPDATE payment_transactions
         SET provider_state = -1,
             provider_cancel_time = :ctime,
             cancel_reason = :reason,
             status = 'cancelled',
             updated_at = NOW()
         WHERE id = :id"
    )->execute([
        ':ctime'  => $nowMs,
        ':reason' => $reason,
        ':id'     => (int) $tx['id'],
    ]);

    paymeResult($rpcId, [
        'transaction' => (string) $tx['id'],
        'cancel_time' => $nowMs,
        'state'       => -1,
    ]);
}

function handlePaymeCheck(PDO $pdo, $rpcId, array $params): never
{
    $paymeId = trim((string) ($params['id'] ?? ''));
    $st = $pdo->prepare("SELECT * FROM payment_transactions WHERE external_trans_id = :eid AND provider = 'payme' LIMIT 1");
    $st->execute([':eid' => $paymeId]);
    $tx = $st->fetch();
    if (!$tx) {
        paymeError($rpcId, -31003, 'Tranzaksiya topilmadi');
    }

    paymeResult($rpcId, [
        'create_time'  => (int) ($tx['provider_create_time'] ?? 0),
        'perform_time' => (int) ($tx['provider_perform_time'] ?? 0),
        'cancel_time'  => (int) ($tx['provider_cancel_time'] ?? 0),
        'transaction'  => (string) $tx['id'],
        'state'        => (int) $tx['provider_state'],
        'reason'       => $tx['cancel_reason'] !== null ? (int) $tx['cancel_reason'] : null,
    ]);
}

function handlePaymeGetStatement(PDO $pdo, $rpcId, array $params): never
{
    $from = (int) ($params['from'] ?? 0);
    $to   = (int) ($params['to'] ?? round(microtime(true) * 1000));

    $st = $pdo->prepare(
        "SELECT * FROM payment_transactions
         WHERE provider = 'payme' AND external_trans_id IS NOT NULL
           AND provider_create_time BETWEEN :from_ms AND :to_ms
         ORDER BY provider_create_time ASC
         LIMIT 200"
    );
    $st->execute([':from_ms' => $from, ':to_ms' => $to]);

    $rows = array_map(static fn (array $tx): array => [
        'id'           => (string) $tx['external_trans_id'],
        'time'         => (int) ($tx['provider_create_time'] ?? 0),
        'amount'       => (int) $tx['amount_uzs'] * 100,
        'account'      => ['order_id' => (string) $tx['order_code']],
        'create_time'  => (int) ($tx['provider_create_time'] ?? 0),
        'perform_time' => (int) ($tx['provider_perform_time'] ?? 0),
        'cancel_time'  => (int) ($tx['provider_cancel_time'] ?? 0),
        'transaction'  => (string) $tx['id'],
        'state'        => (int) $tx['provider_state'],
        'reason'       => $tx['cancel_reason'] !== null ? (int) $tx['cancel_reason'] : null,
    ], $st->fetchAll());

    paymeResult($rpcId, ['transactions' => $rows]);
}
