<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Response;
use App\Settings;
use App\Sql;

/** Aksi ekspor (SQL/CSV/JSON) dan impor SQL. */
final class Export
{
    /* ----------------------------- Ekspor ------------------------------ */

    public static function table(array $args): array
    {
        $db = trim((string) ($args['db'] ?? ''));
        $table = trim((string) ($args['table'] ?? ''));
        $format = strtolower((string) ($args['format'] ?? 'sql'));
        $limit = max(0, (int) ($args['limit'] ?? 0)); // 0 = semua

        if ($db === '' || $table === '') {
            throw ApiError::badRequest('Database dan tabel wajib diisi.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');

        $name = safeName("{$db}_{$table}") . '.' . ($format === 'csv' ? 'csv' : ($format === 'json' ? 'json' : 'sql'));

        if ($format === 'csv') {
            $path = self::tempFile();
            self::dumpTableCsv($sid, $tid, $path, $limit);
            Response::download($path, $name, 'text/csv; charset=utf-8');
        }
        if ($format === 'json') {
            $path = self::tempFile();
            self::dumpTableJson($sid, $tid, $path, $limit);
            Response::download($path, $name, 'application/json; charset=utf-8');
        }

        $path = self::tempFile();
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw ApiError::error('Gagal membuat file sementara.', 500);
        }
        self::writeHeader($fh, $db);
        self::writeTableDdl($fh, $sid, $tid, $table);
        self::writeTableData($fh, $sid, $tid, $table, $limit);
        fwrite($fh, "\n-- Selesai: " . date('Y-m-d H:i:s') . "\n");
        fclose($fh);

        Core::log('export.table', "{$db}.{$table} format=sql limit={$limit}");
        Response::download($path, $name, 'application/sql; charset=utf-8');
        return [];
    }

    public static function database(array $args): array
    {
        $db = trim((string) ($args['db'] ?? ''));
        $format = strtolower((string) ($args['format'] ?? 'sql'));
        $includeData = array_key_exists('includeData', $args) ? (bool) $args['includeData'] : true;
        if ($db === '') {
            throw ApiError::badRequest('Database wajib diisi.');
        }
        $sid = Db::dbId($db);

        $tables = array_column(
            Db::all("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME", [$db]),
            'name'
        );
        $views = array_column(
            Db::all("SELECT TABLE_NAME AS name FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME", [$db]),
            'name'
        );

        $path = self::tempFile();
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw ApiError::error('Gagal membuat file sementara.', 500);
        }
        self::writeHeader($fh, $db);

        if ($format === 'csv' || $format === 'json') {
            // arsip multi-file tidak didukung -> tulis jadi SQL saja
            fclose($fh);
            $format = 'sql';
            $fh = fopen($path, 'wb');
            self::writeHeader($fh, $db);
        }

        foreach ($tables as $t) {
            self::writeTableDdl($fh, $sid, Db::id($t, 'tabel'), $t);
            if ($includeData) {
                self::writeTableData($fh, $sid, Db::id($t, 'tabel'), $t, 0);
            }
        }
        foreach ($views as $v) {
            $row = Db::fetchOne('SHOW CREATE VIEW ' . $sid . '.' . Db::id($v, 'tabel'));
            if ($row) {
                $ddl = $row['Create View'] ?? '';
                fwrite($fh, "\n-- VIEW: {$v}\nDROP VIEW IF EXISTS `" . str_replace('`', '``', $v) . "`;\n{$ddl};\n");
            }
        }
        fwrite($fh, "\n-- Selesai: " . date('Y-m-d H:i:s') . "\n");
        fclose($fh);

