<?php
declare(strict_types=1);

/* =========================================================================
   Konfigurasi Aplikasi
   ========================================================================= */

define('APP_NAME', 'DBMaster Studio');
define('APP_VERSION', '1.0.0');

define('BASE_DIR', __DIR__);
define('DATA_DIR', BASE_DIR . DIRECTORY_SEPARATOR . 'data');
define('BACKUP_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'backups');
define('TMP_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'tmp');
define('RATE_DIR', DATA_DIR . DIRECTORY_SEPARATOR . 'ratelimit');

define('SETTINGS_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'settings.json');
define('USERS_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'users.json');
define('CONNS_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'connections.json');
define('KEY_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'secret.key');
define('LOG_FILE', DATA_DIR . DIRECTORY_SEPARATOR . 'app.log');

define('MAX_IMPORT_BYTES', 64 * 1024 * 1024);   // 64 MB batas impor SQL
define('MAX_BACKUP_BYTES', 512 * 1024 * 1024);  // 512 MB batas file backup
define('MAX_ROWS_PER_PAGE', 500);
define('DEFAULT_PAGE_SIZE', 50);
define('MAX_SQL_ROWS', 1000);                   // batas baris hasil query di UI
define('SESSION_IDLE_TIMEOUT', 7200);           // logout otomatis (detik)
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_LOCK_SECONDS', 900);

foreach ([DATA_DIR, BACKUP_DIR, TMP_DIR, RATE_DIR] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
}
