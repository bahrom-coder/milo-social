<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/payments_lib.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];
$input  = $method === 'POST' ? getRequestData() : [];
$action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'wallet')));

try {
    $pdo = getDB();
    if ($method === 'POST') {
        enforceFeatureEnabled($pdo, 'donations_enabled', 'Donat, tanga xaridi va pullik xizmatlar vaqtincha o\'chirilgan');
    }

    switch ($action) {
        case 'wallet':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleGetWallet($pdo, $userId);
            break;

        case 'create_order':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleCreatePaymentOrder($pdo, $userId, $input);
            break;

        case 'confirm_sandbox':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleConfirmSandboxOrder($pdo, $userId, $input);
            break;

        case 'buy_coins':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleBuyCoins($pdo, $userId, $input);
            break;

        case 'donate_post':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleWalletDonatePost($pdo, $userId, $input);
            break;

        case 'unlock_paid_post':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleWalletUnlockPaidPost($pdo, $userId, $input);
            break;

        case 'buy_stream_ticket':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleWalletBuyStreamTicket($pdo, $userId, $input);
            break;

        case 'donate_stream':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleWalletDonateStream($pdo, $userId, $input);
            break;

        case 'stream_donations':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleGetStreamDonations($pdo);
            break;

        case 'post_donations':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            handleGetPostDonations($pdo);
            break;

        case 'donate_gifts':
            if ($method !== 'GET') jsonError('GET metodi kerak', 405);
            jsonResponse([
                'success'      => true,
                'donate_gifts' => getDonateGiftCatalog($pdo),
                'gift_catalog' => getLiveGiftCatalog($pdo),
            ]);
            break;

        case 'redeem_promo':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            handleRedeemPromo($pdo, $userId, $input);
            break;

        case 'transfer':
            if ($method !== 'POST') jsonError('POST metodi kerak', 405);
            executeWithSchemaSync($pdo, static function () use ($pdo, $userId, $input): void {
                handleWalletTransfer($pdo, $userId, $input);
            }, 'WalletTransfer');
            break;

        default:
            jsonError('Noma\'lum payments action', 400);
    }
} catch (PDOException $e) {
    error_log('Payments PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function fetchUserBalances(PDO $pdo, int $userId): array
{
    $st = $pdo->prepare('SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = :uid LIMIT 1');
    $st->execute([':uid' => $userId]);
    $row = $st->fetch();
    return [
        'wallet_balance_uzs' => (int) ($row['wallet_balance_uzs'] ?? 0),
        'coins_balance'      => (int) ($row['coins_balance'] ?? 0),
    ];
}

function handleGetWallet(PDO $pdo, int $userId): never
{
    $balances = fetchUserBalances($pdo, $userId);

    $txStmt = $pdo->prepare(
        'SELECT * FROM payment_transactions WHERE user_id = :uid ORDER BY id DESC LIMIT 20'
    );
    $txStmt->execute([':uid' => $userId]);
    $transactions = array_map('formatTransactionRow', $txStmt->fetchAll());

    $donStmt = $pdo->prepare(
        'SELECT d.amount_uzs, d.provider, d.message, d.gift_code, d.gift_emoji, d.gift_name, d.created_at, d.post_id, u.username AS sender_username
         FROM post_donations d
         INNER JOIN users u ON u.id = d.sender_id
         WHERE d.recipient_id = :rid
         ORDER BY d.id DESC
         LIMIT 15'
    );
    $donStmt->execute([':rid' => $userId]);
    $receivedDonations = array_map(static function (array $r): array {
        $gCode = ($r['gift_code'] ?? null) !== null ? (string) $r['gift_code'] : null;
        return [
            'post_id'         => (int) $r['post_id'],
            'sender_username' => (string) $r['sender_username'],
            'amount_uzs'      => (int) $r['amount_uzs'],
            'provider'        => (string) $r['provider'],
            'message'         => ($r['message'] ?? null) !== null ? (string) $r['message'] : null,
            'gift_code'       => $gCode,
            'gift_emoji'      => ($r['gift_emoji'] ?? null) !== null ? (string) $r['gift_emoji'] : null,
            'gift_name'       => ($r['gift_name'] ?? null) !== null ? (string) $r['gift_name'] : null,
            'gif_url'         => giftMediaUrlByCode($gCode),
            'created_at'      => (string) $r['created_at'],
        ];
    }, $donStmt->fetchAll());

    $giftStmt = $pdo->prepare(
        'SELECT SUM(amount_uzs) FROM stream_gifts WHERE recipient_id = :rid'
    );
    $giftStmt->execute([':rid' => $userId]);
    $giftsEarnedUzs = (int) ($giftStmt->fetchColumn() ?: 0);

    $ppEarnedSt = $pdo->prepare('SELECT COALESCE(SUM(amount_uzs), 0) FROM post_purchases WHERE creator_id = :uid');
    $ppEarnedSt->execute([':uid' => $userId]);
    $stEarnedSt = $pdo->prepare('SELECT COALESCE(SUM(amount_uzs), 0) FROM stream_tickets WHERE host_id = :uid');
    $stEarnedSt->execute([':uid' => $userId]);
    $sdEarnedSt = $pdo->prepare('SELECT COALESCE(SUM(amount_uzs), 0) FROM stream_donations WHERE recipient_id = :uid');
    $sdEarnedSt->execute([':uid' => $userId]);
    $paidSalesUzs = (int) $ppEarnedSt->fetchColumn() + (int) $stEarnedSt->fetchColumn() + (int) $sdEarnedSt->fetchColumn();

    $transfers = [];
    try {
        $trStmt = $pdo->prepare(
            'SELECT wt.*, su.username AS sender_username, ru.username AS recipient_username
             FROM wallet_transfers wt
             INNER JOIN users su ON su.id = wt.sender_id
             INNER JOIN users ru ON ru.id = wt.recipient_id
             WHERE wt.sender_id = :u1 OR wt.recipient_id = :u2
             ORDER BY wt.id DESC LIMIT 15'
        );
        $trStmt->execute([':u1' => $userId, ':u2' => $userId]);
        $transfers = array_map(static fn (array $r): array => [
            'id'                 => (int) $r['id'],
            'sender_id'          => (int) $r['sender_id'],
            'sender_username'    => (string) $r['sender_username'],
            'recipient_id'       => (int) $r['recipient_id'],
            'recipient_username' => (string) $r['recipient_username'],
            'currency'           => (string) $r['currency'],
            'amount'             => (int) $r['amount'],
            'note'               => ($r['note'] ?? null) !== null ? (string) $r['note'] : null,
            'is_outgoing'        => (int) $r['sender_id'] === $userId,
            'created_at'         => (string) $r['created_at'],
        ], $trStmt->fetchAll());
    } catch (Throwable $ignore) {
    }

    jsonResponse([
        'success'            => true,
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
        'coin_price_uzs'     => COIN_PRICE_UZS,
        'gift_catalog'       => getLiveGiftCatalog($pdo),
        'donate_gifts'       => getDonateGiftCatalog($pdo),
        'providers'          => [
            'payme_configured' => PAYME_MERCHANT_ID !== '' && PAYME_SECRET_KEY !== '',
            'click_configured' => CLICK_SERVICE_ID !== '' && CLICK_MERCHANT_ID !== '' && CLICK_SECRET_KEY !== '',
            'sandbox_enabled'  => isSandboxPaymentAllowed(),
        ],
        'gifts_earned_uzs'   => $giftsEarnedUzs,
        'paid_sales_uzs'     => $paidSalesUzs,
        'transactions'       => $transactions,
        'received_donations' => $receivedDonations,
        'transfers'          => $transfers,
    ]);
}

function handleCreatePaymentOrder(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'payment_order', (string) $userId, 25, 60);

    $provider  = strtolower(trim((string) ($input['provider'] ?? 'payme')));
    $purpose   = strtolower(trim((string) ($input['purpose'] ?? 'wallet_topup')));
    $amountUzs = (int) ($input['amount_uzs'] ?? 0);
    $postId    = (int) ($input['post_id'] ?? 0);
    $streamId  = (int) ($input['stream_id'] ?? 0);
    $noteText  = trim((string) ($input['message'] ?? ''));
    $giftCode  = strtolower(trim((string) ($input['gift_code'] ?? '')));
    $giftObj   = null;
    if ($giftCode !== '') {
        $giftObj = findDonateGiftByCode($giftCode, $pdo, true);
        if (!$giftObj) {
            jsonError('Noma\'lum donat gift stiker kodi', 422);
        }
    }

    if (!in_array($provider, ['payme', 'click'], true)) {
        jsonError('To\'lov tizimi faqat payme yoki click bo\'lishi kerak', 422);
    }
    if (!in_array($purpose, ['wallet_topup', 'post_donate', 'paid_post', 'stream_ticket', 'stream_donate'], true)) {
        jsonError('Noto\'g\'ri to\'lov maqsadi', 422);
    }
    if ($noteText !== '' && mb_strlen($noteText, 'UTF-8') > 240) {
        jsonError('Xabar 240 belgidan oshmasligi kerak', 422);
    }

    $recipientId    = null;
    $targetPostId   = null;
    $targetStreamId = null;

    if ($purpose === 'post_donate') {
        if (getSiteSetting($pdo, 'donations_enabled', '1') !== '1') {
            jsonError('Donat funksiyasi vaqtincha administrator tomonidan to\'xtatilgan', 403);
        }
        if ($postId <= 0) {
            jsonError('Donat uchun post_id kerak', 422);
        }
        if ($giftObj !== null && $amountUzs < (int) $giftObj['uzs']) {
            $amountUzs = (int) $giftObj['uzs'];
        }
        if ($amountUzs < 1000 || $amountUzs > 5000000) {
            jsonError('Summa 1 000 dan 5 000 000 so\'mgacha bo\'lishi kerak', 422);
        }
        $pStmt = $pdo->prepare(
            "SELECT p.id, p.user_id, p.status, u.is_banned
             FROM posts p INNER JOIN users u ON u.id = p.user_id
             WHERE p.id = :pid LIMIT 1"
        );
        $pStmt->execute([':pid' => $postId]);
        $post = $pStmt->fetch();
        if (!$post || $post['status'] !== 'published' || (int) $post['is_banned'] === 1) {
            jsonError('Post topilmadi', 404);
        }
        $recipientId = (int) $post['user_id'];
        if ($recipientId === $userId) {
            jsonError('O\'zingizning postingizga donat yubora olmaysiz', 422);
        }
        if (isBlockedBetween($pdo, $userId, $recipientId)) {
            jsonError('Ushbu foydalanuvchiga donat yuborib bo\'lmaydi', 403);
        }
        $targetPostId = $postId;
    } elseif ($purpose === 'paid_post') {
        if ($postId <= 0) {
            jsonError('Pullik post uchun post_id kerak', 422);
        }
        $pStmt = $pdo->prepare(
            "SELECT p.id, p.user_id, p.status, p.price_uzs, u.is_banned
             FROM posts p INNER JOIN users u ON u.id = p.user_id
             WHERE p.id = :pid LIMIT 1"
        );
        $pStmt->execute([':pid' => $postId]);
        $post = $pStmt->fetch();
        if (!$post || $post['status'] !== 'published' || (int) $post['is_banned'] === 1) {
            jsonError('Post topilmadi', 404);
        }
        $recipientId = (int) $post['user_id'];
        if ($recipientId === $userId) {
            jsonError('O\'zingizning postingizni sotib olishingiz shart emas', 422);
        }
        if (isBlockedBetween($pdo, $userId, $recipientId)) {
            jsonError('Ushbu postni xarid qilib bo\'lmaydi', 403);
        }
        $serverPrice = (int) ($post['price_uzs'] ?? 0);
        if ($serverPrice <= 0) {
            jsonError('Bu post bepul, xarid talab qilinmaydi', 422);
        }
        $chkBuy = $pdo->prepare('SELECT 1 FROM post_purchases WHERE post_id = :pid AND buyer_id = :uid LIMIT 1');
        $chkBuy->execute([':pid' => $postId, ':uid' => $userId]);
        if ($chkBuy->fetchColumn()) {
            jsonError('Siz bu pullik postni allaqachon ochgansiz', 409);
        }
        $amountUzs    = $serverPrice;
        $targetPostId = $postId;
    } elseif ($purpose === 'stream_ticket') {
        if ($streamId <= 0) {
            jsonError('Chipta uchun stream_id kerak', 422);
        }
        $sStmt = $pdo->prepare(
            "SELECT s.id, s.host_id, s.status, s.ticket_price_uzs, u.is_banned
             FROM live_streams s INNER JOIN users u ON u.id = s.host_id
             WHERE s.id = :sid LIMIT 1"
        );
        $sStmt->execute([':sid' => $streamId]);
        $stream = $sStmt->fetch();
        if (!$stream || $stream['status'] !== 'live' || (int) $stream['is_banned'] === 1) {
            jsonError('Jonli efir topilmadi yoki yakunlangan', 404);
        }
        $recipientId = (int) $stream['host_id'];
        if ($recipientId === $userId) {
            jsonError('O\'z efiringizga chipta sotib olishingiz shart emas', 422);
        }
        if (isBlockedBetween($pdo, $userId, $recipientId)) {
            jsonError('Ushbu efirga kirib bo\'lmaydi', 403);
        }
        $ticketPrice = (int) ($stream['ticket_price_uzs'] ?? 0);
        if ($ticketPrice <= 0) {
            jsonError('Bu jonli efir bepul', 422);
        }
        $chkTkt = $pdo->prepare('SELECT 1 FROM stream_tickets WHERE stream_id = :sid AND buyer_id = :uid LIMIT 1');
        $chkTkt->execute([':sid' => $streamId, ':uid' => $userId]);
        if ($chkTkt->fetchColumn()) {
            jsonError('Siz bu efir chiptasini allaqachon sotib olgansiz', 409);
        }
        $amountUzs      = $ticketPrice;
        $targetStreamId = $streamId;
    } elseif ($purpose === 'stream_donate') {
        if (getSiteSetting($pdo, 'donations_enabled', '1') !== '1') {
            jsonError('Donat funksiyasi vaqtincha administrator tomonidan to\'xtatilgan', 403);
        }
        if ($streamId <= 0) {
            jsonError('Donat uchun stream_id kerak', 422);
        }
        if ($giftObj !== null && $amountUzs < (int) $giftObj['uzs']) {
            $amountUzs = (int) $giftObj['uzs'];
        }
        if ($amountUzs < 1000 || $amountUzs > 5000000) {
            jsonError('Summa 1 000 dan 5 000 000 so\'mgacha bo\'lishi kerak', 422);
        }
        $sStmt = $pdo->prepare(
            "SELECT s.id, s.host_id, s.status, u.is_banned
             FROM live_streams s INNER JOIN users u ON u.id = s.host_id
             WHERE s.id = :sid LIMIT 1"
        );
        $sStmt->execute([':sid' => $streamId]);
        $stream = $sStmt->fetch();
        if (!$stream || $stream['status'] !== 'live' || (int) $stream['is_banned'] === 1) {
            jsonError('Jonli efir topilmadi yoki yakunlangan', 404);
        }
        $recipientId = (int) $stream['host_id'];
        if ($recipientId === $userId) {
            jsonError('O\'zingizning efiringizga donat yubora olmaysiz', 422);
        }
        if (isBlockedBetween($pdo, $userId, $recipientId)) {
            jsonError('Ushbu foydalanuvchiga donat yuborib bo\'lmaydi', 403);
        }
        $targetStreamId = $streamId;
    } else {
        if ($amountUzs < 1000 || $amountUzs > 5000000) {
            jsonError('Summa 1 000 dan 5 000 000 so\'mgacha bo\'lishi kerak', 422);
        }
    }

    $orderCode = generatePaymentOrderCode($userId);
    $returnUrl = trim((string) ($input['return_url'] ?? ''));
    if ($returnUrl !== '' && !preg_match('/^https?:\/\//i', $returnUrl)) {
        $returnUrl = '';
    }

    $checkoutUrl = $provider === 'payme'
        ? buildPaymeCheckoutUrl($orderCode, $amountUzs, $returnUrl)
        : buildClickCheckoutUrl($orderCode, $amountUzs, $returnUrl);

    if ($checkoutUrl === null && !isSandboxPaymentAllowed()) {
        jsonError(strtoupper($provider) . ' kalitlari serverda sozlanmagan', 503);
    }

    $ins = $pdo->prepare(
        "INSERT INTO payment_transactions
            (order_code, user_id, provider, purpose, target_post_id, target_stream_id, recipient_id, note_text, gift_code, amount_uzs, status, checkout_url)
         VALUES
            (:oc, :uid, :prov, :purp, :pid, :sid, :rid, :note, :gcode, :amt, 'pending', :url)"
    );
    $ins->execute([
        ':oc'    => $orderCode,
        ':uid'   => $userId,
        ':prov'  => $provider,
        ':purp'  => $purpose,
        ':pid'   => $targetPostId,
        ':sid'   => $targetStreamId,
        ':rid'   => $recipientId,
        ':note'  => $noteText !== '' ? $noteText : null,
        ':gcode' => (in_array($purpose, ['post_donate', 'stream_donate'], true) && $giftObj) ? $giftObj['code'] : null,
        ':amt'   => $amountUzs,
        ':url'   => $checkoutUrl,
    ]);
    $txId = (int) $pdo->lastInsertId();

    $rowSt = $pdo->prepare('SELECT * FROM payment_transactions WHERE id = :id LIMIT 1');
    $rowSt->execute([':id' => $txId]);
    $tx = $rowSt->fetch();

    jsonResponse([
        'success'      => true,
        'sandbox_mode' => $checkoutUrl === null && isSandboxPaymentAllowed(),
        'checkout_url' => $checkoutUrl,
        'transaction'  => formatTransactionRow($tx),
    ], 201);
}

function handleConfirmSandboxOrder(PDO $pdo, int $userId, array $input): never
{
    if (!isSandboxPaymentAllowed()) {
        jsonError('Sandbox to\'lov rejimi faqat lokal dasturlash muhitida ishlaydi', 403);
    }
    enforceRateLimit($pdo, 'confirm_sandbox', (string) $userId, 15, 60);

    $orderCode = trim((string) ($input['order_code'] ?? ''));
    $txIdInput = (int) ($input['transaction_id'] ?? 0);

    if ($orderCode !== '') {
        $st = $pdo->prepare('SELECT * FROM payment_transactions WHERE order_code = :oc AND user_id = :uid LIMIT 1');
        $st->execute([':oc' => $orderCode, ':uid' => $userId]);
    } elseif ($txIdInput > 0) {
        $st = $pdo->prepare('SELECT * FROM payment_transactions WHERE id = :id AND user_id = :uid LIMIT 1');
        $st->execute([':id' => $txIdInput, ':uid' => $userId]);
    } else {
        jsonError('order_code yoki transaction_id kerak', 422);
    }

    $tx = $st->fetch();
    if (!$tx) {
        jsonError('To\'lov buyurtmasi topilmadi', 404);
    }

    try {
        $extId = 'SANDBOX_' . strtoupper((string) $tx['provider']) . '_' . $tx['id'];
        $done  = fulfillPaidTransaction($pdo, (int) $tx['id'], $extId);
    } catch (RuntimeException $e) {
        jsonError($e->getMessage(), 409);
    }

    $balances = fetchUserBalances($pdo, $userId);
    $purpose  = (string) $done['purpose'];
    $msg = match ($purpose) {
        'post_donate'   => 'To\'lov tasdiqlandi va post muallifiga donat yuborildi!',
        'paid_post'     => 'To\'lov tasdiqlandi va pullik post ochildi!',
        'stream_ticket' => 'To\'lov tasdiqlandi va jonli efir chiptasi faollashtirildi!',
        'stream_donate' => 'To\'lov tasdiqlandi va efir maqsadiga donat qo\'shildi!',
        default         => 'Hamyoningiz muvaffaqiyatli to\'ldirildi!',
    };
    $resp = [
        'success'            => true,
        'message'            => $msg,
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
        'transaction'        => formatTransactionRow($done),
    ];

    if ($purpose === 'post_donate' && !empty($done['target_post_id'])) {
        $resp['post_donations'] = fetchPostDonationsSummary($pdo, (int) $done['target_post_id']);
        $resp['sent_gift']      = findDonateGiftByCode((string) ($done['gift_code'] ?? ''));
    } elseif ($purpose === 'paid_post' && !empty($done['target_post_id'])) {
        $resp['unlocked_post'] = fetchPostById($pdo, (int) $done['target_post_id'], $userId);
    } elseif ($purpose === 'stream_ticket' && !empty($done['target_stream_id'])) {
        $resp['has_ticket'] = true;
        $resp['stream_id']  = (int) $done['target_stream_id'];
    } elseif ($purpose === 'stream_donate' && !empty($done['target_stream_id'])) {
        $resp['stream_donations'] = fetchStreamDonationsSummary($pdo, (int) $done['target_stream_id']);
        $resp['sent_gift']        = findDonateGiftByCode((string) ($done['gift_code'] ?? ''));
    }

    jsonResponse($resp);
}

function handleBuyCoins(PDO $pdo, int $userId, array $input): never
{
    $coins = (int) ($input['coins'] ?? 0);
    if ($coins < 1 || $coins > 50000) {
        jsonError('1 dan 50 000 tangagacha xarid qilish mumkin', 422);
    }
    $costUzs = $coins * COIN_PRICE_UZS;

    $pdo->beginTransaction();
    try {
        $uSt = $pdo->prepare('SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $userId]);
        $row = $uSt->fetch();
        $bal = (int) ($row['wallet_balance_uzs'] ?? 0);

        if ($bal < $costUzs) {
            $pdo->rollBack();
            jsonError("Hamyonda mablag' yetarli emas ({$costUzs} so'm kerak). Payme yoki Click orqali to'ldiring.", 402);
        }

        $pdo->prepare(
            'UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :uzs, coins_balance = coins_balance + :coins WHERE id = :uid'
        )->execute([
            ':uzs'   => $costUzs,
            ':coins' => $coins,
            ':uid'   => $userId,
        ]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $userId);
    jsonResponse([
        'success'            => true,
        'message'            => "{$coins} ta Tanga xarid qilindi!",
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
    ]);
}

function handleWalletDonatePost(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'donate_post', (string) $userId, 20, 60);
    if (getSiteSetting($pdo, 'donations_enabled', '1') !== '1') {
        jsonError('Donat funksiyasi vaqtincha administrator tomonidan to\'xtatilgan', 403);
    }

    $postId    = (int) ($input['post_id'] ?? 0);
    $amountUzs = (int) ($input['amount_uzs'] ?? 0);
    $message   = trim((string) ($input['message'] ?? ''));
    $giftCode  = strtolower(trim((string) ($input['gift_code'] ?? '')));
    $giftObj   = null;
    if ($giftCode !== '') {
        $giftObj = findDonateGiftByCode($giftCode, $pdo, true);
        if (!$giftObj) {
            jsonError('Noma\'lum donat gift stiker kodi', 422);
        }
    }

    if ($postId <= 0 || $amountUzs < 500 || $amountUzs > 5000000) {
        jsonError('To\'g\'ri post_id va 500–5 000 000 so\'m oralig\'ida summa kiriting', 422);
    }
    if ($giftObj !== null && $amountUzs < (int) $giftObj['uzs']) {
        $amountUzs = (int) $giftObj['uzs'];
    }
    if ($message !== '' && mb_strlen($message, 'UTF-8') > 240) {
        jsonError('Donat xabari 240 belgidan oshmasligi kerak', 422);
    }

    $pStmt = $pdo->prepare(
        "SELECT p.id, p.user_id, p.status, u.is_banned
         FROM posts p INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = :pid LIMIT 1"
    );
    $pStmt->execute([':pid' => $postId]);
    $post = $pStmt->fetch();
    if (!$post || $post['status'] !== 'published' || (int) $post['is_banned'] === 1) {
        jsonError('Post topilmadi', 404);
    }

    $recipientId = (int) $post['user_id'];
    if ($recipientId === $userId) {
        jsonError('O\'zingizning postingizga donat yubora olmaysiz', 422);
    }
    if (isBlockedBetween($pdo, $userId, $recipientId)) {
        jsonError('Ushbu foydalanuvchiga donat yuborib bo\'lmaydi', 403);
    }

    $pdo->beginTransaction();
    try {
        $uSt = $pdo->prepare('SELECT wallet_balance_uzs FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $userId]);
        $bal = (int) ($uSt->fetchColumn() ?: 0);

        if ($bal < $amountUzs) {
            $pdo->rollBack();
            jsonError("Hamyoningizda mablag' yetarli emas. Payme yoki Click orqali to'ldiring.", 402);
        }

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :amt WHERE id = :uid')
            ->execute([':amt' => $amountUzs, ':uid' => $userId]);
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :rid')
            ->execute([':amt' => $amountUzs, ':rid' => $recipientId]);

        $orderCode = generatePaymentOrderCode($userId);
        $txIns = $pdo->prepare(
            "INSERT INTO payment_transactions
                (order_code, user_id, provider, purpose, target_post_id, recipient_id, note_text, gift_code, amount_uzs, provider_state, status, paid_at)
             VALUES (:oc, :uid, 'wallet', 'post_donate', :pid, :rid, :note, :gcode, :amt, 2, 'paid', NOW())"
        );
        $txIns->execute([
            ':oc'    => $orderCode,
            ':uid'   => $userId,
            ':pid'   => $postId,
            ':rid'   => $recipientId,
            ':note'  => $message !== '' ? $message : null,
            ':gcode' => $giftObj ? $giftObj['code'] : null,
            ':amt'   => $amountUzs,
        ]);
        $txId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO post_donations (post_id, sender_id, recipient_id, provider, transaction_id, amount_uzs, message, gift_code, gift_emoji, gift_name)
             VALUES (:pid, :sid, :rid, 'wallet', :txid, :amt, :msg, :gcode, :gemoji, :gname)"
        )->execute([
            ':pid'    => $postId,
            ':sid'    => $userId,
            ':rid'    => $recipientId,
            ':txid'   => $txId,
            ':amt'    => $amountUzs,
            ':msg'    => $message !== '' ? $message : null,
            ':gcode'  => $giftObj ? $giftObj['code'] : null,
            ':gemoji' => $giftObj ? $giftObj['emoji'] : null,
            ':gname'  => $giftObj ? $giftObj['name'] : null,
        ]);

        createNotification($pdo, $recipientId, $userId, 'donate', $postId);
        recordUserActivityKarma($pdo, $userId, 5);
        recordUserActivityKarma($pdo, $recipientId, 5);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $userId);
    $okMsg = $giftObj
        ? "{$giftObj['emoji']} {$giftObj['name']} gift stikerli donatingiz yuborildi!"
        : 'Donatingiz muvaffaqiyatli yuborildi!';
    jsonResponse([
        'success'            => true,
        'message'            => $okMsg,
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
        'sent_gift'          => $giftObj,
        'post_donations'     => fetchPostDonationsSummary($pdo, $postId),
    ], 201);
}

function handleGetPostDonations(PDO $pdo): never
{
    $postId = (int) ($_GET['post_id'] ?? 0);
    if ($postId <= 0) {
        jsonError('post_id kerak', 422);
    }

    $gSt = $pdo->prepare('SELECT goal_title, goal_target_uzs FROM posts WHERE id = :pid LIMIT 1');
    $gSt->execute([':pid' => $postId]);
    $gRow = $gSt->fetch();
    $summary = fetchPostDonationsSummary($pdo, $postId);
    $goalTarget = (int) ($gRow['goal_target_uzs'] ?? 0);
    $donTotal   = (int) ($summary['donations_total_uzs'] ?? 0);

    jsonResponse(array_merge(
        [
            'success'         => true,
            'post_id'         => $postId,
            'donate_gifts'    => getDonateGiftCatalog($pdo),
            'goal_title'      => ($gRow['goal_title'] ?? null) !== null ? (string) $gRow['goal_title'] : null,
            'goal_target_uzs' => $goalTarget,
            'goal_percent'    => $goalTarget > 0
                ? ($donTotal >= $goalTarget ? 100 : ($donTotal > 0 ? max(1, min(99, (int) round(($donTotal * 100) / $goalTarget))) : 0))
                : 0,
        ],
        $summary
    ));
}

function handleWalletUnlockPaidPost(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'unlock_paid_post', (string) $userId, 25, 60);
    $postId = (int) ($input['post_id'] ?? 0);
    if ($postId <= 0) {
        jsonError('To\'g\'ri post_id kerak', 422);
    }

    $pStmt = $pdo->prepare(
        "SELECT p.id, p.user_id, p.status, p.price_uzs, u.is_banned
         FROM posts p INNER JOIN users u ON u.id = p.user_id
         WHERE p.id = :pid LIMIT 1"
    );
    $pStmt->execute([':pid' => $postId]);
    $post = $pStmt->fetch();
    if (!$post || $post['status'] !== 'published' || (int) $post['is_banned'] === 1) {
        jsonError('Post topilmadi', 404);
    }

    $creatorId = (int) $post['user_id'];
    $priceUzs  = (int) ($post['price_uzs'] ?? 0);
    if ($priceUzs <= 0) {
        jsonError('Bu post bepul, xarid shart emas', 422);
    }
    if ($creatorId === $userId) {
        jsonResponse([
            'success' => true,
            'message' => 'O\'z postingiz allaqachon ochiq',
            'post'    => fetchPostById($pdo, $postId, $userId),
        ]);
    }
    if (isBlockedBetween($pdo, $userId, $creatorId)) {
        jsonError('Ushbu postni ochib bo\'lmaydi', 403);
    }

    $pdo->beginTransaction();
    try {
        $chk = $pdo->prepare('SELECT id FROM post_purchases WHERE post_id = :pid AND buyer_id = :uid LIMIT 1 FOR UPDATE');
        $chk->execute([':pid' => $postId, ':uid' => $userId]);
        if ($chk->fetchColumn()) {
            $pdo->commit();
            $bal = fetchUserBalances($pdo, $userId);
            jsonResponse([
                'success'            => true,
                'message'            => 'Post allaqachon ochilgan!',
                'post'               => fetchPostById($pdo, $postId, $userId),
                'wallet_balance_uzs' => $bal['wallet_balance_uzs'],
                'coins_balance'      => $bal['coins_balance'],
            ]);
        }

        $uSt = $pdo->prepare('SELECT wallet_balance_uzs FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $userId]);
        $balUzs = (int) ($uSt->fetchColumn() ?: 0);
        if ($balUzs < $priceUzs) {
            $pdo->rollBack();
            jsonError("Hamyonda mablag' yetarli emas (" . number_format($priceUzs, 0, '.', ' ') . " so'm kerak).", 402);
        }

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :amt WHERE id = :uid')
            ->execute([':amt' => $priceUzs, ':uid' => $userId]);
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :cid')
            ->execute([':amt' => $priceUzs, ':cid' => $creatorId]);

        $orderCode = generatePaymentOrderCode($userId);
        $txIns = $pdo->prepare(
            "INSERT INTO payment_transactions
                (order_code, user_id, provider, purpose, target_post_id, recipient_id, amount_uzs, provider_state, status, paid_at)
             VALUES (:oc, :uid, 'wallet', 'paid_post', :pid, :cid, :amt, 2, 'paid', NOW())"
        );
        $txIns->execute([
            ':oc'  => $orderCode,
            ':uid' => $userId,
            ':pid' => $postId,
            ':cid' => $creatorId,
            ':amt' => $priceUzs,
        ]);
        $txId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO post_purchases (post_id, buyer_id, creator_id, provider, transaction_id, amount_uzs)
             VALUES (:pid, :bid, :cid, 'wallet', :txid, :amt)"
        )->execute([
            ':pid'  => $postId,
            ':bid'  => $userId,
            ':cid'  => $creatorId,
            ':txid' => $txId,
            ':amt'  => $priceUzs,
        ]);

        createNotification($pdo, $creatorId, $userId, 'paid_post', $postId);
        recordUserActivityKarma($pdo, $userId, 4);
        recordUserActivityKarma($pdo, $creatorId, 5);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $userId);
    jsonResponse([
        'success'            => true,
        'message'            => '🔓 Pullik post muvaffaqiyatli ochildi!',
        'post'               => fetchPostById($pdo, $postId, $userId),
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
    ], 201);
}

function handleWalletBuyStreamTicket(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'buy_stream_ticket', (string) $userId, 20, 60);
    $streamId = (int) ($input['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('To\'g\'ri stream_id kerak', 422);
    }

    $sStmt = $pdo->prepare(
        "SELECT s.id, s.host_id, s.status, s.ticket_price_uzs, u.is_banned
         FROM live_streams s INNER JOIN users u ON u.id = s.host_id
         WHERE s.id = :sid LIMIT 1"
    );
    $sStmt->execute([':sid' => $streamId]);
    $stream = $sStmt->fetch();
    if (!$stream || $stream['status'] !== 'live' || (int) $stream['is_banned'] === 1) {
        jsonError('Jonli efir topilmadi yoki yakunlangan', 404);
    }

    $hostId      = (int) $stream['host_id'];
    $ticketPrice = (int) ($stream['ticket_price_uzs'] ?? 0);
    if ($ticketPrice <= 0) {
        jsonError('Bu jonli efirga kirish bepul', 422);
    }
    if ($hostId === $userId) {
        jsonResponse(['success' => true, 'has_ticket' => true, 'stream_id' => $streamId, 'message' => 'Efir egasi uchun chipta talab qilinmaydi']);
    }
    if (isBlockedBetween($pdo, $userId, $hostId)) {
        jsonError('Ushbu efirga kirib bo\'lmaydi', 403);
    }

    $pdo->beginTransaction();
    try {
        $chk = $pdo->prepare('SELECT id FROM stream_tickets WHERE stream_id = :sid AND buyer_id = :uid LIMIT 1 FOR UPDATE');
        $chk->execute([':sid' => $streamId, ':uid' => $userId]);
        if ($chk->fetchColumn()) {
            $pdo->commit();
            $bal = fetchUserBalances($pdo, $userId);
            jsonResponse([
                'success'            => true,
                'has_ticket'         => true,
                'stream_id'          => $streamId,
                'message'            => 'Sizda allaqachon faol efir chiptasi bor',
                'wallet_balance_uzs' => $bal['wallet_balance_uzs'],
                'coins_balance'      => $bal['coins_balance'],
            ]);
        }

        $uSt = $pdo->prepare('SELECT wallet_balance_uzs FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $userId]);
        $balUzs = (int) ($uSt->fetchColumn() ?: 0);
        if ($balUzs < $ticketPrice) {
            $pdo->rollBack();
            jsonError("Hamyonda mablag' yetarli emas (" . number_format($ticketPrice, 0, '.', ' ') . " so'm kerak).", 402);
        }

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :amt WHERE id = :uid')
            ->execute([':amt' => $ticketPrice, ':uid' => $userId]);
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :hid')
            ->execute([':amt' => $ticketPrice, ':hid' => $hostId]);

        $orderCode = generatePaymentOrderCode($userId);
        $txIns = $pdo->prepare(
            "INSERT INTO payment_transactions
                (order_code, user_id, provider, purpose, target_stream_id, recipient_id, amount_uzs, provider_state, status, paid_at)
             VALUES (:oc, :uid, 'wallet', 'stream_ticket', :sid, :hid, :amt, 2, 'paid', NOW())"
        );
        $txIns->execute([
            ':oc'  => $orderCode,
            ':uid' => $userId,
            ':sid' => $streamId,
            ':hid' => $hostId,
            ':amt' => $ticketPrice,
        ]);
        $txId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO stream_tickets (stream_id, buyer_id, host_id, provider, transaction_id, amount_uzs)
             VALUES (:sid, :bid, :hid, 'wallet', :txid, :amt)"
        )->execute([
            ':sid'  => $streamId,
            ':bid'  => $userId,
            ':hid'  => $hostId,
            ':txid' => $txId,
            ':amt'  => $ticketPrice,
        ]);

        createNotification($pdo, $hostId, $userId, 'stream_ticket', null);
        recordUserActivityKarma($pdo, $userId, 4);
        recordUserActivityKarma($pdo, $hostId, 5);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $userId);
    jsonResponse([
        'success'            => true,
        'has_ticket'         => true,
        'stream_id'          => $streamId,
        'message'            => '🎟 Jonli efir chiptasi sotib olindi!',
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
    ], 201);
}

