<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;
use App\Sql;

/** Aksi eksekusi SQL bebas (editor kueri). */
final class Query
{
    public static function run(array $args): array
    {
        $sql = (string) ($args['sql'] ?? '');
        if (trim($sql) === '') {
            throw ApiError::badRequest('Kueri kosong.');
        }
        if (strlen($sql) > 2_000_000) {
            throw ApiError::badRequest('Kueri terlalu besar (maks 2 MB).');
        }

        $useDb = trim((string) ($args['db'] ?? ''));
        if ($useDb !== '' && Db::isSafeName($useDb)) {
            try {
                Db::exec('USE ' . Db::dbId($useDb));
            } catch (\Throwable) {
                // biarkan; user mungkin memilih db yang sudah di-drop
            }
        }

        $statements = Sql::split($sql);
        if (!$statements) {
            throw ApiError::badRequest('Tidak ditemukan statement SQL yang valid.');
        }
        if (count($statements) > 25) {
            throw ApiError::badRequest('Maksimal 25 statement dalam satu kali kirim.');
        }
        if (!Settings::get('allow_multi', true) && count($statements) > 1) {
            throw ApiError::badRequest('Multi-statement dinonaktifkan di Pengaturan.');
        }

        $results = [];
        $started = microtime(true);

        foreach ($statements as $index => $stmt) {
            Sql::assertWritable($stmt);
            $t0 = microtime(true);
            try {
                $result = self::execute($stmt, $index);
            } catch (\Throwable $e) {
                $ms = (int) round((microtime(true) - $t0) * 1000);
                $results[] = [
                    'index'   => $index,
                    'sql'     => Sql::preview($stmt),
                    'ok'      => false,
                    'error'   => Db::cleanError($e->getMessage()),
                    'ms'      => $ms,
                ];
                Core::log('sql.error', Db::cleanError($e->getMessage()), 'warn');
                break; // hentikan rantai pada error pertama
            }
            $result['index'] = $index;
            $result['sql'] = Sql::preview($stmt);
            $result['ms'] = (int) round((microtime(true) - $t0) * 1000);
            $results[] = $result;
        }

        $totalMs = (int) round((microtime(true) - $started) * 1000);
        $okCount = count(array_filter($results, static fn ($r) => !empty($r['ok'])));
        $failed = count($results) > 0 && empty(end($results)['ok']);

        self::pushHistory($sql, $failed);

        return [
            'results' => $results,
            'totalMs' => $totalMs,
            'count'   => count($results),
            'ok'      => $okCount,
            'failed'  => $failed,
        ];
    }

    private static function execute(string $stmt, int $index): array
    {
        $keyword = Sql::firstKeyword($stmt);
        $isRead = in_array($keyword, ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'WITH', 'TABLE'], true);

        if ($isRead) {
            $pdo = Db::pdo();
            $pdo->setAttribute(\PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            $st = $pdo->query($stmt);

            if ($st === false) {
                throw new ApiError('Eksekusi gagal.', 400);
            }
            if ($st->columnCount() === 0) {
                return [
                    'ok'      => true,
                    'type'    => 'ok',
                    'message' => 'Perintah berhasil.',
                    'rows'    => [],
                    'columns' => [],
                    'affected'=> 0,
                ];
            }

            $columns = [];
            for ($i = 0; $i < $st->columnCount(); $i++) {
                $info = $st->getColumnMeta($i);
                $columns[] = [
                    'name' => (string) ($info['name'] ?? "col{$i}"),
                    'type' => (string) ($info['native_type'] ?? ''),
                    'len'  => (int) ($info['len'] ?? 0),
                ];
            }

            $rows = [];
            $count = 0;
            $truncated = false;
            while (($row = $st->fetch(\PDO::FETCH_ASSOC)) !== false) {
                if ($count >= MAX_SQL_ROWS) {
                    $truncated = true;
                    break;
                }
                $rows[] = self::normalizeRow($row);
                $count++;
            }
            $st->closeCursor();

            return [
                'ok'        => true,
                'type'      => 'select',
                'columns'   => $columns,
                'rows'      => $rows,
                'rowCount'  => $count,
                'truncated' => $truncated,
                'affected'  => $count,
                'message'   => $truncated
                    ? "Hasil dipotong pada {$count} baris (batas UI)."
                    : "{$count} baris dikembalikan.",
            ];
        }

        // Statement tulis / administratif
        $affected = Db::exec($stmt);
        $message = 'Perintah berhasil.';
        if ($affected > 0) {
            $message = "{$affected} baris terpengaruh.";
        }
        return [
            'ok'       => true,
            'type'     => 'exec',
            'message'  => $message,
            'affected' => $affected,
            'columns'  => [],
            'rows'     => [],
            'rowCount' => 0,
        ];
    }

    private static function normalizeRow(array $row): array
    {
        foreach ($row as $k => $v) {
            if (is_resource($v)) {
                $row[$k] = '[resource]';
            } elseif ($v === null) {
                $row[$k] = null;
            } elseif (is_string($v) && !mb_check_encoding($v, 'UTF-8')) {
                $row[$k] = '[binary ' . strlen($v) . ' bytes]';
            }
        }
        return $row;
    }

    public static function explain(array $args): array
    {
        $sql = trim((string) ($args['sql'] ?? ''));
        if ($sql === '') {
            throw ApiError::badRequest('Kueri kosong.');
        }
        Sql::assertWritable($sql);
        $useDb = trim((string) ($args['db'] ?? ''));
        if ($useDb !== '' && Db::isSafeName($useDb)) {
            try {
                Db::exec('USE ' . Db::dbId($useDb));
            } catch (\Throwable) {
            }
        }
        $pdo = Db::pdo();
        $st = $pdo->query('EXPLAIN ' . $sql);
        $columns = [];
        $rows = [];
        if ($st) {
            for ($i = 0; $i < $st->columnCount(); $i++) {
                $info = $st->getColumnMeta($i);
                $columns[] = (string) ($info['name'] ?? "col{$i}");
            }
            $rows = $st->fetchAll();
        }
        return ['columns' => $columns, 'rows' => $rows];
    }

    public static function format(array $args): array
    {
        $sql = (string) ($args['sql'] ?? '');
        return ['sql' => Sql::format($sql)];
    }

    private static function pushHistory(string $sql, bool $failed): void
    {
        $history = $_SESSION['sql_history'] ?? [];
        array_unshift($history, [
            'sql'    => mb_substr($sql, 0, 4000),
            'at'     => date('c'),
            'failed' => $failed,
        ]);
        $_SESSION['sql_history'] = array_slice($history, 0, 50);
    }

    public static function history(array $args): array
    {
        return ['items' => $_SESSION['sql_history'] ?? []];
    }
}
