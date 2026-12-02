<?php
declare(strict_types=1);

require __DIR__ . '/../app/games.php';

header('Content-Type: application/json; charset=utf-8');
$term = tekst($_GET, 'q');
$bron = tekst($_GET, 'bron') ?: 'wiki';
if (mb_strlen($term) < 2 || mb_strlen($term) > 80 || !in_array($bron, ['wiki', 'steam'], true)) {
    http_response_code(400);
    echo '[]';
    exit;
}

if ($bron === 'steam') {
    $url = 'https://store.steampowered.com/api/storesearch/?' . http_build_query([
        'term' => $term, 'l' => 'english', 'cc' => 'NL',
    ], '', '&', PHP_QUERY_RFC3986);
} else {
    $url = 'https://en.wikipedia.org/w/api.php?' . http_build_query([
        'action' => 'query', 'generator' => 'search', 'gsrsearch' => $term . ' video game',
        'gsrnamespace' => 0, 'gsrlimit' => 20, 'prop' => 'pageimages|pageterms|extracts',
        'pithumbsize' => 240, 'pilicense' => 'any', 'wbptterms' => 'description',
        'exintro' => 1, 'explaintext' => 1, 'exchars' => 900, 'exlimit' => 20,
        'format' => 'json', 'formatversion' => 2,
    ], '', '&', PHP_QUERY_RFC3986);
}

$response = '';
$request = curl_init($url);
curl_setopt_array($request, [
    CURLOPT_CONNECTTIMEOUT => 8,
    CURLOPT_TIMEOUT => 12,
    CURLOPT_USERAGENT => 'GameSpark/1.0 (https://github.com/SkalitzBlacksmith/GameSpark)',
    CURLOPT_FAILONERROR => true,
    CURLOPT_WRITEFUNCTION => static function ($request, string $chunk) use (&$response): int {
        if (strlen($response) + strlen($chunk) > 262144) {
            return 0;
        }
        $response .= $chunk;
        return strlen($chunk);
    },
]);
$data = curl_exec($request) ? json_decode($response, true) : null;
if (!is_array($data) || isset($data['error']) || ($bron === 'steam' && !is_array($data['items'] ?? null))) {
    http_response_code(502);
    echo '[]';
    exit;
}

$games = [];
if ($bron === 'steam') {
    foreach ($data['items'] as $item) {
        if (($item['type'] ?? '') !== 'app' || !is_string($item['name'] ?? null)
            || preg_match('/\b(?:soundtrack|artbook|demo)$/iu', $item['name'])) {
            continue;
        }
        $id = (int) ($item['id'] ?? 0);
        $games[] = [
            'naam' => $item['name'], 'platform' => 'PC', 'omschrijving' => '',
            'afbeelding' => $id > 0 ? "https://shared.fastly.steamstatic.com/store_item_assets/steam/apps/$id/library_600x900.jpg" : afbeeldingUrl((string) ($item['tiny_image'] ?? '')),
            'miniatuur' => afbeeldingUrl((string) ($item['tiny_image'] ?? '')),
        ];
    }
} else {
    $pages = $data['query']['pages'] ?? [];
    usort($pages, static fn(array $a, array $b): int => ($a['index'] ?? 0) <=> ($b['index'] ?? 0));
    $normaliseer = static fn(string $tekst): string => trim(preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($tekst)) ?? '');
    $zoekwoorden = array_filter(explode(' ', $normaliseer($term)));
    foreach ($pages as $page) {
        $titel = $normaliseer($page['title']);
        foreach ($zoekwoorden as $woord) {
            if (!str_contains($titel, $woord)) {
                continue 2;
            }
        }
        $omschrijving = $page['terms']['description'][0] ?? '';
        if (!preg_match('/\b(?:video game|(?:role-playing|adventure|puzzle|platform|action|strategy) game)\b/i', $omschrijving)
            || preg_match('/\b(?:series|franchise|designer|developer|list)\b/i', $omschrijving)) {
            continue;
        }
        $platforms = [];
        foreach (['PC' => 'Microsoft Windows|Windows PC', 'PlayStation' => 'PlayStation', 'Xbox' => 'Xbox', 'Switch' => 'Nintendo Switch'] as $platform => $pattern) {
            if (preg_match('/\b(?:' . $pattern . ')\b/i', $page['extract'] ?? '')) {
                $platforms[] = $platform;
            }
        }
        preg_match('/^([12][0-9]{3})\b/', $omschrijving, $jaar);
        $afbeelding = afbeeldingUrl($page['thumbnail']['source'] ?? '');
        $games[] = [
            'naam' => preg_replace('/ \((?:[0-9]{4} )?video game\)$/i', '', $page['title']),
            'jaar' => $jaar[1] ?? '', 'platform' => count($platforms) === 1 ? $platforms[0] : '',
            'platforms' => $platforms, 'omschrijving' => $omschrijving,
            'afbeelding' => $afbeelding, 'miniatuur' => $afbeelding,
        ];
    }
}
usort($games, static fn(array $a, array $b): int =>
    (int) (mb_strtolower($b['naam']) === mb_strtolower($term))
    <=> (int) (mb_strtolower($a['naam']) === mb_strtolower($term))
);
echo json_encode(array_slice($games, 0, 15), JSON_INVALID_UTF8_SUBSTITUTE);
