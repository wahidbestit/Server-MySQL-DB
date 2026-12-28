<?php
declare(strict_types=1);

namespace App\actions;

use App\Db;

/** Aksi status & monitoring server. */
final class Server
{
    public static function overview(array $args): array
    {
        $vars = [];
        foreach ([
            'version', 'version_comment', 'hostname', 'port', 'socket',
            'datadir', 'basedir', 'tmpdir', 'character_set_server', 'collation_server',
            'max_connections', 'max_allowed_packet', 'thread_cache_size',
            'innodb_buffer_pool_size', 'innodb_log_file_size', 'key_buffer_size',
            'query_cache_type', 'slow_query_log', 'long_query_time', 'log_error',
            'secure_file_priv', 'version_malloc_library', 'protocol_version',
            'sql_mode', 'timezone', 'aria_server_tempdir', 'have_profiling',
        ] as $v) {
            $row = Db::fetchOne("SHOW VARIABLES WHERE Variable_name = " . quote($v));
            $vars[$v] = $row['Value'] ?? null;
        }

        $status = [];
        foreach ([
            'Uptime', 'Threads_connected', 'Threads_running', 'Questions', 'Queries',
            'Slow_queries', 'Com_select', 'Com_insert', 'Com_update', 'Com_delete',
            'Innodb_buffer_pool_reads', 'Innodb_buffer_pool_read_requests',
            'Bytes_sent', 'Bytes_received', 'Connections', 'Aborted_connects',
            'Max_used_connections', 'Open_tables', 'Opened_tables', 'Table_locks_waited',
            'Innodb_row_lock_current_waits', 'Handler_read_first', 'Select_scan',
            'Sort_rows', 'Created_tmp_disk_tables', 'Binlog_cache_disk_use',
        ] as $s) {
            $row = Db::fetchOne("SHOW GLOBAL STATUS WHERE Variable_name = " . quote($s));
            $status[$s] = $row['Value'] ?? null;
        }

        $engines = [];
        try {
            $engines = Db::fetchAll('SHOW ENGINES');
        } catch (\Throwable) {
        }

        $processes = [];
        try {
            $processes = Db::fetchAll('SHOW FULL PROCESSLIST');
        } catch (\Throwable) {
        }

        $dbs = Db::fetchAll(
            'SELECT s.SCHEMA_NAME AS name, s.DEFAULT_CHARACTER_SET_NAME AS charset,
                    s.DEFAULT_COLLATION_NAME AS collation,
                    COALESCE(t.total_rows, 0) AS tables,
                    COALESCE(t.total_size, 0) AS size
             FROM information_schema.SCHEMATA s
             LEFT JOIN (
                 SELECT TABLE_SCHEMA,
                        COUNT(*) AS total_rows,
                        SUM(DATA_LENGTH + INDEX_LENGTH) AS total_size
                 FROM information_schema.TABLES
                 GROUP BY TABLE_SCHEMA
             ) t ON t.TABLE_SCHEMA = s.SCHEMA_NAME
             ORDER BY s.SCHEMA_NAME'
        );

        $replication = [];
        try {
            $replication = Db::fetchAll('SHOW SLAVE STATUS');
        } catch (\Throwable) {
        }
        try {
            $replication = $replication ?: Db::fetchAll('SHOW REPLICA STATUS');
        } catch (\Throwable) {
        }

        return [
            'vars'       => $vars,
            'status'     => $status,
            'engines'    => $engines,
            'processes'  => $processes,
            'databases'  => $dbs,
            'replication'=> $replication,
            'serverTime' => date('c'),
            'php'        => PHP_VERSION,
        ];
    }

    public static function variables(array $args): array
    {
        $like = trim((string) ($args['like'] ?? ''));
        $like = str_replace(['%', '_'], ['\\%', '\\_'], $like);
        // MySQL 8.0+: pakai performance_schema; fallback ke information_schema
        $sql = 'SELECT VARIABLE_NAME AS `Variable_name`, VARIABLE_VALUE AS `Value`
                FROM performance_schema.global_variables';
        $params = [];
        if ($like !== '') {
            $sql .= ' WHERE VARIABLE_NAME LIKE ?';
            $params[] = '%' . $like . '%';
        }
        $sql .= ' ORDER BY VARIABLE_NAME';
        try {
            $rows = Db::all($sql, $params);
        } catch (\Throwable) {
            // Fallback untuk MySQL < 8.0 / MariaDB
            $sql = 'SELECT VARIABLE_NAME AS `Variable_name`, VARIABLE_VALUE AS `Value`
                    FROM information_schema.GLOBAL_VARIABLES';
            if ($like !== '') {
                $sql .= ' WHERE VARIABLE_NAME LIKE ?';
            }
            $sql .= ' ORDER BY VARIABLE_NAME';
            $rows = Db::all($sql, $params);
        }
        return ['rows' => $rows, 'count' => count($rows)];
    }

    public static function statusVars(array $args): array
    {
        $like = trim((string) ($args['like'] ?? ''));
        $like = str_replace(['%', '_'], ['\\%', '\\_'], $like);
        $sql = 'SELECT VARIABLE_NAME AS `Variable_name`, VARIABLE_VALUE AS `Value`
                FROM performance_schema.global_status';
        $params = [];
        if ($like !== '') {
            $sql .= ' WHERE VARIABLE_NAME LIKE ?';
            $params[] = '%' . $like . '%';
        }
        $sql .= ' ORDER BY VARIABLE_NAME';
        try {
            $rows = Db::all($sql, $params);
        } catch (\Throwable) {
            $sql = 'SELECT VARIABLE_NAME AS `Variable_name`, VARIABLE_VALUE AS `Value`
                    FROM information_schema.GLOBAL_STATUS';
            if ($like !== '') {
                $sql .= ' WHERE VARIABLE_NAME LIKE ?';
            }
            $sql .= ' ORDER BY VARIABLE_NAME';
            $rows = Db::all($sql, $params);
        }
        return ['rows' => $rows, 'count' => count($rows)];
    }

    public static function processes(array $args): array
    {
        $rows = Db::fetchAll('SHOW FULL PROCESSLIST');
        return ['rows' => $rows, 'count' => count($rows)];
    }

    public static function kill(array $args): array
    {
        $id = (int) ($args['id'] ?? 0);
        if ($id <= 0) {
            throw \App\ApiError::badRequest('ID proses tidak valid.');
        }
        $me = (int) Db::fetchValue('SELECT CONNECTION_ID()');
        if ($id === $me) {
            throw \App\ApiError::forbidden('Tidak bisa mematikan koneksi aktif Anda sendiri.');
        }
        Db::exec('KILL ' . $id);
        \App\Core::log('server.kill', 'id=' . $id, 'warn');
        return ['killed' => $id];
    }

    public static function engines(array $args): array
    {
        return ['rows' => Db::fetchAll('SHOW ENGINES')];
    }

    public static function grants(array $args): array
    {
        $rows = [];
        try {
            $rows = Db::fetchAll('SHOW GRANTS');
        } catch (\Throwable $e) {
            throw new \App\ApiError(Db::cleanError($e->getMessage()), 400);
        }
        return ['rows' => $rows];
    }

    public static function extensions(array $args): array
    {
        $ext = get_loaded_extensions();
        sort($ext);
        return [
            'extensions' => $ext,
            'pdo_drivers' => \PDO::getAvailableDrivers(),
            'php' => PHP_VERSION,
            'sapi' => PHP_SAPI,
        ];
    }
}

/** Helper kutip string literal untuk bagian WHERE yang sudah aman. */
function quote(string $value): string
{
    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], $value) . "'";
}
