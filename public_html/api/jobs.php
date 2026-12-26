<?php
declare(strict_types=1);

/**
 * Milo Jobs API — Vakansiyalar, Frilans Buyurtmalar va Arizalar
 */
require_once __DIR__ . '/config.php';

$method = requireMethod('GET', 'POST');
$user   = getAuthUser(true);
$userId = (int) $user['id'];

try {
    $pdo = getDB();
    executeWithSchemaSync($pdo, static function () use ($pdo, $method, $userId, $user): void {
        enforceFeatureEnabled($pdo, 'jobs_enabled');

        if ($method === 'GET') {
            handleListJobs($pdo, $userId);
        }

        enforceNotMaintenanceForWrite($pdo, $user);
        $input  = empty($_POST) ? getRequestData() : $_POST;
        $subAct = strtolower(trim((string) ($input['sub_action'] ?? $_GET['sub_action'] ?? 'create')));

        match ($subAct) {
            'create'             => handleCreateJob($pdo, $userId, $input),
            'apply'              => handleApplyJob($pdo, $userId, $input),
            'update_application' => handleUpdateApplication($pdo, $userId, $input),
            'close'              => handleCloseJob($pdo, $userId, $input),
            default              => jsonError('Noma\'lum jobs sub_action', 400),
        };
    }, 'Jobs');
} catch (PDOException $e) {
    error_log('Jobs PDO error: ' . $e->getMessage());
    jsonError('Ma\'lumotlar bazasi xatoligi yuz berdi', 500);
}

function handleListJobs(PDO $pdo, int $userId): never
{
    $type  = strtolower(trim((string) ($_GET['type'] ?? 'all')));
    $q     = trim((string) ($_GET['q'] ?? ''));
    $jobId = (int) ($_GET['job_id'] ?? 0);

    $where  = ["j.status = 'open'", 'u.is_banned = 0'];
    $params = [':me_app' => $userId];
    if ($type === 'my') {
        $where          = ['j.author_id = :aid'];
        $params[':aid'] = $userId;
    } elseif (in_array($type, ['vacancy', 'freelance'], true)) {
        $where[]          = 'j.listing_type = :ltype';
        $params[':ltype'] = $type;
    }
    if ($q !== '') {
        $where[]       = '(j.title LIKE :q1 OR j.company_name LIKE :q2 OR j.description LIKE :q3)';
        $like          = '%' . $q . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }

    $sql = "SELECT j.*, u.username AS author_username, u.avatar_path AS author_avatar,
                   (SELECT COUNT(*) FROM job_applications ja WHERE ja.job_id = j.id) AS applications_count,
                   (SELECT ja2.status FROM job_applications ja2 WHERE ja2.job_id = j.id AND ja2.applicant_id = :me_app LIMIT 1) AS my_app_status
            FROM job_listings j
            INNER JOIN users u ON u.id = j.author_id
            WHERE " . implode(' AND ', $where) . '
            ORDER BY j.id DESC LIMIT 50';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $jobs = array_map(static fn (array $j): array => [
        'id'                 => (int) $j['id'],
        'author_id'          => (int) $j['author_id'],
        'author_username'    => (string) $j['author_username'],
        'author_avatar'      => $j['author_avatar'] !== null ? (string) $j['author_avatar'] : null,
        'listing_type'       => (string) $j['listing_type'],
        'title'              => (string) $j['title'],
        'company_name'       => (string) $j['company_name'],
        'description'        => (string) $j['description'],
        'budget_text'        => (string) $j['budget_text'],
        'location_text'      => (string) $j['location_text'],
        'remote_allowed'     => (bool) ((int) $j['remote_allowed']),
        'status'             => (string) $j['status'],
        'applications_count' => (int) $j['applications_count'],
        'has_applied'        => $j['my_app_status'] !== null,
        'my_app_status'      => $j['my_app_status'] !== null ? (string) $j['my_app_status'] : null,
        'is_mine'            => (int) $j['author_id'] === $userId,
        'created_at'         => (string) $j['created_at'],
    ], $st->fetchAll());

    $applications = [];
    if ($jobId > 0) {
        $chk = $pdo->prepare('SELECT author_id FROM job_listings WHERE id = :id LIMIT 1');
        $chk->execute([':id' => $jobId]);
        if ((int) $chk->fetchColumn() === $userId) {
            $aSt = $pdo->prepare(
                'SELECT ja.*, u.username AS applicant_username, u.avatar_path AS applicant_avatar
                 FROM job_applications ja INNER JOIN users u ON u.id = ja.applicant_id
                 WHERE ja.job_id = :jid ORDER BY ja.id DESC LIMIT 60'
            );
            $aSt->execute([':jid' => $jobId]);
            $applications = array_map(static fn (array $a): array => [
                'id'                 => (int) $a['id'],
                'job_id'             => (int) $a['job_id'],
                'applicant_id'       => (int) $a['applicant_id'],
                'applicant_username' => (string) $a['applicant_username'],
                'cover_note'         => (string) $a['cover_note'],
                'portfolio_url'      => $a['portfolio_url'] !== null ? (string) $a['portfolio_url'] : null,
                'cv_path'            => $a['cv_path'] !== null ? (string) $a['cv_path'] : null,
                'cv_name'            => $a['cv_name'] !== null ? (string) $a['cv_name'] : null,
                'status'             => (string) $a['status'],
                'created_at'         => (string) $a['created_at'],
            ], $aSt->fetchAll());
        }
    }

    jsonResponse([
        'success'      => true,
        'jobs'         => $jobs,
        'applications' => $applications,
    ]);
}

