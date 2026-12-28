<?php
declare(strict_types=1);

namespace App;

/** Utilitas SQL: pemisah statement, pengecekan read-only, dan formatter ringan. */
final class Sql
{
    private const WRITE_KEYWORDS = [
        'INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'CREATE', 'ALTER', 'DROP',
        'TRUNCATE', 'RENAME', 'GRANT', 'REVOKE', 'SET', 'CALL', 'LOAD',
        'LOCK', 'UNLOCK', 'FLUSH', 'RESET', 'PURGE', 'KILL', 'SHUTDOWN',
        'INSTALL', 'UNINSTALL', 'BACKUP', 'RESTORE', 'OPTIMIZE', 'REPAIR',
        'ANALYZE', 'CHECK', 'CHANGE', 'START', 'COMMIT', 'ROLLBACK', 'SAVEPOINT',
        'XA', 'DO', 'HANDLER', 'IMPORT', 'CLONE',
    ];

    private const READ_KEYWORDS = ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH', 'TABLE'];

    /**
     * Pisahkan string SQL menjadi banyak statement,
     * menghormati kutipan, komentar, dan DELIMITER.
     *
     * @return string[]
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $buf = '';
        $len = strlen($sql);
        $i = 0;
        $inString = null;   // ' | " | `
        $inLineComment = false;
        $inBlockComment = 0;
        $delimiter = ';';

        while ($i < $len) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($inLineComment) {
                $buf .= $ch;
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                $i++;
                continue;
            }
            if ($inBlockComment > 0) {
                $buf .= $ch;
                if ($ch === '*' && $next === '/') {
                    $buf .= $next;
                    $i += 2;
                    $inBlockComment--;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $buf .= $next;
                    $i += 2;
                    $inBlockComment++;
                    continue;
                }
                $i++;
                continue;
            }
            if ($inString !== null) {
                $buf .= $ch;
                if ($ch === '\\' && $inString !== '`' && $i + 1 < $len) {
                    $buf .= $sql[$i + 1];
                    $i += 2;
                    continue;
                }
                if ($ch === $inString) {
                    // kutip ganda '' atau "" atau `` (escape)
                    if ($next === $inString) {
                        $buf .= $next;
                        $i += 2;
                        continue;
                    }
                    $inString = null;
                }
                $i++;
                continue;
            }

            // --- di luar string/komentar ---
            if ($ch === '-' && $next === '-' && ($i + 2 >= $len || ctype_space($sql[$i + 2]) || $sql[$i + 2] === "\n")) {
                $inLineComment = true;
                $buf .= $ch . $next;
                $i += 2;
                continue;
            }
            if ($ch === '#') {
                $inLineComment = true;
                $buf .= $ch;
                $i++;
                continue;
            }
            if ($ch === '/' && $next === '*') {
                $inBlockComment = 1;
                $buf .= $ch . $next;
                $i += 2;
                continue;
            }
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $inString = $ch;
                $buf .= $ch;
                $i++;
                continue;
            }

            // DELIMITER statement (khusus mysql CLI)
            if ($ch === 'D' || $ch === 'd') {
                $tail = substr($sql, $i, 12);
                if (preg_match('/^DELIMITER\s+\S+/i', $tail, $m)) {
                    $rest = substr($sql, $i);
                    if (preg_match('/^DELIMITER\s+(\S+)\s*$/i', $rest, $m2)) {
                        $delimiter = $m2[1];
                        $i += strlen($m[0]);
                        continue;
                    }
                }
            }

            if ($ch === $delimiter && strlen($delimiter) === 1) {
                $stmt = trim($buf);
                if (self::hasContent($stmt)) {
                    $statements[] = $stmt;
                }
                $buf = '';
                $i++;
                continue;
            }
            if (strlen($delimiter) > 1 && substr($sql, $i, strlen($delimiter)) === $delimiter) {
                $stmt = trim($buf);
                if (self::hasContent($stmt)) {
                    $statements[] = $stmt;
                }
                $buf = '';
                $i += strlen($delimiter);
                continue;
            }

            $buf .= $ch;
            $i++;
        }

        $stmt = trim($buf);
        if (self::hasContent($stmt)) {
            $statements[] = $stmt;
        }
        return array_values(array_filter($statements, static fn ($s) => !preg_match('/^DELIMITER\s/i', $s)));
    }

    private static function hasContent(string $stmt): bool
    {
        if ($stmt === '') {
            return false;
        }
        $stripped = preg_replace('/\/\*.*?\*\//s', '', $stmt) ?? $stmt;
        $stripped = preg_replace('/(--|#).*$/m', '', $stripped) ?? $stripped;
        return trim($stripped) !== '';
    }

    /** Kata kunci pertama sebuah statement (huruf besar). */
    public static function firstKeyword(string $statement): string
    {
        $stmt = ltrim($statement);
        if (preg_match('/^(?:\/\*.*?\*\/\s*)*(--[^\n]*\n\s*|#[^\n]*\n\s*)*/s', $stmt, $m)) {
            $stmt = substr($stmt, strlen($m[0]));
        }
        if (preg_match('/^([A-Za-z_]+)/', $stmt, $m)) {
            return strtoupper($m[1]);
        }
        return '';
    }

