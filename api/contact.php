<?php
/**
 * Saytdakı Əlaqə bölməsi üçün açıq API.
 * GET → {"contacts": [{id, type, value, label}], "map": {"query": "...", "show": true}}
 */
declare(strict_types=1);

require __DIR__ . '/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    respond(405, ['error' => 'Bu əməliyyat dəstəklənmir.']);
}

respond(200, get_contact());
