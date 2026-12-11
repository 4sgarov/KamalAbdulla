<?php
/**
 * bookings.php və admin-bookings.php üçün ortaq funksiyalar.
 *
 * Məlumatlar ../data/bookings.php faylında saxlanılır. Fayl PHP "exit" sətri
 * ilə başlayır — brauzerdən açılsa belə boş cavab qaytarır (data/.htaccess
 * də qovluğu bağlayır, bu isə əlavə qorumadır). Eyni anda iki sorğu faylı
 * pozmasın deyə oxuma-yazma zamanı fayl kilidlənir.
 *
 * Rezervasiya statusları: pending (gözləyir), approved (təsdiqlənib),
 * rejected (imtina). Saatı yalnız "approved" rezervasiya tutur.
 *
 * Rezervasiya saat aralığıdır: "time" — başlanğıc, "end" — bitmə (məs. 12:00–14:00).
 * Köhnə rezervasiyalarda "end" yoxdursa, bir saat sayılır.
 *
 * Ödəniş (Chewick, linklə ödəniş): rezervasiya yaradılanda tək istifadəlik link
 * açılır, ödəniş baş tutanda Chewick api/chewick-callback.php-yə xəbər göndərir.
 * Ödənilən rezervasiya avtomatik təsdiqlənir və müştəriyə WhatsApp mesajı
 * (Green API) gedir. payment: unpaid | awaiting | paid | failed | refunded.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/* Başlanğıc saatları; bitmə saatı başlanğıcdan sonrakı istənilən tam saat ola bilər (ən gec END_LIMIT) */
const TIME_SLOTS = ['10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', '20:00'];
const END_LIMIT = '21:00';
const DATA_FILE = __DIR__ . '/../data/bookings.php';
const SETTINGS_FILE = __DIR__ . '/../data/settings.php';
const AUTH_FILE = __DIR__ . '/../data/admin-auth.php';
const PORTFOLIO_FILE = __DIR__ . '/../data/portfolio.php';
const CONTACT_FILE = __DIR__ . '/../data/contact.php';
const CONTACT_TYPES = ['email', 'phone', 'whatsapp', 'instagram', 'telegram', 'facebook', 'tiktok', 'youtube', 'website', 'location'];
const DEFAULT_CONTACT = [
    'contacts' => [
        ['id' => 'c-email', 'type' => 'email', 'value' => 'info@kamalabdulla.com', 'label' => ''],
        ['id' => 'c-instagram', 'type' => 'instagram', 'value' => '@kamalabdulla', 'label' => ''],
        ['id' => 'c-whatsapp', 'type' => 'whatsapp', 'value' => '+994 50 123 45 67', 'label' => ''],
        ['id' => 'c-location', 'type' => 'location', 'value' => 'Bakı, Azərbaycan', 'label' => ''],
    ],
    'map' => ['query' => 'Baku, Azerbaijan', 'show' => true],
];
/* Yüklənən portfolio şəkilləri: diskdə UPLOAD_DIR, saytda UPLOAD_URL kimi görünür */
const UPLOAD_DIR = __DIR__ . '/../uploads/portfolio';
const UPLOAD_URL = 'uploads/portfolio/';
const DEFAULT_CATEGORIES = [
    ['id' => 'cover-up', 'label' => 'Cover Up'],
    ['id' => 'fine-art', 'label' => 'Fine Art'],
    ['id' => 'realism', 'label' => 'Realism'],
    ['id' => 'color-realism', 'label' => 'Color Realism'],
];
const DEFAULT_PORTFOLIO = [
    ['id' => 'port-1', 'category' => 'cover-up', 'img' => 'assets/portfolio-1.svg', 'title' => 'Layihə 01'],
    ['id' => 'port-2', 'category' => 'fine-art', 'img' => 'assets/portfolio-2.svg', 'title' => 'Layihə 02'],
    ['id' => 'port-3', 'category' => 'realism', 'img' => 'assets/portfolio-3.svg', 'title' => 'Layihə 03'],
    ['id' => 'port-4', 'category' => 'color-realism', 'img' => 'assets/portfolio-4.svg', 'title' => 'Layihə 04'],
    ['id' => 'port-5', 'category' => 'fine-art', 'img' => 'assets/portfolio-5.svg', 'title' => 'Layihə 05'],
    ['id' => 'port-6', 'category' => 'realism', 'img' => 'assets/portfolio-6.svg', 'title' => 'Layihə 06'],
];
const DEFAULT_WHATSAPP_TEMPLATE = "Salam, {ad} {soyad}! 👋\n\n"
    . "Rezervasiyanız təsdiqləndi ✅\n"
    . "📅 Tarix: {tarix}\n"
    . "🕐 Saat: {baslangic} – {bitme}\n"
    . "💳 Ödənilib: {mebleg} AZN\n\n"
    . "Sizi gözləyirik!\n"
    . "Kamal Abdulla";
