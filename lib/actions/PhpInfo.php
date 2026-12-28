<?php
declare(strict_types=1);

namespace App\actions;

/** Aksi Info PHP — phpinfo, ekstensi, konfigurasi. */
final class PhpInfo
{
    /** Ringkasan info PHP. */
    public static function overview(array $args): array
    {
        $loaded = get_loaded_extensions();
        sort($loaded);

        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return [
            'php_version'   => PHP_VERSION,
            'sapi'          => PHP_SAPI,
            'os'            => PHP_OS_FAMILY . ' ' . php_uname('r'),
            'arch'          => PHP_INT_SIZE === 8 ? '64-bit' : '32-bit',
            'loaded_ext'    => count($loaded),
            'extensions'    => $loaded,
            'pdo_drivers'   => \PDO::getAvailableDrivers(),
            'loaded_ini'    => php_ini_loaded_file(),
            'scanned_ini'   => php_ini_scanned_files(),
            'disable_funcs' => array_filter($disabled),
            'memory_limit'  => ini_get('memory_limit'),
            'max_execution' => ini_get('max_execution_time'),
            'upload_max'    => ini_get('upload_max_filesize'),
            'post_max'      => ini_get('post_max_size'),
            'display_errors'=> ini_get('display_errors'),
            'error_reporting' => error_reporting(),
            'timezone'      => date_default_timezone_get(),
            'zend_version'  => zend_version(),
        ];
    }

    /** Detail satu ekstensi. */
    public static function extension(array $args): array
    {
        $name = (string) ($args['name'] ?? '');
        if ($name === '') throw new \App\ApiError('Nama ekstensi wajib diisi.', 400);
        if (!extension_loaded($name)) throw new \App\ApiError('Ekstensi tidak dimuat.', 404);

        $funcs = @get_extension_funcs($name) ?: [];
        sort($funcs);

        $constants = [];
        foreach (get_defined_constants(true)['user'] ?? [] as $c => $v) {
            if (str_starts_with($c, strtoupper($name) . '_') || str_starts_with($c, strtoupper(str_replace('-', '_', $name)) . '_')) {
                $constants[$c] = is_scalar($v) ? $v : gettype($v);
            }
        }

        return [
            'name'      => $name,
            'version'   => phpversion($name) ?: '—',
            'functions' => $funcs,
            'constants' => $constants,
        ];
    }

    /** Cari fungsi PHP. */
    public static function search(array $args): array
    {
        $q = strtolower(trim((string) ($args['q'] ?? '')));
        if ($q === '') return ['results' => [], 'count' => 0];

        $results = [];
        $all = get_defined_functions(true);
        foreach ($all['internal'] as $fn) {
            if (str_contains(strtolower($fn), $q)) {
                $results[] = $fn;
                if (count($results) >= 100) break;
            }
        }
        return ['results' => $results, 'count' => count($results)];
    }
}