function handleWalletDonateStream(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'donate_stream', (string) $userId, 20, 60);
    if (getSiteSetting($pdo, 'donations_enabled', '1') !== '1') {
        jsonError('Donat funksiyasi vaqtincha administrator tomonidan to\'xtatilgan', 403);
    }

    $streamId  = (int) ($input['stream_id'] ?? 0);
    $amountUzs = (int) ($input['amount_uzs'] ?? 0);
    $message   = trim((string) ($input['message'] ?? ''));
    $giftCode  = strtolower(trim((string) ($input['gift_code'] ?? '')));
    $giftObj   = null;
    if ($giftCode !== '') {
        $giftObj = findDonateGiftByCode($giftCode, $pdo, true);
        if (!$giftObj) {
            jsonError('Noma\'lum donat gift stiker kodi', 422);
        }
    }

    if ($streamId <= 0 || $amountUzs < 500 || $amountUzs > 5000000) {
        jsonError('To\'g\'ri stream_id va 500–5 000 000 so\'m oralig\'ida summa kiriting', 422);
    }
    if ($giftObj !== null && $amountUzs < (int) $giftObj['uzs']) {
        $amountUzs = (int) $giftObj['uzs'];
    }
    if ($message !== '' && mb_strlen($message, 'UTF-8') > 240) {
        jsonError('Donat xabari 240 belgidan oshmasligi kerak', 422);
    }

    $sStmt = $pdo->prepare(
        "SELECT s.id, s.host_id, s.status, u.is_banned
         FROM live_streams s INNER JOIN users u ON u.id = s.host_id
         WHERE s.id = :sid LIMIT 1"
    );
    $sStmt->execute([':sid' => $streamId]);
    $stream = $sStmt->fetch();
    if (!$stream || $stream['status'] !== 'live' || (int) $stream['is_banned'] === 1) {
        jsonError('Jonli efir topilmadi yoki yakunlangan', 404);
    }

    $recipientId = (int) $stream['host_id'];
    if ($recipientId === $userId) {
        jsonError('O\'zingizning efiringizga donat yubora olmaysiz', 422);
    }
    if (isBlockedBetween($pdo, $userId, $recipientId)) {
        jsonError('Ushbu efirga donat yuborib bo\'lmaydi', 403);
    }

    $pdo->beginTransaction();
    try {
        $uSt = $pdo->prepare('SELECT username, wallet_balance_uzs FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $userId]);
        $uRow   = $uSt->fetch();
        $bal    = (int) ($uRow['wallet_balance_uzs'] ?? 0);
        $sUname = (string) ($uRow['username'] ?? 'foydalanuvchi');

        if ($bal < $amountUzs) {
            $pdo->rollBack();
            jsonError("Hamyoningizda mablag' yetarli emas. Payme yoki Click orqali to'ldiring.", 402);
        }

        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :amt WHERE id = :uid')
            ->execute([':amt' => $amountUzs, ':uid' => $userId]);
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :rid')
            ->execute([':amt' => $amountUzs, ':rid' => $recipientId]);
        $pdo->prepare('UPDATE live_streams SET goal_current_uzs = goal_current_uzs + :amt WHERE id = :sid')
            ->execute([':amt' => $amountUzs, ':sid' => $streamId]);

        $orderCode = generatePaymentOrderCode($userId);
        $txIns = $pdo->prepare(
            "INSERT INTO payment_transactions
                (order_code, user_id, provider, purpose, target_stream_id, recipient_id, note_text, gift_code, amount_uzs, provider_state, status, paid_at)
             VALUES (:oc, :uid, 'wallet', 'stream_donate', :sid, :rid, :note, :gcode, :amt, 2, 'paid', NOW())"
        );
        $txIns->execute([
            ':oc'    => $orderCode,
            ':uid'   => $userId,
            ':sid'   => $streamId,
            ':rid'   => $recipientId,
            ':note'  => $message !== '' ? $message : null,
            ':gcode' => $giftObj ? $giftObj['code'] : null,
            ':amt'   => $amountUzs,
        ]);
        $txId = (int) $pdo->lastInsertId();

        $pdo->prepare(
            "INSERT INTO stream_donations (stream_id, sender_id, recipient_id, provider, transaction_id, amount_uzs, gift_code, gift_emoji, gift_name, message)
             VALUES (:sid, :sender, :rec, 'wallet', :txid, :amt, :gcode, :gemoji, :gname, :msg)"
        )->execute([
            ':sid'    => $streamId,
            ':sender' => $userId,
            ':rec'    => $recipientId,
            ':txid'   => $txId,
            ':amt'    => $amountUzs,
            ':gcode'  => $giftObj ? $giftObj['code'] : null,
            ':gemoji' => $giftObj ? $giftObj['emoji'] : null,
            ':gname'  => $giftObj ? $giftObj['name'] : null,
            ':msg'    => $message !== '' ? $message : null,
        ]);

        $ann = "🎯 @{$sUname} efir maqsadiga " . number_format($amountUzs, 0, '.', ' ') . " so'm donat qildi"
            . ($giftObj ? " ({$giftObj['emoji']} {$giftObj['name']})" : '')
            . ($message !== '' ? " — \"{$message}\"" : '!');
        $pdo->prepare('INSERT INTO live_comments (stream_id, user_id, content) VALUES (:sid, :uid, :txt)')
            ->execute([':sid' => $streamId, ':uid' => $userId, ':txt' => mb_substr($ann, 0, 300, 'UTF-8')]);

        createNotification($pdo, $recipientId, $userId, 'donate', null);
        recordUserActivityKarma($pdo, $userId, 5);
        recordUserActivityKarma($pdo, $recipientId, 5);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $userId);
    jsonResponse([
        'success'            => true,
        'message'            => '🎯 Jonli efir maqsadiga donat yuborildi!',
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
        'sent_gift'          => $giftObj,
        'stream_donations'   => fetchStreamDonationsSummary($pdo, $streamId),
    ], 201);
}