        Core::log('export.database', $db . ' tables=' . count($tables), 'info');
        Response::download($path, safeName($db) . '.sql', 'application/sql; charset=utf-8');
        return [];
    }

    public static function query(array $args): array
    {
        $sql = trim((string) ($args['sql'] ?? ''));
        $format = strtolower((string) ($args['format'] ?? 'csv'));
        $fileName = (string) ($args['name'] ?? 'query');
        if ($sql === '') {
            throw ApiError::badRequest('Kueri kosong.');
        }
        Sql::assertWritable($sql);
        $stmt = Db::queryRaw($sql);
        if ($stmt->columnCount() === 0) {
            throw ApiError::badRequest('Kueri tidak menghasilkan baris (bukan SELECT/SHOW).');
        }

        $path = self::tempFile();
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw ApiError::error('Gagal membuat file sementara.', 500);
        }

        $headers = [];
        for ($i = 0; $i < $stmt->columnCount(); $i++) {
            $info = $stmt->getColumnMeta($i);
            $headers[] = (string) ($info['name'] ?? "col{$i}");
        }

        if ($format === 'json') {
            fwrite($fh, '[');
            $first = true;
            while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                $chunk = json_encode(self::jsonSafe($row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                fwrite($fh, ($first ? "\n" : ",\n") . '  ' . $chunk);
                $first = false;
            }
            fwrite($fh, "\n]\n");
        } else {
            fputcsv($fh, $headers);
            while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                fputcsv($fh, array_map(static fn ($v) => $v === null ? '' : (is_scalar($v) ? (string) $v : '[obj]'), $row));
            }
            $format = 'csv';
        }
        $stmt->closeCursor();
        fclose($fh);

        $ext = $format === 'json' ? 'json' : 'csv';
        $mime = $format === 'json' ? 'application/json; charset=utf-8' : 'text/csv; charset=utf-8';
        Core::log('export.query', Sql::preview($sql, 120));
        Response::download($path, safeName($fileName) . '.' . $ext, $mime);
        return [];
    }

    /* ------------------------------ Impor ------------------------------ */

    public static function import(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $db = trim((string) ($args['db'] ?? ''));
        $source = (string) ($args['source'] ?? 'text');
        $content = (string) ($args['content'] ?? '');
        $dryRun = !empty($args['dryRun']);

        if ($db === '') {
            throw ApiError::badRequest('Pilih database tujuan.');
        }
        $sid = Db::dbId($db);

        if ($source === 'file') {
            $content = self::readUpload($args);
        }
        if (trim($content) === '') {
            throw ApiError::badRequest('Tidak ada konten SQL untuk diimpor.');
        }
        if (strlen($content) > MAX_IMPORT_BYTES) {
            throw ApiError::badRequest('File terlalu besar (maks ' . round(MAX_IMPORT_BYTES / 1048576) . ' MB).');
        }

        $statements = Sql::split($content);
        if (!$statements) {
            throw ApiError::badRequest('Tidak ditemukan statement SQL yang valid.');
        }
        if (count($statements) > 5000) {
            throw ApiError::badRequest('Terlalu banyak statement (maks 5000).');
        }

        if ($dryRun) {
            $preview = [];
            foreach (array_slice($statements, 0, 50) as $i => $s) {
                $preview[] = ['index' => $i, 'keyword' => Sql::firstKeyword($s), 'sql' => Sql::preview($s, 160)];
            }
            return [
                'dryRun'     => true,
                'statements' => count($statements),
                'preview'    => $preview,
                'db'         => $db,
            ];
        }

        Db::exec('USE ' . $sid);
        $ok = 0;
        $errors = [];
        $started = microtime(true);

        foreach ($statements as $i => $stmt) {
            Sql::assertWritable($stmt);
            try {
                Db::exec($stmt);
                $ok++;
            } catch (\Throwable $e) {
                $errors[] = [
                    'index' => $i,
                    'sql'   => Sql::preview($stmt, 200),
                    'error' => Db::cleanError($e->getMessage()),
                ];
                if (count($errors) >= 25) {
                    break;
                }
            }
        }

        $ms = (int) round((microtime(true) - $started) * 1000);
        Core::log('import.sql', "db={$db} ok={$ok} err=" . count($errors) . " ms={$ms}", $errors ? 'warn' : 'info');
        return [
            'db'        => $db,
            'total'     => count($statements),
            'imported'  => $ok,
            'failed'    => count($errors),
            'errors'    => $errors,
            'ms'        => $ms,
            'message'   => $errors
                ? "Sebagian gagal: {$ok} berhasil, " . count($errors) . ' gagal.'
                : "Berhasil mengimpor {$ok} statement.",
        ];
    }

    /* ---------------------------- Helpers ----------------------------- */

    private static function readUpload(array $args): string
    {
        $file = $args['file'] ?? null;
        if (is_array($file) && isset($file['content'])) {
            return (string) $file['content'];
        }
        throw ApiError::badRequest('File SQL tidak terkirim.');
    }

    private static function tempFile(): string
    {
        return TMP_DIR . '/' . bin2hex(random_bytes(12)) . '.out';
    }

    private static function writeHeader($fh, string $db): void
    {
        fwrite($fh, "-- =========================================================================\n");
        fwrite($fh, "-- " . APP_NAME . " - Ekspor Database\n");
        fwrite($fh, "-- Database : {$db}\n");
        fwrite($fh, "-- Waktu    : " . date('Y-m-d H:i:s') . "\n");
        fwrite($fh, "-- Host     : " . (Db::meta()['host'] ?? '') . ':' . (Db::meta()['port'] ?? '') . "\n");
        fwrite($fh, "-- =========================================================================\n");
        fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
        fwrite($fh, "CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '``', $db) . "`;\n");
        fwrite($fh, "USE `" . str_replace('`', '``', $db) . "`;\n");
    }

    private static function writeTableDdl($fh, string $sid, string $tid, string $table): void
    {
        $row = Db::fetchOne("SHOW CREATE TABLE {$sid}.{$tid}");
        if ($row) {
            $ddl = $row['Create Table'] ?? ($row['Create View'] ?? '');
            fwrite($fh, "\n-- ------------------------------ TABEL: {$table} ------------------------------\n");
            fwrite($fh, "DROP TABLE IF EXISTS `" . str_replace('`', '``', $table) . "`;\n{$ddl};\n");
        }
        $triggers = Db::fetchAll('SHOW TRIGGERS FROM ' . $sid . " WHERE `Trigger` = '" . str_replace("'", "''", $table) . "'");
        foreach ($triggers as $tg) {
            fwrite($fh, "DROP TRIGGER IF EXISTS `" . str_replace('`', '``', $tg['Trigger']) . "`;\n"
                . $tg['SQL_original'] . ";\n");
        }
    }

    private static function writeTableData($fh, string $sid, string $tid, string $table, int $limit): void
    {
        $stmt = Db::queryRaw('SELECT * FROM ' . $sid . '.' . $tid . ($limit > 0 ? " LIMIT {$limit}" : ''));
        $cols = [];
        for ($i = 0; $i < $stmt->columnCount(); $i++) {
            $info = $stmt->getColumnMeta($i);
            $cols[] = (string) ($info['name'] ?? "col{$i}");
        }
        if (!$cols) {
            return;
        }
        $quoted = '`' . implode('`, `', array_map(static fn ($c) => str_replace('`', '``', $c), $cols)) . '`';
        $batch = 0;
        $values = [];
        while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
            $tuple = '(' . implode(', ', array_map(
                static fn ($v) => self::literal($v),
                array_map(static fn ($c) => $row[$c] ?? null, $cols)
            )) . ')';
            $values[] = $tuple;
            $batch++;
            if ($batch >= 200) {
                fwrite($fh, "INSERT INTO `" . str_replace('`', '``', $table) . "` ({$quoted}) VALUES\n"
                    . implode(",\n", $values) . ";\n");
                $values = [];
                $batch = 0;
            }
        }
        if ($values) {
            fwrite($fh, "INSERT INTO `" . str_replace('`', '``', $table) . "` ({$quoted}) VALUES\n"
                . implode(",\n", $values) . ";\n");
        }
        $stmt->closeCursor();
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    }

    private static function dumpTableCsv(string $sid, string $tid, string $path, int $limit): void
    {
        $stmt = Db::queryRaw('SELECT * FROM ' . $sid . '.' . $tid . ($limit > 0 ? " LIMIT {$limit}" : ''));
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw ApiError::error('Gagal membuat file sementara.', 500);
        }
        $headers = [];
        for ($i = 0; $i < $stmt->columnCount(); $i++) {
            $info = $stmt->getColumnMeta($i);
            $headers[] = (string) ($info['name'] ?? "col{$i}");
        }
        fputcsv($fh, $headers);
        while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
            fputcsv($fh, array_map(
                static fn ($v) => $v === null ? '' : (is_scalar($v) ? (string) $v : '[binary]'),
                $row
            ));
        }
        $stmt->closeCursor();
        fclose($fh);
    }

    private static function dumpTableJson(string $sid, string $tid, string $path, int $limit): void
    {
        $stmt = Db::queryRaw('SELECT * FROM ' . $sid . '.' . $tid . ($limit > 0 ? " LIMIT {$limit}" : ''));
        $fh = fopen($path, 'wb');
        if (!$fh) {
            throw ApiError::error('Gagal membuat file sementara.', 500);
        }
        fwrite($fh, "[\n");
        $first = true;
        while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
            $chunk = json_encode(self::jsonSafe($row), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            fwrite($fh, ($first ? '' : ",\n") . '  ' . $chunk);
            $first = false;
        }
        fwrite($fh, "\n]\n");
        $stmt->closeCursor();
        fclose($fh);
    }

    private static function jsonSafe(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_resource($v)) {
                $row[$k] = '[resource]';
            } elseif (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
                $row[$k] = '[binary ' . strlen($v) . ' bytes]';
            }
        }
        return $row;
    }

    /** Literal SQL aman untuk nilai (null/number/string/bool/blob). */
    private static function literal(mixed $v): string
    {
        if ($v === null) {
            return 'NULL';
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }
        $s = (string) $v;
        if (is_numeric($s) && !preg_match('/^0\d/', $s) && strlen($s) < 19) {
            return $s;
        }
        $escaped = str_replace(
            ["\\", "\0", "\n", "\r", "'", '"', "\x1a"],
            ["\\\\", "\\0", "\\n", "\\r", "\\'", '\\"', "\\Z"],
            $s
        );
        return "'" . $escaped . "'";
    }
}

/** Nama file aman dari path traversal. */
function safeName(string $name): string
{
    $name = preg_replace('/[^\p{L}\p{N}_.\-]+/u', '_', $name) ?? 'export';
    $name = trim($name, '._-');
    return mb_strlen($name) > 80 ? mb_substr($name, 0, 80) : ($name === '' ? 'export' : $name);
}
