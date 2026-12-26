<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * AI yordamchi vositalar va Stikerlar API (v7.0)
 * GET  /api/ai_tools.php?action=stickers
 * POST /api/ai_tools.php?action=translate
 * POST /api/ai_tools.php?action=summarize
 */
$method = requireMethod('GET', 'POST');

try {
    $pdo = getDB();

    if ($method === 'GET') {
        jsonResponse([
            'success'  => true,
            'stickers' => getStickerCatalog(),
        ]);
    }

    $user  = getAuthUser(true);
    enforceFeatureEnabled($pdo, 'ai_tools_enabled');
    enforceRateLimit($pdo, 'ai_tools', (string) $user['id'], 30, 60);

    $input  = getRequestData();
    $action = strtolower(trim((string) ($_GET['action'] ?? $input['action'] ?? 'translate')));

    if ($action === 'translate') {
        handleTranslateText($input);
    } elseif ($action === 'summarize') {
        handleSummarizePostOrText($pdo, $user, $input);
    } else {
        jsonError('Noma\'lum action', 400);
    }
} catch (PDOException $e) {
    error_log('AI Tools PDO error: ' . $e->getMessage());
    jsonError('Server xatoligi yuz berdi', 500);
}

function callGeminiIfConfigured(string $prompt): ?string
{
    if (GEMINI_API_KEY === '' || !function_exists('curl_init')) {
        return null;
    }

    $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key='
        . rawurlencode(GEMINI_API_KEY);

    $payload = [
        'contents' => [
            ['parts' => [['text' => $prompt]]],
        ],
        'generationConfig' => [
            'temperature'     => 0.2,
            'maxOutputTokens' => 450,
        ],
    ];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
    ]);
    $raw  = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || !is_string($raw)) {
        return null;
    }
    $data = json_decode($raw, true);
    $txt  = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
    return is_string($txt) && trim($txt) !== '' ? trim($txt) : null;
}

function handleTranslateText(array $input): never
{
    $langNames = [
        'uz' => "O'zbekcha",
        'ru' => 'Ruscha',
        'en' => 'Inglizcha',
        'tr' => 'Turkcha',
        'kk' => 'Qozoqcha',
        'ky' => "Qirg'izcha",
        'tg' => 'Tojikcha',
        'az' => 'Ozarbayjoncha',
        'de' => 'Nemischa',
        'fr' => 'Fransuzcha',
        'es' => 'Ispancha',
        'ar' => 'Arabcha',
        'ko' => 'Koreyscha',
    ];
    $text       = trim((string) ($input['text'] ?? ''));
    $targetLang = strtolower(trim((string) ($input['target_lang'] ?? 'uz')));
    if (!isset($langNames[$targetLang])) {
        $targetLang = 'uz';
    }
    if ($text === '' || mb_strlen($text, 'UTF-8') > 2000) {
        jsonError('Tarjima uchun 1-2000 belgili matn kerak', 422);
    }

    $aiRes = callGeminiIfConfigured(
        "Quyidagi ijtimoiy tarmoq postini faqat {$langNames[$targetLang]} tiliga tabiiy va aniq tarjima qiling. @mention va #hashtag larni o'zgartirmang:\n\n" . $text
    );

    if ($aiRes !== null) {
        jsonResponse([
            'success'         => true,
            'target_lang'     => $targetLang,
            'translated_text' => $aiRes,
            'provider'        => 'gemini',
        ]);
    }

    jsonResponse([
        'success'         => true,
        'target_lang'     => $targetLang,
        'translated_text' => localSmartTranslate($text, $targetLang),
        'provider'        => 'local',
    ]);
}

