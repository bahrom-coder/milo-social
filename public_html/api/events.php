<?php
declare(strict_types=1);

/**
 * Milo Events API — Tadbirlar, Uchrashuvlar va QR Chiptalar
 */
require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $userId, $user): void {
        enforceFeatureEnabled($pdo, 'events_enabled');

        if ($method === 'GET') {
            handleListEvents($pdo, $userId);
        }

        enforceNotMaintenanceForWrite($pdo, $user);
        $input  = empty($_POST) ? getRequestData() : $_POST;
        $subAct = strtolower(trim((string) ($input['sub_action'] ?? $_GET['sub_action'] ?? 'create')));

        match ($subAct) {
            'create'  => handleCreateEvent($pdo, $userId, $input),
            'rsvp'    => handleRsvpEvent($pdo, $userId, $input),
            'checkin' => handleCheckinEventTicket($pdo, $userId, $input),
            'cancel'  => handleCancelEvent($pdo, $userId, $input),
            default   => jsonError('Noma\'lum events sub_action', 400),
        };
    }, 'Events');
} catch (PDOException $e) {
    error_log('Events PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListEvents(PDO $pdo, int $userId): never
{
    $filter  = strtolower(trim((string) ($_GET['filter'] ?? 'upcoming')));
    $eventId = (int) ($_GET['event_id'] ?? 0);

    $where  = ["e.status IN ('upcoming', 'live')", 'u.is_banned = 0'];
    $params = [];
    if ($filter === 'my') {
        $where[]     = 'e.organizer_id = :org_id';
        $params[':org_id'] = $userId;
    } elseif ($filter === 'tickets') {
        $where[]     = 'EXISTS (SELECT 1 FROM event_tickets t WHERE t.event_id = e.id AND t.user_id = :tkt_uid)';
        $params[':tkt_uid'] = $userId;
    }

    $sql = "SELECT e.*, u.username AS organizer_username, u.avatar_path AS organizer_avatar,
                   (SELECT COUNT(*) FROM event_tickets t1 WHERE t1.event_id = e.id AND t1.rsvp_status IN ('going', 'checked_in')) AS going_count,
                   (SELECT COUNT(*) FROM event_tickets t2 WHERE t2.event_id = e.id AND t2.rsvp_status = 'interested') AS interested_count
            FROM events e
            INNER JOIN users u ON u.id = e.organizer_id
            WHERE " . implode(' AND ', $where) . '
            ORDER BY e.starts_at ASC, e.id DESC LIMIT 40';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    $myTickets = [];
    if (!empty($rows)) {
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $rows);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $tSt = $pdo->prepare("SELECT * FROM event_tickets WHERE user_id = ? AND event_id IN ({$ph})");
        $tSt->execute(array_merge([$userId], $ids));
        foreach ($tSt->fetchAll() as $t) {
            $myTickets[(int) $t['event_id']] = [
                'id'            => (int) $t['id'],
                'ticket_code'   => (string) $t['ticket_code'],
                'rsvp_status'   => (string) $t['rsvp_status'],
                'currency'      => (string) $t['currency'],
                'paid_amount'   => (int) $t['paid_amount'],
                'checked_in_at' => $t['checked_in_at'] !== null ? (string) $t['checked_in_at'] : null,
            ];
        }
    }

    $events = array_map(static function (array $e) use ($userId, $myTickets): array {
        $eid = (int) $e['id'];
        return [
            'id'                 => $eid,
            'organizer_id'       => (int) $e['organizer_id'],
            'organizer_username' => (string) $e['organizer_username'],
            'organizer_avatar'   => $e['organizer_avatar'] !== null ? (string) $e['organizer_avatar'] : null,
            'title'              => (string) $e['title'],
            'description'        => (string) $e['description'],
            'event_type'         => (string) $e['event_type'],
            'location_text'      => (string) $e['location_text'],
            'starts_at'          => (string) $e['starts_at'],
            'capacity'           => (int) $e['capacity'],
            'price_uzs'          => (int) $e['price_uzs'],
            'price_coins'        => (int) $e['price_coins'],
            'cover_path'         => $e['cover_path'] !== null ? (string) $e['cover_path'] : null,
            'status'             => (string) $e['status'],
            'going_count'        => (int) $e['going_count'],
            'interested_count'   => (int) $e['interested_count'],
            'is_organizer'       => (int) $e['organizer_id'] === $userId,
            'my_ticket'          => $myTickets[$eid] ?? null,
        ];
    }, $rows);

    $attendees = [];
    if ($eventId > 0) {
        $chk = $pdo->prepare('SELECT organizer_id FROM events WHERE id = :id LIMIT 1');
        $chk->execute([':id' => $eventId]);
        if ((int) $chk->fetchColumn() === $userId) {
            $aSt = $pdo->prepare(
                'SELECT t.ticket_code, t.rsvp_status, t.paid_amount, t.currency, t.checked_in_at, u.username
                 FROM event_tickets t INNER JOIN users u ON u.id = t.user_id
                 WHERE t.event_id = :eid ORDER BY t.id DESC LIMIT 100'
            );
            $aSt->execute([':eid' => $eventId]);
            $attendees = $aSt->fetchAll();
        }
    }

    jsonResponse([
        'success'   => true,
        'events'    => $events,
        'attendees' => $attendees,
    ]);
}

function handleCreateEvent(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 15, 120);

    $title       = trim((string) ($input['title'] ?? ''));
    $desc        = trim((string) ($input['description'] ?? ''));
    $eventType   = strtolower(trim((string) ($input['event_type'] ?? 'offline')));
    if (!in_array($eventType, ['offline', 'online'], true)) $eventType = 'offline';
    $location    = trim((string) ($input['location_text'] ?? ''));
    $startsRaw   = trim((string) ($input['starts_at'] ?? ''));
    $capacity    = max(0, min(100000, (int) ($input['capacity'] ?? 0)));
    $priceUzs    = max(0, (int) ($input['price_uzs'] ?? 0));
    $priceCoins  = max(0, (int) ($input['price_coins'] ?? 0));

    if (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 140) {
        jsonError('Tadbir nomi 3-140 belgi bo\'lishi kerak', 422);
    }
    if ($desc === '' || mb_strlen($desc, 'UTF-8') > 3000) {
        jsonError('Tavsif 1-3000 belgi bo\'lishi kerak', 422);
    }
    $ts = strtotime($startsRaw);
    if ($ts === false || $ts < time() - 3600) {
        jsonError('Tadbir boshlanish sanasi va vaqtini to\'g\'ri kiriting', 422);
    }
    if (($bad = findBannedWordInText($pdo, $title . ' ' . $desc . ' ' . $location)) !== null) {
        jsonError("Taqiqlangan so'z topildi ({$bad})", 422);
    }

    $hasCover  = isset($_FILES['cover']) && is_array($_FILES['cover']) && (int) ($_FILES['cover']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $coverPath = $hasCover ? saveProcessedImage($_FILES['cover'], 'evt', 1400) : null;

    $pdo->prepare(
        'INSERT INTO events (organizer_id, title, description, event_type, location_text, starts_at, capacity, price_uzs, price_coins, cover_path)
         VALUES (:oid, :t, :d, :et, :loc, :st, :cap, :puzs, :pcoins, :cov)'
    )->execute([
        ':oid'    => $userId,
        ':t'      => $title,
        ':d'      => $desc,
        ':et'     => $eventType,
        ':loc'    => mb_substr($location, 0, 200, 'UTF-8'),
        ':st'     => date('Y-m-d H:i:s', $ts),
        ':cap'    => $capacity,
        ':puzs'   => $priceUzs,
        ':pcoins' => $priceCoins,
        ':cov'    => $coverPath,
    ]);

    jsonResponse([
        'success'  => true,
        'event_id' => (int) $pdo->lastInsertId(),
        'message'  => 'Tadbir muvaffaqiyatli yaratildi!',
    ], 201);
}

function handleRsvpEvent(PDO $pdo, int $userId, array $input): never
{
    $eventId    = (int) ($input['event_id'] ?? 0);
    $rsvpStatus = strtolower(trim((string) ($input['rsvp_status'] ?? 'going')));
    $currency   = strtolower(trim((string) ($input['currency'] ?? 'uzs')));
    $promoCode  = trim((string) ($input['promo_code'] ?? ''));
    if ($eventId <= 0 || !in_array($rsvpStatus, ['going', 'interested'], true)) {
        jsonError('To\'g\'ri event_id va holat (going/interested) kerak', 422);
    }

    try {
        $pdo->beginTransaction();

        $eSt = $pdo->prepare('SELECT * FROM events WHERE id = :id LIMIT 1 FOR UPDATE');
        $eSt->execute([':id' => $eventId]);
        $evt = $eSt->fetch();
        if (!$evt || !in_array($evt['status'], ['upcoming', 'live'], true)) {
            $pdo->rollBack();
            jsonError('Tadbir topilmadi yoki bekor qilingan', 404);
        }

        $tSt = $pdo->prepare('SELECT * FROM event_tickets WHERE event_id = :eid AND user_id = :uid LIMIT 1 FOR UPDATE');
        $tSt->execute([':eid' => $eventId, ':uid' => $userId]);
        $existing = $tSt->fetch();

        if ($existing) {
            if ($existing['rsvp_status'] === 'checked_in') {
                $pdo->rollBack();
                jsonResponse(['success' => true, 'ticket' => $existing, 'message' => 'Siz allaqachon check-in qilgansiz']);
            }
            if ($rsvpStatus === 'going' && $existing['rsvp_status'] === 'interested' && ((int) $evt['price_uzs'] > 0 || (int) $evt['price_coins'] > 0) && (int) $existing['paid_amount'] === 0) {
                // Fall through to paid ticket purchase upgrade
            } else {
                $pdo->prepare('UPDATE event_tickets SET rsvp_status = :rs WHERE id = :id')
                    ->execute([':rs' => $rsvpStatus, ':id' => (int) $existing['id']]);
                $pdo->commit();
                $existing['rsvp_status'] = $rsvpStatus;
                jsonResponse(['success' => true, 'ticket' => $existing, 'message' => 'Ishtirok holati yangilandi']);
            }
        }

        $paidAmount   = 0;
        $paidCurrency = 'free';
        $orgId        = (int) $evt['organizer_id'];

        if ($rsvpStatus === 'going') {
            if ((int) $evt['capacity'] > 0) {
                $cntSt = $pdo->prepare("SELECT COUNT(*) FROM event_tickets WHERE event_id = :eid AND rsvp_status IN ('going', 'checked_in')");
                $cntSt->execute([':eid' => $eventId]);
                if ((int) $cntSt->fetchColumn() >= (int) $evt['capacity']) {
                    $pdo->rollBack();
                    jsonError('Tadbirda joylar to\'lgan', 409);
                }
            }

            $isPaidEvent = ((int) $evt['price_uzs'] > 0 || (int) $evt['price_coins'] > 0) && $orgId !== $userId;
            if ($isPaidEvent) {
                $useCoins = ($currency === 'coins' && (int) $evt['price_coins'] > 0) || ((int) $evt['price_uzs'] === 0 && (int) $evt['price_coins'] > 0);
                $basePrice = $useCoins ? (int) $evt['price_coins'] : (int) $evt['price_uzs'];
                if ($basePrice <= 0) {
                    $pdo->rollBack();
                    jsonError('Tanlangan to\'lov usuli mavjud emas', 422);
                }
                $promoRes = applyDiscountCoupon($pdo, $orgId, $promoCode, 'event', $basePrice);
                $price    = (int) $promoRes['final_price'];
                $uSt = $pdo->prepare('SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = :uid LIMIT 1 FOR UPDATE');
                $uSt->execute([':uid' => $userId]);
                $uRow = $uSt->fetch();
                if (!$uRow) {
                    $pdo->rollBack();
                    jsonError('Foydalanuvchi topilmadi', 404);
                }
                if ($useCoins) {
                    if ((int) $uRow['coins_balance'] < $price) {
                        $pdo->rollBack();
                        jsonError("Chipta uchun {$price} tanga kerak", 402);
                    }
                    $pdo->prepare('UPDATE users SET coins_balance = coins_balance - :p WHERE id = :uid')->execute([':p' => $price, ':uid' => $userId]);
                    $pdo->prepare('UPDATE users SET coins_balance = coins_balance + :p WHERE id = :oid')->execute([':p' => $price, ':oid' => $orgId]);
                    $paidCurrency = 'coins';
                } else {
                    if ((int) $uRow['wallet_balance_uzs'] < $price) {
                        $pdo->rollBack();
                        jsonError('Chipta uchun hamyonda ' . number_format($price, 0, '.', ' ') . ' so\'m kerak', 402);
                    }
                    $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs - :p WHERE id = :uid')->execute([':p' => $price, ':uid' => $userId]);
                    $pdo->prepare('UPDATE users SET wallet_balance_uzs = wallet_balance_uzs + :p WHERE id = :oid')->execute([':p' => $price, ':oid' => $orgId]);
                    $paidCurrency = 'uzs';
                }
                $paidAmount = $price;
            }
        }

        $ticketCode = $existing ? (string) $existing['ticket_code'] : ('MILO-EVT-' . strtoupper(bin2hex(random_bytes(4))));
        if ($existing) {
            $pdo->prepare('UPDATE event_tickets SET rsvp_status = :rs, currency = :cur, paid_amount = :amt WHERE id = :id')
                ->execute([':rs' => $rsvpStatus, ':cur' => $paidCurrency, ':amt' => $paidAmount, ':id' => (int) $existing['id']]);
        } else {
            $pdo->prepare(
                'INSERT INTO event_tickets (event_id, user_id, ticket_code, rsvp_status, currency, paid_amount)
                 VALUES (:eid, :uid, :code, :rs, :cur, :amt)'
            )->execute([
                ':eid'  => $eventId,
                ':uid'  => $userId,
                ':code' => $ticketCode,
                ':rs'   => $rsvpStatus,
                ':cur'  => $paidCurrency,
                ':amt'  => $paidAmount,
            ]);
        }

        $pdo->commit();
        if ($orgId !== $userId) {
            createNotification($pdo, $orgId, $userId, 'system', null);
        }
    } catch (RuntimeException $re) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        jsonError($re->getMessage(), 422);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    $balRow = $pdo->query("SELECT wallet_balance_uzs, coins_balance FROM users WHERE id = {$userId}")->fetch() ?: [];
    jsonResponse([
        'success'            => true,
        'ticket'             => ['ticket_code' => $ticketCode, 'rsvp_status' => $rsvpStatus, 'currency' => $paidCurrency, 'paid_amount' => $paidAmount],
        'wallet_balance_uzs' => (int) ($balRow['wallet_balance_uzs'] ?? 0),
        'coins_balance'      => (int) ($balRow['coins_balance'] ?? 0),
        'message'            => $rsvpStatus === 'going' ? "QR Chiptangiz tayyor: {$ticketCode}" : 'Qiziqish belgilandi',
    ], 201);
}

function handleCheckinEventTicket(PDO $pdo, int $userId, array $input): never
{
    $eventId = (int) ($input['event_id'] ?? 0);
    $code    = strtoupper(trim((string) ($input['ticket_code'] ?? '')));
    if ($eventId <= 0 || $code === '') jsonError('event_id va ticket_code kerak', 422);

    $eSt = $pdo->prepare('SELECT organizer_id FROM events WHERE id = :id LIMIT 1');
    $eSt->execute([':id' => $eventId]);
    if ((int) $eSt->fetchColumn() !== $userId) {
        jsonError('Faqat tashkilotchi check-in qila oladi', 403);
    }

    $tSt = $pdo->prepare(
        'SELECT t.id, t.rsvp_status, u.username
         FROM event_tickets t INNER JOIN users u ON u.id = t.user_id
         WHERE t.event_id = :eid AND t.ticket_code = :code LIMIT 1'
    );
    $tSt->execute([':eid' => $eventId, ':code' => $code]);
    $t = $tSt->fetch();
    if (!$t) jsonError('Chipta topilmadi', 404);

    if ($t['rsvp_status'] !== 'checked_in') {
        $pdo->prepare("UPDATE event_tickets SET rsvp_status = 'checked_in', checked_in_at = NOW() WHERE id = :id")
            ->execute([':id' => (int) $t['id']]);
    }
    jsonResponse(['success' => true, 'username' => (string) $t['username'], 'message' => "@{$t['username']} check-in qilindi!"]);
}

function handleCancelEvent(PDO $pdo, int $userId, array $input): never
{
    $eventId = (int) ($input['event_id'] ?? 0);
    if ($eventId <= 0) jsonError('event_id kerak', 422);
    $pdo->prepare("UPDATE events SET status = 'cancelled' WHERE id = :id AND organizer_id = :oid")
        ->execute([':id' => $eventId, ':oid' => $userId]);
    jsonResponse(['success' => true, 'message' => 'Tadbir bekor qilindi']);
}
