<?php
declare(strict_types=1);

namespace App;

/** Penyimpanan pengaturan aplikasi (JSON + file lock). */
final class Settings
{
    private const DEFAULTS = [
        'theme'            => 'dark',
        'page_size'        => DEFAULT_PAGE_SIZE,
        'readonly_session' => false,   // blokir perubahan pada mode SQL
        'allow_multi'      => true,    // izinkan multi-statement pada editor SQL
        'confirm_destruct' => true,    // selalu minta konfirmasi operasi berbahaya
        'auto_backup_hint' => true,
        'last_conn'        => '',
        'grid_compact'     => false,
    ];

    public static function all(): array
    {
        $file = is_file(SETTINGS_FILE) ? SETTINGS_FILE : null;
        $stored = [];
        if ($file) {
            $raw = file_get_contents($file);
            $decoded = $raw !== false ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $stored = $decoded;
            }
        }
        return array_merge(self::DEFAULTS, $stored);
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public static function set(array $values): array
    {
        $current = self::all();
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            $current[$key] = match ($key) {
                'page_size'    => max(10, min(MAX_ROWS_PER_PAGE, (int) $value)),
                'theme'        => in_array($value, ['dark', 'light'], true) ? $value : 'dark',
                default        => (bool) $value,
            };
        }
        $json = json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $fp = @fopen(SETTINGS_FILE, 'c+');
        if ($fp) {
            flock($fp, LOCK_EX);
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, $json);
            flock($fp, LOCK_UN);
            fclose($fp);
        } else {
            @file_put_contents(SETTINGS_FILE, $json, LOCK_EX);
        }
        return $current;
    }

    public static function reset(): void
    {
        @unlink(SETTINGS_FILE);
    }

    /** Mode baca-saja: menolak semua operasi penulisan. */
    public static function isReadonly(): bool
    {
        return (bool) self::get('readonly_session', false);
    }
}