const DEFAULT_SETTINGS = [
    'price_per_hour' => 25,
    /* Chewick (linklə ödəniş) — giriş məlumatları heç vaxt brauzerə qaytarılmır */
    'chewick_env' => 'prod',
    'chewick_username' => '',
    'chewick_password' => '',
    'chewick_api_key' => '',
    'chewick_callback_secret' => '',
    /* WhatsApp (Green API) */
    'wa_enabled' => false,
    'wa_api_url' => 'https://api.green-api.com',
    'wa_instance_id' => '',
    'wa_token' => '',
    'wa_template' => DEFAULT_WHATSAPP_TEMPLATE,
];
const CHEWICK_HOSTS = ['prod' => 'https://merchant-gw.chewick.com', 'uat' => 'https://merchant-gw.uat.chewick.com'];
const CHEWICK_TOKEN_FILE = __DIR__ . '/../data/chewick-token.php';
/* Ödənişi gözləyən rezervasiya saatı bu qədər dəqiqə başqalarına bağlı qalır */
const PAYMENT_HOLD_MINUTES = 20;
const DATA_GUARD = "<?php http_response_code(404); exit; ?>\n";

date_default_timezone_set('Asia/Baku');

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

function valid_date(string $date): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

/** Faylı kilidləyib açır; $write = true olduqda yazmaq üçün eksklüziv kilid */
function open_store(bool $write)
{
    $dir = dirname(DATA_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        respond(500, ['error' => 'Server xətası. Bir az sonra yenidən cəhd edin.']);
    }
    $fh = fopen(DATA_FILE, 'c+');
    if ($fh === false || !flock($fh, $write ? LOCK_EX : LOCK_SH)) {
        respond(500, ['error' => 'Server xətası. Bir az sonra yenidən cəhd edin.']);
    }
    return $fh;
}

function read_store($fh): array
{
    rewind($fh);
    $json = stream_get_contents($fh);
    if (str_starts_with($json, DATA_GUARD)) {
        $json = substr($json, strlen(DATA_GUARD));
    }
    $data = $json ? json_decode($json, true) : [];
    return is_array($data) ? $data : [];
}