function handleSummarizePostOrText(PDO $pdo, array $user, array $input): never
{
    $postId = (int) ($input['post_id'] ?? 0);
    $text   = trim((string) ($input['text'] ?? ''));
    $extras = [];

    if ($postId > 0) {
        $p = fetchPostById($pdo, $postId, (int) $user['id']);
        if (!$p) {
            jsonError('Post topilmadi', 404);
        }
        if (isBlockedBetween($pdo, (int) $user['id'], (int) $p['user_id'])) {
            jsonError('Ruxsat berilmagan', 403);
        }
        if (!hasPaidPostAccess($pdo, $postId, (int) $p['user_id'], (int) ($p['price_uzs'] ?? 0), (int) $user['id'])) {
            jsonError('Pullik postni xulosa qilish uchun avval postni oching', 402);
        }
        $text = trim((string) $p['content']);
        foreach (($p['context_notes'] ?? []) as $n) {
            $extras[] = 'Subtext: ' . (string) $n['note_text'];
        }
        $cStmt = $pdo->prepare(
            'SELECT u.username, c.content
             FROM comments c
             INNER JOIN users u ON u.id = c.user_id
             WHERE c.post_id = :pid AND u.is_banned = 0 AND c.content <> ""
             ORDER BY c.id DESC LIMIT 12'
        );
        $cStmt->execute([':pid' => $postId]);
        foreach ($cStmt->fetchAll() as $cr) {
            $extras[] = '@' . $cr['username'] . ': ' . mb_substr((string) $cr['content'], 0, 140, 'UTF-8');
        }
    }

    if ($text === '' && empty($extras)) {
        jsonError('Xulosa chiqarish uchun matn yoki post_id kerak', 422);
    }

    $bundle = $text . (empty($extras) ? '' : "\n\nMuhokama va Subtext:\n" . implode("\n", $extras));
    $aiRes  = callGeminiIfConfigured(
        "Quyidagi post va muhokamadan o'zbek tilida juda qisqa, 2-3 ta asosiy fikrdan iborat TL;DR xulosa chiqaring:\n\n" . $bundle
    );

    if ($aiRes !== null) {
        jsonResponse([
            'success'  => true,
            'summary'  => $aiRes,
            'provider' => 'gemini',
        ]);
    }

    jsonResponse([
        'success'  => true,
        'summary'  => localSummarize($text, $extras),
        'provider' => 'local',
    ]);
}

