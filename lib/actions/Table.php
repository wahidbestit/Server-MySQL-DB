<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;

/** Aksi struktur tabel. */
final class Table
{
    private static function pair(array $args): array
    {
        $db = trim((string) ($args['db'] ?? ''));
        $table = trim((string) ($args['table'] ?? ''));
        if ($db === '' || $table === '') {
            throw ApiError::badRequest('Database dan tabel wajib diisi.');
        }
        return [$db, $table];
    }

    public static function list(array $args): array
    {
        $db = trim((string) ($args['db'] ?? ''));
        $rows = Db::all(
            "SELECT TABLE_NAME AS name, TABLE_TYPE AS type, ENGINE AS engine,
                    TABLE_ROWS AS row_estimate, DATA_LENGTH AS data_length,
                    INDEX_LENGTH AS index_length, TABLE_COLLATION AS collation,
                    TABLE_COMMENT AS comment, AUTO_INCREMENT AS auto_increment,
                    CREATE_TIME, UPDATE_TIME
             FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?
             ORDER BY TABLE_NAME",
            [$db]
        );
        $current = Db::meta()['database'] ?? '';
        return ['tables' => $rows, 'db' => $db, 'current' => $current];
    }

    public static function structure(array $args): array
    {
        [$db, $table] = self::pair($args);
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');

        $exists = Db::value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?",
            [$db, $table]
        );
        if (!$exists) {
            throw ApiError::notFound("Tabel `{$table}` tidak ditemukan di `{$db}`.");
        }

        $columns = Db::fetchAll("SHOW FULL COLUMNS FROM {$tid} FROM {$sid}");
        $indexes = Db::fetchAll("SHOW INDEX FROM {$tid} FROM {$sid}");
        $status = Db::value(
            "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?",
            [$db, $table]
        ) ? Db::tableStatus($db, $table) : null;

        // Kelompokkan indeks
        $idxMap = [];
        foreach ($indexes as $ix) {
            $key = (string) $ix['Key_name'];
            if (!isset($idxMap[$key])) {
                $idxMap[$key] = [
                    'name'    => $key,
                    'unique'  => (int) $ix['Non_unique'] === 0,
                    'primary' => $key === 'PRIMARY',
                    'type'    => (string) ($ix['Index_type'] ?? ''),
                    'columns' => [],
                ];
            }
            $idxMap[$key]['columns'][] = [
                'column'    => $ix['Column_name'],
                'position'  => (int) $ix['Seq_in_index'],
                'sub_part'  => $ix['Sub_part'],
                'collation' => $ix['Collation'],
                'nullable'  => $ix['Null'] === 'YES',
            ];
        }
        foreach ($idxMap as &$ix) {
            usort($ix['columns'], static fn ($a, $b) => $a['position'] <=> $b['position']);
        }
        unset($ix);

        $triggers = [];
        try {
            $triggers = Db::fetchAll(
                "SELECT TRIGGER_NAME, EVENT_MANIPULATION, ACTION_TIMING, ACTION_STATEMENT
                 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = {$sid}"
            );
        } catch (\Throwable) {
        }

        $foreignKeys = Db::all(
            "SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME,
                    r.DELETE_RULE, r.UPDATE_RULE
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS r
               ON r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
             WHERE k.TABLE_SCHEMA = ? AND k.TABLE_NAME = ?
               AND k.REFERENCED_TABLE_NAME IS NOT NULL",
            [$db, $table]
        );

        $create = Db::fetchOne("SHOW CREATE TABLE {$sid}.{$tid}");