function write_store($fh, array $bookings): void
{
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, DATA_GUARD . json_encode(array_values($bookings), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    fflush($fh);
}

function close_store($fh): void
{
    flock($fh, LOCK_UN);
    fclose($fh);
}

function hour_of(string $time): int
{
    return (int)substr($time, 0, 2);
}

function booking_end(array $b): string
{
    if (!empty($b['end'])) return (string)$b['end'];
    return sprintf('%02d:00', hour_of((string)($b['time'] ?? '00:00')) + 1);
}

/** Aralığın tutduğu saatlar: 12:00–14:00 → ['12:00', '13:00'] */
function range_hours(string $start, string $end): array
{
    $hours = [];
    for ($h = hour_of($start); $h < hour_of($end); $h++) {
        $hours[] = sprintf('%02d:00', $h);
    }
    return $hours;
}

/** Bitmə saatı düzgündürmü: tam saat, başlanğıcdan sonra, END_LIMIT-dən gec deyil */
function valid_end(string $start, string $end): bool
{
    return preg_match('/^\d{2}:00$/', $end) === 1
        && hour_of($end) > hour_of($start)
        && hour_of($end) <= hour_of(END_LIMIT);
}

/** Saatı tutan rezervasiya: təsdiqlənmiş və ya ödəniş səhifəsinə yenicə keçmiş (PAYMENT_HOLD_MINUTES) */
function holds_slot(array $b): bool
{
    if (($b['status'] ?? '') === 'approved') return true;
    if (($b['status'] ?? '') !== 'pending' || ($b['payment'] ?? '') !== 'awaiting') return false;
    $created = strtotime((string)($b['created_at'] ?? '')) ?: 0;
    return $created > time() - PAYMENT_HOLD_MINUTES * 60;
}

/** Həmin gün dolu saatlar — hər tutulmuş saatın başlanğıcı */
function booked_times(array $bookings, string $date, ?string $exceptId = null): array
{
    $times = [];
    foreach ($bookings as $b) {
        if (($b['date'] ?? '') === $date && ($b['id'] ?? '') !== $exceptId && holds_slot($b)) {
            $times = array_merge($times, range_hours((string)$b['time'], booking_end($b)));
        }
    }
    sort($times);
    return array_values(array_unique($times));
}

/* ---------- Kiçik JSON fayllar (ayarlar, admin şifrəsi) ----------
   data/ qovluğunda, bookings.php kimi PHP "exit" sətri ilə qorunur. */
function read_json_file(string $path): array
{
    if (!is_file($path)) return [];
    $json = (string)file_get_contents($path);
    if (str_starts_with($json, DATA_GUARD)) {
        $json = substr($json, strlen(DATA_GUARD));
    }
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function write_json_file(string $path, array $data): bool
{
    $dir = dirname($path);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) return false;
    return file_put_contents($path, DATA_GUARD . json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), LOCK_EX) !== false;
}

/** Admin paneldən dəyişən ayarlar (saat başı qiymət, AZN) */
function get_settings(): array
{
    $settings = array_merge(DEFAULT_SETTINGS, read_json_file(SETTINGS_FILE));
    $settings['price_per_hour'] = max(0, (int)$settings['price_per_hour']);
    foreach (['chewick_username', 'chewick_password', 'chewick_api_key', 'chewick_callback_secret',
              'wa_api_url', 'wa_instance_id', 'wa_token', 'wa_template'] as $k) {
        $settings[$k] = (string)$settings[$k];
    }
    if (!isset(CHEWICK_HOSTS[$settings['chewick_env']])) $settings['chewick_env'] = 'prod';
    $settings['wa_enabled'] = (bool)$settings['wa_enabled'];
    if (trim($settings['wa_template']) === '') $settings['wa_template'] = DEFAULT_WHATSAPP_TEMPLATE;
    return $settings;
}

function save_settings(array $settings): bool
{
    unset($settings['payriff_secret']);
    return write_json_file(SETTINGS_FILE, $settings);
}

function chewick_configured(?array $s = null): bool
{
    $s = $s ?? get_settings();
    return $s['chewick_username'] !== '' && $s['chewick_password'] !== '' && $s['chewick_api_key'] !== '';
}

function whatsapp_configured(?array $s = null): bool
{
    $s = $s ?? get_settings();
    return $s['wa_instance_id'] !== '' && $s['wa_token'] !== '';
}

/** Chewick-in callback-i göndərəcəyi ünvan (gizli parametr ilə) — Chewick komandasına verilir */
function chewick_callback_url(array $s): string
{
    return site_url() . '/api/chewick-callback.php?source=chewick&secret=' . $s['chewick_callback_secret'];
}

/** Ödənişdən sonra müştərinin qayıdacağı səhifə — Chewick komandasına verilir */
function chewick_redirect_url(): string
{
    return site_url() . '/?payment=return#booking';
}

/** Admin paneldə göstərilən ayarlar — şifrələr, açarlar və tokenlər heç vaxt qaytarılmır */
function admin_settings(): array
{
    $s = get_settings();
    return [
        'price_per_hour' => $s['price_per_hour'],
        'chewick_configured' => chewick_configured($s),
        'chewick_env' => $s['chewick_env'],
        'chewick_username' => $s['chewick_username'],
        'chewick_callback_url' => $s['chewick_callback_secret'] !== '' ? chewick_callback_url($s) : '',
        'chewick_redirect_url' => chewick_redirect_url(),
        'wa_configured' => whatsapp_configured($s),
        'wa_enabled' => $s['wa_enabled'],
        'wa_api_url' => $s['wa_api_url'],
        'wa_instance_id' => $s['wa_instance_id'],
        'wa_template' => $s['wa_template'],
        'wa_default_template' => DEFAULT_WHATSAPP_TEMPLATE,
    ];
}

