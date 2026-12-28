<?php
declare(strict_types=1);

namespace App\actions;

use App\Db;

/** Aksi autocomplete SQL — keyword, tabel, kolom. */
final class SqlAutocomplete
{
    private const KEYWORDS = [
        'SELECT', 'FROM', 'WHERE', 'INSERT', 'INTO', 'VALUES', 'UPDATE', 'SET',
        'DELETE', 'CREATE', 'ALTER', 'DROP', 'TABLE', 'DATABASE', 'INDEX', 'VIEW',
        'TRIGGER', 'PROCEDURE', 'FUNCTION', 'EVENT', 'IF', 'ELSE', 'THEN', 'BEGIN',
        'END', 'DECLARE', 'CURSOR', 'HANDLER', 'LOOP', 'WHILE', 'REPEAT', 'LEAVE',
        'ITERATE', 'CASE', 'WHEN', 'AND', 'OR', 'NOT', 'NULL', 'IS', 'IN', 'LIKE',
        'BETWEEN', 'EXISTS', 'JOIN', 'LEFT', 'RIGHT', 'INNER', 'OUTER', 'FULL',
        'CROSS', 'ON', 'USING', 'GROUP', 'BY', 'ORDER', 'HAVING', 'LIMIT', 'OFFSET',
        'UNION', 'ALL', 'DISTINCT', 'AS', 'ASC', 'DESC', 'PRIMARY', 'KEY', 'FOREIGN',
        'REFERENCES', 'UNIQUE', 'CHECK', 'DEFAULT', 'AUTO_INCREMENT', 'COMMENT',
        'ENGINE', 'CHARSET', 'CHARACTER', 'COLLATE', 'CONSTRAINT', 'CASCADE',
        'RESTRICT', 'GRANT', 'REVOKE', 'COMMIT', 'ROLLBACK', 'TRANSACTION',
        'SAVEPOINT', 'RELEASE', 'START', 'LOCK', 'UNLOCK', 'EXPLAIN', 'ANALYZE',
        'OPTIMIZE', 'CHECK', 'REPAIR', 'RENAME', 'TO', 'ADD', 'COLUMN', 'CHANGE',
        'MODIFY', 'FIRST', 'AFTER', 'TRUNCATE', 'SHOW', 'DESCRIBE', 'DESC',
        'USE', 'FLUSH', 'PRIVILEGES', 'WITH', 'RECURSIVE', 'RETURN', 'RETURNS',
        'INTEGER', 'INT', 'TINYINT', 'SMALLINT', 'MEDIUMINT', 'BIGINT',
        'VARCHAR', 'CHAR', 'TEXT', 'TINYTEXT', 'MEDIUMTEXT', 'LONGTEXT',
        'BLOB', 'LONGBLOB', 'DATE', 'DATETIME', 'TIMESTAMP', 'TIME', 'YEAR',
        'DECIMAL', 'NUMERIC', 'FLOAT', 'DOUBLE', 'REAL', 'BOOLEAN', 'BOOL',
        'JSON', 'ENUM', 'SET', 'BIT', 'BINARY', 'VARBINARY',
        'TRUE', 'FALSE', 'CURRENT_DATE', 'CURRENT_TIME', 'CURRENT_TIMESTAMP',
        'NOW', 'CURDATE', 'CURTIME', 'DATE_ADD', 'DATE_SUB', 'DATEDIFF',
        'COUNT', 'SUM', 'AVG', 'MIN', 'MAX', 'GROUP_CONCAT', 'COALESCE',
        'IFNULL', 'NULLIF', 'CAST', 'CONVERT', 'CONCAT', 'SUBSTRING',
        'UPPER', 'LOWER', 'TRIM', 'LENGTH', 'REPLACE', 'REVERSE',
        'ROUND', 'CEIL', 'FLOOR', 'ABS', 'MOD', 'POW', 'SQRT',
        'RAND', 'UUID', 'LAST_INSERT_ID', 'ROW_COUNT', 'FOUND_ROWS',
        'CONCAT_WS', 'ELT', 'FIELD', 'FIND_IN_SET', 'MAKE_SET',
        'INET_ATON', 'INET_NTOA', 'HEX', 'UNHEX', 'MD5', 'SHA1', 'SHA2',
        'AES_ENCRYPT', 'AES_DECRYPT', 'COMPRESS', 'UNCOMPRESS',
        'SLEEP', 'IF', 'CASE', 'WHEN', 'THEN', 'ELSE', 'END',
    ];

    /** Daftar keyword + tabel + kolom untuk autocomplete. */
    public static function suggest(array $args): array
    {
        $db = (string) ($args['db'] ?? '');
        $prefix = strtolower(trim((string) ($args['prefix'] ?? '')));
        $limit = min(50, max(5, (int) ($args['limit'] ?? 30)));

        $suggestions = [];

        // Keywords
        foreach (self::KEYWORDS as $kw) {
            if ($prefix === '' || stripos($kw, $prefix) === 0) {
                $suggestions[] = ['text' => $kw, 'type' => 'keyword', 'detail' => 'SQL keyword'];
            }
        }

        // Tables & columns (jika terhubung)
        if ($db !== '' && Db::isConnected()) {
            try {
                $tables = Db::fetchAll(
                    'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME LIMIT 100',
                    [$db]
                );
                foreach ($tables as $t) {
                    $name = $t['TABLE_NAME'];
                    if ($prefix === '' || stripos($name, $prefix) === 0) {
                        $suggestions[] = ['text' => $name, 'type' => 'table', 'detail' => 'Tabel'];
                    }
                }

                // Columns jika ada prefix
                if ($prefix !== '') {
                    $cols = Db::fetchAll(
                        'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME, ORDINAL_POSITION LIMIT 500',
                        [$db]
                    );
                    foreach ($cols as $c) {
                        $col = $c['COLUMN_NAME'];
                        if (stripos($col, $prefix) === 0) {
                            $suggestions[] = [
                                'text'   => $col,
                                'type'   => 'column',
                                'detail' => $c['TABLE_NAME'],
                            ];
                        }
                    }
                }
            } catch (\Throwable) {
                // ignore — tidak terhubung
            }
        }

        // Sort: keywords dulu, lalu tables, lalu columns
        usort($suggestions, function ($a, $b) {
            $order = ['keyword' => 0, 'table' => 1, 'column' => 2];
            return ($order[$a['type']] ?? 3) <=> ($order[$b['type']] ?? 3);
        });

        $suggestions = array_slice($suggestions, 0, $limit);
        return ['suggestions' => $suggestions, 'count' => count($suggestions)];
    }
}
