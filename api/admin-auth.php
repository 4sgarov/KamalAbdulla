<?php
/**
 * Admin girişinin yoxlanması — admin-bookings.php və admin-portfolio.php üçün ortaq.
 * Hər sorğuda X-Admin-User və X-Admin-Password başlıqları PBKDF2 hash ilə yoxlanılır.
 */
declare(strict_types=1);

require_once __DIR__ . '/admin-config.php';

/** Aktiv şifrə hash-i: paneldən dəyişdirilibsə data/admin-auth.php, yoxsa admin-config.php */
function admin_auth(): array
{
    $saved = read_json_file(AUTH_FILE);
    if (!empty($saved['salt']) && !empty($saved['hash']) && !empty($saved['iterations'])) {
        return $saved;
    }
    return ['salt' => ADMIN_PASSWORD_SALT, 'iterations' => ADMIN_PASSWORD_ITERATIONS, 'hash' => ADMIN_PASSWORD_HASH];
}

function check_admin(): void
{
    $user = (string)($_SERVER['HTTP_X_ADMIN_USER'] ?? '');
    $pass = (string)($_SERVER['HTTP_X_ADMIN_PASSWORD'] ?? '');
    $auth = admin_auth();
    $hash = hash_pbkdf2('sha256', $pass, (string)$auth['salt'], (int)$auth['iterations']);
    $ok = hash_equals(ADMIN_USERNAME, $user) & hash_equals((string)$auth['hash'], $hash);
    if (!$ok) {
        usleep(400000); /* şifrə təxmin etməyi yavaşladır */
        respond(401, ['error' => 'İstifadəçi adı və ya şifrə yanlışdır.']);
    }
}
