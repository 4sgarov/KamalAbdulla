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
if (!is_array($input) || ($input['action'] ?? '') !== 'save') {
    respond(400, ['error' => 'Naməlum əməliyyat.']);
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
    'map' => ['query' => clean_line($map['query'] ?? '', 500), 'show' => !empty($map['show'])],
    'updated_at' => date('c'),
];

if (!write_json_file(CONTACT_FILE, $data)) {
    respond(500, ['error' => 'Yadda saxlamaq olmadı.']);
}

respond(200, ['contacts' => $data['contacts'], 'map' => $data['map']]);
