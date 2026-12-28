<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;

/** Aksi otomasi — backup terjadwal & tugas berulang. */
final class Automation
{
    private const SCHEDULE_FILE = DATA_DIR . '/schedule.json';

    private static function load(): array
    {
        if (!is_file(self::SCHEDULE_FILE)) return [];
        $data = json_decode((string) file_get_contents(self::SCHEDULE_FILE), true);
        return is_array($data) ? $data : [];
    }

    private static function save(array $data): void
    {
        file_put_contents(self::SCHEDULE_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /** Daftar semua tugas terjadwal. */
    public static function list(array $args): array
    {
        $tasks = self::load();
        $now = time();

        foreach ($tasks as &$t) {
            $t['overdue'] = !empty($t['last_run']) && !empty($t['interval_hours'])
                && ($now - $t['last_run']) > ($t['interval_hours'] * 3600);
            if (!empty($t['last_run'])) {
                $t['next_run'] = $t['last_run'] + ($t['interval_hours'] * 3600);
                $t['next_in'] = max(0, $t['next_run'] - $now);
            } else {
                $t['next_run'] = null;
                $t['next_in'] = null;
            }
        }
        unset($t);

        return ['tasks' => $tasks, 'count' => count($tasks)];
    }

    /** Buat tugas baru. */
    public static function create(array $args): array
    {
        Settings::assertWritable();
        $name = trim((string) ($args['name'] ?? ''));
        $type = (string) ($args['type'] ?? 'backup'); // backup | optimize | check
        $db = (string) ($args['db'] ?? '');
        $interval = (int) ($args['interval_hours'] ?? 24);
        $enabled = !empty($args['enabled']);

        if ($name === '') throw new ApiError('Nama tugas wajib diisi.', 400);
        if ($interval < 1) throw new ApiError('Interval minimal 1 jam.', 400);
        if (!in_array($type, ['backup', 'optimize', 'check'], true)) {
            throw new ApiError('Tipe tugas tidak dikenal.', 400);
        }

        $tasks = self::load();
        $id = bin2hex(random_bytes(8));

        $tasks[] = [
            'id'            => $id,
            'name'          => $name,
            'type'          => $type,
            'db'            => $db,
            'interval_hours'=> $interval,
            'enabled'       => $enabled,
            'created'       => date('c'),
            'last_run'      => null,
            'last_status'   => null,
            'last_message'  => null,
            'run_count'     => 0,
        ];

        self::save($tasks);
        Core::log('automation.create', "$name ($type)", 'info');
        return ['ok' => true, 'id' => $id];
    }

    /** Hapus tugas. */
    public static function delete(array $args): array
    {
        Settings::assertWritable();
        $id = (string) ($args['id'] ?? '');
        $tasks = self::load();
        $found = false;

        $tasks = array_values(array_filter($tasks, function ($t) use ($id, &$found) {
            if ($t['id'] === $id) { $found = true; return false; }
            return true;
        }));

        if (!$found) throw new ApiError('Tugas tidak ditemukan.', 404);

        self::save($tasks);
        Core::log('automation.delete', $id, 'warn');
        return ['ok' => true];
    }

    /** Update tugas. */
    public static function update(array $args): array
    {
        Settings::assertWritable();
        $id = (string) ($args['id'] ?? '');
        $tasks = self::load();
        $found = false;

        foreach ($tasks as &$t) {
            if ($t['id'] === $id) {
                $found = true;
                if (isset($args['name'])) $t['name'] = trim((string) $args['name']);
                if (isset($args['interval_hours'])) $t['interval_hours'] = max(1, (int) $args['interval_hours']);
                if (isset($args['enabled'])) $t['enabled'] = !empty($args['enabled']);
                if (isset($args['db'])) $t['db'] = (string) $args['db'];
                break;
            }
        }
        unset($t);

        if (!$found) throw new ApiError('Tugas tidak ditemukan.', 404);

        self::save($tasks);
        return ['ok' => true];
    }

    /** Jalankan tugas manual. */
    public static function run(array $args): array
    {
        Settings::assertWritable();
        $id = (string) ($args['id'] ?? '');
        $tasks = self::load();
        $task = null;
        $idx = -1;

        foreach ($tasks as $i => $t) {
            if ($t['id'] === $id) { $task = $t; $idx = $i; break; }
        }
        if ($task === null) throw new ApiError('Tugas tidak ditemukan.', 404);

        $result = self::executeTask($task);

        $tasks[$idx]['last_run'] = time();
        $tasks[$idx]['last_status'] = $result['ok'] ? 'ok' : 'error';
        $tasks[$idx]['last_message'] = $result['message'];
        $tasks[$idx]['run_count'] = (int) ($tasks[$idx]['run_count'] ?? 0) + 1;
        self::save($tasks);

        return $result;
    }

    /** Jalankan semua tugas yang jatuh tempo (dipanggil dari cron/cron-like). */
    public static function tick(array $args): array
    {
        $tasks = self::load();
        $now = time();
        $executed = [];

        foreach ($tasks as &$t) {
            if (empty($t['enabled'])) continue;
            if (empty($t['interval_hours'])) continue;

            $due = empty($t['last_run']) || ($now - $t['last_run']) >= ($t['interval_hours'] * 3600);
            if (!$due) continue;

            $result = self::executeTask($t);
            $t['last_run'] = $now;
            $t['last_status'] = $result['ok'] ? 'ok' : 'error';
            $t['last_message'] = $result['message'];
            $t['run_count'] = (int) ($t['run_count'] ?? 0) + 1;
            $executed[] = ['id' => $t['id'], 'name' => $t['name'], 'result' => $result];
        }
        unset($t);

        self::save($tasks);
        return ['executed' => $executed, 'count' => count($executed)];
    }

    /* ---------- executor ---------- */

    private static function executeTask(array $task): array
    {
        try {
            switch ($task['type']) {
                case 'backup':
                    $db = $task['db'] ?: Db::currentDatabase();
                    if (!$db) throw new ApiError('Database tidak ditentukan.', 400);
                    $result = Backup::create(['db' => $db, 'gzip' => true, 'label' => 'auto']);
                    return ['ok' => true, 'message' => "Backup {$db}: {$result['rows']} baris, " . fmtSize((int)($result['size'] ?? 0))];

                case 'optimize':
                    $db = $task['db'] ?: Db::currentDatabase();
                    if (!$db) throw new ApiError('Database tidak ditentukan.', 400);
                    $result = Database::optimize(['db' => $db]);
                    $ok = 0;
                    foreach ($result['results'] ?? [] as $r) {
                        if (($r['status'] ?? '') === 'OK') $ok++;
                    }
                    return ['ok' => true, 'message' => "Optimize {$db}: {$ok} tabel OK"];

                case 'check':
                    $db = $task['db'] ?: Db::currentDatabase();
                    if (!$db) throw new ApiError('Database tidak ditentukan.', 400);
                    $result = Database::check(['db' => $db]);
                    $ok = 0;
                    foreach ($result['results'] ?? [] as $r) {
                        if (($r['status'] ?? '') === 'OK') $ok++;
                    }
                    return ['ok' => true, 'message' => "Check {$db}: {$ok} tabel OK"];

                default:
                    throw new ApiError('Tipe tidak dikenal.', 400);
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }
}

/** Helper format size (opsional). */
function fmtSize(int $bytes): string
{
    if ($bytes === 0) return '0 B';
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = min((int) floor(log($bytes, 1024)), count($units) - 1);
    return round($bytes / pow(1024, $i), 1) . ' ' . $units[$i];
}
