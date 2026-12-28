<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;
use App\Sql;

/** Aksi manajemen database (schema). */
final class Database
{
    public static function list(array $args): array
    {
        $rows = Db::fetchAll(
            'SELECT s.SCHEMA_NAME AS name,
                    s.DEFAULT_CHARACTER_SET_NAME AS charset,
                    s.DEFAULT_COLLATION_NAME AS collation,
                    COALESCE(t.cnt, 0) AS tables,
                    COALESCE(t.rc, 0) AS row_count,
                    COALESCE(t.sz, 0) AS size,
                    CASE WHEN EXISTS (
                        SELECT 1 FROM information_schema.VIEWS v WHERE v.TABLE_SCHEMA = s.SCHEMA_NAME
                    ) THEN 1 ELSE 0 END AS has_views
             FROM information_schema.SCHEMATA s
             LEFT JOIN (
                 SELECT TABLE_SCHEMA,
                        SUM(TABLE_TYPE = \'BASE TABLE\') AS cnt,
                        SUM(COALESCE(TABLE_ROWS, 0)) AS rc,
                        SUM(COALESCE(DATA_LENGTH, 0) + COALESCE(INDEX_LENGTH, 0)) AS sz
                 FROM information_schema.TABLES
                 GROUP BY TABLE_SCHEMA
             ) t ON t.TABLE_SCHEMA = s.SCHEMA_NAME
             ORDER BY s.SCHEMA_NAME'
        );
        $current = Db::meta()['database'] ?? '';
        return ['databases' => $rows, 'current' => $current];
    }

    /** Pencarian cepat database & tabel (dipakai kotak pencarian global). */
    public static function search(array $args): array
    {
        $q = trim((string) ($args['q'] ?? ''));
        if ($q === '') {
            return ['databases' => [], 'tables' => []];
        }
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $dbs = Db::all(
            'SELECT SCHEMA_NAME AS name FROM information_schema.SCHEMATA
             WHERE SCHEMA_NAME LIKE ? ORDER BY SCHEMA_NAME LIMIT 15',
            [$like]
        );
        $tables = Db::all(
            "SELECT TABLE_SCHEMA AS `db`, TABLE_NAME AS name, TABLE_TYPE AS type
             FROM information_schema.TABLES
             WHERE TABLE_NAME LIKE ? AND TABLE_SCHEMA NOT IN ('information_schema', 'performance_schema', 'sys')
             ORDER BY TABLE_NAME LIMIT 30",
            [$like]
        );
        return ['databases' => $dbs, 'tables' => $tables, 'q' => $q];
    }

    public static function create(array $args): array
    {
        $name = trim((string) ($args['name'] ?? ''));
        if ($name === '') {
            throw ApiError::badRequest('Nama database wajib diisi.');
        }
        $charset = preg_match('/^[a-z0-9_]+$/i', (string) ($args['charset'] ?? '')) ? $args['charset'] : 'utf8mb4';
        $collation = preg_match('/^[a-z0-9_]+$/i', (string) ($args['collation'] ?? '')) ? $args['collation'] : 'utf8mb4_general_ci';

        $id = Db::dbId($name);
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        Db::exec("CREATE DATABASE {$id} CHARACTER SET {$charset} COLLATE {$collation}");
        Core::log('db.create', $name, 'warn');
        return ['created' => $name];
    }

    public static function drop(array $args): array
    {
        $name = (string) ($args['name'] ?? '');
        if ($name === '') {
            throw ApiError::badRequest('Nama database wajib diisi.');
        }
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $id = Db::dbId($name);
        $confirm = (string) ($args['confirm'] ?? '');
        if ($confirm !== $name) {
            throw ApiError::badRequest('Konfirmasi nama database tidak cocok.');
        }
        Db::exec("DROP DATABASE {$id}");
        Core::log('db.drop', $name, 'warn');
        return ['dropped' => $name];
    }

    public static function rename(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $from = trim((string) ($args['from'] ?? ''));
        $to = trim((string) ($args['to'] ?? ''));
        if ($from === '' || $to === '') {
            throw ApiError::badRequest('Nama lama dan baru wajib diisi.');
        }
        throw ApiError::badRequest('MySQL tidak mendukung RENAME DATABASE. Buat database tujuan dan pindahkan objek secara terpisah.');
    }

    public static function optimize(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $db = (string) ($args['db'] ?? '');
        $id = Db::dbId($db);
        $tables = self::baseTables($db);
        $done = 0;
        $errors = [];
        foreach ($tables as $t) {
            try {
                $rows = Db::fetchAll('OPTIMIZE TABLE ' . $id . '.' . Db::id($t, 'tabel'));
                $failed = array_filter($rows, static fn ($row) => strtolower((string) ($row['Msg_type'] ?? '')) === 'error');
                if ($failed) {
                    $errors[] = ['table' => $t, 'status' => (string) (reset($failed)['Msg_text'] ?? 'Optimasi gagal.')];
                } else {
                    $done++;
                }
            } catch (\Throwable $e) {
                $errors[] = ['table' => $t, 'status' => Db::cleanError($e->getMessage())];
            }
        }
        Core::log('db.optimize', $db . " ({$done} tabel)");
        return ['optimized' => $done, 'total' => count($tables), 'errors' => $errors];
    }

    public static function check(array $args): array
    {
        $db = (string) ($args['db'] ?? '');
        $id = Db::dbId($db);
        $tables = self::baseTables($db);
        $results = [];
        foreach ($tables as $t) {
            try {
                $rows = Db::fetchAll('CHECK TABLE ' . $id . '.' . Db::id($t, 'tabel'));
                $last = $rows ? $rows[array_key_last($rows)] : [];
                $errors = array_filter($rows, static fn ($row) => strtolower((string) ($row['Msg_type'] ?? '')) === 'error');
                $results[] = [
                    'table'  => $t,
                    'status' => $last['Msg_text'] ?? ($last['Comment'] ?? ''),
                    'ok'     => $rows !== [] && $errors === [],
                ];
            } catch (\Throwable $e) {
                $results[] = ['table' => $t, 'status' => Db::cleanError($e->getMessage()), 'ok' => false];
            }
        }
        return ['results' => $results, 'total' => count($results)];
    }

    public static function stats(array $args): array
    {
        $db = (string) ($args['db'] ?? '');
        $tables = Db::all(
            "SELECT TABLE_NAME AS name, TABLE_TYPE AS type, ENGINE AS engine,
                    TABLE_ROWS AS row_estimate, DATA_LENGTH AS data_length, INDEX_LENGTH AS index_length,
                    TABLE_COLLATION AS collation, TABLE_COMMENT AS comment,
                    AUTO_INCREMENT AS auto_increment, CREATE_TIME, UPDATE_TIME, CHECK_TIME
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?
             ORDER BY TABLE_NAME",
            [$db]
        );
        $total = 0;
        foreach ($tables as $t) {
            $total += (int) ($t['data_length'] ?? 0) + (int) ($t['index_length'] ?? 0);
        }
        return ['tables' => $tables, 'totalSize' => $total, 'db' => $db];
    }

    /** @return string[] */
    public static function baseTables(string $db): array
    {
        $rows = Db::all(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME",
            [$db]
        );
        return array_column($rows, 'name');
    }
}