function handleGetStreamDonations(PDO $pdo): never
{
    $streamId = (int) ($_GET['stream_id'] ?? 0);
    if ($streamId <= 0) {
        jsonError('stream_id kerak', 422);
    }

    jsonResponse(array_merge(
        [
            'success'      => true,
            'stream_id'    => $streamId,
            'donate_gifts' => getDonateGiftCatalog($pdo),
        ],
        fetchStreamDonationsSummary($pdo, $streamId)
    ));
}

function handleRedeemPromo(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'promo_redeem', (string) $userId, 10, 60);
    $rawCode = strtoupper(trim((string) ($input['code'] ?? '')));
    if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $rawCode)) {
        jsonError('Promo kod formati noto\'g\'ri (3-32 belgi: A-Z, 0-9, -, _)', 422);
    }

    $pdo->beginTransaction();
    try {
        $pSt = $pdo->prepare('SELECT * FROM promo_codes WHERE code = :c LIMIT 1 FOR UPDATE');
        $pSt->execute([':c' => $rawCode]);
        $promo = $pSt->fetch();
        if (!$promo) {
            $pdo->rollBack();
            jsonError('Bunday promo kod topilmadi', 404);
        }
        if ((int) $promo['is_active'] !== 1) {
            $pdo->rollBack();
            jsonError('Bu promo kod hozir faol emas', 422);
        }
        if (!empty($promo['expires_at']) && strtotime((string) $promo['expires_at']) <= time()) {
            $pdo->rollBack();
            jsonError('Promo kodning amal qilish muddati tugagan', 422);
        }
        if ((int) $promo['used_count'] >= (int) $promo['max_uses']) {
            $pdo->rollBack();
            jsonError('Ushbu promo kod limiti tugagan', 422);
        }

        $promoId = (int) $promo['id'];
        $chkSt   = $pdo->prepare('SELECT 1 FROM promo_redemptions WHERE promo_id = :pid AND user_id = :uid LIMIT 1');
        $chkSt->execute([':pid' => $promoId, ':uid' => $userId]);
        if ($chkSt->fetchColumn()) {
            $pdo->rollBack();
            jsonError('Siz bu promo koddan allaqachon foydalangansiz', 409);
        }

        $rewUzs   = (int) $promo['reward_uzs'];
        $rewCoins = (int) $promo['reward_coins'];
        $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :u, coins_balance = coins_balance + :c WHERE id = :uid')
            ->execute([':u' => $rewUzs, ':c' => $rewCoins, ':uid' => $userId]);
        $pdo->prepare('UPDATE promo_codes SET used_count = used_count + 1 WHERE id = :pid')
            ->execute([':pid' => $promoId]);
        $pdo->prepare('INSERT INTO promo_redemptions (promo_id, user_id, reward_uzs, reward_coins) VALUES (:pid, :uid, :u, :c)')
            ->execute([':pid' => $promoId, ':uid' => $userId, ':u' => $rewUzs, ':c' => $rewCoins]);

        recordUserActivityKarma($pdo, $userId, 3);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $userId);
    $parts = [];
    if ($rewUzs > 0) $parts[] = number_format($rewUzs, 0, '.', ' ') . " so'm";
    if ($rewCoins > 0) $parts[] = "{$rewCoins} 🪙";
    $bonusStr = implode(' + ', $parts) ?: 'bonus';

    jsonResponse([
        'success'            => true,
        'message'            => "🎉 {$rawCode} faollashtirildi: +{$bonusStr} hamyoningizga qo'shildi!",
        'reward_uzs'         => $rewUzs,
        'reward_coins'       => $rewCoins,
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
    ]);
}

