<?php
/**
 * Admin üçün rezervasiya API-si. Hər sorğuda X-Admin-User və X-Admin-Password
 * başlıqları serverdə yoxlanılır (PBKDF2 hash ilə). Şifrə admin paneldən
 * dəyişdirilibsə hash data/admin-auth.php-dədir, yoxdursa admin-config.php-dən.
 *
 * GET              → bütün rezervasiyalar və ayarlar: {"bookings": [...], "settings": {...}}
 * POST (JSON)      → {"action": "login"}                      — yalnız girişi yoxlayır
 *                    {"action": "approve"|"reject"|"pending"|"delete", "id": "..."}
 *                    {"action": "change_password", "new_password": "..."}
 *                    {"action": "set_price", "price_per_hour": 25}
 *                    {"action": "set_chewick", "env", "username", "password", "api_key"} — boş şifrə/açar köhnəsini saxlayır
 *                    {"action": "test_chewick"}               — Chewick-ə giriş yoxlanılır
 *                    {"action": "disable_chewick"}            — onlayn ödəniş söndürülür
 *                    {"action": "set_whatsapp", "enabled", "api_url", "instance_id", "token", "template"}
 *                    {"action": "test_whatsapp", "phone": "994501234567"} — şablonla nümunə mesaj
 *                    {"action": "resend_whatsapp", "id": "..."} — rezervasiyaya mesajı yenidən göndərir
 *
 * Təsdiqlənən rezervasiya həmin gün saat aralığını tutur — saytda "Dolu" görünür.
 * Aralığı başqa təsdiqlənmiş rezervasiya ilə üst-üstə düşəni təsdiqləmək olmaz (409).
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/admin-auth.php';

check_admin();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $fh = open_store(false);
    $bookings = read_store($fh);
    close_store($fh);
    usort($bookings, fn($a, $b) => strcmp(($b['date'] ?? '') . ($b['time'] ?? ''), ($a['date'] ?? '') . ($a['time'] ?? '')));
    respond(200, ['bookings' => $bookings, 'settings' => admin_settings()]);
}

if ($method !== 'POST') {
    respond(405, ['error' => 'Bu əməliyyat dəstəklənmir.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
$action = (string)($input['action'] ?? '');
$id = (string)($input['id'] ?? '');

if ($action === 'login') {
    respond(200, ['ok' => true]);
}

if ($action === 'change_password') {
    $new = (string)($input['new_password'] ?? '');
    if (mb_strlen($new) < 8) {
        respond(422, ['error' => 'Yeni şifrə ən azı 8 simvol olmalıdır.']);
    }
    $salt = bin2hex(random_bytes(16));
    $iterations = 200000;
    $saved = write_json_file(AUTH_FILE, [
        'salt' => $salt,
        'iterations' => $iterations,
        'hash' => hash_pbkdf2('sha256', $new, $salt, $iterations),
        'updated_at' => date('c'),
    ]);
    if (!$saved) respond(500, ['error' => 'Şifrəni yadda saxlamaq olmadı.']);
    respond(200, ['ok' => true]);
}

if ($action === 'set_price') {
    $price = $input['price_per_hour'] ?? null;
    if (!is_numeric($price) || (int)$price < 0 || (int)$price > 100000 || (int)$price != $price) {
        respond(422, ['error' => 'Qiyməti tam ədəd kimi yazın (AZN).']);
    }
    $settings = get_settings();
    $settings['price_per_hour'] = (int)$price;
    if (!save_settings($settings)) respond(500, ['error' => 'Ayarları yadda saxlamaq olmadı.']);
    respond(200, ['ok' => true, 'settings' => admin_settings()]);
}

if ($action === 'set_chewick') {
    $settings = get_settings();
    $env = (string)($input['env'] ?? 'prod');
    $username = trim((string)($input['username'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $apiKey = trim((string)($input['api_key'] ?? ''));
    if (!isset(CHEWICK_HOSTS[$env])) respond(422, ['error' => 'Mühiti seçin.']);
    if ($username === '' || mb_strlen($username) > 200) respond(422, ['error' => 'İstifadəçi adını yazın.']);
    if (mb_strlen($password) > 200 || mb_strlen($apiKey) > 500) respond(422, ['error' => 'Məlumat çox uzundur.']);
    $settings['chewick_env'] = $env;
    $settings['chewick_username'] = $username;
    if ($password !== '') $settings['chewick_password'] = $password;
    if ($apiKey !== '') $settings['chewick_api_key'] = $apiKey;
    if ($settings['chewick_password'] === '' || $settings['chewick_api_key'] === '') {
        respond(422, ['error' => 'Şifrə və API açarını yazın.']);
    }
    if ($settings['chewick_callback_secret'] === '') $settings['chewick_callback_secret'] = bin2hex(random_bytes(24));
    /* Əvvəlcə girişi yoxlayırıq — səhv məlumat saxlanılsa, bütün rezervasiyalar ödəniş xətası verərdi */
    @unlink(CHEWICK_TOKEN_FILE);
    $error = null;
    if (chewick_login($settings, $error) === null) respond(422, ['error' => $error . ' Məlumatlar yadda saxlanılmadı.']);
    if (!save_settings($settings)) respond(500, ['error' => 'Ayarları yadda saxlamaq olmadı.']);
    respond(200, ['ok' => true, 'login_ok' => true, 'settings' => admin_settings()]);
}

