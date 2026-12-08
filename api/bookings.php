<?php
/**
 * Rezervasiyalar üçün ictimai API.
 *
 * GET  ?date=YYYY-MM-DD  → həmin gün dolu saatlar və saat başı qiymət:
 *                          {"booked": ["12:00", ...], "price_per_hour": 25}
 *                          (şəxsi məlumat qaytarılmır)
 * GET  ?status=ID        → ödənişdən qayıdan müştəri üçün: {"payment": "paid"|"awaiting"|..., "status": "...",
 *                          "date", "time", "end"} (ID 16 simvollu təsadüfi koddur, təxmin olunmur)
 * POST (JSON)            → yeni rezervasiya: first_name, last_name, email, country (ISO), phone (yalnız rəqəm),
 *                          date, time, end, message. Qiymət serverdə hesablanır.
 *                          Chewick qoşulubsa tək istifadəlik ödəniş linki yaradılır və cavabda
 *                          "payment_url" qaytarılır; saat PAYMENT_HOLD_MINUTES dəqiqə başqalarına bağlanır.
 *                          Ödəniş təsdiqi api/chewick-callback.php-yə gəlir.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';
require __DIR__ . '/countries.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET' && isset($_GET['status'])) {
    $id = (string)$_GET['status'];
    if (preg_match('/^[a-f0-9]{16}$/', $id) !== 1) respond(400, ['error' => 'Kod düzgün deyil.']);
    $fh = open_store(false);
    $bookings = read_store($fh);
    close_store($fh);
    foreach ($bookings as $b) {
        if (($b['id'] ?? '') === $id) {
            respond(200, [
                'payment' => (string)($b['payment'] ?? 'unpaid'),
                'status' => (string)($b['status'] ?? 'pending'),
                'date' => (string)$b['date'],
                'time' => (string)$b['time'],
                'end' => booking_end($b),
            ]);
        }
    }
    respond(404, ['error' => 'Rezervasiya tapılmadı.']);
}

if ($method === 'GET') {
    $date = (string)($_GET['date'] ?? '');
    if (!valid_date($date)) {
        respond(400, ['error' => 'Tarix düzgün deyil.']);
    }
    $fh = open_store(false);
    $bookings = read_store($fh);
    close_store($fh);
    respond(200, ['booked' => booked_times($bookings, $date), 'price_per_hour' => get_settings()['price_per_hour']]);
}

if ($method !== 'POST') {
    respond(405, ['error' => 'Bu əməliyyat dəstəklənmir.']);
}

$input = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($input)) {
    respond(400, ['error' => 'Məlumat düzgün göndərilmədi.']);
}

$firstName = trim((string)($input['first_name'] ?? ''));
$lastName = trim((string)($input['last_name'] ?? ''));
$email = trim((string)($input['email'] ?? ''));
$country = strtoupper(trim((string)($input['country'] ?? 'AZ')));
$phoneLocal = preg_replace('/\D+/', '', (string)($input['phone'] ?? '')) ?? '';
$date = (string)($input['date'] ?? '');
$time = (string)($input['time'] ?? '');
$end = (string)($input['end'] ?? '');
$message = trim((string)($input['message'] ?? ''));

if ($firstName === '' || mb_strlen($firstName) > 60) respond(422, ['error' => 'Adınızı yazın.']);
if ($lastName === '' || mb_strlen($lastName) > 60) respond(422, ['error' => 'Soyadınızı yazın.']);
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120) respond(422, ['error' => 'Email ünvanını düzgün yazın.']);
if (!isset(COUNTRIES[$country])) respond(422, ['error' => 'Ölkə kodunu seçin.']);
[$dialCode, $minLen, $maxLen, $trunkZero] = COUNTRIES[$country];
/* Yerli formatda yazılan başdakı 0-ı (məs. 050...) atırıq — bu ölkələrdə nömrə 0 ilə başlamır */
if ($trunkZero) $phoneLocal = ltrim($phoneLocal, '0');
if (strlen($phoneLocal) < $minLen || strlen($phoneLocal) > $maxLen) respond(422, ['error' => 'Telefon nömrəsini düzgün yazın.']);
if (!valid_date($date)) respond(422, ['error' => 'Kalendardan tarix seçin.']);
if (!in_array($time, TIME_SLOTS, true)) respond(422, ['error' => 'Başlanğıc saatını seçin.']);
if (!valid_end($time, $end)) respond(422, ['error' => 'Bitmə saatını seçin.']);
if (mb_strlen($message) > 2000) $message = mb_substr($message, 0, 2000);

$slotStart = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $time);
if ($slotStart <= new DateTime()) {
    respond(422, ['error' => 'Keçmiş vaxtı seçmək olmaz.']);
}

$fh = open_store(true);
$bookings = read_store($fh);

if (array_intersect(range_hours($time, $end), booked_times($bookings, $date))) {
    close_store($fh);
    respond(409, ['error' => 'Seçdiyiniz aralıqda dolu saat var. Başqa vaxt seçin.', 'booked' => booked_times($bookings, $date)]);
}

/* Qiymət serverdə hesablanır — brauzerdən gələn məbləğə etibar edilmir */
$settings = get_settings();
$pricePerHour = $settings['price_per_hour'];

$booking = [
    'id' => bin2hex(random_bytes(8)),
    'first_name' => $firstName,
    'last_name' => $lastName,
    'name' => $firstName . ' ' . $lastName,
    'email' => $email,
    'country' => $country,
    'phone' => '+' . $dialCode . ' ' . $phoneLocal,
    'phone_digits' => $dialCode . $phoneLocal,
    'date' => $date,
    'time' => $time,
    'end' => $end,
    'message' => $message,
    'price_per_hour' => $pricePerHour,
    'total' => $pricePerHour * count(range_hours($time, $end)),
    'status' => 'pending',
    'payment' => 'unpaid',
    'created_at' => date('c'),
];

/* Ödəniş: Chewick qoşulubsa və məbləğ 0-dan böyükdürsə tək istifadəlik link yaradılır */
$paymentUrl = null;
if ($booking['total'] > 0 && chewick_configured($settings)) {
    $error = null;
    $link = chewick_create_link($settings, $booking, $error);
    if ($link === null) {
        close_store($fh);
        error_log('Chewick link: ' . $error);
        respond(502, ['error' => 'Ödəniş səhifəsini açmaq olmadı. Bir az sonra yenidən cəhd edin.']);
    }
    $booking['chewick_link_id'] = $link['id'];
    $booking['payment'] = 'awaiting';
    $paymentUrl = $link['payment_url'];
}

$bookings[] = $booking;

write_store($fh, $bookings);
close_store($fh);

respond(201, ['ok' => true, 'id' => $booking['id'], 'total' => $booking['total'], 'payment_url' => $paymentUrl]);