function handleCreateJob(PDO $pdo, int $userId, array $input): never
{
    enforceRateLimit($pdo, 'write', (string) $userId, 15, 120);

    $type    = strtolower(trim((string) ($input['listing_type'] ?? 'vacancy')));
    if (!in_array($type, ['vacancy', 'freelance'], true)) $type = 'vacancy';
    $title   = trim((string) ($input['title'] ?? ''));
    $company = trim((string) ($input['company_name'] ?? ''));
    $desc    = trim((string) ($input['description'] ?? ''));
    $budget  = trim((string) ($input['budget_text'] ?? ''));
    $loc     = trim((string) ($input['location_text'] ?? ''));
    $remote  = isset($input['remote_allowed']) ? (!empty($input['remote_allowed']) ? 1 : 0) : 1;

    if (mb_strlen($title, 'UTF-8') < 3 || mb_strlen($title, 'UTF-8') > 140) {
        jsonError('E\'lon sarlavhasi 3-140 belgi bo\'lishi kerak', 422);
    }
    if (mb_strlen($desc, 'UTF-8') < 6 || mb_strlen($desc, 'UTF-8') > 4000) {
        jsonError('Tavsif 6-4000 belgi bo\'lishi kerak', 422);
    }
    if (($bad = findBannedWordInText($pdo, $title . ' ' . $desc . ' ' . $company)) !== null) {
        jsonError("Taqiqlangan so'z topildi ({$bad})", 422);
    }

    $pdo->prepare(
        'INSERT INTO job_listings (author_id, listing_type, title, company_name, description, budget_text, location_text, remote_allowed)
         VALUES (:aid, :lt, :t, :comp, :d, :b, :loc, :rem)'
    )->execute([
        ':aid'  => $userId,
        ':lt'   => $type,
        ':t'    => $title,
        ':comp' => mb_substr($company, 0, 100, 'UTF-8'),
        ':d'    => $desc,
        ':b'    => mb_substr($budget, 0, 100, 'UTF-8'),
        ':loc'  => mb_substr($loc, 0, 120, 'UTF-8'),
        ':rem'  => $remote,
    ]);

    jsonResponse([
        'success' => true,
        'job_id'  => (int) $pdo->lastInsertId(),
        'message' => 'Ish/buyurtma e\'loni joylandi!',
    ], 201);
}