    /** Apakah statement menulis data? */
    public static function isWrite(string $statement): bool
    {
        $kw = self::firstKeyword($statement);
        if (in_array($kw, self::READ_KEYWORDS, true)) {
            return false;
        }
        return true;
    }

    /** Validasi statement terhadap mode read-only sesi. */
    public static function assertWritable(string $statement): void
    {
        if (Settings::get('readonly_session')) {
            if (self::isWrite($statement)) {
                throw ApiError::forbidden('Mode baca-saja aktif. Tulis kueri dinonaktifkan di Pengaturan.');
            }
        }
        $kw = self::firstKeyword($statement);
        if ($kw !== '' && !in_array($kw, array_merge(self::READ_KEYWORDS, self::WRITE_KEYWORDS), true)) {
            throw ApiError::badRequest("Perintah `{$kw}` tidak diizinkan melalui aplikasi ini.");
        }
        // Pertahanan lapis ganda: blokir akses file & sinkronisasi berbahaya
        if (preg_match('/\bINTO\s+(?:OUTFILE|DUMPFILE)\b/i', $statement)
            || preg_match('/\bLOAD_FILE\s*\(/i', $statement)
            || preg_match('/\bSOURCE\s+/i', $statement)) {
            throw ApiError::forbidden('Operasi file server tidak diizinkan dari aplikasi ini.');
        }
    }

    /** Potong query panjang untuk ditampilkan. */
    public static function preview(string $sql, int $max = 300): string
    {
        $flat = trim(preg_replace('/\s+/', ' ', $sql) ?? $sql);
        return mb_strlen($flat) > $max ? mb_substr($flat, 0, $max) . '…' : $flat;
    }

    /** Penulisan ulang SQL sederhana (hanya untuk tampilan). */
    public static function format(string $sql): string
    {
        $sql = trim($sql);
        if ($sql === '') {
            return '';
        }
        $keywords = [
            'SELECT', 'FROM', 'WHERE', 'LEFT JOIN', 'RIGHT JOIN', 'INNER JOIN', 'JOIN',
            'OUTER JOIN', 'FULL JOIN', 'GROUP BY', 'ORDER BY', 'HAVING', 'LIMIT', 'OFFSET',
            'UNION ALL', 'UNION', 'INSERT INTO', 'UPDATE', 'DELETE FROM', 'SET', 'VALUES',
            'CREATE TABLE', 'ALTER TABLE', 'DROP TABLE', 'TRUNCATE TABLE', 'SHOW', 'EXPLAIN',
            'AND', 'OR', 'ON', 'AS', 'DISTINCT', 'CASE', 'WHEN', 'THEN', 'ELSE', 'END',
            'IS NULL', 'IS NOT NULL', 'LIKE', 'IN', 'BETWEEN', 'EXISTS', 'DESC', 'ASC',
            'INTO', 'USE', 'PRIMARY KEY', 'FOREIGN KEY', 'REFERENCES', 'INDEX', 'UNIQUE',
            'IF NOT EXISTS', 'IF EXISTS', 'DEFAULT', 'AUTO_INCREMENT', 'ENGINE',
            'CHARSET', 'COLLATE', 'NOT NULL', 'NULL', 'INNER', 'LEFT', 'RIGHT', 'JOIN',
        ];
        $out = $sql;
        foreach ($keywords as $kw) {
            $out = preg_replace(
                '/\b' . str_replace(' ', '\\s+', preg_quote($kw, '/')) . '\b/i',
                strtoupper($kw),
                $out
            ) ?? $out;
        }
        $out = preg_replace('/\b(select|from|where|group\s+by|order\s+by|having|limit|union(\s+all)?|insert\s+into|values|set|update|delete\s+from|left\s+join|right\s+join|inner\s+join|join|on|and|or|as|distinct|show|explain|create\s+table|alter\s+table|drop\s+table|truncate\s+table)\b/i', "\n$0", $out) ?? $out;
        $out = preg_replace('/\n{3,}/', "\n\n", $out) ?? $out;
        $out = preg_replace('/[ \t]{2,}/', ' ', $out) ?? $out;
        return trim($out);
    }
}
