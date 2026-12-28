<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;

/** Aksi kontrol layanan Windows (MySQL, Apache, dst). */
final class ServiceControl
{
    /** Daftar layanan yang dikelola. */
    private const SERVICES = [
        'mysql'    => ['label' => 'MySQL',        'name' => ['MySQL84', 'MySQL', 'mysql'],
                       'ports' => [3306, 33060]],
        'apache'   => ['label' => 'Apache',       'name' => ['Apache2.4', 'Apache', 'wampapache64'],
                       'ports' => [80, 443]],
        'nginx'    => ['label' => 'Nginx',        'name' => ['nginx', 'Nginx'],
                       'ports' => [80, 443]],
        'php'      => ['label' => 'PHP (FastCGI)', 'name' => ['php-cgi', 'PHP'],
                       'ports' => []],
    ];

    /** Deteksi layanan yang terpasang & statusnya. */
    public static function list(array $args): array
    {
        $services = [];
        foreach (self::SERVICES as $key => $def) {
            $found = false;
            $service = null;
            $portInfo = [];

            // Cek port
            foreach ($def['ports'] as $port) {
                $portInfo[$port] = self::isPortListening($port);
            }

            // Cek service Windows
            foreach ($def['name'] as $svcName) {
                $out = [];
                $code = 0;
                @exec('sc query "' . $svcName . '" 2>&1', $out, $code);
                if ($code === 0) {
                    $found = true;
                    $status = 'unknown';
                    $displayName = $svcName;
                    foreach ($out as $line) {
                        if (str_contains($line, 'STATE')) {
                            if (str_contains($line, 'RUNNING')) $status = 'running';
                            elseif (str_contains($line, 'STOPPED')) $status = 'stopped';
                            elseif (str_contains($line, 'PAUSED')) $status = 'paused';
                        }
                        if (str_contains($line, 'DISPLAY_NAME')) {
                            $displayName = trim(substr($line, strpos($line, ':') + 1));
                        }
                    }
                    $service = ['name' => $svcName, 'display' => $displayName, 'status' => $status];
                    break;
                }
            }

            // Jika service tidak ada, cek apakah port aktif (proses berjalan tanpa service)
            $anyPort = in_array(true, $portInfo, true);
            if (!$found && $anyPort) {
                $service = ['name' => '(proses)', 'display' => $def['label'], 'status' => 'running'];
                $found = true;
            }

            $services[] = [
                'key'     => $key,
                'label'   => $def['label'],
                'found'   => $found,
                'service' => $service,
                'ports'   => $portInfo,
                'running' => $service !== null && $service['status'] === 'running',
            ];
        }

        return ['services' => $services, 'php' => PHP_VERSION];
    }

    /** Start layanan. */
    public static function start(array $args): array
    {
        $key = (string) ($args['service'] ?? '');
        $def = self::SERVICES[$key] ?? null;
        if ($def === null) throw new ApiError('Layanan tidak dikenal.', 400);

        foreach ($def['name'] as $svcName) {
            $out = [];
            $code = 0;
            @exec('sc query "' . $svcName . '" 2>&1', $out, $code);
            if ($code === 0) {
                // Service ada — start via sc
                $start = [];
                $sc = 0;
                @exec('sc start "' . $svcName . '" 2>&1', $start, $sc);
                if ($sc === 0) {
                    Core::log('service.start', $svcName, 'info');
                    return ['ok' => true, 'service' => $svcName, 'action' => 'start'];
                }
                throw new ApiError('Gagal start: ' . implode("\n", $start), 500);
            }
        }

        throw new ApiError('Service tidak ditemukan di sistem.', 404);
    }

    /** Stop layanan. */
    public static function stop(array $args): array
    {
        $key = (string) ($args['service'] ?? '');
        $def = self::SERVICES[$key] ?? null;
        if ($def === null) throw new ApiError('Layanan tidak dikenal.', 400);

        foreach ($def['name'] as $svcName) {
            $out = [];
            $code = 0;
            @exec('sc query "' . $svcName . '" 2>&1', $out, $code);
            if ($code === 0) {
                $stop = [];
                $sc = 0;
                @exec('sc stop "' . $svcName . '" 2>&1', $stop, $sc);
                // sc stop sering return 1062 (already stopped) — bukan error
                Core::log('service.stop', $svcName, 'warn');
                return ['ok' => true, 'service' => $svcName, 'action' => 'stop'];
            }
        }

        throw new ApiError('Service tidak ditemukan di sistem.', 404);
    }

    /** Status detail satu layanan. */
    public static function status(array $args): array
    {
        $key = (string) ($args['service'] ?? '');
        $def = self::SERVICES[$key] ?? null;
        if ($def === null) throw new ApiError('Layanan tidak dikenal.', 400);

        $portInfo = [];
        foreach ($def['ports'] as $port) {
            $portInfo[$port] = self::isPortListening($port);
        }

        return [
            'key'   => $key,
            'label' => $def['label'],
            'ports' => $portInfo,
        ];
    }

    /** Cek apakah port sedang listening. */
    private static function isPortListening(int $port): bool
    {
        $out = [];
        $code = 0;
        @exec('netstat -ano 2>nul | findstr ":(' . $port . ').*LISTENING"', $out, $code);
        if ($code === 0 && count($out) > 0) return true;

        // Fallback: cek via PowerShell
        $ps = [];
        $pc = 0;
        @exec('powershell -NoProfile -Command "(Get-NetTCPConnection -LocalPort ' . $port . ' -State Listen -ErrorAction SilentlyContinue | Measure-Object).Count" 2>nul', $ps, $pc);
        return trim(implode('', $ps)) === '1';
    }
}