function localSmartTranslate(string $text, string $targetLang): string
{
    $phraseMap = [
        'uz' => [
            'hello' => 'salom', 'world' => 'dunyo', 'welcome' => 'xush kelibsiz', 'today' => 'bugun',
            'friends' => "do'stlar", 'share' => 'ulashish', 'good morning' => 'xayrli tong',
            'thank you' => 'rahmat', 'breaking' => 'tezkor xabar', 'new' => 'yangi',
            'привет' => 'salom', 'мир' => 'dunyo', 'сегодня' => 'bugun', 'спасибо' => 'rahmat',
            'друзья' => "do'stlar", 'новости' => 'yangiliklar', 'вопрос' => 'savol',
        ],
        'en' => [
            'salom' => 'hello', 'dunyo' => 'world', 'bugun' => 'today', 'rahmat' => 'thank you',
            'yangi' => 'new', "do'stlar" => 'friends', 'yangilik' => 'news', 'savol' => 'question',
            'yaxshi' => 'good', 'juda' => 'very', 'qoralama' => 'draft', 'post' => 'post',
            'xabar' => 'message', 'klub' => 'club', 'xona' => 'room', 'izoh' => 'comment',
            'привет' => 'hello', 'мир' => 'world', 'сегодня' => 'today', 'спасибо' => 'thank you',
        ],
        'ru' => [
            'salom' => 'привет', 'dunyo' => 'мир', 'bugun' => 'сегодня', 'rahmat' => 'спасибо',
            'yangi' => 'новый', "do'stlar" => 'друзья', 'yangilik' => 'новость', 'savol' => 'вопрос',
            'yaxshi' => 'хорошо', 'xabar' => 'сообщение', 'izoh' => 'комментарий',
            'hello' => 'привет', 'world' => 'мир', 'today' => 'сегодня', 'thank you' => 'спасибо',
        ],
        'tr' => [
            'salom' => 'merhaba', 'hello' => 'merhaba', 'dunyo' => 'dünya', 'world' => 'dünya',
            'bugun' => 'bugün', 'today' => 'bugün', 'rahmat' => 'teşekkürler', 'thank you' => 'teşekkürler',
            'yangi' => 'yeni', "do'stlar" => 'arkadaşlar', 'yaxshi' => 'iyi', 'xabar' => 'mesaj',
        ],
        'kk' => [
            'salom' => 'сәлем', 'hello' => 'сәлем', 'dunyo' => 'әлем', 'world' => 'әлем',
            'bugun' => 'бүгін', 'today' => 'бүгін', 'rahmat' => 'рақмет', 'thank you' => 'рақмет',
            'yangi' => 'жаңа', "do'stlar" => 'достар', 'yaxshi' => 'жақсы', 'xabar' => 'хабарлама',
        ],
        'ky' => [
            'salom' => 'салам', 'hello' => 'салам', 'dunyo' => 'дүйнө', 'world' => 'дүйнө',
            'bugun' => 'бүгүн', 'today' => 'бүгүн', 'rahmat' => 'рахмат', 'thank you' => 'рахмат',
            'yangi' => 'жаңы', "do'stlar" => 'достор', 'yaxshi' => 'жакшы', 'xabar' => 'билдирүү',
        ],
        'tg' => [
            'salom' => 'салом', 'hello' => 'салом', 'dunyo' => 'ҷаҳон', 'world' => 'ҷаҳон',
            'bugun' => 'имрӯз', 'today' => 'имрӯз', 'rahmat' => 'ташаккур', 'thank you' => 'ташаккур',
            'yangi' => 'нав', "do'stlar" => 'дӯстон', 'yaxshi' => 'хуб', 'xabar' => 'паём',
        ],
        'az' => [
            'salom' => 'salam', 'hello' => 'salam', 'dunyo' => 'dünya', 'world' => 'dünya',
            'bugun' => 'bu gün', 'today' => 'bu gün', 'rahmat' => 'təşəkkürlər', 'thank you' => 'təşəkkürlər',
            'yangi' => 'yeni', "do'stlar" => 'dostlar', 'yaxshi' => 'yaxşı', 'xabar' => 'mesaj',
        ],
        'de' => [
            'salom' => 'hallo', 'hello' => 'hallo', 'dunyo' => 'welt', 'world' => 'welt',
            'bugun' => 'heute', 'today' => 'heute', 'rahmat' => 'danke', 'thank you' => 'danke',
            'yangi' => 'neu', "do'stlar" => 'freunde', 'yaxshi' => 'gut', 'xabar' => 'nachricht',
        ],
        'fr' => [
            'salom' => 'bonjour', 'hello' => 'bonjour', 'dunyo' => 'monde', 'world' => 'monde',
            'bugun' => "aujourd'hui", 'today' => "aujourd'hui", 'rahmat' => 'merci', 'thank you' => 'merci',
            'yangi' => 'nouveau', "do'stlar" => 'amis', 'yaxshi' => 'bien', 'xabar' => 'message',
        ],
        'es' => [
            'salom' => 'hola', 'hello' => 'hola', 'dunyo' => 'mundo', 'world' => 'mundo',
            'bugun' => 'hoy', 'today' => 'hoy', 'rahmat' => 'gracias', 'thank you' => 'gracias',
            'yangi' => 'nuevo', "do'stlar" => 'amigos', 'yaxshi' => 'bueno', 'xabar' => 'mensaje',
        ],
        'ar' => [
            'salom' => 'مرحبا', 'hello' => 'مرحبا', 'dunyo' => 'العالم', 'world' => 'العالم',
            'bugun' => 'اليوم', 'today' => 'اليوم', 'rahmat' => 'شكرا', 'thank you' => 'شكرا',
            'yangi' => 'جديد', "do'stlar" => 'أصدقاء', 'yaxshi' => 'جيد', 'xabar' => 'رسالة',
        ],
        'ko' => [
            'salom' => '안녕하세요', 'hello' => '안녕하세요', 'dunyo' => '세계', 'world' => '세계',
            'bugun' => '오늘', 'today' => '오늘', 'rahmat' => '감사합니다', 'thank you' => '감사합니다',
            'yangi' => '새로운', "do'stlar" => '친구들', 'yaxshi' => '좋아요', 'xabar' => '메시지',
        ],
    ];

    $out = $text;
    foreach (($phraseMap[$targetLang] ?? []) as $src => $dst) {
        $escaped = preg_quote($src, '/');
        $out = preg_replace('/(?<!\S)' . $escaped . '(?=\s|$|[.,!?])/iu', $dst, (string) $out);
    }

    // Kirill -> Lotin agar uz bo'lsa va matnda kirill ko'p bo'lsa
    if ($targetLang === 'uz' && preg_match('/[А-Яа-яЁёЎўҚқҒғҲҳ]/u', (string) $out)) {
        $cyrToLat = [
            'А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Е'=>'Ye','Ё'=>'Yo','Ж'=>'J','З'=>'Z','И'=>'I',
            'Й'=>'Y','К'=>'K','Л'=>'L','М'=>'M','Н'=>'N','О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T',
            'У'=>'U','Ф'=>'F','Х'=>'X','Ц'=>'Ts','Ч'=>'Ch','Ш'=>'Sh','Щ'=>'Sh','Ъ'=>'\'','Ы'=>'I','Ь'=>'',
            'Э'=>'E','Ю'=>'Yu','Я'=>'Ya','Ў'=>'O\'','Қ'=>'Q','Ғ'=>'G\'','Ҳ'=>'H',
            'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'j','з'=>'z','и'=>'i',
            'й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t',
            'у'=>'u','ф'=>'f','х'=>'x','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'sh','ъ'=>'\'','ы'=>'i','ь'=>'',
            'э'=>'e','ю'=>'yu','я'=>'ya','ў'=>'o\'','қ'=>'q','ғ'=>'g\'','ҳ'=>'h',
        ];
        $out = strtr((string) $out, $cyrToLat);
    }

    $tagMap = [
        'uz' => "O'zbekcha", 'ru' => 'RU', 'en' => 'EN',
        'tr' => 'TR', 'kk' => 'KK', 'ky' => 'KY', 'tg' => 'TG',
        'az' => 'AZ', 'de' => 'DE', 'fr' => 'FR', 'es' => 'ES',
        'ar' => 'AR', 'ko' => 'KO',
    ];
    $tag = $tagMap[$targetLang] ?? strtoupper($targetLang);
    return "[{$tag} • lokal tarjima] " . trim((string) $out);
}

function localSummarize(string $text, array $extras): string
{
    $clean = trim(str_replace('||', '', $text));
    $parts = preg_split('/(?<=[.!?])\s+|\n+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $lead  = !empty($parts)
        ? mb_substr($parts[0], 0, 140, 'UTF-8')
        : mb_substr($clean, 0, 140, 'UTF-8');

    preg_match_all('/#([a-zA-Z0-9_\p{L}]+)/u', $clean, $tags);
    $tagLine = !empty($tags[0]) ? 'Mavzular: ' . implode(', ', array_slice(array_unique($tags[0]), 0, 4)) : '';

    $lines = ['• Asosiy fikr: ' . ($lead !== '' ? $lead : '[Media post]')];
    if ($tagLine !== '') {
        $lines[] = '• ' . $tagLine;
    }
    if (!empty($extras)) {
        $lines[] = '• Muhokama/Subtext (' . count($extras) . ' ta qayd): ' . mb_substr($extras[0], 0, 120, 'UTF-8');
    }

    return implode("\n", $lines);
}