function handleWalletTransfer(PDO $pdo, int $senderId, array $input): never
{
    enforceRateLimit($pdo, 'transfer', (string) $senderId, 20, 60);

    $targetId       = (int) ($input['receiver_id'] ?? $input['recipient_id'] ?? 0);
    $targetUsername = ltrim(trim((string) ($input['recipient_username'] ?? $input['target_username'] ?? $input['username'] ?? '')), '@');
    $currency       = strtolower(trim((string) ($input['currency'] ?? 'uzs')));
    $amount         = (int) ($input['amount'] ?? 0);
    $note           = mb_substr(trim((string) ($input['note'] ?? '')), 0, 240, 'UTF-8');

    if (!in_array($currency, ['uzs', 'coins'], true)) {
        jsonError('Valyuta uzs yoki coins bo\'lishi kerak', 422);
    }
    if ($currency === 'uzs' && ($amount < 1000 || $amount > 50000000)) {
        jsonError('So\'m o\'tkazmasi 1 000 dan 50 000 000 so\'mgacha bo\'lishi kerak', 422);
    }
    if ($currency === 'coins' && ($amount < 1 || $amount > 100000)) {
        jsonError('Tanga o\'tkazmasi 1 dan 100 000 tangagacha bo\'lishi kerak', 422);
    }

    if ($targetId > 0) {
        $uSt = $pdo->prepare('SELECT id, username, is_banned FROM users WHERE id = :id LIMIT 1');
        $uSt->execute([':id' => $targetId]);
    } elseif ($targetUsername !== '') {
        $uSt = $pdo->prepare('SELECT id, username, is_banned FROM users WHERE username = :u LIMIT 1');
        $uSt->execute([':u' => $targetUsername]);
    } else {
        jsonError('Qabul qiluvchi @username yoki receiver_id kiriting', 422);
    }
    $recipient = $uSt->fetch();
    if (!$recipient || (int) $recipient['is_banned'] === 1) {
        jsonError('Qabul qiluvchi foydalanuvchi topilmadi', 404);
    }
    $recipientId   = (int) $recipient['id'];
    $recipientName = (string) $recipient['username'];
    if ($recipientId === $senderId) {
        jsonError('O\'zingizga o\'tkazma qila olmaysiz', 422);
    }
    if (isBlockedBetween($pdo, $senderId, $recipientId)) {
        jsonError('Ushbu foydalanuvchi bilan o\'tkazma ruxsat etilmagan', 403);
    }

    $firstLock  = min($senderId, $recipientId);
    $secondLock = max($senderId, $recipientId);
    $msgId      = 0;
    $transferId = 0;

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare('SELECT id, wallet_balance_uzs, coins_balance FROM users WHERE id IN (:id1, :id2) ORDER BY id ASC FOR UPDATE');
        $lockStmt->execute([':id1' => $firstLock, ':id2' => $secondLock]);
        $rows = [];
        foreach ($lockStmt->fetchAll() as $r) {
            $rows[(int) $r['id']] = $r;
        }
        $sRow = $rows[$senderId] ?? null;
        if (!$sRow) {
            throw new RuntimeException('Foydalanuvchi topilmadi');
        }

        if ($currency === 'coins') {
            if ((int) $sRow['coins_balance'] < $amount) {
                throw new RuntimeException("Tangalar yetarli emas ({$amount} tanga kerak)");
            }
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance - :a WHERE id = :id')->execute([':a' => $amount, ':id' => $senderId]);
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance + :a WHERE id = :id')->execute([':a' => $amount, ':id' => $recipientId]);
        } else {
            if ((int) $sRow['wallet_balance_uzs'] < $amount) {
                throw new RuntimeException('Hamyonda mablag\' yetarli emas');
            }
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :a WHERE id = :id')->execute([':a' => $amount, ':id' => $senderId]);
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :a WHERE id = :id')->execute([':a' => $amount, ':id' => $recipientId]);
        }

        $pdo->prepare(
            'INSERT INTO wallet_transfers (sender_id, recipient_id, currency, amount, note) VALUES (:s, :r, :c, :a, :n)'
        )->execute([
            ':s' => $senderId,
            ':r' => $recipientId,
            ':c' => $currency,
            ':a' => $amount,
            ':n' => $note !== '' ? $note : null,
        ]);
        $transferId = (int) $pdo->lastInsertId();

        $amtLabel  = $currency === 'coins' ? "{$amount} 🪙" : number_format($amount, 0, '.', ' ') . " so'm";
        $msgText   = "💸 P2P O'tkazma: {$amtLabel}" . ($note !== '' ? " — {$note}" : '');
        $payload   = json_encode([
            'type'        => 'transfer',
            'transfer_id' => $transferId,
            'currency'    => $currency,
            'amount'      => $amount,
            'note'        => $note,
        ], JSON_UNESCAPED_UNICODE);

        $pdo->prepare(
            "INSERT INTO messages (sender_id, receiver_id, content, message_type, game_data_json)
             VALUES (:s, :r, :cnt, 'transfer', :gd)"
        )->execute([
            ':s'   => $senderId,
            ':r'   => $recipientId,
            ':cnt' => $msgText,
            ':gd'  => $payload,
        ]);
        $msgId = (int) $pdo->lastInsertId();

        $pdo->commit();
        createNotification($pdo, $recipientId, $senderId, 'donate', null);
    } catch (RuntimeException $re) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($re->getMessage(), 422);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balances = fetchUserBalances($pdo, $senderId);
    $amtLabel = $currency === 'coins' ? "{$amount} tanga" : number_format($amount, 0, '.', ' ') . " so'm";
    jsonResponse([
        'success'            => true,
        'transfer_id'        => $transferId,
        'message_id'         => $msgId,
        'recipient_id'       => $recipientId,
        'recipient_username' => $recipientName,
        'currency'           => $currency,
        'amount'             => $amount,
        'wallet_balance_uzs' => $balances['wallet_balance_uzs'],
        'coins_balance'      => $balances['coins_balance'],
        'message'            => "💸 @{$recipientName} ga {$amtLabel} yuborildi!",
    ], 201);
}