/* ---------- HTTP sorğusu (Chewick və Green API üçün) ----------
   ['status' => HTTP kodu, 'body' => JSON massiv və ya null]; şəbəkə xətasında status 0 */
function http_json(string $method, string $url, array $headers, ?array $body = null, int $timeout = 20): array
{
    $payload = $body === null ? null : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($payload !== null) $headers[] = 'Content-Type: application/json';
    $headers[] = 'Accept: application/json';
    $status = 0;
    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        if ($payload !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        $raw = (string)curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
    } else {
        $raw = (string)@file_get_contents($url, false, stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $payload ?? '',
            'timeout' => $timeout,
            'ignore_errors' => true,
        ]]));
        foreach ($http_response_header ?? [] as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) $status = (int)$m[1];
        }
    }
    $data = json_decode($raw, true);
    return ['status' => $status, 'body' => is_array($data) ? $data : null];
}

/* ---------- Chewick (linklə ödəniş) ----------
   1) POST /v1/merchant/login → JWT (data/chewick-token.php-də saxlanılır, vaxtı bitəndə yenilənir)
   2) POST /v1/payment/links → tək istifadəlik (DYNAMIC) link, məbləğ qəpiklə
   3) Nəticə yalnız callback ilə gəlir (api/chewick-callback.php) */
function chewick_base(array $s): string
{
    return CHEWICK_HOSTS[$s['chewick_env']];
}

/** Chewick xəta cavabındakı izahat (message / error / description / detail) — admin üçün */
function chewick_error_text(?array $body): string
{
    if ($body === null) return '';
    foreach (['message', 'error', 'description', 'detail', 'errorMessage', 'status'] as $k) {
        $v = $body[$k] ?? ($body['data'][$k] ?? null);
        if (is_string($v) && trim($v) !== '' && strtoupper(trim($v)) !== 'ERROR') {
            return mb_substr(trim(strip_tags($v)), 0, 200);
        }
    }
    return '';
}

/** Yeni JWT alır; null — giriş alınmadı. $error-a səbəb yazılır */
function chewick_login(array $s, ?string &$error = null): ?string
{
    $res = http_json('POST', chewick_base($s) . '/v1/merchant/login', ['X-Api-Key: ' . $s['chewick_api_key']], [
        'username' => $s['chewick_username'],
        'password' => $s['chewick_password'],
    ]);
    $token = $res['body']['data'] ?? null;
    if ($res['status'] !== 200 || !is_string($token) || $token === '') {
        $error = $res['status'] === 0 ? 'Chewick serverinə qoşulmaq olmadı.' : 'Chewick girişi alınmadı (HTTP ' . $res['status'] . '). İstifadəçi adı, şifrə və API açarını yoxlayın.';
        $reason = chewick_error_text($res['body']);
        if ($reason !== '') $error .= ' Chewick cavabı: "' . $reason . '"';
        return null;
    }
    /* Tokenin bitmə vaxtı JWT-nin içindədir (exp); yoxdursa 30 dəqiqə saxlayırıq */
    $expires = time() + 1800;
    $parts = explode('.', $token);
    if (count($parts) === 3) {
        $claims = json_decode((string)base64_decode(strtr($parts[1], '-_', '+/')), true);
        if (is_array($claims) && !empty($claims['exp'])) $expires = (int)$claims['exp'] - 60;
    }
    write_json_file(CHEWICK_TOKEN_FILE, ['env' => $s['chewick_env'], 'user' => $s['chewick_username'], 'token' => $token, 'expires' => $expires]);
    return $token;
}

function chewick_token(array $s, bool $fresh = false, ?string &$error = null): ?string
{
    if (!$fresh) {
        $cached = read_json_file(CHEWICK_TOKEN_FILE);
        if (($cached['env'] ?? '') === $s['chewick_env'] && ($cached['user'] ?? '') === $s['chewick_username']
            && !empty($cached['token']) && (int)($cached['expires'] ?? 0) > time()) {
            return (string)$cached['token'];
        }
    }
    return chewick_login($s, $error);
}

