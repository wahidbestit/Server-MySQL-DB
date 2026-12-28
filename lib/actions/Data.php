<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;

/** Aksi pembacaan & manipulasi baris data. */
final class Data
{
    /** Validasi pasangan db/tabel + ambil metadata kolom. */
    private static function meta(array $args): array
    {
        $db = trim((string) ($args['db'] ?? ''));
        $table = trim((string) ($args['table'] ?? ''));
        if ($db === '' || $table === '') {
            throw ApiError::badRequest('Database dan tabel wajib diisi.');
        }
        $sid = Db::dbId($db);
        $tid = Db::id($table, 'tabel');

        $exists = Db::value(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?",
            [$db, $table]
        );
        if (!$exists) {
            throw ApiError::notFound("Tabel `{$table}` tidak ditemukan di `{$db}`.");
        }
        $columns = Db::all("SHOW FULL COLUMNS FROM {$tid} FROM {$sid}");
        if (!$columns) {
            throw ApiError::notFound("Tabel `{$table}` tidak memiliki kolom.");
        }

        $pk = [];
        foreach ($columns as $col) {
            if (($col['Key'] ?? '') === 'PRI') {
                $pk[] = (string) $col['Field'];
            }
        }
        return ['db' => $db, 'table' => $table, 'sid' => $sid, 'tid' => $tid, 'columns' => $columns, 'pk' => $pk];
    }

    private static function colNames(array $meta): array
    {
        return array_map(static fn ($c) => (string) $c['Field'], $meta['columns']);
    }

    /** Susun WHERE dari filter + pencarian. */
    private static function where(array $meta, array $args, array &$params): string
    {
        $clauses = [];
        $names = self::colNames($meta);
        $lookup = array_flip($names);

        $search = trim((string) ($args['search'] ?? ''));
        if ($search !== '') {
            $or = [];
            $searchable = [];
            foreach ($meta['columns'] as $col) {
                $type = strtoupper((string) ($col['Type'] ?? ''));
                if (preg_match('/^(TINYINT|SMALLINT|MEDIUMINT|INT|BIGINT|DECIMAL|FLOAT|DOUBLE|NUMERIC|YEAR|DATE|DATETIME|TIMESTAMP|TIME|CHAR|VARCHAR|TINYTEXT|TEXT|MEDIUMTEXT|LONGTEXT|ENUM|SET|JSON|VARBINARY|BINARY)/', $type)) {
                    $searchable[] = $col['Field'];
                }
            }
            foreach (array_slice($searchable, 0, 40) as $col) {
                $or[] = Db::id($col, 'kolom') . ' LIKE ?';
                $params[] = '%' . $search . '%';
            }
            if ($or) {
                $clauses[] = '(' . implode(' OR ', $or) . ')';
            }
        }

        $filters = $args['filters'] ?? [];
        if (is_array($filters)) {
            foreach ($filters as $f) {
                $col = (string) ($f['col'] ?? '');
                if ($col === '' || !isset($lookup[$col])) {
                    continue;
                }
                $op = strtoupper((string) ($f['op'] ?? '='));
                $value = $f['value'] ?? null;
                $qcol = Db::id($col, 'kolom');
                switch ($op) {
                    case 'IS NULL':
                        $clauses[] = "{$qcol} IS NULL";
                        break;
                    case 'IS NOT NULL':
                        $clauses[] = "{$qcol} IS NOT NULL";
                        break;
                    case 'IN':
                        $list = array_values(array_filter(
                            is_array($value) ? $value : explode(',', (string) $value),
                            static fn ($v) => trim((string) $v) !== ''
                        ));
                        if (!$list) {
                            break;
                        }
                        $ph = implode(', ', array_fill(0, count($list), '?'));
                        $clauses[] = "{$qcol} IN ({$ph})";
                        foreach ($list as $v) {
                            $params[] = $v;
                        }
                        break;
                    case 'NOT IN':
                        $list = array_values(array_filter(
                            is_array($value) ? $value : explode(',', (string) $value),
                            static fn ($v) => trim((string) $v) !== ''
                        ));
                        if (!$list) {
                            break;
                        }
                        $ph = implode(', ', array_fill(0, count($list), '?'));
                        $clauses[] = "{$qcol} NOT IN ({$ph})";
                        foreach ($list as $v) {
                            $params[] = $v;
                        }
                        break;
                    case 'LIKE':
                    case 'NOT LIKE':
                    case '=':
                    case '!=':
                    case '<>':
                    case '>':
                    case '<':
                    case '>=':
                    case '<=':
                        if ($value === null) {
                            break;
                        }
                        $allowed = ['LIKE', 'NOT LIKE', '=', '!=', '<>', '>', '<', '>=', '<='];
                        $op = in_array($op, $allowed, true) ? $op : '=';
                        $clauses[] = "{$qcol} {$op} ?";
                        $params[] = (string) $value;
                        break;
                    default:
                        break;
                }
            }
        }

        return $clauses ? ' WHERE ' . implode(' AND ', $clauses) : '';
    }