function handleApplyJob(PDO $pdo, int $userId, array $input): never
{
    $jobId        = (int) ($input['job_id'] ?? 0);
    $coverNote    = mb_substr(trim((string) ($input['cover_note'] ?? '')), 0, 600, 'UTF-8');
    $portfolioUrl = trim((string) ($input['portfolio_url'] ?? ''));

    if ($jobId <= 0 || mb_strlen($coverNote, 'UTF-8') < 3) {
        jsonError('job_id va qisqa murojaat matni (kamida 3 belgi) kerak', 422);
    }
    if ($portfolioUrl !== '' && !preg_match('#^https?://#i', $portfolioUrl)) {
        jsonError('Portfolio havolasi http:// yoki https:// bilan boshlanishi kerak', 422);
    }

    $st = $pdo->prepare('SELECT id, author_id, status FROM job_listings WHERE id = :id LIMIT 1');
    $st->execute([':id' => $jobId]);
    $job = $st->fetch();
    if (!$job || $job['status'] !== 'open') {
        jsonError('Vakansiya topilmadi yoki yopilgan', 404);
    }
    $authorId = (int) $job['author_id'];
    if ($authorId === $userId) {
        jsonError('O\'zingizning e\'loningizga ariza bera olmaysiz', 422);
    }

    $chk = $pdo->prepare('SELECT 1 FROM job_applications WHERE job_id = :jid AND applicant_id = :uid LIMIT 1');
    $chk->execute([':jid' => $jobId, ':uid' => $userId]);
    if ($chk->fetchColumn()) {
        jsonError('Siz bu e\'longa allaqachon ariza topshirgansiz', 409);
    }

    $hasCv  = isset($_FILES['cv']) && is_array($_FILES['cv']) && (int) ($_FILES['cv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $cvMeta = $hasCv ? saveUploadedDocument($_FILES['cv']) : null;

    $pdo->prepare(
        'INSERT INTO job_applications (job_id, applicant_id, cover_note, portfolio_url, cv_path, cv_name)
         VALUES (:jid, :uid, :note, :purl, :cvp, :cvn)'
    )->execute([
        ':jid'  => $jobId,
        ':uid'  => $userId,
        ':note' => $coverNote,
        ':purl' => $portfolioUrl !== '' ? mb_substr($portfolioUrl, 0, 300, 'UTF-8') : null,
        ':cvp'  => $cvMeta ? $cvMeta['path'] : null,
        ':cvn'  => $cvMeta ? $cvMeta['name'] : null,
    ]);

    createNotification($pdo, $authorId, $userId, 'system', null);
    jsonResponse(['success' => true, 'message' => 'Arizangiz yuborildi!'], 201);
}

function handleUpdateApplication(PDO $pdo, int $userId, array $input): never
{
    $appId  = (int) ($input['application_id'] ?? 0);
    $status = strtolower(trim((string) ($input['status'] ?? '')));
    if ($appId <= 0 || !in_array($status, ['shortlisted', 'rejected'], true)) {
        jsonError('application_id va holat (shortlisted/rejected) kerak', 422);
    }

    $st = $pdo->prepare(
        'SELECT ja.id, ja.applicant_id, jl.author_id
         FROM job_applications ja INNER JOIN job_listings jl ON jl.id = ja.job_id
         WHERE ja.id = :aid LIMIT 1'
    );
    $st->execute([':aid' => $appId]);
    $row = $st->fetch();
    if (!$row || (int) $row['author_id'] !== $userId) {
        jsonError('Ariza topilmadi', 404);
    }

    $pdo->prepare('UPDATE job_applications SET status = :st WHERE id = :id')
        ->execute([':st' => $status, ':id' => $appId]);
    createNotification($pdo, (int) $row['applicant_id'], $userId, 'system', null);
    jsonResponse(['success' => true, 'message' => 'Ariza holati yangilandi']);
}

function handleCloseJob(PDO $pdo, int $userId, array $input): never
{
    $jobId = (int) ($input['job_id'] ?? 0);
    if ($jobId <= 0) jsonError('job_id kerak', 422);
    $pdo->prepare("UPDATE job_listings SET status = 'closed' WHERE id = :id AND author_id = :aid")
        ->execute([':id' => $jobId, ':aid' => $userId]);
    jsonResponse(['success' => true, 'message' => 'E\'lon yopildi']);
}
