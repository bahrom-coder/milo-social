<?php
declare(strict_types=1);

/**
 * Click Shop API Endpoint (Prepare action=0 & Complete action=1)
 * URL lar:
 *   POST api/click.php (action=0 yoki 1 form/JSON parametridan olinadi)
 *   yoki api/click.php?action=prepare / complete
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payments_lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    jsonResponse(['error' => -8, 'error_note' => 'Method not allowed']);
}

$data = !empty($_POST) ? $_POST : getRequestData();

$clickTransId      = trim((string) ($data['click_trans_id'] ?? ''));
$serviceId         = trim((string) ($data['service_id'] ?? ''));
$clickPaydocId     = trim((string) ($data['click_paydoc_id'] ?? ''));
$merchantTransId   = trim((string) ($data['merchant_trans_id'] ?? ''));
$merchantPrepareId = trim((string) ($data['merchant_prepare_id'] ?? ''));
$amountRaw         = trim((string) ($data['amount'] ?? '0'));
$actionRaw         = (string) ($data['action'] ?? '');
$errorCode         = (int) ($data['error'] ?? 0);
$errorNote         = (string) ($data['error_note'] ?? '');
$signTime          = trim((string) ($data['sign_time'] ?? ''));
$signString        = trim((string) ($data['sign_string'] ?? ''));

$qAction = strtolower(trim((string) ($_GET['action'] ?? '')));
if ($actionRaw === '' && $qAction === 'prepare') $actionRaw = '0';
if ($actionRaw === '' && $qAction === 'complete') $actionRaw = '1';
$clickAction = (int) $actionRaw;

if (CLICK_SECRET_KEY === '' || CLICK_SERVICE_ID === '') {
    jsonResponse([
        'click_trans_id'    => $clickTransId,
        'merchant_trans_id' => $merchantTransId,
        'error'             => -1,
        'error_note'        => 'Click secret key or service_id is not configured on server',
    ]);
}

if ($serviceId !== CLICK_SERVICE_ID) {
    jsonResponse([
        'click_trans_id'    => $clickTransId,
        'merchant_trans_id' => $merchantTransId,
        'error'             => -8,
        'error_note'        => 'Invalid service_id',
    ]);
}

$expectedRaw = $clickTransId
    . $serviceId
    . CLICK_SECRET_KEY
    . $merchantTransId
    . ($clickAction === 1 ? $merchantPrepareId : '')
    . $amountRaw
    . $clickAction
    . $signTime;

if (!hash_equals(strtolower(md5($expectedRaw)), strtolower($signString))) {
    jsonResponse([
        'click_trans_id'    => $clickTransId,
        'merchant_trans_id' => $merchantTransId,
        'error'             => -1,
        'error_note'        => 'SIGN CHECK FAILED!',
    ]);
}

if (!in_array($clickAction, [0, 1], true)) {
    jsonResponse([
        'click_trans_id'    => $clickTransId,
        'merchant_trans_id' => $merchantTransId,
        'error'             => -3,
        'error_note'        => 'Action not found',
    ]);
}

try {
    $pdo = getDB();

    $st = $pdo->prepare("SELECT * FROM payment_transactions WHERE order_code = :oc AND provider = 'click' LIMIT 1");
    $st->execute([':oc' => $merchantTransId]);
    $tx = $st->fetch();

    if (!$tx) {
        jsonResponse([
            'click_trans_id'    => $clickTransId,
            'merchant_trans_id' => $merchantTransId,
            'error'             => -5,
            'error_note'        => 'Order does not exist',
        ]);
    }

    if (abs((float) $amountRaw - (float) $tx['amount_uzs']) > 0.01) {
        jsonResponse([
            'click_trans_id'    => $clickTransId,
            'merchant_trans_id' => $merchantTransId,
            'error'             => -2,
            'error_note'        => 'Incorrect parameter amount',
        ]);
    }

    if ($tx['status'] === 'paid') {
        jsonResponse([
            'click_trans_id'      => $clickTransId,
            'merchant_trans_id'   => $merchantTransId,
            'merchant_prepare_id' => (int) ($tx['provider_prepare_id'] ?? $tx['id']),
            'merchant_confirm_id' => (int) $tx['id'],
            'error'               => -4,
            'error_note'          => 'Already paid',
        ]);
    }

    if ($tx['status'] === 'cancelled' || $tx['status'] === 'failed') {
        jsonResponse([
            'click_trans_id'    => $clickTransId,
            'merchant_trans_id' => $merchantTransId,
            'error'             => -9,
            'error_note'        => 'Transaction cancelled',
        ]);
    }

    if ($clickAction === 0) {
        // PREPARE
        if ($errorCode < 0) {
            $pdo->prepare("UPDATE payment_transactions SET status = 'cancelled', updated_at = NOW() WHERE id = :id")
                ->execute([':id' => (int) $tx['id']]);
            jsonResponse([
                'click_trans_id'    => $clickTransId,
                'merchant_trans_id' => $merchantTransId,
                'error'             => -9,
                'error_note'        => $errorNote !== '' ? $errorNote : 'Cancelled at prepare',
            ]);
        }

        $prepId = (int) $tx['id'];
        $pdo->prepare(
            "UPDATE payment_transactions
             SET status = 'prepared',
                 external_trans_id = :ext,
                 provider_prepare_id = :pid,
                 updated_at = NOW()
             WHERE id = :id"
        )->execute([
            ':ext' => $clickTransId !== '' ? $clickTransId : $clickPaydocId,
            ':pid' => $prepId,
            ':id'  => (int) $tx['id'],
        ]);

        jsonResponse([
            'click_trans_id'      => $clickTransId,
            'merchant_trans_id'   => $merchantTransId,
            'merchant_prepare_id' => $prepId,
            'error'               => 0,
            'error_note'          => 'Success',
        ]);
    }

    // COMPLETE (action === 1)
    if ((int) ($tx['provider_prepare_id'] ?? 0) !== (int) $merchantPrepareId) {
        jsonResponse([
            'click_trans_id'    => $clickTransId,
            'merchant_trans_id' => $merchantTransId,
            'error'             => -6,
            'error_note'        => 'Transaction does not exist',
        ]);
    }

    if ($errorCode < 0) {
        $pdo->prepare("UPDATE payment_transactions SET status = 'cancelled', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => (int) $tx['id']]);
        jsonResponse([
            'click_trans_id'      => $clickTransId,
            'merchant_trans_id'   => $merchantTransId,
            'merchant_prepare_id' => (int) $merchantPrepareId,
            'merchant_confirm_id' => (int) $tx['id'],
            'error'               => -9,
            'error_note'          => $errorNote !== '' ? $errorNote : 'Transaction cancelled',
        ]);
    }

    $done = fulfillPaidTransaction($pdo, (int) $tx['id'], $clickTransId !== '' ? $clickTransId : $clickPaydocId);

    jsonResponse([
        'click_trans_id'      => $clickTransId,
        'merchant_trans_id'   => $merchantTransId,
        'merchant_prepare_id' => (int) $merchantPrepareId,
        'merchant_confirm_id' => (int) $done['id'],
        'error'               => 0,
        'error_note'          => 'Success',
    ]);
} catch (Throwable $e) {
    error_log('Click API error: ' . $e->getMessage());
    jsonResponse([
        'click_trans_id'    => $clickTransId,
        'merchant_trans_id' => $merchantTransId,
        'error'             => -7,
        'error_note'        => 'Failed to update user',
    ]);
}
