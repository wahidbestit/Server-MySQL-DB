<?php
declare(strict_types=1);

/* =========================================================================
   Bootstrap: autoloader + boot aplikasi
   ========================================================================= */

define('APP_BOOT', microtime(true));

require __DIR__ . '/config.php';

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, 4));
    $file = __DIR__ . '/lib/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

\App\Core::boot();
