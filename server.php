<?php
declare(strict_types=1);

/* =========================================================================
   Router untuk server PHP bawaan (php -S).
   Melindungi folder internal (data/, lib/, file konfigurasi) dari akses langsung.
   ========================================================================= */

$uri = rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'));

// Blokir direktori internal
if (preg_match('#^/(data|lib)(/|$)#i', $uri)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

// Blokir file sensitif
if (preg_match('#/(secret\.key|settings\.json|users\.json|connections\.json|app\.log|\.htaccess|\.ini|\.log)$#i', $uri)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Not Found');
}

// Hanya dua file PHP yang boleh dieksekusi
$allowedPhp = ['/index.php', '/api.php'];
$path = __DIR__ . $uri;
$resolved = realpath($path);

if ($resolved !== false && is_file($resolved)) {
    if (str_ends_with(strtolower($resolved), '.php')) {
        $rel = str_replace('\\', '/', substr($resolved, strlen(str_replace('\\', '/', realpath(__DIR__)))));
        if (!in_array($rel, $allowedPhp, true)) {
            http_response_code(404);
            exit('Not Found');
        }
        // biarkan server PHP yang mengeksekusi
        return false;
    }
    // file statis (css/js/gambar) dilayani langsung
    if (is_dir($resolved)) {
        http_response_code(403);
        exit('Forbidden');
    }
    return false;
}

// Semua permintaan lain -> aplikasi (SPA)
require __DIR__ . '/index.php';