    public static function read(array $args): array
    {
        $meta = self::meta($args);
        $page = max(1, (int) ($args['page'] ?? 1));
        $perPage = max(1, min(MAX_ROWS_PER_PAGE, (int) ($args['perPage'] ?? Settings::get('page_size', DEFAULT_PAGE_SIZE))));

        $params = [];
        $where = self::where($meta, $args, $params);

        $names = self::colNames($meta);

        // Sorting
        $sort = (string) ($args['sort'] ?? '');
        $dir = strtolower((string) ($args['dir'] ?? 'asc')) === 'desc' ? 'DESC' : 'ASC';
        $orderBy = '';
        if ($sort !== '' && in_array($sort, $names, true)) {
            $orderBy = ' ORDER BY ' . Db::id($sort, 'kolom') . ' ' . $dir;
        } elseif ($meta['pk']) {
            $orderBy = ' ORDER BY ' . Db::quoteColumns($meta['pk']) . ' ASC';
        }

        $total = (int) Db::value(
            'SELECT COUNT(*) FROM ' . $meta['sid'] . '.' . $meta['tid'] . $where,
            $params
        );

        $offset = ($page - 1) * $perPage;
        $rowParams = array_merge($params, [$perPage, $offset]);
        $rows = Db::all(
            'SELECT * FROM ' . $meta['sid'] . '.' . $meta['tid'] . $where . $orderBy . ' LIMIT ? OFFSET ?',
            $rowParams
        );

        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        // Info kolom untuk UI
        $cols = [];
        foreach ($meta['columns'] as $col) {
            $cols[] = [
                'name'     => (string) $col['Field'],
                'type'     => (string) $col['Type'],
                'null'     => ($col['Null'] ?? 'NO') === 'YES',
                'key'      => (string) ($col['Key'] ?? ''),
                'default'  => $col['Default'],
                'extra'    => (string) ($col['Extra'] ?? ''),
                'comment'  => (string) ($col['Comment'] ?? ''),
                'collation'=> $col['Collation'] ?? null,
            ];
        }

        return [
            'db'         => $meta['db'],
            'table'      => $meta['table'],
            'columns'    => $cols,
            'pk'         => $meta['pk'],
            'rows'       => $rows,
            'page'       => $page,
            'perPage'    => $perPage,
            'total'      => $total,
            'totalPages' => $totalPages,
            'sort'       => $sort,
            'dir'        => $dir === 'DESC' ? 'desc' : 'asc',
        ];
    }

    /** Bangun WHERE identitas baris (PK bila ada, seluruh kolom bila tidak). */
    private static function rowWhere(array $meta, array $row, array &$params): string
    {
        $target = $meta['pk'] ?: self::colNames($meta);
        $clauses = [];
        foreach ($target as $col) {
            $qcol = Db::id($col, 'kolom');
            if (!array_key_exists($col, $row)) {
                throw ApiError::badRequest("Nilai identitas kolom `{$col}` tidak ditemukan.");
            }
            if ($row[$col] === null) {
                $clauses[] = "{$qcol} IS NULL";
            } else {
                $clauses[] = "{$qcol} <=> ?";
                $params[] = $row[$col];
            }
        }
        if (!$clauses) {
            throw ApiError::badRequest('Tidak ada identitas baris.');
        }
        return ' WHERE ' . implode(' AND ', $clauses);
    }