/** Token ilə sorğu; 401/403 gəlsə bir dəfə yenidən giriş edib təkrarlayır */
function chewick_request(array $s, string $method, string $path, ?array $body, ?string &$error = null): ?array
{
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $token = chewick_token($s, $attempt > 0, $error);
        if ($token === null) return null;
        $res = http_json($method, chewick_base($s) . $path, [
            'X-Api-Key: ' . $s['chewick_api_key'],
            'X-Access-Token: Bearer ' . $token,
        ], $body);
        if (in_array($res['status'], [401, 403], true) && $attempt === 0) continue;
        if ($res['status'] < 200 || $res['status'] >= 300 || $res['body'] === null) {
            $error = $res['status'] === 0 ? 'Chewick serverinə qoşulmaq olmadı.' : 'Chewick sorğusu alınmadı (HTTP ' . $res['status'] . ').';
            return null;
        }
        return $res['body'];
    }
    return null;
}

/**
 * Rezervasiya üçün tək istifadəlik ödəniş linki.
 * ['id' => linkId, 'payment_url' => ..., 'total' => qəpik] və ya null
 */
function chewick_create_link(array $s, array $booking, ?string &$error = null): ?array
{
    $hours = count(range_hours((string)$booking['time'], booking_end($booking)));
    /* Link ən gec rezervasiya günü, ən çox sabahadək qüvvədədir */
    $validTo = min((string)$booking['date'], date('Y-m-d', strtotime('+1 day')));
    $body = chewick_request($s, 'POST', '/v1/payment/links', [
        'name' => sprintf('Rezervasiya %s %s–%s', $booking['date'], $booking['time'], booking_end($booking)),
        'linkType' => 'DYNAMIC',
        'transactionCountLimit' => 1,
        'validTo' => $validTo,
        'items' => [[
            'name' => sprintf('Seans %s, %s–%s (%d saat)', $booking['date'], $booking['time'], booking_end($booking), $hours),
            'amount' => (int)$booking['price_per_hour'] * 100,
            'quantity' => $hours,
        ]],
    ], $error);
    if ($body === null) return null;
    $data = is_array($body['data'] ?? null) ? $body['data'] : $body;
    $url = (string)($data['paymentUrl'] ?? '');
    if (empty($data['id']) || !preg_match('#^https://#i', $url)) {
        $error = 'Chewick ödəniş linki qaytarmadı.';
        return null;
    }
    return ['id' => (string)$data['id'], 'payment_url' => $url, 'total' => (int)($data['totalAmount'] ?? 0)];
}

/* ---------- WhatsApp (Green API) ----------
   Kamalın WhatsApp nömrəsi Green API instansına QR ilə qoşulur; mesaj ondan gedir.
   POST {apiUrl}/waInstance{id}/sendMessage/{token}  {"chatId": "994501234567@c.us", "message": "..."} */
function whatsapp_send(array $s, string $phoneDigits, string $message, ?string &$error = null): bool
{
    if (!whatsapp_configured($s)) { $error = 'WhatsApp qoşulmayıb.'; return false; }
    $base = rtrim($s['wa_api_url'] !== '' ? $s['wa_api_url'] : 'https://api.green-api.com', '/');
    if (!preg_match('#^https://[a-z0-9.-]+$#i', $base)) { $error = 'Green API ünvanı düzgün deyil.'; return false; }
    $url = $base . '/waInstance' . rawurlencode($s['wa_instance_id']) . '/sendMessage/' . rawurlencode($s['wa_token']);
    $res = http_json('POST', $url, [], ['chatId' => $phoneDigits . '@c.us', 'message' => $message], 15);
    if ($res['status'] === 200 && !empty($res['body']['idMessage'])) return true;
    $error = $res['status'] === 0 ? 'Green API-yə qoşulmaq olmadı.'
        : 'Green API mesajı qəbul etmədi (HTTP ' . $res['status'] . (isset($res['body']['message']) ? ': ' . $res['body']['message'] : '') . ').';
    return false;
}