        return [
            'db'          => $db,
            'table'       => $table,
            'columns'     => $columns,
            'indexes'     => array_values($idxMap),
            'foreignKeys' => $foreignKeys,
            'triggers'    => $triggers,
            'status'      => $status,
            'ddl'         => $create['Create Table'] ?? ($create['Create View'] ?? ''),
        ];
    }

    public static function ddl(array $args): array
    {
        [$db, $table] = self::pair($args);
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        $row = Db::fetchOne("SHOW CREATE TABLE {$sid}.{$tid}");
        return ['ddl' => $row['Create Table'] ?? ($row['Create View'] ?? ''), 'db' => $db, 'table' => $table];
    }

    public static function status(array $args): array
    {
        [$db, $table] = self::pair($args);
        $sid = Db::dbId($db);
        return ['status' => Db::tableStatus($db, $table)];
    }

    public static function create(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $db = trim((string) ($args['db'] ?? ''));
        $name = trim((string) ($args['name'] ?? ''));
        $columns = $args['columns'] ?? [];
        if ($db === '' || $name === '') {
            throw ApiError::badRequest('Database dan nama tabel wajib diisi.');
        }
        if (!Db::isSafeName($name)) {
            throw ApiError::badRequest('Nama tabel tidak valid.');
        }
        if (!is_array($columns) || count($columns) === 0) {
            throw ApiError::badRequest('Minimal satu kolom diperlukan.');
        }

        $defs = [];
        $pk = [];
        foreach ($columns as $col) {
            $cname = trim((string) ($col['name'] ?? ''));
            if (!Db::isSafeName($cname)) {
                throw ApiError::badRequest("Nama kolom tidak valid: {$cname}");
            }
            $type = strtoupper(preg_replace('/[^A-Za-z0-9() ,]/', '', (string) ($col['type'] ?? 'VARCHAR(255)')));
            if ($type === '') {
                $type = 'VARCHAR(255)';
            }
            $line = Db::id($cname, 'kolom') . ' ' . $type;
            $line .= !empty($col['nullable']) ? ' NULL' : ' NOT NULL';
            if (!empty($col['default']) && (string) $col['default'] !== '') {
                $dv = (string) $col['default'];
                $line .= ' DEFAULT ' . (preg_match('/^(NULL|CURRENT_TIMESTAMP|NOW\(\))$/i', $dv)
                    ? strtoupper($dv)
                    : "'" . str_replace("'", "''", $dv) . "'");
            } elseif (empty($col['nullable']) && stripos($type, 'timestamp') !== false) {
                $line .= ' DEFAULT CURRENT_TIMESTAMP';
            }
            if (!empty($col['auto'])) {
                $line .= ' AUTO_INCREMENT';
            }
            if (!empty($col['comment'])) {
                $line .= " COMMENT '" . str_replace("'", "''", (string) $col['comment']) . "'";
            }
            $defs[] = $line;
            if (!empty($col['pk'])) {
                $pk[] = Db::id($cname, 'kolom');
            }
        }
        if ($pk) {
            $defs[] = 'PRIMARY KEY (' . implode(', ', $pk) . ')';
        }
        foreach (($args['indexes'] ?? []) as $ix) {
            $ixName = trim((string) ($ix['name'] ?? ''));
            $ixCols = $ix['columns'] ?? [];
            if ($ixName === '' || !is_array($ixCols) || !$ixCols) {
                continue;
            }
            if (!Db::isSafeName($ixName)) {
                throw ApiError::badRequest("Nama indeks tidak valid: {$ixName}");
            }
            $cols = implode(', ', array_map(
                static fn ($c) => Db::id((string) $c, 'kolom'),
                $ixCols
            ));
            $unique = !empty($ix['unique']) ? 'UNIQUE ' : '';
            $defs[] = "{$unique}INDEX `{$ixName}` ({$cols})";
        }

        $engine = preg_match('/^[A-Za-z0-9_]+$/', (string) ($args['engine'] ?? '')) ? $args['engine'] : 'InnoDB';
        $charset = preg_match('/^[a-z0-9_]+$/i', (string) ($args['charset'] ?? '')) ? $args['charset'] : 'utf8mb4';
        $collation = preg_match('/^[a-z0-9_]+$/i', (string) ($args['collation'] ?? '')) ? $args['collation'] : 'utf8mb4_general_ci';
        $comment = str_replace("'", "''", (string) ($args['comment'] ?? ''));

        $sql = 'CREATE TABLE ' . Db::id($db, 'database') . '.' . Db::id($name, 'tabel')
            . " (\n  " . implode(",\n  ", $defs) . "\n) ENGINE={$engine} DEFAULT CHARSET={$charset} COLLATE={$collation}";
        if ($comment !== '') {
            $sql .= " COMMENT='{$comment}'";
        }

        Db::exec($sql);
        Core::log('table.create', "{$db}.{$name}", 'warn');
        return ['created' => $name, 'ddl' => $sql];
    }

    public static function alter(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        $ops = $args['ops'] ?? [];
        if (!is_array($ops) || !$ops) {
            throw ApiError::badRequest('Tidak ada perubahan.');
        }

        $parts = [];
        foreach ($ops as $op) {
            $action = strtoupper((string) ($op['action'] ?? ''));
            switch ($action) {
                case 'ADD_COLUMN':
                    $cname = trim((string) ($op['name'] ?? ''));
                    if (!Db::isSafeName($cname)) {
                        throw ApiError::badRequest("Nama kolom tidak valid: {$cname}");
                    }
                    $type = strtoupper(preg_replace('/[^A-Za-z0-9() ,]/', '', (string) ($op['type'] ?? 'VARCHAR(255)')));
                    $line = 'ADD COLUMN ' . Db::id($cname, 'kolom') . ' ' . ($type ?: 'VARCHAR(255)');
                    $line .= empty($op['nullable']) ? ' NOT NULL' : ' NULL';
                    if (!empty($op['default']) && (string) $op['default'] !== '') {
                        $dv = (string) $op['default'];
                        $line .= ' DEFAULT ' . (preg_match('/^(NULL|CURRENT_TIMESTAMP)$/i', $dv)
                            ? strtoupper($dv)
                            : "'" . str_replace("'", "''", $dv) . "'");
                    }
                    if (!empty($op['auto'])) {
                        $line .= ' AUTO_INCREMENT';
                    }
                    if (!empty($op['after']) && Db::isSafeName((string) $op['after'])) {
                        $line .= ' AFTER ' . Db::id((string) $op['after'], 'kolom');
                    } elseif (!empty($op['first'])) {
                        $line .= ' FIRST';
                    }
                    $parts[] = $line;
                    break;

                case 'DROP_COLUMN':
                    $cname = (string) ($op['name'] ?? '');
                    $parts[] = 'DROP COLUMN ' . Db::id($cname, 'kolom');
                    break;

                case 'RENAME_COLUMN':
                    $old = (string) ($op['old'] ?? '');
                    $new = trim((string) ($op['new'] ?? ''));
                    if (!Db::isSafeName($new)) {
                        throw ApiError::badRequest("Nama kolom baru tidak valid: {$new}");
                    }
                    $type = strtoupper(preg_replace('/[^A-Za-z0-9() ,]/', '', (string) ($op['type'] ?? 'VARCHAR(255)')));
                    $parts[] = 'CHANGE COLUMN ' . Db::id($old, 'kolom') . ' ' . Db::id($new, 'kolom') . ' ' . ($type ?: 'VARCHAR(255)')
                        . (empty($op['nullable']) ? ' NOT NULL' : ' NULL');
                    break;

                case 'MODIFY_COLUMN':
                    $cname = (string) ($op['name'] ?? '');
                    $type = strtoupper(preg_replace('/[^A-Za-z0-9() ,]/', '', (string) ($op['type'] ?? 'VARCHAR(255)')));
                    $line = 'MODIFY COLUMN ' . Db::id($cname, 'kolom') . ' ' . ($type ?: 'VARCHAR(255)');
                    $line .= empty($op['nullable']) ? ' NOT NULL' : ' NULL';
                    if (array_key_exists('default', $op)) {
                        $dv = (string) $op['default'];
                        $line .= $dv === '' ? ' DEFAULT NULL' : ' DEFAULT ' . (preg_match('/^(NULL|CURRENT_TIMESTAMP)$/i', $dv)
                            ? strtoupper($dv)
                            : "'" . str_replace("'", "''", $dv) . "'");
                    }
                    $parts[] = $line;
                    break;

                case 'ADD_INDEX':
                    $ixName = trim((string) ($op['name'] ?? ''));
                    $cols = $op['columns'] ?? [];
                    if (!Db::isSafeName($ixName) || !is_array($cols) || !$cols) {
                        throw ApiError::badRequest('Definisi indeks tidak valid.');
                    }
                    $colList = implode(', ', array_map(static fn ($c) => Db::id((string) $c, 'kolom'), $cols));
                    $parts[] = (!empty($op['unique']) ? 'ADD UNIQUE INDEX ' : 'ADD INDEX ')
                        . Db::id($ixName, 'indeks') . " ({$colList})";
                    break;

                case 'DROP_INDEX':
                    $ixName = (string) ($op['name'] ?? '');
                    if ($ixName === 'PRIMARY') {
                        $parts[] = 'DROP PRIMARY KEY';
                    } else {
                        $parts[] = 'DROP INDEX ' . Db::id($ixName, 'indeks');
                    }
                    break;

                case 'ADD_PRIMARY':
                    $cols = $op['columns'] ?? [];
                    $colList = implode(', ', array_map(static fn ($c) => Db::id((string) $c, 'kolom'), $cols));
                    $parts[] = "ADD PRIMARY KEY ({$colList})";
                    break;

                case 'ENGINE':
                    $engine = preg_match('/^[A-Za-z0-9_]+$/', (string) ($op['value'] ?? '')) ? $op['value'] : 'InnoDB';
                    $parts[] = "ENGINE={$engine}";
                    break;

                case 'COMMENT':
                    $c = str_replace("'", "''", (string) ($op['value'] ?? ''));
                    $parts[] = "COMMENT='{$c}'";
                    break;

                default:
                    throw ApiError::badRequest("Operasi tidak dikenal: {$action}");
            }
        }

        $sql = "ALTER TABLE {$sid}.{$tid}\n  " . implode(",\n  ", $parts);
        Db::exec($sql);
        Core::log('table.alter', "{$db}.{$table} :: " . Sql::preview($sql, 200), 'warn');
        return ['altered' => true, 'ddl' => $sql];
    }

    public static function drop(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        if ((string) ($args['confirm'] ?? '') !== $table) {
            throw ApiError::badRequest('Konfirmasi nama tabel tidak cocok.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        Db::exec("DROP TABLE {$sid}.{$tid}");
        Core::log('table.drop', "{$db}.{$table}", 'warn');
        return ['dropped' => $table];
    }

    public static function truncate(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        if ((string) ($args['confirm'] ?? '') !== $table) {
            throw ApiError::badRequest('Konfirmasi nama tabel tidak cocok.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        Db::exec("TRUNCATE TABLE {$sid}.{$tid}");
        Core::log('table.truncate', "{$db}.{$table}", 'warn');
        return ['truncated' => $table];
    }

    public static function rename(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        $new = trim((string) ($args['new'] ?? ''));
        if (!Db::isSafeName($new)) {
            throw ApiError::badRequest('Nama tabel baru tidak valid.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        $nid = Db::id($new, 'tabel');
        Db::exec("ALTER TABLE {$sid}.{$tid} RENAME TO {$sid}.{$nid}");
        Core::log('table.rename', "{$db}.{$table} -> {$new}", 'warn');
        return ['renamed' => $new];
    }

    public static function copy(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        $new = trim((string) ($args['new'] ?? ''));
        if (!Db::isSafeName($new)) {
            throw ApiError::badRequest('Nama tabel salinan tidak valid.');
        }
        $withData = !empty($args['withData']);
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        $nid = Db::id($new, 'tabel');
        $columns = [];
        if ($withData) {
            foreach (Db::fetchAll("SHOW FULL COLUMNS FROM {$tid} FROM {$sid}") as $column) {
                if (preg_match('/\b(?:VIRTUAL|STORED) GENERATED\b/i', (string) ($column['Extra'] ?? ''))) {
                    continue;
                }
                $columns[] = Db::id((string) $column['Field'], 'kolom');
            }
            if (!$columns) {
                throw ApiError::badRequest('Tidak ada kolom yang dapat disalin.');
            }
        }
        Db::exec("CREATE TABLE {$sid}.{$nid} LIKE {$sid}.{$tid}");
        if ($withData) {
            $list = implode(', ', $columns);
            try {
                Db::exec("INSERT INTO {$sid}.{$nid} ({$list}) SELECT {$list} FROM {$sid}.{$tid}");
            } catch (\Throwable $e) {
                throw ApiError::error('Struktur salinan sudah dibuat, tetapi penyalinan data gagal. Periksa tabel tujuan. ' . Db::cleanError($e->getMessage()));
            }
        }
        Core::log('table.copy', "{$db}.{$table} -> {$new}", 'warn');
        return ['copied' => $new, 'withData' => $withData];
    }

    public static function empty(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        if ((string) ($args['confirm'] ?? '') !== $table) {
            throw ApiError::badRequest('Konfirmasi nama tabel tidak cocok.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        $affected = Db::exec("DELETE FROM {$sid}.{$tid}");
        Core::log('table.empty', "{$db}.{$table} rows={$affected}", 'warn');
        return ['deleted' => $affected];
    }

    public static function maintenance(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        [$db, $table] = self::pair($args);
        $op = strtoupper((string) ($args['op'] ?? 'OPTIMIZE'));
        if (!in_array($op, ['OPTIMIZE', 'CHECK', 'REPAIR', 'ANALYZE'], true)) {
            throw ApiError::badRequest('Operasi maintenance tidak valid.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');
        $rows = Db::fetchAll("{$op} TABLE {$sid}.{$tid}");
        Core::log('table.maintenance', "{$op} {$db}.{$table}");
        return ['op' => $op, 'rows' => $rows];
    }
}

/** Escape nilai string untuk literal SQL (dipakai pada LIKE/IN yang sudah dibatasi). */
function this_escape(string $value): string
{
    return str_replace(["\\", "'"], ["\\\\", "\\'"], $value);
}
