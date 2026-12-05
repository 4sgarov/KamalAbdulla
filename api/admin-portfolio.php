<?php
/**
 * Admin üçün Portfolio API-si (giriş admin-auth.php ilə yoxlanılır).
 *
 * POST multipart, action=upload, image=<fayl> → şəkli uploads/portfolio/-a yazır: {"img": "uploads/portfolio/....jpg"}
 * POST JSON {"action": "save", "categories": [...], "items": [...]} → bütün portfolionu yadda saxlayır
 *
 * Şəkillər təsadüfi adla və serverin özü təyin etdiyi uzantı ilə yazılır; yalnız
 * JPEG, PNG və WebP qəbul olunur. Heç bir layihədə istifadə olunmayan köhnə
 * şəkillər (1 saatdan köhnə) yadda saxlayanda silinir.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/admin-auth.php';

check_admin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    respond(405, ['error' => 'Bu əməliyyat dəstəklənmir.']);
}

const MAX_UPLOAD_BYTES = 15 * 1024 * 1024;
const IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
const UPLOAD_NAME_RE = '/^[a-f0-9]{24}\.(jpg|png|webp)$/';

/* ---------- Şəkil yükləmə ---------- */
if (($_POST['action'] ?? '') === 'upload' || isset($_FILES['image'])) {
    $file = $_FILES['image'] ?? null;
    $error = is_array($file) ? (int)$file['error'] : UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        respond(413, ['error' => 'Şəkil çox böyükdür.']);
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        respond(400, ['error' => 'Şəkil yüklənmədi. Yenidən cəhd edin.']);
    }
    if ($file['size'] > MAX_UPLOAD_BYTES) {
        respond(413, ['error' => 'Şəkil çox böyükdür (ən çox 15 MB).']);
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || !isset(IMAGE_TYPES[$info[2]])) {
        respond(415, ['error' => 'Yalnız JPG, PNG və ya WebP şəkil yükləmək olar.']);
    }
    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        respond(500, ['error' => 'Şəkil qovluğu yaradılmadı.']);
    }
    $name = bin2hex(random_bytes(12)) . '.' . IMAGE_TYPES[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        respond(500, ['error' => 'Şəkli yadda saxlamaq olmadı.']);
    }
    @chmod(UPLOAD_DIR . '/' . $name, 0644);
    respond(200, ['img' => UPLOAD_URL . $name]);
}

/* ---------- Portfolionu yadda saxlama ---------- */
$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input) || ($input['action'] ?? '') !== 'save') {
    respond(400, ['error' => 'Naməlum əməliyyat.']);
}

function clean_text($value, int $max): string
{
    $s = trim(is_string($value) ? $value : '');
    return mb_substr($s, 0, $max);
}

/** Şəkil yolu: ya saytdakı assets/ faylı, ya da yüklənmiş və həqiqətən mövcud olan şəkil */
function valid_img(string $img): bool
{
    if (preg_match('#^assets/[A-Za-z0-9._-]+\.(svg|jpe?g|png|webp)$#', $img)) return true;
    if (str_starts_with($img, UPLOAD_URL)) {
        $name = substr($img, strlen(UPLOAD_URL));
        return preg_match(UPLOAD_NAME_RE, $name) === 1 && is_file(UPLOAD_DIR . '/' . $name);
    }
    return false;
}

$categories = [];
foreach (array_slice(is_array($input['categories'] ?? null) ? $input['categories'] : [], 0, 50) as $c) {
    $id = clean_text($c['id'] ?? '', 60);
    $label = clean_text($c['label'] ?? '', 60);
    if ($id === '' || $label === '') continue;
    $categories[] = ['id' => $id, 'label' => $label];
}

$items = [];
foreach (array_slice(is_array($input['items'] ?? null) ? $input['items'] : [], 0, 500) as $it) {
    $id = clean_text($it['id'] ?? '', 60);
    $img = clean_text($it['img'] ?? '', 200);
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) respond(422, ['error' => 'Layihə ID-si yanlışdır.']);
    if (!valid_img($img)) respond(422, ['error' => 'Layihənin şəkli tapılmadı. Şəkli yenidən seçin.']);
    $items[] = [
        'id' => $id,
        'title' => clean_text($it['title'] ?? '', 120),
        'category' => clean_text($it['category'] ?? '', 60),
        'img' => $img,
    ];
}

$data = ['categories' => $categories, 'items' => $items, 'updated_at' => date('c')];
if (!write_json_file(PORTFOLIO_FILE, $data)) {
    respond(500, ['error' => 'Portfolionu yadda saxlamaq olmadı.']);
}

/* İstifadə olunmayan köhnə şəkilləri sil (yeni yüklənib hələ yadda saxlanmayanlara toxunmur) */
$used = [];
foreach ($items as $it) {
    if (str_starts_with($it['img'], UPLOAD_URL)) $used[substr($it['img'], strlen(UPLOAD_URL))] = true;
}
foreach (is_dir(UPLOAD_DIR) ? (scandir(UPLOAD_DIR) ?: []) : [] as $name) {
    $path = UPLOAD_DIR . '/' . $name;
    if (preg_match(UPLOAD_NAME_RE, $name) && !isset($used[$name]) && filemtime($path) < time() - 3600) {
        @unlink($path);
    }
}

respond(200, ['categories' => $categories, 'items' => $items]);