/** Şablondakı {ad}, {soyad}, {tarix}, {baslangic}, {bitme}, {saat}, {mebleg} yerinə rezervasiya məlumatı */
function whatsapp_message(string $template, array $b): string
{
    $hours = count(range_hours((string)$b['time'], booking_end($b)));
    $date = DateTime::createFromFormat('Y-m-d', (string)$b['date']);
    return strtr($template, [
        '{ad}' => (string)($b['first_name'] ?? $b['name'] ?? ''),
        '{soyad}' => (string)($b['last_name'] ?? ''),
        '{tarix}' => $date ? $date->format('d.m.Y') : (string)$b['date'],
        '{baslangic}' => (string)$b['time'],
        '{bitme}' => booking_end($b),
        '{saat}' => (string)$hours,
        '{mebleg}' => (string)($b['total'] ?? ''),
    ]);
}

/**
 * Ödənilmiş rezervasiyaya WhatsApp mesajı göndərir və nəticəni rezervasiyaya yazır.
 * $force — əvvəl göndərilibsə də yenidən göndər (admin "Yenidən göndər").
 */
function whatsapp_notify_booking(array &$b, bool $force = false): void
{
    $s = get_settings();
    if (!$force && (!$s['wa_enabled'] || !empty($b['whatsapp_sent_at']))) return;
    $digits = (string)($b['phone_digits'] ?? preg_replace('/\D+/', '', (string)($b['phone'] ?? '')));
    $error = null;
    if (strlen($digits) < 7) {
        $error = 'Telefon nömrəsi yoxdur.';
    } elseif (whatsapp_send($s, $digits, whatsapp_message($s['wa_template'], $b), $error)) {
        $b['whatsapp_sent_at'] = date('c');
        unset($b['whatsapp_error']);
        return;
    }
    $b['whatsapp_error'] = $error;
}

/**
 * Ödəniş təsdiqləndi: payment=paid, saat boşdursa avtomatik təsdiqlənir, WhatsApp gedir.
 * $bookings bütün siyahıdır (üst-üstə düşməni yoxlamaq üçün).
 */
function mark_booking_paid(array &$bookings, int $i, array $extra = []): void
{
    $b = &$bookings[$i];
    $b = array_merge($b, $extra);
    $b['payment'] = 'paid';
    $b['paid_at'] = $b['paid_at'] ?? date('c');
    if (($b['status'] ?? '') === 'pending') {
        /* Yalnız başqa TƏSDİQLƏNMİŞ rezervasiya real toqquşmadır */
        $approvedHours = [];
        foreach ($bookings as $o) {
            if (($o['id'] ?? '') !== $b['id'] && ($o['status'] ?? '') === 'approved' && ($o['date'] ?? '') === $b['date']) {
                $approvedHours = array_merge($approvedHours, range_hours((string)$o['time'], booking_end($o)));
            }
        }
        if (array_intersect(range_hours((string)$b['time'], booking_end($b)), $approvedHours)) {
            $b['conflict'] = true;   /* ödənilib, amma saat artıq doludur — admin həll etməlidir */
        } else {
            $b['status'] = 'approved';
            $b['updated_at'] = date('c');
            unset($b['conflict']);
        }
    }
    if (empty($b['conflict'])) whatsapp_notify_booking($b);
}

/** Saytın əsas ünvanı (callback və geri qayıtma linkləri üçün) */
function site_url(): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'kamalabdulla.com');
}

/* ---------- Portfolio (kateqoriyalar + layihələr) ----------
   data/portfolio.php-də saxlanılır; hələ heç nə yadda saxlanmayıbsa standart siyahı. */
function get_portfolio(): array
{
    $saved = read_json_file(PORTFOLIO_FILE);
    return [
        'categories' => is_array($saved['categories'] ?? null) ? $saved['categories'] : DEFAULT_CATEGORIES,
        'items' => is_array($saved['items'] ?? null) ? $saved['items'] : DEFAULT_PORTFOLIO,
    ];
}

/* ---------- Əlaqə kartları + xəritə ----------
   data/contact.php-də saxlanılır; hələ yadda saxlanmayıbsa standart məlumatlar. */
function get_contact(): array
{
    $saved = read_json_file(CONTACT_FILE);
    return [
        'contacts' => is_array($saved['contacts'] ?? null) ? $saved['contacts'] : DEFAULT_CONTACT['contacts'],
        'map' => is_array($saved['map'] ?? null) ? $saved['map'] : DEFAULT_CONTACT['map'],
    ];
}
