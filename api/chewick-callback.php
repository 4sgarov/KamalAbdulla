<?php
/**
 * Chewick callback-i (Chewick → bu sayt, server-server).
 * URL: /api/chewick-callback.php?source=chewick&secret=<gizli dəyər>
 * Bu ünvan Chewick komandasına verilir (admin panel → Ayarlar-da göstərilir).
 *
 * Chewick callback-i imzalamır — mənbəni yalnız gizli "secret" parametri ilə
 * yoxlayırıq. Sonra:
 *  - linkId ilə rezervasiya tapılır;
 *  - eyni transactionId ikinci dəfə emal olunmur (idempotent);
 *  - COMPLETED + məbləğ uyğundur → ödənilib: rezervasiya təsdiqlənir, WhatsApp gedir;
 *  - DECLINED / EXPIRED / FAILED → ödənilməyib (əgər əvvəl ödənilməyibsə);
 *  - REVERSED → ödəniş geri qaytarılıb;
 *  - CREATED / PENDING → heç nə dəyişmir.
 * Chewick-ə həmişə 200 qaytarılır (yanlış secret istisna), ki, təkrar göndərməsin.
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

$settings = get_settings();
$secret = (string)($_GET['secret'] ?? '');
if ($settings['chewick_callback_secret'] === '' || !hash_equals($settings['chewick_callback_secret'], $secret)) {
    respond(403, ['error' => 'forbidden']);
}

$raw = (string)file_get_contents('php://input');
$cb = json_decode($raw, true);
if (!is_array($cb)) {
    respond(400, ['error' => 'bad request']);
}

$linkId = (string)($cb['linkId'] ?? '');
$txId = (string)($cb['transactionId'] ?? '');
$status = strtoupper((string)($cb['status'] ?? ''));
$amount = (int)($cb['amount'] ?? 0);

if ($linkId === '' || $txId === '' || $status === '') {
    respond(200, ['ok' => true, 'ignored' => 'missing fields']);
}

$fh = open_store(true);
$bookings = read_store($fh);
$found = false;

foreach ($bookings as $i => $b) {
    if (($b['chewick_link_id'] ?? '') !== $linkId) continue;
    $found = true;

    /* Eyni tranzaksiyanın eyni statusu artıq emal olunubsa — heç nə etmirik */
    $seenKey = $txId . ':' . $status;
    $seen = is_array($b['chewick_events'] ?? null) ? $b['chewick_events'] : [];
    if (in_array($seenKey, $seen, true)) break;
    $seen[] = $seenKey;
    $bookings[$i]['chewick_events'] = array_slice($seen, -20);
    $bookings[$i]['chewick_last_status'] = $status;

    $payment = (string)($b['payment'] ?? 'unpaid');
    if ($status === 'COMPLETED' && $payment !== 'paid' && $payment !== 'refunded') {
        $expected = (int)$b['total'] * 100;
        $extra = ['chewick_tx_id' => $txId, 'chewick_rrn' => (string)($cb['rrn'] ?? ''), 'paid_amount' => $amount / 100];
        if ($amount !== $expected) {
            /* Məbləğ uyğun gəlmir — ödənilib kimi qeyd edirik, amma avtomatik təsdiq və mesaj yoxdur */
            $bookings[$i] = array_merge($bookings[$i], $extra, ['payment' => 'paid', 'paid_at' => date('c'), 'amount_mismatch' => true]);
        } else {
            mark_booking_paid($bookings, $i, $extra);
        }
    } elseif (in_array($status, ['DECLINED', 'EXPIRED', 'FAILED'], true) && $payment !== 'paid') {
        $bookings[$i]['payment'] = 'failed';
    } elseif ($status === 'REVERSED' && $payment === 'paid') {
        $bookings[$i]['payment'] = 'refunded';
        $bookings[$i]['refunded_at'] = date('c');
    }
    break;
}

if ($found) write_store($fh, $bookings);
close_store($fh);

respond(200, ['ok' => true]);
