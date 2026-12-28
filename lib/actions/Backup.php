<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Crypto;
use App\Db;
use App\Response;
use App\Settings;
use App\Sql;

/** Aksi backup & restore database. */
final class Backup
{
    private static function fileName(string $db, string $label = ''): string
    {
        $safe = preg_replace('/[^\p{L}\p{N}_.\-]+/u', '_', $db) ?? 'db';
        $stamp = date('Ymd_His');
        $suffix = $label !== '' ? '_' . preg_replace('/[^\p{L}\p{N}_.\-]+/u', '_', $label) : '';
        return "{$safe}_{$stamp}{$suffix}.sql.gz";
    }

    private static function safeFileName(string $file): string
    {
        $base = basename($file);
        if ($base === '' || $base === '.' || $base === '..') {
            throw ApiError::badRequest('Nama file tidak valid.');
        }
        if (!preg_match('/^[A-Za-z0-9_.\-]+\.sql(\.gz)?$/', $base)) {
            throw ApiError::badRequest('Nama file backup tidak valid.');
        }
        if (str_contains($base, '..')) {
            throw ApiError::badRequest('Nama file tidak valid.');
        }
        return $base;
    }

    public static function list(array $args): array
    {
        $items = [];
        $total = 0;
        foreach (glob(BACKUP_DIR . '/*.sql*') ?: [] as $path) {
            $size = (int) filesize($path);
            $total += $size;
            $items[] = [
                'name'   => basename($path),
                'size'   => $size,
                'mtime'  => (int) filemtime($path),
                'gz'     => str_ends_with($path, '.gz'),
                'readable' => is_readable($path),
            ];
        }
        usort($items, static fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
        return [
            'items'     => $items,
            'count'     => count($items),
            'totalSize' => $total,
            'dir'       => 'data/backups',
            'writable'  => is_writable(BACKUP_DIR),
        ];
    }

    public static function create(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $db = trim((string) ($args['db'] ?? ''));
        $label = trim((string) ($args['label'] ?? ''));
        $includeData = array_key_exists('includeData', $args) ? (bool) $args['includeData'] : true;
        $gzip = array_key_exists('gzip', $args) ? (bool) $args['gzip'] : true;

        if ($db === '') {
            throw ApiError::badRequest('Database wajib diisi.');
        }
        $sid = Db::dbId($db);
        $fileName = self::fileName($db, $label);
        if (!$gzip) {
            $fileName = preg_replace('/\.gz$/', '', $fileName);
        }
        $path = BACKUP_DIR . '/' . $fileName;
        if (is_file($path)) {
            $path = BACKUP_DIR . '/' . self::fileName($db, $label . '_' . bin2hex(random_bytes(3)));
            $fileName = basename($path);
        }

        $fh = $gzip ? gzopen($path, 'wb6') : fopen($path, 'wb');
        if (!$fh) {
            throw ApiError::error('Gagal menulis file backup.', 500);
        }
        $write = static function (string $chunk) use ($fh, $gzip): void {
            if ($gzip) {
                gzwrite($fh, $chunk);
            } else {
                fwrite($fh, $chunk);
            }
        };

        $write("-- =========================================================================\n");
        $write("-- " . APP_NAME . " Backup\n");
        $write("-- Database : {$db}\n");
        $write("-- Dibuat   : " . date('Y-m-d H:i:s') . "\n");
        $write("-- Server   : " . (Db::serverInfo()['version'] ?? '') . "\n");
        $write("-- =========================================================================\n");
        $write("SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n");
        $write("CREATE DATABASE IF NOT EXISTS `" . str_replace('`', '``', $db) . "`;\n");
        $write("USE `" . str_replace('`', '``', $db) . "`;\n");

        $tables = array_column(
            Db::all("SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME", [$db]),
            'name'
        );
        $views = array_column(
            Db::all("SELECT TABLE_NAME AS name FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? ORDER BY TABLE_NAME", [$db]),
            'name'
        );

        $rowCount = 0;
        foreach ($tables as $table) {
            $tid = Db::id($table, 'tabel');
            $row = Db::fetchOne("SHOW CREATE TABLE {$sid}.{$tid}");
            if ($row) {
                $write("\n-- TABEL: {$table}\n");
                $write("DROP TABLE IF EXISTS `" . str_replace('`', '``', $table) . "`;\n");
                $write(($row['Create Table'] ?? '') . ";\n");
            }
            try {
                $triggers = Db::fetchAll('SHOW TRIGGERS FROM ' . $sid . " WHERE `Trigger` = '" . str_replace("'", "''", $table) . "'");
                foreach ($triggers as $tg) {
                    $write("DROP TRIGGER IF EXISTS `" . str_replace('`', '``', $tg['Trigger']) . "`;\n" . $tg['SQL_original'] . ";\n");
                }
            } catch (\Throwable) {
            }

            if (!$includeData) {
                continue;
            }

            $stmt = Db::queryRaw('SELECT * FROM ' . $sid . '.' . $tid);
            $cols = [];
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $info = $stmt->getColumnMeta($i);
                $cols[] = (string) ($info['name'] ?? "col{$i}");
            }
            if ($cols) {
                $quoted = '`' . implode('`, `', array_map(static fn ($c) => str_replace('`', '``', $c), $cols)) . '`';
                $batch = [];
                while (($r = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
                    $tuple = '(' . implode(', ', array_map(
                        static fn ($c) => self::literal($r[$c] ?? null),
                        $cols
                    )) . ')';
                    $batch[] = $tuple;
                    $rowCount++;
                    if (count($batch) >= 200) {
                        $write("INSERT INTO `" . str_replace('`', '``', $table) . "` ({$quoted}) VALUES\n"
                            . implode(",\n", $batch) . ";\n");
                        $batch = [];
                    }
                }
                if ($batch) {
                    $write("INSERT INTO `" . str_replace('`', '``', $table) . "` ({$quoted}) VALUES\n"
                        . implode(",\n", $batch) . ";\n");
                }
            }
            $stmt->closeCursor();
            gc_collect_cycles();
        }

        foreach ($views as $v) {
            $row = Db::fetchOne('SHOW CREATE VIEW ' . $sid . '.' . Db::id($v, 'tabel'));
            if ($row) {
                $write("\n-- VIEW: {$v}\nDROP VIEW IF EXISTS `" . str_replace('`', '``', $v) . "`;\n"
                    . ($row['Create View'] ?? '') . ";\n");
            }
        }

        $write("SET FOREIGN_KEY_CHECKS=1;\n-- Selesai backup.\n");
        if ($gzip) {
            gzclose($fh);
        } else {
            fclose($fh);
        }

        $size = (int) filesize($path);
        if ($size === 0) {
            @unlink($path);
            throw ApiError::error('Backup gagal (file kosong).', 500);
        }

        Core::log('backup.create', "{$db} file={$fileName} size={$size} rows={$rowCount}", 'warn');
        return [
            'name'  => $fileName,
            'size'  => $size,
            'rows'  => $rowCount,
            'tables'=> count($tables),
            'mtime' => time(),
            'gz'    => $gzip,
            'message' => "Backup berhasil: {$fileName} (" . formatBytes($size) . ")",
        ];
    }

    public static function delete(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $file = self::safeFileName((string) ($args['name'] ?? ''));
        $path = BACKUP_DIR . '/' . $file;
        if (!is_file($path)) {
            throw ApiError::notFound('File backup tidak ditemukan.');
        }
        if (!@unlink($path)) {
            throw ApiError::error('Gagal menghapus file backup.', 500);
        }
        Core::log('backup.delete', $file, 'warn');
        return ['deleted' => $file];
    }

    public static function info(array $args): array
    {
        $file = self::safeFileName((string) ($args['name'] ?? ''));
        $path = BACKUP_DIR . '/' . $file;
        if (!is_file($path)) {
            throw ApiError::notFound('File backup tidak ditemukan.');
        }
        $head = '';
        $fh = str_ends_with($path, '.gz') ? gzopen($path, 'rb') : fopen($path, 'rb');
        if ($fh) {
            $read = str_ends_with($path, '.gz') ? 'gzread' : 'fread';
            $head = (string) $read($fh, 4096);
            if (str_ends_with($path, '.gz')) {
                gzclose($fh);
            } else {
                fclose($fh);
            }
        }
        $lines = array_slice(array_filter(explode("\n", $head)), 0, 12);
        return [
            'name'  => $file,
            'size'  => (int) filesize($path),
            'mtime' => (int) filemtime($path),
            'head'  => $lines,
        ];
    }

    public static function download(array $args): array
    {
        $file = self::safeFileName((string) ($args['name'] ?? ''));
        $path = BACKUP_DIR . '/' . $file;
        if (!is_file($path)) {
            throw ApiError::notFound('File backup tidak ditemukan.');
        }
        Core::log('backup.download', $file);
        Response::download(
            $path,
            $file,
            str_ends_with($file, '.gz') ? 'application/gzip' : 'application/sql; charset=utf-8'
        );
        return [];
    }

    public static function restore(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $file = self::safeFileName((string) ($args['name'] ?? ''));
        $targetDb = trim((string) ($args['db'] ?? ''));
        $confirm = (string) ($args['confirm'] ?? '');
        $dryRun = !empty($args['dryRun']);

        if ($confirm !== $file) {
            throw ApiError::badRequest('Konfirmasi nama file backup tidak cocok.');
        }
        $path = BACKUP_DIR . '/' . $file;
        if (!is_file($path)) {
            throw ApiError::notFound('File backup tidak ditemukan.');
        }

        $content = self::readFile($path);
        if (strlen($content) > MAX_IMPORT_BYTES) {
            throw ApiError::badRequest('File backup terlalu besar untuk dipulihkan lewat browser.');
        }

        $statements = Sql::split($content);
        if (!$statements) {
            throw ApiError::badRequest('File backup tidak berisi statement SQL yang valid.');
        }

        if ($dryRun) {
            $preview = [];
            foreach (array_slice($statements, 0, 50) as $i => $s) {
                $preview[] = ['index' => $i, 'keyword' => Sql::firstKeyword($s), 'sql' => Sql::preview($s, 160)];
            }
            return [
                'dryRun'     => true,
                'file'       => $file,
                'statements' => count($statements),
                'preview'    => $preview,
            ];
        }

        if ($targetDb !== '') {
            $sid = Db::dbId($targetDb);
            Db::exec("CREATE DATABASE IF NOT EXISTS {$sid}");
            Db::exec('USE ' . $sid);
        }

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
        Core::log('backup.restore', "file={$file} db={$targetDb} ok={$ok} err=" . count($errors), 'warn');
        return [
            'file'     => $file,
            'total'    => count($statements),
            'imported' => $ok,
            'failed'   => count($errors),
            'errors'   => $errors,
            'ms'       => $ms,
            'message'  => $errors
                ? "Pemulihan sebagian: {$ok} berhasil, " . count($errors) . ' gagal.'
                : "Pemulihan berhasil: {$ok} statement.",
        ];
    }

    private static function readFile(string $path): string
    {
        if (str_ends_with($path, '.gz')) {
            $data = gzfile($path);
            if ($data === false) {
                throw ApiError::error('Gagal membaca file backup.', 500);
            }
            return implode('', $data);
        }
        $data = file_get_contents($path);
        if ($data === false) {
            throw ApiError::error('Gagal membaca file backup.', 500);
        }
        return $data;
    }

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

/** Format ukuran byte menjadi teks ramah. */
function formatBytes(int $bytes, int $precision = 2): string
{
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $value = (float) $bytes;
    while ($value >= 1024 && $i < count($units) - 1) {
        $value /= 1024;
        $i++;
    }
    return round($value, $precision) . ' ' . $units[$i];
}
