<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Db;

/** Aksi perbandingan struktur & data antar database. */
final class DatabaseCompare
{
    /** Bandingkan struktur 2 database. */
    public static function structure(array $args): array
    {
        $db1 = Db::id((string) ($args['db1'] ?? ''));
        $db2 = Db::id((string) ($args['db2'] ?? ''));

        if ($db1 === $db2) {
            throw new ApiError('Database harus berbeda.', 400);
        }

        // Cek eksis
        foreach ([$db1, $db2] as $db) {
            $exists = Db::fetchValue('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$db]);
            if ($exists === null) {
                throw new ApiError("Database '{$db}' tidak ditemukan.", 404);
            }
        }

        $tables1 = self::getTables($db1);
        $tables2 = self::getTables($db2);

        $onlyIn1 = array_diff(array_keys($tables1), array_keys($tables2));
        $onlyIn2 = array_diff(array_keys($tables2), array_keys($tables1));
        $common  = array_intersect(array_keys($tables1), array_keys($tables2));

        $tableDiffs = [];
        foreach ($common as $table) {
            $cols1 = self::getColumns($db1, $table);
            $cols2 = self::getColumns($db2, $table);

            $colNames1 = array_column($cols1, 'name');
            $colNames2 = array_column($cols2, 'name');

            $colOnly1 = array_diff($colNames1, $colNames2);
            $colOnly2 = array_diff($colNames2, $colNames1);
            $colCommon = array_intersect($colNames1, $colNames2);

            $colDiffs = [];
            foreach ($colCommon as $col) {
                $c1 = $cols1[array_search($col, $colNames1)];
                $c2 = $cols2[array_search($col, $colNames2)];
                $diffs = [];
                foreach (['type', 'nullable', 'default', 'key', 'extra'] as $prop) {
                    $v1 = $c1[$prop] ?? '';
                    $v2 = $c2[$prop] ?? '';
                    if ((string)$v1 !== (string)$v2) {
                        $diffs[$prop] = ['db1' => $v1, 'db2' => $v2];
                    }
                }
                if ($diffs) $colDiffs[$col] = $diffs;
            }

            // Index comparison
            $idx1 = self::getIndexes($db1, $table);
            $idx2 = self::getIndexes($db2, $table);
            $idxNames1 = array_column($idx1, 'name');
            $idxNames2 = array_column($idx2, 'name');
            $idxOnly1 = array_diff($idxNames1, $idxNames2);
            $idxOnly2 = array_diff($idxNames2, $idxNames1);

            // Engine/charset
            $meta1 = $tables1[$table];
            $meta2 = $tables2[$table];
            $metaDiffs = [];
            foreach (['engine', 'collation', 'comment'] as $prop) {
                if (($meta1[$prop] ?? '') !== ($meta2[$prop] ?? '')) {
                    $metaDiffs[$prop] = ['db1' => $meta1[$prop] ?? '', 'db2' => $meta2[$prop] ?? ''];
                }
            }

            if ($colOnly1 || $colOnly2 || $colDiffs || $idxOnly1 || $idxOnly2 || $metaDiffs) {
                $tableDiffs[$table] = [
                    'columns_only_db1' => array_values($colOnly1),
                    'columns_only_db2' => array_values($colOnly2),
                    'column_diffs'     => $colDiffs,
                    'indexes_only_db1' => array_values($idxOnly1),
                    'indexes_only_db2' => array_values($idxOnly2),
                    'meta_diffs'       => $metaDiffs,
                ];
            }
        }

        $identical = empty($onlyIn1) && empty($onlyIn2) && empty($tableDiffs);

        return [
            'db1'             => $db1,
            'db2'             => $db2,
            'tables_only_db1' => array_values($onlyIn1),
            'tables_only_db2' => array_values($onlyIn2),
            'common_tables'   => count($common),
            'table_diffs'     => $tableDiffs,
            'identical'       => $identical,
            'summary'         => [
                'only_db1'    => count($onlyIn1),
                'only_db2'    => count($onlyIn2),
                'diff_tables' => count($tableDiffs),
                'total_db1'   => count($tables1),
                'total_db2'   => count($tables2),
            ],
        ];
    }

    /** Bandingkan jumlah baris per tabel. */
    public static function data(array $args): array
    {
        $db1 = Db::id((string) ($args['db1'] ?? ''));
        $db2 = Db::id((string) ($args['db2'] ?? ''));

        $tables1 = array_keys(self::getTables($db1));
        $tables2 = array_keys(self::getTables($db2));
        $common = array_intersect($tables1, $tables2);
        $only1 = array_diff($tables1, $tables2);
        $only2 = array_diff($tables2, $tables1);

        $rowDiffs = [];
        foreach ($common as $table) {
            $count1 = (int) Db::fetchValue('SELECT COUNT(*) FROM ' . Db::id($db1) . '.' . Db::id($table));
            $count2 = (int) Db::fetchValue('SELECT COUNT(*) FROM ' . Db::id($db2) . '.' . Db::id($table));
            if ($count1 !== $count2) {
                $rowDiffs[$table] = ['db1' => $count1, 'db2' => $count2, 'diff' => $count1 - $count2];
            }
        }

        return [
            'db1'            => $db1,
            'db2'            => $db2,
            'tables_only_db1'=> array_values($only1),
            'tables_only_db2'=> array_values($only2),
            'row_diffs'      => $rowDiffs,
            'identical'      => empty($rowDiffs) && empty($only1) && empty($only2),
        ];
    }

    /** Generate SQL sync dari perbandingan struktur. */
    public static function syncSql(array $args): array
    {
        $db1 = Db::id((string) ($args['db1'] ?? ''));
        $db2 = Db::id((string) ($args['db2'] ?? ''));

        $cmp = self::structure(['db1' => $db1, 'db2' => $db2]);
        $statements = [];

        // Buat tabel yang hanya ada di db2
        foreach ($cmp['tables_only_db2'] as $table) {
            $createSql = Db::fetchValue('SHOW CREATE TABLE ' . Db::id($db2) . '.' . Db::id($table));
            if ($createSql) {
                $statements[] = '-- Tabel hanya ada di ' . $db2 . "\n" . $createSql . ';';
            }
        }

        // Kolom tambahan di db2 → tambahkan ke db1
        foreach ($cmp['table_diffs'] as $table => $diff) {
            foreach ($diff['columns_only_db2'] as $col) {
                $colDef = Db::fetchAll('SHOW FULL COLUMNS FROM ' . Db::id($db2) . '.' . Db::id($table) . ' LIKE ' . "'" . str_replace("'", "''", $col) . "'");
                if ($colDef) {
                    $c = $colDef[0];
                    $ddl = "ALTER TABLE " . Db::id($db1) . '.' . Db::id($table)
                        . " ADD COLUMN `" . str_replace('`', '``', $col) . "` "
                        . $c['Type']
                        . ($c['Null'] === 'NO' ? ' NOT NULL' : '')
                        . ($c['Default'] !== null ? ' DEFAULT ' . $c['Default'] : '')
                        . ($c['Extra'] ? ' ' . $c['Extra'] : '')
                        . ';';
                    $statements[] = $ddl;
                }
            }
            // Kolom yang beda tipe
            foreach ($diff['column_diffs'] as $col => $props) {
                if (isset($props['type'])) {
                    $colDef = Db::fetchAll('SHOW FULL COLUMNS FROM ' . Db::id($db2) . '.' . Db::id($table) . ' LIKE ' . "'" . str_replace("'", "''", $col) . "'");
                    if ($colDef) {
                        $c = $colDef[0];
                        $ddl = "ALTER TABLE " . Db::id($db1) . '.' . Db::id($table)
                            . " MODIFY COLUMN `" . str_replace('`', '``', $col) . "` "
                            . $c['Type']
                            . ($c['Null'] === 'NO' ? ' NOT NULL' : '')
                            . ($c['Default'] !== null ? ' DEFAULT ' . $c['Default'] : '')
                            . ($c['Extra'] ? ' ' . $c['Extra'] : '')
                            . ';';
                        $statements[] = $ddl;
                    }
                }
            }
        }

        return [
            'db1'        => $db1,
            'db2'        => $db2,
            'statements' => $statements,
            'count'      => count($statements),
        ];
    }

    /* ---------- helpers ---------- */

    private static function getTables(string $db): array
    {
        $rows = Db::fetchAll(
            'SELECT TABLE_NAME AS name, ENGINE AS engine, TABLE_COLLATION AS collation,
                    TABLE_COMMENT AS comment, TABLE_ROWS AS est_rows
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = "BASE TABLE"
             ORDER BY TABLE_NAME',
            [$db]
        );
        $map = [];
        foreach ($rows as $r) {
            $map[$r['name']] = [
                'engine'    => $r['engine'] ?? '',
                'collation' => $r['collation'] ?? '',
                'comment'   => $r['comment'] ?? '',
                'est_rows'  => (int) ($r['est_rows'] ?? 0),
            ];
        }
        return $map;
    }

    private static function getColumns(string $db, string $table): array
    {
        $rows = Db::fetchAll('SHOW FULL COLUMNS FROM ' . Db::id($db) . '.' . Db::id($table));
        $map = [];
        foreach ($rows as $r) {
            $map[] = [
                'name'     => $r['Field'],
                'type'     => $r['Type'],
                'nullable' => $r['Null'],
                'default'  => $r['Default'],
                'key'      => $r['Key'],
                'extra'    => $r['Extra'],
            ];
        }
        return $map;
    }

    private static function getIndexes(string $db, string $table): array
    {
        $rows = Db::fetchAll('SHOW INDEX FROM ' . Db::id($db) . '.' . Db::id($table));
        $map = [];
        foreach ($rows as $r) {
            $name = $r['Key_name'];
            if (!isset($map[$name])) {
                $map[$name] = [
                    'name'    => $name,
                    'unique'  => (int) $r['Non_unique'] === 0,
                    'columns' => [],
                ];
            }
            $map[$name]['columns'][] = $r['Column_name'];
        }
        return array_values($map);
    }
}