    public static function insert(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $meta = self::meta($args);
        $values = $args['values'] ?? [];
        if (!is_array($values) || !$values) {
            throw ApiError::badRequest('Tidak ada data yang disisipkan.');
        }
        $names = self::colNames($meta);
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($values as $key => $value) {
            if (!in_array((string) $key, $names, true)) {
                continue;
            }
            $cols[] = Db::id((string) $key, 'kolom');
            $placeholders[] = '?';
            $params[] = $value;
        }
        if (!$cols) {
            throw ApiError::badRequest('Tidak ada kolom valid untuk disisipkan.');
        }
        $sql = 'INSERT INTO ' . $meta['sid'] . '.' . $meta['tid']
            . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
        Db::run($sql, $params);
        $id = (int) Db::pdo()->lastInsertId();
        Core::log('data.insert', $meta['db'] . '.' . $meta['table']);
        return ['inserted' => true, 'lastId' => $id];
    }

    public static function update(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $meta = self::meta($args);
        $original = $args['original'] ?? [];
        $changes = $args['changes'] ?? [];
        if (!is_array($original) || !$original) {
            throw ApiError::badRequest('Baris asal tidak ditemukan.');
        }
        if (!is_array($changes) || !$changes) {
            throw ApiError::badRequest('Tidak ada perubahan.');
        }
        $names = self::colNames($meta);
        $set = [];
        $params = [];
        foreach ($changes as $key => $value) {
            if (!in_array((string) $key, $names, true)) {
                continue;
            }
            $set[] = Db::id((string) $key, 'kolom') . ' = ?';
            $params[] = $value;
        }
        if (!$set) {
            throw ApiError::badRequest('Tidak ada kolom valid untuk diperbarui.');
        }
        $whereParams = [];
        $where = self::rowWhere($meta, $original, $whereParams);
        $sql = 'UPDATE ' . $meta['sid'] . '.' . $meta['tid'] . ' SET ' . implode(', ', $set) . $where;
        $affected = Db::run($sql, array_merge($params, $whereParams))->rowCount();
        Core::log('data.update', $meta['db'] . '.' . $meta['table'] . " affected={$affected}");
        return ['updated' => $affected];
    }

    public static function delete(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $meta = self::meta($args);
        $original = $args['original'] ?? [];
        if (!is_array($original) || !$original) {
            throw ApiError::badRequest('Baris tidak ditemukan.');
        }
        $params = [];
        $where = self::rowWhere($meta, $original, $params);
        $sql = 'DELETE FROM ' . $meta['sid'] . '.' . $meta['tid'] . $where;
        $affected = Db::run($sql, $params)->rowCount();
        Core::log('data.delete', $meta['db'] . '.' . $meta['table'] . " affected={$affected}", 'warn');
        return ['deleted' => $affected];
    }

    public static function duplicate(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        $meta = self::meta($args);
        $original = $args['original'] ?? [];
        if (!is_array($original) || !$original) {
            throw ApiError::badRequest('Baris tidak ditemukan.');
        }
        $names = self::colNames($meta);
        $exclude = array_flip($meta['pk']);
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($names as $name) {
            if (isset($exclude[$name])) {
                continue; // lewati PK (auto increment)
            }
            $cols[] = Db::id($name, 'kolom');
            $placeholders[] = '?';
            $params[] = $original[$name] ?? null;
        }
        $sql = 'INSERT INTO ' . $meta['sid'] . '.' . $meta['tid']
            . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $placeholders) . ')';
        Db::run($sql, $params);
        Core::log('data.duplicate', $meta['db'] . '.' . $meta['table']);
        return ['inserted' => true, 'lastId' => (int) Db::pdo()->lastInsertId()];
    }

    /** Nilai unik sebuah kolom (untuk dropdown filter). */
    public static function distinct(array $args): array
    {
        $meta = self::meta($args);
        $col = (string) ($args['col'] ?? '');
        if (!in_array($col, self::colNames($meta), true)) {
            throw ApiError::badRequest('Kolom tidak valid.');
        }
        $limit = max(1, min(500, (int) ($args['limit'] ?? 100)));
        $rows = Db::all(
            'SELECT DISTINCT ' . Db::id($col, 'kolom') . ' AS v FROM '
            . $meta['sid'] . '.' . $meta['tid']
            . ' WHERE ' . Db::id($col, 'kolom') . ' IS NOT NULL ORDER BY v LIMIT ' . $limit
        );
        return ['values' => array_column($rows, 'v')];
    }
}
