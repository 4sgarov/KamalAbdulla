<?php
/**
 * Admin üçün Əlaqə API-si (giriş admin-auth.php ilə yoxlanılır).
 * POST JSON {"action": "save", "contacts": [...], "map": {"query": "...", "show": true}}
 * Linklər saytda növə görə qurulur (mailto:, wa.me və s.) — burada yalnız mətn saxlanılır.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/admin-auth.php';

check_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    respond(405, ['error' => 'Bu əməliyyat dəstəklənmir.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
$action = is_array($input) ? (string)($input['action'] ?? '') : '';
if (!in_array($action, ['save', 'resolve_map'], true)) {
    respond(400, ['error' => 'Naməlum əməliyyat.']);
}

const SHORT_MAP_LINK_RE = '#^https?://(maps\.app\.goo\.gl|goo\.gl/maps|g\.co/kgs)/#i';

/** Yapışdırılan mətndən linki çıxarır: iframe kodu, "Ad + link" mətni və ya sadə link */
function extract_map_input(string $text): string
{
    if (preg_match('#src=["\']([^"\']+)["\']#i', $text, $m)) return str_replace('&amp;', '&', $m[1]);
    if (preg_match('#https?://[^\s"\'<>]+#i', $text, $m)) return $m[0];
    return $text;
}

/** Bir addımlıq yönləndirmə: Location başlığını qaytarır (yoxdursa boş) */
function redirect_target(string $url): string
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADER => true,
            CURLOPT_NOBODY => false,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; KamalAbdullaSite/1.0)',
            CURLOPT_RANGE => '0-2048',
        ]);
        curl_exec($ch);
        $location = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        curl_close($ch);
        return $location;
    }
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'follow_location' => 0, 'timeout' => 8, 'ignore_errors' => true]]);
    $headers = @get_headers($url, true, $ctx) ?: [];
    $loc = $headers['Location'] ?? $headers['location'] ?? '';
    return is_array($loc) ? (string)end($loc) : (string)$loc;
}

/** maps.app.goo.gl kimi qısa linki tam Google Maps linkinə çevirir (alınmasa boş qaytarır) */
function resolve_short_map_link(string $url): string
{
    for ($i = 0; $i < 6; $i++) {
        $next = redirect_target($url);
        if ($next === '') break;
        $host = strtolower((string)parse_url($next, PHP_URL_HOST));
        if ($host === 'consent.google.com') {   /* Avropa serverlərində razılıq səhifəsi */
            parse_str((string)parse_url($next, PHP_URL_QUERY), $qs);
            $next = (string)($qs['continue'] ?? '');
            if ($next === '') break;
        }
        $url = $next;
        if (!preg_match(SHORT_MAP_LINK_RE, $url)) break;
    }
    $host = strtolower((string)parse_url($url, PHP_URL_HOST));
    $path = (string)parse_url($url, PHP_URL_PATH);
    $isGoogleMaps = preg_match('#^maps\.google\.[a-z.]+$#', $host)
        || (preg_match('#(^|\.)google\.[a-z.]+$#', $host) && str_contains($path, '/maps'));
    return $isGoogleMaps ? $url : '';
}

/** Xəritə sahəsinə yazılanı saxlanacaq formaya salır: qısa link açılır, qalanı olduğu kimi */
function normalize_map_query(string $query): string
{
    $input = extract_map_input($query);
    if (preg_match(SHORT_MAP_LINK_RE, $input)) {
        $resolved = resolve_short_map_link($input);
        if ($resolved === '') respond(422, ['error' => 'Bu linki açmaq olmadı. Bir az sonra yenidən cəhd edin və ya ünvanı yazın.']);
        return mb_substr($resolved, 0, 1500);
    }
    return $query;
}

if ($action === 'resolve_map') {
    $query = clean_line_raw($input['query'] ?? '', 2000);
    respond(200, ['query' => normalize_map_query($query)]);
}

function clean_line_raw($value, int $max): string
{
    return mb_substr(trim(is_string($value) ? $value : ''), 0, $max);
}

function clean_line($value, int $max): string
{
    $s = is_string($value) ? $value : '';
    $s = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? '');
    return mb_substr($s, 0, $max);
}

$contacts = [];
foreach (array_slice(is_array($input['contacts'] ?? null) ? $input['contacts'] : [], 0, 30) as $c) {
    $id = clean_line($c['id'] ?? '', 60);
    $type = clean_line($c['type'] ?? '', 20);
    $value = clean_line($c['value'] ?? '', 200);
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) respond(422, ['error' => 'Əlaqə ID-si yanlışdır.']);
    if (!in_array($type, CONTACT_TYPES, true)) respond(422, ['error' => 'Naməlum əlaqə növü.']);
    if ($value === '') respond(422, ['error' => 'Əlaqənin dəyəri boş ola bilməz.']);
    $contacts[] = ['id' => $id, 'type' => $type, 'value' => $value, 'label' => clean_line($c['label'] ?? '', 40)];
}

$map = is_array($input['map'] ?? null) ? $input['map'] : [];
$data = [
    'contacts' => $contacts,
    'map' => ['query' => normalize_map_query(clean_line_raw($map['query'] ?? '', 2000)), 'show' => !empty($map['show'])],
    'updated_at' => date('c'),
];

if (!write_json_file(CONTACT_FILE, $data)) {
    respond(500, ['error' => 'Yadda saxlamaq olmadı.']);
}

respond(200, ['contacts' => $data['contacts'], 'map' => $data['map']]);
