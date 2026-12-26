<?php
declare(strict_types=1);

/**
 * Milo Market API — E'lonlar, Raqamli Mahsulotlar va Xavfsiz Bitim (Escrow)
 */
require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $userId, $user): void {
        enforceFeatureEnabled($pdo, 'market_enabled');

        if ($method === 'GET') {
            handleListMarket($pdo, $userId);
        }

        enforceNotMaintenanceForWrite($pdo, $user);
        $input  = empty($_POST) ? getRequestData() : $_POST;
        $subAct = strtolower(trim((string) ($input['sub_action'] ?? $_GET['sub_action'] ?? 'create')));

        match ($subAct) {
            'create'  => handleCreateMarketItem($pdo, $userId, $input),
            'buy'     => handleBuyMarketItem($pdo, $userId, $input),
            'deliver' => handleMarketOrderStatus($pdo, $userId, $input, 'delivered'),
            'confirm' => handleConfirmMarketOrder($pdo, $userId, $input),
            'cancel'  => handleCancelMarketOrder($pdo, $userId, $input),
            'archive' => handleArchiveMarketItem($pdo, $userId, $input),
            'review'  => handleReviewMarketItem($pdo, $userId, $input),
            default   => jsonError('Noma\'lum market sub_action', 400),
        };
    }, 'Market');
} catch (PDOException $e) {
    error_log('Market PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListMarket(PDO $pdo, int $userId): never
{
    $filter   = strtolower(trim((string) ($_GET['filter'] ?? 'all')));
    $itemType = strtolower(trim((string) ($_GET['item_type'] ?? '')));
    $q        = trim((string) ($_GET['q'] ?? ''));

    $where  = ["m.status = 'active'", 'u.is_banned = 0'];
    $params = [':me_buy' => $userId];

    if ($filter === 'my') {
        $where[]        = 'm.seller_id = :seller_uid';
        $params[':seller_uid'] = $userId;
    }
    if (in_array($itemType, ['physical', 'digital', 'service'], true)) {
        $where[]       = 'm.item_type = :itype';
        $params[':itype'] = $itemType;
    }
    if ($q !== '') {
        $where[]    = '(m.title LIKE :q1 OR m.description LIKE :q2 OR m.category LIKE :q3)';
        $like       = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $sql = "SELECT m.*, u.username AS seller_username, u.avatar_path AS seller_avatar,
                   EXISTS(
                       SELECT 1 FROM market_orders mo
                       WHERE mo.item_id = m.id AND mo.buyer_id = :me_buy AND mo.status IN ('escrow', 'delivered', 'completed')
                   ) AS is_purchased
            FROM market_items m
            INNER JOIN users u ON u.id = m.seller_id
            WHERE " . implode(' AND ', $where) . '
            ORDER BY m.id DESC LIMIT 50';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rawItems = $st->fetchAll();

    $reviewStatsByItem = [];
    $recentReviewsByItem = [];
    $itemIds = array_map(static fn (array $r): int => (int) $r['id'], $rawItems);
    if ($itemIds !== []) {
        $in = implode(',', $itemIds);
        $rsSt = $pdo->query("SELECT item_id, ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS cnt FROM market_reviews WHERE item_id IN ({$in}) GROUP BY item_id");
        foreach ($rsSt->fetchAll() as $rs) {
            $reviewStatsByItem[(int) $rs['item_id']] = [
                'avg'   => (float) $rs['avg_rating'],
                'count' => (int) $rs['cnt'],
            ];
        }
        $rrSt = $pdo->query(
            "SELECT mr.item_id, mr.rating, mr.comment, mr.created_at, ru.username AS reviewer_username
             FROM market_reviews mr
             INNER JOIN users ru ON ru.id = mr.reviewer_id
             WHERE mr.item_id IN ({$in})
             ORDER BY mr.id DESC"
        );
        foreach ($rrSt->fetchAll() as $rr) {
            $iid = (int) $rr['item_id'];
            if (!isset($recentReviewsByItem[$iid])) {
                $recentReviewsByItem[$iid] = [];
            }
            if (count($recentReviewsByItem[$iid]) < 4) {
                $recentReviewsByItem[$iid][] = [
                    'reviewer_username' => (string) $rr['reviewer_username'],
                    'rating'            => (int) $rr['rating'],
                    'comment'           => (string) $rr['comment'],
                    'created_at'        => (string) $rr['created_at'],
                ];
            }
        }
    }

    $items = array_map(static function (array $r) use ($userId, $reviewStatsByItem, $recentReviewsByItem): array {
        $iid         = (int) $r['id'];
        $isMine      = (int) $r['seller_id'] === $userId;
        $isPurchased = (bool) ((int) ($r['is_purchased'] ?? 0));
        $canDownload = $isMine || $isPurchased;
        $rStat       = $reviewStatsByItem[$iid] ?? ['avg' => 0.0, 'count' => 0];
        return [
            'id'                => $iid,
            'seller_id'         => (int) $r['seller_id'],
            'seller_username'   => (string) $r['seller_username'],
            'seller_avatar'     => $r['seller_avatar'] !== null ? (string) $r['seller_avatar'] : null,
            'title'             => (string) $r['title'],
            'description'       => (string) $r['description'],
            'category'          => (string) $r['category'],
            'item_type'         => (string) $r['item_type'],
            'price_uzs'         => (int) $r['price_uzs'],
            'price_coins'       => (int) $r['price_coins'],
            'image_path'        => $r['image_path'] !== null ? (string) $r['image_path'] : null,
            'digital_file_path' => $canDownload && $r['digital_file_path'] !== null ? (string) $r['digital_file_path'] : null,
            'digital_file_name' => $r['digital_file_name'] !== null ? (string) $r['digital_file_name'] : null,
            'stock_count'       => (int) $r['stock_count'],
            'sales_count'       => (int) $r['sales_count'],
            'rating_avg'        => $rStat['avg'],
            'rating_count'      => $rStat['count'],
            'recent_reviews'    => $recentReviewsByItem[$iid] ?? [],
            'status'            => (string) $r['status'],
            'is_mine'           => $isMine,
            'is_purchased'      => $isPurchased,
            'created_at'        => (string) $r['created_at'],
        ];
    }, $rawItems);

    $ordStmt = $pdo->prepare(
        'SELECT o.*, mi.title AS item_title, mi.item_type, mi.digital_file_path, mi.digital_file_name,
                bu.username AS buyer_username, su.username AS seller_username,
                mr.rating AS my_rating, mr.comment AS my_review
         FROM market_orders o
         INNER JOIN market_items mi ON mi.id = o.item_id
         INNER JOIN users bu ON bu.id = o.buyer_id
         INNER JOIN users su ON su.id = o.seller_id
         LEFT JOIN market_reviews mr ON mr.order_id = o.id
         WHERE o.buyer_id = :b OR o.seller_id = :s
         ORDER BY o.id DESC LIMIT 40'
    );
    $ordStmt->execute([':b' => $userId, ':s' => $userId]);
    $orders = array_map(static function (array $o) use ($userId): array {
        $isBuyer = (int) $o['buyer_id'] === $userId;
        return [
            'id'                => (int) $o['id'],
            'item_id'           => (int) $o['item_id'],
            'item_title'        => (string) $o['item_title'],
            'item_type'         => (string) $o['item_type'],
            'buyer_id'          => (int) $o['buyer_id'],
            'buyer_username'    => (string) $o['buyer_username'],
            'seller_id'         => (int) $o['seller_id'],
            'seller_username'   => (string) $o['seller_username'],
            'currency'          => (string) $o['currency'],
            'amount'            => (int) $o['amount'],
            'promo_code'        => ($o['promo_code'] ?? null) !== null ? (string) $o['promo_code'] : null,
            'discount_amount'   => (int) ($o['discount_amount'] ?? 0),
            'my_rating'         => ($o['my_rating'] ?? null) !== null ? (int) $o['my_rating'] : null,
            'my_review'         => ($o['my_review'] ?? null) !== null ? (string) $o['my_review'] : null,
            'status'            => (string) $o['status'],
            'buyer_note'        => $o['buyer_note'] !== null ? (string) $o['buyer_note'] : null,
            'digital_file_path' => ($isBuyer && $o['status'] !== 'cancelled' && $o['digital_file_path'] !== null) ? (string) $o['digital_file_path'] : null,
            'digital_file_name' => $o['digital_file_name'] !== null ? (string) $o['digital_file_name'] : null,
            'is_buyer'          => $isBuyer,
            'created_at'        => (string) $o['created_at'],
        ];
    }, $ordStmt->fetchAll());

    $balRow = $pdo->query("SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = {$userId}")->fetch() ?: [];

    jsonResponse([
        'success'            => true,
        'items'              => $items,
        'orders'             => $orders,
        'wallet_balance_uzs' => (int) ($balRow['wallet_balance_uzs'] ?? 0),
        'coins_balance'      => (int) ($balRow['coins_balance'] ?? 0),
    ]);
}

function handleCreateMarketItem(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 20, 120);

    $title    = trim((string) ($input['title'] ?? ''));
    $desc     = trim((string) ($input['description'] ?? ''));
    $category = trim((string) ($input['category'] ?? 'Umumiy')) ?: 'Umumiy';
    $type     = strtolower(trim((string) ($input['item_type'] ?? 'physical')));
    if (!in_array($type, ['physical', 'digital', 'service'], true)) {
        $type = 'physical';
    }
    $priceUzs   = max(0, (int) ($input['price_uzs'] ?? 0));
    $priceCoins = max(0, (int) ($input['price_coins'] ?? 0));
    $stockCount = max(1, min(9999, (int) ($input['stock_count'] ?? ($type === 'physical' ? 1 : 99))));

    if (mb_strlen($title, 'UTF-8') < 2 || mb_strlen($title, 'UTF-8') > 140) {
        jsonError('Mahsulot nomi 2-140 belgi bo\'lishi kerak', 422);
    }
    if (mb_strlen($desc, 'UTF-8') < 4 || mb_strlen($desc, 'UTF-8') > 3000) {
        jsonError('Tavsif 4-3000 belgi bo\'lishi kerak', 422);
    }
    if ($priceUzs <= 0 && $priceCoins <= 0) {
        jsonError('Kamida so\'m (UZS) yoki tanga narxini kiriting', 422);
    }
    if (($bad = findBannedWordInText($pdo, $title . ' ' . $desc)) !== null) {
        jsonError("Taqiqlangan so'z topildi ({$bad})", 422);
    }

    $hasImg = isset($_FILES['image']) && is_array($_FILES['image']) && (int) ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $hasDig = isset($_FILES['digital_file']) && is_array($_FILES['digital_file']) && (int) ($_FILES['digital_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

    $imgPath = $hasImg ? saveProcessedImage($_FILES['image'], 'mkt', 1400) : null;
    $digMeta = $hasDig ? saveUploadedDocument($_FILES['digital_file']) : null;

    $pdo->prepare(
        'INSERT INTO market_items (seller_id, title, description, category, item_type, price_uzs, price_coins, image_path, digital_file_path, digital_file_name, stock_count)
         VALUES (:sid, :t, :d, :cat, :it, :puzs, :pcoins, :img, :dfp, :dfn, :stk)'
    )->execute([
        ':sid'    => $userId,
        ':t'      => $title,
        ':d'      => $desc,
        ':cat'    => mb_substr($category, 0, 60, 'UTF-8'),
        ':it'     => $type,
        ':puzs'   => $priceUzs,
        ':pcoins' => $priceCoins,
        ':img'    => $imgPath,
        ':dfp'    => $digMeta ? $digMeta['path'] : null,
        ':dfn'    => $digMeta ? $digMeta['name'] : null,
        ':stk'    => $stockCount,
    ]);

    jsonResponse([
        'success' => true,
        'item_id' => (int) $pdo->lastInsertId(),
        'message' => 'E\'lon Milo Market\'ga joylandi!',
    ], 201);
}

function handleBuyMarketItem(PDO $pdo, int $buyerId, array $input): never
{
    $itemId    = (int) ($input['item_id'] ?? 0);
    $currency  = strtolower(trim((string) ($input['currency'] ?? 'uzs')));
    $note      = mb_substr(trim((string) ($input['buyer_note'] ?? '')), 0, 240, 'UTF-8');
    $promoCode = trim((string) ($input['promo_code'] ?? ''));
    if ($itemId <= 0 || !in_array($currency, ['uzs', 'coins'], true)) {
        jsonError('To\'g\'ri item_id va valyuta (uzs/coins) kerak', 422);
    }

    $promoRes = ['final_price' => 0, 'discount_amount' => 0, 'coupon_code' => null, 'discount_percent' => 0];
    try {
        $pdo->beginTransaction();

        $st = $pdo->prepare('SELECT * FROM market_items WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $itemId]);
        $item = $st->fetch();
        if (!$item || $item['status'] !== 'active') {
            $pdo->rollBack();
            jsonError('Mahsulot topilmadi yoki sotuvdan olingan', 404);
        }
        $sellerId = (int) $item['seller_id'];
        if ($sellerId === $buyerId) {
            $pdo->rollBack();
            jsonError('O\'z mahsulotingizni sotib ola olmaysiz', 422);
        }
        if ((int) $item['stock_count'] <= 0) {
            $pdo->rollBack();
            jsonError('Mahsulot tugagan', 409);
        }

        $basePrice = $currency === 'coins' ? (int) $item['price_coins'] : (int) $item['price_uzs'];
        if ($basePrice <= 0) {
            $pdo->rollBack();
            jsonError('Tanlangan valyuta uchun narx belgilanmagan', 422);
        }

        $promoRes = applyDiscountCoupon($pdo, $sellerId, $promoCode, 'market', $basePrice);
        $price    = (int) $promoRes['final_price'];

        $uSt = $pdo->prepare('SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
        $uSt->execute([':uid' => $buyerId]);
        $uRow = $uSt->fetch();
        if (!$uRow) {
            $pdo->rollBack();
            jsonError('Foydalanuvchi topilmadi', 404);
        }

        if ($currency === 'coins') {
            if ((int) $uRow['coins_balance'] < $price) {
                $pdo->rollBack();
                jsonError("Tangalar yetarli emas ({$price} tanga kerak)", 402);
            }
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance - :p WHERE id = :uid')
                ->execute([':p' => $price, ':uid' => $buyerId]);
        } else {
            if ((int) $uRow['wallet_balance_uzs'] < $price) {
                $pdo->rollBack();
                jsonError('Hamyonda mablag\' yetarli emas (' . number_format($price, 0, '.', ' ') . ' so\'m kerak)', 402);
            }
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :p WHERE id = :uid')
                ->execute([':p' => $price, ':uid' => $buyerId]);
        }

        $nextStatus = ($item['item_type'] === 'digital' && !empty($item['digital_file_path'])) ? 'delivered' : 'escrow';

        $pdo->prepare(
            'INSERT INTO market_orders (item_id, buyer_id, seller_id, currency, amount, promo_code, discount_amount, status, buyer_note)
             VALUES (:iid, :bid, :sid, :cur, :amt, :pc, :da, :st, :note)'
        )->execute([
            ':iid'  => $itemId,
            ':bid'  => $buyerId,
            ':sid'  => $sellerId,
            ':cur'  => $currency,
            ':amt'  => $price,
            ':pc'   => $promoRes['coupon_code'],
            ':da'   => $promoRes['discount_amount'],
            ':st'   => $nextStatus,
            ':note' => $note !== '' ? $note : null,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        if ($item['item_type'] === 'physical') {
            $newStock = max(0, (int) $item['stock_count'] - 1);
            $newItemStatus = $newStock === 0 ? 'sold' : 'active';
            $pdo->prepare('UPDATE market_items SET stock_count = :stk, status = :st WHERE id = :id')
                ->execute([':stk' => $newStock, ':st' => $newItemStatus, ':id' => $itemId]);
        }

        $pdo->commit();
        createNotification($pdo, $sellerId, $buyerId, 'system', null);
    } catch (RuntimeException $re) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($re->getMessage(), 422);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balRow = $pdo->query("SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = {$buyerId}")->fetch() ?: [];
    jsonResponse([
        'success'            => true,
        'order_id'           => $orderId,
        'final_amount'       => $price,
        'discount_amount'    => (int) $promoRes['discount_amount'],
        'promo_code'         => $promoRes['coupon_code'],
        'wallet_balance_uzs' => (int) ($balRow['wallet_balance_uzs'] ?? 0),
        'coins_balance'      => (int) ($balRow['coins_balance'] ?? 0),
        'message'            => $promoRes['coupon_code'] !== null
            ? "Promo-kod ({$promoRes['coupon_code']} -{$promoRes['discount_percent']}%) qo'llandi! Buyurtma Escrow himoyasiga olindi."
            : 'Buyurtma Escrow himoyasiga olindi! Mahsulotni olgach "Qabul qildim" tugmasini bosing.',
    ], 201);
}

function handleMarketOrderStatus(PDO $pdo, int $userId, array $input, string $targetStatus): never
{
    $orderId = (int) ($input['order_id'] ?? 0);
    if ($orderId <= 0) jsonError('order_id kerak', 422);

    $st = $pdo->prepare('SELECT * FROM market_orders WHERE id = :id LIMIT 1');
    $st->execute([':id' => $orderId]);
    $ord = $st->fetch();
    if (!$ord || (int) $ord['seller_id'] !== $userId) {
        jsonError('Buyurtma topilmadi', 404);
    }
    if ($ord['status'] !== 'escrow') {
        jsonError('Bu buyurtma holatini o\'zgartirib bo\'lmaydi', 409);
    }

    $pdo->prepare('UPDATE market_orders SET status = :st, updated_at = NOW() WHERE id = :id')
        ->execute([':st' => $targetStatus, ':id' => $orderId]);
    createNotification($pdo, (int) $ord['buyer_id'], $userId, 'system', null);
    jsonResponse(['success' => true, 'message' => 'Buyurtma yetkazildi deb belgilandi']);
}

function handleConfirmMarketOrder(PDO $pdo, int $buyerId, array $input): never
{
    $orderId = (int) ($input['order_id'] ?? 0);
    if ($orderId <= 0) jsonError('order_id kerak', 422);

    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM market_orders WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $orderId]);
        $ord = $st->fetch();
        if (!$ord || (int) $ord['buyer_id'] !== $buyerId) {
            $pdo->rollBack();
            jsonError('Buyurtma topilmadi', 404);
        }
        if (!in_array($ord['status'], ['escrow', 'delivered'], true)) {
            $pdo->rollBack();
            jsonError('Bu buyurtma allaqachon yakunlangan', 409);
        }

        $amount   = (int) $ord['amount'];
        $sellerId = (int) $ord['seller_id'];
        if ($ord['currency'] === 'coins') {
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance + :a WHERE id = :s')
                ->execute([':a' => $amount, ':s' => $sellerId]);
        } else {
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :a WHERE id = :s')
                ->execute([':a' => $amount, ':s' => $sellerId]);
        }

        $pdo->prepare("UPDATE market_orders SET status = 'completed', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => $orderId]);
        $pdo->prepare('UPDATE market_items SET sales_count = sales_count + 1 WHERE id = :iid')
            ->execute([':iid' => (int) $ord['item_id']]);

        $pdo->commit();
        createNotification($pdo, $sellerId, $buyerId, 'donate', null);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    jsonResponse(['success' => true, 'message' => 'Mablag\' sotuvchi hisobiga o\'tkazildi!']);
}

function handleCancelMarketOrder(PDO $pdo, int $userId, array $input): never
{
    $orderId = (int) ($input['order_id'] ?? 0);
    if ($orderId <= 0) jsonError('order_id kerak', 422);

    try {
        $pdo->beginTransaction();
        $st = $pdo->prepare('SELECT * FROM market_orders WHERE id = :id LIMIT 1 FOR UPDATE');
        $st->execute([':id' => $orderId]);
        $ord = $st->fetch();
        if (!$ord || ((int) $ord['buyer_id'] !== $userId && (int) $ord['seller_id'] !== $userId)) {
            $pdo->rollBack();
            jsonError('Buyurtma topilmadi', 404);
        }
        if ($ord['status'] !== 'escrow') {
            $pdo->rollBack();
            jsonError('Faqat Escrow bosqichidagi buyurtmani bekor qilish mumkin', 409);
        }

        $amount  = (int) $ord['amount'];
        $buyerId = (int) $ord['buyer_id'];
        if ($ord['currency'] === 'coins') {
            $pdo->prepare('UPDATE users SET coins_balance = coins_balance + :a WHERE id = :b')
                ->execute([':a' => $amount, ':b' => $buyerId]);
        } else {
            $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :a WHERE id = :b')
                ->execute([':a' => $amount, ':b' => $buyerId]);
        }

        $pdo->prepare("UPDATE market_orders SET status = 'cancelled', updated_at = NOW() WHERE id = :id")
            ->execute([':id' => $orderId]);
        $pdo->prepare("UPDATE market_items SET stock_count = stock_count + 1, status = 'active' WHERE id = :iid AND item_type = 'physical'")
            ->execute([':iid' => (int) $ord['item_id']]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    jsonResponse(['success' => true, 'message' => 'Buyurtma bekor qilindi va mablag\' xaridorga qaytarildi']);
}

function handleArchiveMarketItem(PDO $pdo, int $userId, array $input): never
{
    $itemId = (int) ($input['item_id'] ?? 0);
    if ($itemId <= 0) jsonError('item_id kerak', 422);

    $pdo->prepare("UPDATE market_items SET status = 'archived' WHERE id = :id AND seller_id = :sid")
        ->execute([':id' => $itemId, ':sid' => $userId]);
    jsonResponse(['success' => true, 'message' => 'E\'lon arxivlandi']);
}

function handleReviewMarketItem(PDO $pdo, int $buyerId, array $input): never
{
    $orderId = (int) ($input['order_id'] ?? 0);
    $rating  = max(1, min(5, (int) ($input['rating'] ?? 5)));
    $comment = mb_substr(trim((string) ($input['comment'] ?? '')), 0, 500, 'UTF-8');
    if ($orderId <= 0) jsonError('order_id kerak', 422);

    $ordSt = $pdo->prepare('SELECT id, item_id, buyer_id, seller_id, status FROM market_orders WHERE id = :id LIMIT 1');
    $ordSt->execute([':id' => $orderId]);
    $ord = $ordSt->fetch();
    if (!$ord || (int) $ord['buyer_id'] !== $buyerId) {
        jsonError('Buyurtma topilmadi', 404);
    }
    if ($ord['status'] !== 'completed') {
        jsonError('Faqat yakunlangan (Qabul qilindi) buyurtmaga sharh qoldirish mumkin', 422);
    }
    if ($comment !== '' && ($bad = findBannedWordInText($pdo, $comment)) !== null) {
        jsonError("Taqiqlangan so'z topildi ({$bad})", 422);
    }

    $pdo->prepare(
        'INSERT INTO market_reviews (item_id, order_id, reviewer_id, rating, comment)
         VALUES (:iid, :oid, :uid, :r, :c)
         ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)'
    )->execute([
        ':iid' => (int) $ord['item_id'],
        ':oid' => $orderId,
        ':uid' => $buyerId,
        ':r'   => $rating,
        ':c'   => $comment,
    ]);

    jsonResponse([
        'success' => true,
        'rating'  => $rating,
        'message' => "★ {$rating}/5 sharhingiz saqlandi!",
    ], 201);
}
