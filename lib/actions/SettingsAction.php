<?php
declare(strict_types=1);

namespace App\actions;

use App\Core;
use App\Settings;

/** Aksi pengaturan aplikasi, log, dan info. */
final class SettingsAction
{
    public static function get(array $args): array
    {
        return [
            'settings' => Settings::all(),
            'csrf'     => \App\Security::csrfToken(),
        ];
    }

    public static function save(array $args): array
    {
        $allowed = [
            'theme', 'page_size', 'readonly_session', 'allow_multi',
            'confirm_destruct', 'auto_backup_hint', 'grid_compact',
        ];
        $input = [];
        foreach ($allowed as $key) {
            if (array_key_exists($key, $args)) {
                $input[$key] = $args[$key];
            }
        }
        $saved = Settings::set($input);
        Core::log('settings.save', json_encode($input));
        return ['settings' => $saved, 'message' => 'Pengaturan disimpan.'];
    }

    public static function log(array $args): array
    {
        $limit = max(20, min(1000, (int) ($args['limit'] ?? 200)));
        if (!is_file(LOG_FILE)) {
            return ['lines' => [], 'count' => 0];
        }
        $lines = file(LOG_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $lines = array_slice($lines, -$limit);
        $lines = array_reverse($lines);
        $filter = trim((string) ($args['filter'] ?? ''));
        if ($filter !== '') {
            $lines = array_values(array_filter(
                $lines,
                static fn ($l) => stripos($l, $filter) !== false
            ));
        }
        $parsed = [];
        foreach ($lines as $line) {
            $parsed[] = [
                'raw'   => $line,
                'level' => strtoupper((string) (preg_match('/\]\s+(\w+)\s/', $line, $m) ? ($m[1] ?? 'info') : 'info')),
                'event' => (string) (preg_match('/\]\s+\w+\s+([^\s|]+)/', $line, $m) ? ($m[1] ?? '') : ''),
                'ip'    => (string) (preg_match('/ip=([^\s|]+)/', $line, $m) ? ($m[1] ?? '') : ''),
                'time'  => (string) (preg_match('/^\[([^\]]+)\]/', $line, $m) ? ($m[1] ?? '') : ''),
            ];
        }
        return ['lines' => $parsed, 'count' => count($parsed), 'file' => 'data/app.log'];
    }

    public static function info(array $args): array
    {
        $mem = memory_get_usage(true);
        $dbConnected = false;
        $server = null;
        try {
            $dbConnected = \App\Db::isConnected();
            if ($dbConnected) {
                $server = \App\Db::serverInfo();
            }
        } catch (\Throwable) {
        }
        return [
            'app' => [
                'name'    => APP_NAME,
                'version' => APP_VERSION,
                'php'     => PHP_VERSION,
                'sapi'    => PHP_SAPI,
                'pdo'     => \PDO::getAvailableDrivers(),
                'memory'  => $mem,
                'time'    => date('c'),
                'bootMs'  => (int) round((microtime(true) - APP_BOOT) * 1000),
                'dataDir' => 'data/',
            ],
            'db'      => $server,
            'session' => [
                'user'     => $_SESSION['user']['username'] ?? null,
                'started'  => $_SESSION['started'] ?? null,
                'idle'     => SESSION_IDLE_TIMEOUT,
                'csrf'     => \App\Security::csrfToken(),
            ],
        ];
    }
}