if ($action === 'test_chewick') {
    $settings = get_settings();
    if (!chewick_configured($settings)) respond(422, ['error' => 'Chewick qoşulmayıb.']);
    $error = null;
    if (chewick_login($settings, $error) === null) respond(502, ['error' => $error]);
    respond(200, ['ok' => true]);
}

if ($action === 'disable_chewick') {
    $settings = get_settings();
    $settings['chewick_password'] = '';
    $settings['chewick_api_key'] = '';
    if (!save_settings($settings)) respond(500, ['error' => 'Ayarları yadda saxlamaq olmadı.']);
    @unlink(CHEWICK_TOKEN_FILE);
    respond(200, ['ok' => true, 'settings' => admin_settings()]);
}

if ($action === 'set_whatsapp') {
    $settings = get_settings();
    $apiUrl = rtrim(trim((string)($input['api_url'] ?? '')), '/');
    $instance = trim((string)($input['instance_id'] ?? ''));
    $token = trim((string)($input['token'] ?? ''));
    $template = str_replace("\r\n", "\n", (string)($input['template'] ?? ''));
    if ($apiUrl === '') $apiUrl = 'https://api.green-api.com';
    if (!preg_match('#^https://[a-z0-9.-]+$#i', $apiUrl)) respond(422, ['error' => 'API ünvanı https://... formatında olmalıdır.']);
    if ($instance !== '' && !preg_match('/^\d{4,20}$/', $instance)) respond(422, ['error' => 'idInstance yalnız rəqəmlərdən ibarətdir.']);
    if (mb_strlen($token) > 200) respond(422, ['error' => 'Token çox uzundur.']);
    if (trim($template) === '' || mb_strlen($template) > 4000) respond(422, ['error' => 'Mesaj mətnini yazın (ən çox 4000 simvol).']);
    $settings['wa_api_url'] = $apiUrl;
    $settings['wa_instance_id'] = $instance;
    if ($token !== '') $settings['wa_token'] = $token;
    if ($instance === '') $settings['wa_token'] = '';
    $settings['wa_template'] = $template;
    $settings['wa_enabled'] = !empty($input['enabled']) && whatsapp_configured($settings);
    if (!save_settings($settings)) respond(500, ['error' => 'Ayarları yadda saxlamaq olmadı.']);
    respond(200, ['ok' => true, 'settings' => admin_settings()]);
}

if ($action === 'test_whatsapp') {
    $settings = get_settings();
    $digits = preg_replace('/\D+/', '', (string)($input['phone'] ?? '')) ?? '';
    if (strlen($digits) < 8 || strlen($digits) > 15) respond(422, ['error' => 'Nömrəni ölkə kodu ilə yazın, məs. 994501234567.']);
    $sample = [
        'first_name' => 'Test', 'last_name' => 'Müştəri', 'date' => date('Y-m-d', strtotime('+1 day')),
        'time' => '12:00', 'end' => '14:00', 'total' => $settings['price_per_hour'] * 2,
    ];
    $error = null;
    if (!whatsapp_send($settings, $digits, whatsapp_message($settings['wa_template'], $sample), $error)) respond(502, ['error' => $error]);
    respond(200, ['ok' => true]);
}

if ($action === 'resend_whatsapp') {
    $fh = open_store(true);
    $bookings = read_store($fh);
    foreach ($bookings as $i => $b) {
        if (($b['id'] ?? '') !== $id) continue;
        whatsapp_notify_booking($bookings[$i], true);
        write_store($fh, $bookings);
        close_store($fh);
        if (!empty($bookings[$i]['whatsapp_error'])) respond(502, ['error' => $bookings[$i]['whatsapp_error']]);
        respond(200, ['ok' => true]);
    }
    close_store($fh);
    respond(404, ['error' => 'Rezervasiya tapılmadı.']);
}

$statuses = ['approve' => 'approved', 'reject' => 'rejected', 'pending' => 'pending'];
if (!isset($statuses[$action]) && $action !== 'delete') {
    respond(400, ['error' => 'Naməlum əməliyyat.']);
}

$fh = open_store(true);
$bookings = read_store($fh);

$index = null;
foreach ($bookings as $i => $b) {
    if (($b['id'] ?? '') === $id) { $index = $i; break; }
}
if ($index === null) {
    close_store($fh);
    respond(404, ['error' => 'Rezervasiya tapılmadı.']);
}

if ($action === 'delete') {
    array_splice($bookings, $index, 1);
} else {
    $target = $bookings[$index];
    if ($action === 'approve') {
        $targetHours = range_hours((string)$target['time'], booking_end($target));
        foreach ($bookings as $i => $b) {
            if ($i !== $index && ($b['status'] ?? '') === 'approved' && ($b['date'] ?? '') === $target['date']
                && array_intersect($targetHours, range_hours((string)$b['time'], booking_end($b)))) {
                close_store($fh);
                respond(409, ['error' => 'Bu aralıq başqa təsdiqlənmiş rezervasiya ilə üst-üstə düşür.']);
            }
        }
    }
    $bookings[$index]['status'] = $statuses[$action];
    $bookings[$index]['updated_at'] = date('c');
    if ($action === 'approve') {
        unset($bookings[$index]['conflict']);
        /* Təsdiqlənəndə müştəriyə WhatsApp mesajı (hələ göndərilməyibsə) */
        whatsapp_notify_booking($bookings[$index]);
    }
}

write_store($fh, $bookings);
close_store($fh);

respond(200, ['ok' => true]);
