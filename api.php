<?php
declare(strict_types=1);

/* =========================================================================
   Endpoint API JSON — semua permintaan aplikasi lewat sini.
   ========================================================================= */

require __DIR__ . '/bootstrap.php';

use App\ApiError;
use App\Core;
use App\Response;
use App\Router;
use App\Security;

header('X-Robots-Tag: noindex, nofollow');

// Hanya metode yang diizinkan
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'POST'], true)) {
    Response::error('Metode tidak diizinkan.', 405);
}

// Proteksi lintas origin
if (!Core::sameOrigin()) {
    Response::error('Origin request tidak diizinkan.', 403);
}

$action = (string) ($_GET['action'] ?? '');
$args = Core::input();
if (!is_array($args)) {
    $args = [];
}
// Permintaan GET (unduhan) membawa argumen lewat query string
if ($method === 'GET') {
    $args = array_merge($_GET, $args);
    unset($args['action'], $args['csrf']);
}
if ($action === '' && isset($args['action'])) {
    $action = (string) $args['action'];
}
if ($action === '') {
    $action = (string) ($_POST['action'] ?? '');
}
$action = strtolower(trim($action));
if ($action === '') {
    Response::error('Parameter `action` wajib diisi.', 400);
}

$publicActions = ['auth.status', 'auth.setup', 'auth.login', 'auth.csrf', 'app.info'];

try {
    // Validasi CSRF untuk semua permintaan non-publik
    if (!in_array($action, $publicActions, true)) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_GET['csrf'] ?? ($_POST['csrf'] ?? ($args['csrf'] ?? null)));
        Security::validateCsrf($token);
    }

    // Autentikasi wajib untuk selain status/setup/login
    if (!in_array($action, ['auth.status', 'auth.setup', 'auth.login'], true)) {
        Security::requireAuth();
    }

    $data = Router::dispatch($action, is_array($args) ? $args : []);
    Response::ok($data);
} catch (ApiError $e) {
    Response::error($e->getMessage(), $e->status(), $e->payload());
} catch (\Throwable $e) {
    Core::log('api.fatal', get_class($e) . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine(), 'error');
    $message = match (true) {
        $e instanceof \PDOException => 'Database error: ' . \App\Db::cleanError($e->getMessage()),
        $e instanceof \ValueError   => 'Permintaan tidak valid.',
        default                     => 'Terjadi kesalahan tak terduga. Periksa log aplikasi.',
    };
    Response::error($message, 500, ['type' => get_class($e)]);
}
