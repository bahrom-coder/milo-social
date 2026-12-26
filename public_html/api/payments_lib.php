<?php
declare(strict_types=1);

if (basename((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'payments_lib.php') {
    http_response_code(403);
    exit;
}

/**
 * Subtext v16.0 — Payme, Click, Wallet, Pullik kontent va Maqsadli donat yordamchi funksiyalari
 */

function getGiftOverridesMap(?PDO $pdo = null): array
{
    try {
        $db = $pdo ?? getDB();
        $raw = getSiteSetting($db, 'gift_overrides_json', '{}');
        $dec = json_decode($raw, true);
        return is_array($dec) ? $dec : [];
    } catch (Throwable) {
        return [];
    }
}

function getLiveGiftCatalog(?PDO $pdo = null, bool $includeDisabled = false): array
{
    $base = [
        ['code' => 'rose',   'emoji' => '🌹', 'name' => 'Atirgul', 'coins' => 5,   'uzs' => 500,   'gif_url' => 'assets/gifts/rose.gif',   'enabled' => true],
        ['code' => 'coffee', 'emoji' => '☕', 'name' => 'Qahva',   'coins' => 15,  'uzs' => 1500,  'gif_url' => 'assets/gifts/coffee.gif', 'enabled' => true],
        ['code' => 'fire',   'emoji' => '🔥', 'name' => 'Olov',    'coins' => 50,  'uzs' => 5000,  'gif_url' => 'assets/gifts/fire.gif',   'enabled' => true],
        ['code' => 'rocket', 'emoji' => '🚀', 'name' => 'Raketa',  'coins' => 150, 'uzs' => 15000, 'gif_url' => 'assets/gifts/rocket.gif', 'enabled' => true],
        ['code' => 'crown',  'emoji' => '👑', 'name' => 'Toj',     'coins' => 500, 'uzs' => 50000, 'gif_url' => 'assets/gifts/crown.gif',  'enabled' => true],
    ];
    $ovMap = getGiftOverridesMap($pdo);
    $out = [];
    foreach ($base as $g) {
        $ov = $ovMap[$g['code']] ?? null;
        if (is_array($ov)) {
            if (isset($ov['coins']) && (int) $ov['coins'] >= 1) {
                $g['coins'] = (int) $ov['coins'];
                $g['uzs']   = $g['coins'] * (defined('COIN_PRICE_UZS') ? COIN_PRICE_UZS : 100);
            }
            if (array_key_exists('enabled', $ov)) {
                $g['enabled'] = (bool) $ov['enabled'];
            }
        }
        if ($includeDisabled || $g['enabled']) {
            $out[] = $g;
        }
    }
    return $out;
}

function getDonateGiftCatalog(?PDO $pdo = null, bool $includeDisabled = false): array
{
    $base = [
        ['code' => 'rose',     'emoji' => '🌹', 'name' => 'Atirgul', 'uzs' => 1000,   'gif_url' => 'assets/gifts/rose.gif',     'accent' => '#f43f5e', 'enabled' => true],
        ['code' => 'coffee',   'emoji' => '☕', 'name' => 'Qahva',   'uzs' => 3000,   'gif_url' => 'assets/gifts/coffee.gif',   'accent' => '#f59e0b', 'enabled' => true],
        ['code' => 'heart',    'emoji' => '💖', 'name' => 'Mehr',    'uzs' => 5000,   'gif_url' => 'assets/gifts/heart.gif',    'accent' => '#ec4899', 'enabled' => true],
        ['code' => 'fire',     'emoji' => '🔥', 'name' => 'Olov',    'uzs' => 10000,  'gif_url' => 'assets/gifts/fire.gif',     'accent' => '#f97316', 'enabled' => true],
        ['code' => 'confetti', 'emoji' => '🎉', 'name' => 'Tabrik',  'uzs' => 15000,  'gif_url' => 'assets/gifts/confetti.gif', 'accent' => '#8b5cf6', 'enabled' => true],
        ['code' => 'rocket',   'emoji' => '🚀', 'name' => 'Raketa',  'uzs' => 25000,  'gif_url' => 'assets/gifts/rocket.gif',   'accent' => '#2563eb', 'enabled' => true],
        ['code' => 'trophy',   'emoji' => '🏆', 'name' => 'Kubok',   'uzs' => 50000,  'gif_url' => 'assets/gifts/trophy.gif',   'accent' => '#eab308', 'enabled' => true],
        ['code' => 'crown',    'emoji' => '👑', 'name' => 'Toj',     'uzs' => 100000, 'gif_url' => 'assets/gifts/crown.gif',    'accent' => '#d97706', 'enabled' => true],
    ];
    $ovMap = getGiftOverridesMap($pdo);
    $out = [];
    foreach ($base as $g) {
        $ov = $ovMap[$g['code']] ?? null;
        if (is_array($ov)) {
            if (isset($ov['donate_uzs']) && (int) $ov['donate_uzs'] >= 500) {
                $g['uzs'] = (int) $ov['donate_uzs'];
            }
            if (array_key_exists('enabled', $ov)) {
                $g['enabled'] = (bool) $ov['enabled'];
            }
        }
        if ($includeDisabled || $g['enabled']) {
            $out[] = $g;
        }
    }
    return $out;
}

function findLiveGiftByCode(string $code, ?PDO $pdo = null, bool $onlyEnabled = false): ?array
{
    $clean = strtolower(trim($code));
    foreach (getLiveGiftCatalog($pdo, !$onlyEnabled) as $g) {
        if ($g['code'] === $clean) {
            return $g;
        }
    }
    return null;
}

function findDonateGiftByCode(string $code, ?PDO $pdo = null, bool $onlyEnabled = false): ?array
{
    $clean = strtolower(trim($code));
    if ($clean === '') {
        return null;
    }
    foreach (getDonateGiftCatalog($pdo, !$onlyEnabled) as $g) {
        if ($g['code'] === $clean) {
            return $g;
        }
    }
    return null;
}

function giftMediaUrlByCode(?string $code): ?string
{
    if ($code === null || trim($code) === '') {
        return null;
    }
    $g = findDonateGiftByCode($code) ?? findLiveGiftByCode($code);
    return $g ? $g['gif_url'] : null;
}

function generatePaymentOrderCode(int $userId): string
{
    return 'SUB' . gmdate('ymdHis') . 'U' . $userId . strtoupper(bin2hex(random_bytes(3)));
}

function buildPaymeCheckoutUrl(string $orderCode, int $amountUzs, string $returnUrl = ''): ?string
{
    if (PAYME_MERCHANT_ID === '') {
        return null;
    }
    $tiyin = $amountUzs * 100;
    $raw = "m=" . PAYME_MERCHANT_ID . ";ac.order_id={$orderCode};a={$tiyin}";
    if ($returnUrl !== '') {
        $raw .= ";c=" . $returnUrl;
    }
    return 'https://checkout.paycom.uz/' . base64_encode($raw);
}

function buildClickCheckoutUrl(string $orderCode, int $amountUzs, string $returnUrl = ''): ?string
{
    if (CLICK_SERVICE_ID === '' || CLICK_MERCHANT_ID === '') {
        return null;
    }
    $params = [
        'service_id'        => CLICK_SERVICE_ID,
        'merchant_id'       => CLICK_MERCHANT_ID,
        'amount'            => (string) $amountUzs,
        'transaction_param' => $orderCode,
    ];
    if ($returnUrl !== '') {
        $params['return_url'] = $returnUrl;
    }
    return 'https://my.click.uz/services/pay?' . http_build_query($params);
}

function formatTransactionRow(array $tx): array
{
    $giftCode = ($tx['gift_code'] ?? null) !== null ? (string) $tx['gift_code'] : null;
    return [
        'id'              => (int) $tx['id'],
        'order_code'      => (string) $tx['order_code'],
        'user_id'         => (int) $tx['user_id'],
        'provider'        => (string) $tx['provider'],
        'purpose'         => (string) $tx['purpose'],
        'target_post_id'  => ($tx['target_post_id'] ?? null) !== null ? (int) $tx['target_post_id'] : null,
        'target_stream_id'=> ($tx['target_stream_id'] ?? null) !== null ? (int) $tx['target_stream_id'] : null,
        'recipient_id'    => ($tx['recipient_id'] ?? null) !== null ? (int) $tx['recipient_id'] : null,
        'note_text'       => ($tx['note_text'] ?? null) !== null ? (string) $tx['note_text'] : null,
        'gift_code'       => $giftCode,
        'gift'            => $giftCode !== null ? findDonateGiftByCode($giftCode) : null,
        'amount_uzs'      => (int) $tx['amount_uzs'],
        'external_trans_id' => ($tx['external_trans_id'] ?? null) !== null ? (string) $tx['external_trans_id'] : null,
        'status'          => (string) $tx['status'],
        'checkout_url'    => ($tx['checkout_url'] ?? null) !== null ? (string) $tx['checkout_url'] : null,
        'paid_at'         => ($tx['paid_at'] ?? null) !== null ? (string) $tx['paid_at'] : null,
        'created_at'      => (string) $tx['created_at'],
    ];
}

function fetchPostDonationsSummary(PDO $pdo, int $postId): array
{
    $totSt = $pdo->prepare('SELECT COALESCE(SUM(amount_uzs), 0) AS total_uzs, COUNT(*) AS cnt FROM post_donations WHERE post_id = :pid');
    $totSt->execute([':pid' => $postId]);
    $row = $totSt->fetch();

    $listSt = $pdo->prepare(
        'SELECT d.amount_uzs, d.provider, d.message, d.gift_code, d.gift_emoji, d.gift_name, d.created_at, u.username
         FROM post_donations d
         INNER JOIN users u ON u.id = d.sender_id
         WHERE d.post_id = :pid AND u.is_banned = 0
         ORDER BY d.id DESC
         LIMIT 15'
    );
    $listSt->execute([':pid' => $postId]);

    $donors = array_map(static function (array $r): array {
        $gCode = ($r['gift_code'] ?? null) !== null ? (string) $r['gift_code'] : null;
        return [
            'username'   => (string) $r['username'],
            'amount_uzs' => (int) $r['amount_uzs'],
            'provider'   => (string) $r['provider'],
            'message'    => ($r['message'] ?? null) !== null ? (string) $r['message'] : null,
            'gift_code'  => $gCode,
            'gift_emoji' => ($r['gift_emoji'] ?? null) !== null ? (string) $r['gift_emoji'] : null,
            'gift_name'  => ($r['gift_name'] ?? null) !== null ? (string) $r['gift_name'] : null,
            'gif_url'    => giftMediaUrlByCode($gCode),
            'created_at' => (string) $r['created_at'],
        ];
    }, $listSt->fetchAll());

    $badgeSt = $pdo->prepare(
        "SELECT gift_code, gift_emoji, gift_name, COUNT(*) AS cnt
         FROM post_donations
         WHERE post_id = :pid AND gift_code IS NOT NULL AND gift_code <> ''
         GROUP BY gift_code, gift_emoji, gift_name
         ORDER BY cnt DESC
         LIMIT 8"
    );
    $badgeSt->execute([':pid' => $postId]);
    $giftBadges = array_map(static fn (array $b): array => [
        'code'    => (string) $b['gift_code'],
        'emoji'   => (string) ($b['gift_emoji'] ?: '🎁'),
        'name'    => (string) ($b['gift_name'] ?: ''),
        'gif_url' => giftMediaUrlByCode((string) $b['gift_code']),
        'count'   => (int) $b['cnt'],
    ], $badgeSt->fetchAll());

    return [
        'donations_total_uzs' => (int) ($row['total_uzs'] ?? 0),
        'donations_count'     => (int) ($row['cnt'] ?? 0),
        'recent_donors'       => array_slice($donors, 0, 3),
        'donors'              => $donors,
        'gift_badges'         => $giftBadges,
    ];
}

function fetchStreamDonationsSummary(PDO $pdo, int $streamId): array
{
    $st = $pdo->prepare('SELECT goal_title, goal_target_uzs, goal_current_uzs FROM live_streams WHERE id = :sid LIMIT 1');
    $st->execute([':sid' => $streamId]);
    $sr = $st->fetch();

    $goalTitle   = ($sr['goal_title'] ?? null) !== null ? (string) $sr['goal_title'] : null;
    $goalTarget  = (int) ($sr['goal_target_uzs'] ?? 0);
    $goalCurrent = (int) ($sr['goal_current_uzs'] ?? 0);
    $goalPercent = $goalTarget > 0
        ? ($goalCurrent >= $goalTarget ? 100 : ($goalCurrent > 0 ? max(1, min(99, (int) round(($goalCurrent * 100) / $goalTarget))) : 0))
        : 0;

    $listSt = $pdo->prepare(
        'SELECT sd.amount_uzs, sd.provider, sd.message, sd.gift_code, sd.gift_emoji, sd.gift_name, sd.created_at, u.username
         FROM stream_donations sd
         INNER JOIN users u ON u.id = sd.sender_id
         WHERE sd.stream_id = :sid AND u.is_banned = 0
         ORDER BY sd.id DESC
         LIMIT 15'
    );
    $listSt->execute([':sid' => $streamId]);
    $donors = array_map(static function (array $r): array {
        $gCode = ($r['gift_code'] ?? null) !== null ? (string) $r['gift_code'] : null;
        return [
            'username'   => (string) $r['username'],
            'amount_uzs' => (int) $r['amount_uzs'],
            'provider'   => (string) $r['provider'],
            'message'    => ($r['message'] ?? null) !== null ? (string) $r['message'] : null,
            'gift_code'  => $gCode,
            'gift_emoji' => ($r['gift_emoji'] ?? null) !== null ? (string) $r['gift_emoji'] : null,
            'gift_name'  => ($r['gift_name'] ?? null) !== null ? (string) $r['gift_name'] : null,
            'gif_url'    => giftMediaUrlByCode($gCode),
            'created_at' => (string) $r['created_at'],
        ];
    }, $listSt->fetchAll());

    return [
        'goal_title'       => $goalTitle,
        'goal_target_uzs'  => $goalTarget,
        'goal_current_uzs' => $goalCurrent,
        'goal_percent'     => $goalPercent,
        'goal_reached'     => $goalTarget > 0 && $goalCurrent >= $goalTarget,
        'donors'           => $donors,
    ];
}

/**
 * To'lov muvaffaqiyatli yakunlanganda tranzaksiyani atomik bajarish (Payme Perform / Click Complete / Sandbox)
 */
function fulfillPaidTransaction(PDO $pdo, int $txId, ?string $externalTransId = null, ?int $performMs = null): array
{
    $ownTx = !$pdo->inTransaction();
    if ($ownTx) {
        $pdo->beginTransaction();
    }

    try {
        $st = $pdo->prepare('SELECT * FROM payment_transactions WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $txId]);
        $tx = $st->fetch();
        if (!$tx) {
            throw new RuntimeException('Tranzaksiya topilmadi');
        }

        if ($tx['status'] === 'paid') {
            if ($ownTx) $pdo->commit();
            return $tx;
        }
        if ($tx['status'] === 'cancelled' || $tx['status'] === 'failed') {
            throw new RuntimeException('Bekor qilingan tranzaksiyani tasdiqlab bo\'lmaydi');
        }

        $payerId = (int) $tx['user_id'];
        $amount  = (int) $tx['amount_uzs'];
        $purpose = (string) $tx['purpose'];
        $prov    = (string) $tx['provider'];

        if ($purpose === 'wallet_topup') {
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :uid')
                ->execute([':amt' => $amount, ':uid' => $payerId]);
            recordUserActivityKarma($pdo, $payerId, 2);
        } elseif ($purpose === 'post_donate') {
            $postId      = (int) ($tx['target_post_id'] ?? 0);
            $recipientId = (int) ($tx['recipient_id'] ?? 0);
            if ($recipientId <= 0 || $postId <= 0) {
                throw new RuntimeException('Donat qabul qiluvchi post topilmadi');
            }
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :rid')
                ->execute([':amt' => $amount, ':rid' => $recipientId]);

            $giftCode = ($tx['gift_code'] ?? null) !== null ? (string) $tx['gift_code'] : null;
            $giftObj  = $giftCode !== null ? findDonateGiftByCode($giftCode) : null;
            $pdo->prepare(
                'INSERT INTO post_donations (post_id, sender_id, recipient_id, provider, transaction_id, amount_uzs, message, gift_code, gift_emoji, gift_name)
                 VALUES (:pid, :sid, :rid, :prov, :txid, :amt, :msg, :gcode, :gemoji, :gname)'
            )->execute([
                ':pid'    => $postId,
                ':sid'    => $payerId,
                ':rid'    => $recipientId,
                ':prov'   => $prov,
                ':txid'   => $txId,
                ':amt'    => $amount,
                ':msg'    => $tx['note_text'] !== null ? (string) $tx['note_text'] : null,
                ':gcode'  => $giftObj ? $giftObj['code'] : null,
                ':gemoji' => $giftObj ? $giftObj['emoji'] : null,
                ':gname'  => $giftObj ? $giftObj['name'] : null,
            ]);

            createNotification($pdo, $recipientId, $payerId, 'donate', $postId);
            recordUserActivityKarma($pdo, $payerId, 5);
            recordUserActivityKarma($pdo, $recipientId, 5);
        } elseif ($purpose === 'paid_post') {
            $postId      = (int) ($tx['target_post_id'] ?? 0);
            $recipientId = (int) ($tx['recipient_id'] ?? 0);
            if ($recipientId <= 0 || $postId <= 0) {
                throw new RuntimeException('Pullik post topilmadi');
            }
            $chkPost = $pdo->prepare('SELECT user_id, price_uzs FROM posts WHERE id = :pid LIMIT 1 FOR UPDATE');
            $chkPost->execute([':pid' => $postId]);
            $pRow = $chkPost->fetch();
            if (!$pRow || (int) $pRow['price_uzs'] <= 0 || (int) $pRow['price_uzs'] !== $amount) {
                throw new RuntimeException('Pullik post narxi mos kelmadi');
            }
            $insBuy = $pdo->prepare(
                'INSERT IGNORE INTO post_purchases (post_id, buyer_id, creator_id, provider, transaction_id, amount_uzs)
                 VALUES (:pid, :bid, :cid, :prov, :txid, :amt)'
            );
            $insBuy->execute([
                ':pid'  => $postId,
                ':bid'  => $payerId,
                ':cid'  => $recipientId,
                ':prov' => $prov,
                ':txid' => $txId,
                ':amt'  => $amount,
            ]);
            if ($insBuy->rowCount() > 0) {
                $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :rid')
                    ->execute([':amt' => $amount, ':rid' => $recipientId]);
                createNotification($pdo, $recipientId, $payerId, 'paid_post', $postId);
                recordUserActivityKarma($pdo, $payerId, 4);
                recordUserActivityKarma($pdo, $recipientId, 5);
            }
        } elseif ($purpose === 'stream_ticket') {
            $streamId    = (int) ($tx['target_stream_id'] ?? 0);
            $recipientId = (int) ($tx['recipient_id'] ?? 0);
            if ($recipientId <= 0 || $streamId <= 0) {
                throw new RuntimeException('Jonli efir chiptasi topilmadi');
            }
            $chkSt = $pdo->prepare('SELECT host_id, ticket_price_uzs FROM live_streams WHERE id = :sid LIMIT 1 FOR UPDATE');
            $chkSt->execute([':sid' => $streamId]);
            $sRow = $chkSt->fetch();
            if (!$sRow || (int) $sRow['ticket_price_uzs'] <= 0 || (int) $sRow['ticket_price_uzs'] !== $amount) {
                throw new RuntimeException('Jonli efir chipta narxi mos kelmadi');
            }
            $insTkt = $pdo->prepare(
                'INSERT IGNORE INTO stream_tickets (stream_id, buyer_id, host_id, provider, transaction_id, amount_uzs)
                 VALUES (:sid, :bid, :hid, :prov, :txid, :amt)'
            );
            $insTkt->execute([
                ':sid'  => $streamId,
                ':bid'  => $payerId,
                ':hid'  => $recipientId,
                ':prov' => $prov,
                ':txid' => $txId,
                ':amt'  => $amount,
            ]);
            if ($insTkt->rowCount() > 0) {
                $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :rid')
                    ->execute([':amt' => $amount, ':rid' => $recipientId]);
                createNotification($pdo, $recipientId, $payerId, 'stream_ticket', null);
                recordUserActivityKarma($pdo, $payerId, 4);
                recordUserActivityKarma($pdo, $recipientId, 5);
            }
        } elseif ($purpose === 'stream_donate') {
            $streamId    = (int) ($tx['target_stream_id'] ?? 0);
            $recipientId = (int) ($tx['recipient_id'] ?? 0);
            if ($recipientId <= 0 || $streamId <= 0) {
                throw new RuntimeException('Jonli efir topilmadi');
            }
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :amt WHERE id = :rid')
                ->execute([':amt' => $amount, ':rid' => $recipientId]);
            $pdo->prepare('UPDATE live_streams SET goal_current_uzs = goal_current_uzs + :amt WHERE id = :sid')
                ->execute([':amt' => $amount, ':sid' => $streamId]);

            $giftCode = ($tx['gift_code'] ?? null) !== null ? (string) $tx['gift_code'] : null;
            $giftObj  = $giftCode !== null ? findDonateGiftByCode($giftCode) : null;
            $noteTxt  = $tx['note_text'] !== null ? (string) $tx['note_text'] : null;
            $pdo->prepare(
                'INSERT INTO stream_donations (stream_id, sender_id, recipient_id, provider, transaction_id, amount_uzs, gift_code, gift_emoji, gift_name, message)
                 VALUES (:sid, :sender, :rec, :prov, :txid, :amt, :gcode, :gemoji, :gname, :msg)'
            )->execute([
                ':sid'    => $streamId,
                ':sender' => $payerId,
                ':rec'    => $recipientId,
                ':prov'   => $prov,
                ':txid'   => $txId,
                ':amt'    => $amount,
                ':gcode'  => $giftObj ? $giftObj['code'] : null,
                ':gemoji' => $giftObj ? $giftObj['emoji'] : null,
                ':gname'  => $giftObj ? $giftObj['name'] : null,
                ':msg'    => $noteTxt,
            ]);

            $uSt = $pdo->prepare('SELECT username FROM users WHERE id = :uid LIMIT 1');
            $uSt->execute([':uid' => $payerId]);
            $sUname = (string) ($uSt->fetchColumn() ?: 'foydalanuvchi');
            $ann = "🎯 @{$sUname} efir maqsadiga " . number_format($amount, 0, '.', ' ') . " so'm donat qildi"
                . ($giftObj ? " ({$giftObj['emoji']} {$giftObj['name']})" : '')
                . ($noteTxt ? " — \"{$noteTxt}\"" : '!');
            $pdo->prepare('INSERT INTO live_comments (stream_id, user_id, content) VALUES (:sid, :uid, :txt)')
                ->execute([':sid' => $streamId, ':uid' => $payerId, ':txt' => mb_substr($ann, 0, 300, 'UTF-8')]);

            createNotification($pdo, $recipientId, $payerId, 'donate', null);
            recordUserActivityKarma($pdo, $payerId, 5);
            recordUserActivityKarma($pdo, $recipientId, 5);
        }

        $perfTime = $performMs ?? (int) round(microtime(true) * 1000);
        $pdo->prepare(
            "UPDATE payment_transactions
             SET status = 'paid',
                 provider_state = 2,
                 provider_perform_time = COALESCE(provider_perform_time, :ptime),
                 external_trans_id = COALESCE(:ext, external_trans_id),
                 paid_at = NOW(),
                 updated_at = NOW()
             WHERE id = :id"
        )->execute([
            ':ptime' => $perfTime,
            ':ext'   => $externalTransId,
            ':id'    => $txId,
        ]);

        $st->execute([':id' => $txId]);
        $updated = $st->fetch();

        if ($ownTx) {
            $pdo->commit();
        }
        return $updated ?: $tx;
    } catch (Throwable $e) {
        if ($ownTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
