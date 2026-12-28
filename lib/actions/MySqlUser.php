<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;

/** Aksi manajemen user & hak akses MySQL. */
final class MySqlUser
{
    /** Pastikan server menyediakan tabel sistem `mysql.user`. */
    private static function assertSupported(): void
    {
        $ok = (bool) Db::value(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = 'mysql' AND TABLE_NAME = 'user'"
        );
        if (!$ok) {
            throw ApiError::conflict('Server ini tidak menyediakan tabel sistem `mysql` — manajemen user tidak didukung.');
        }
    }

    public static function list(array $args): array
    {
        // Beberapa build MariaDB/MySQL tidak menyediakan skema `mysql` (mis. instalasi minimal).
        $supported = (bool) Db::value(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = 'mysql' AND TABLE_NAME = 'user'"
        );
        $currentUser = Db::meta()['username'] ?? '';
        if (!$supported) {
            return ['rows' => [], 'currentUser' => $currentUser, 'supported' => false];
        }

        $rows = [];
        try {
            $rows = Db::fetchAll(
                'SELECT User AS user, Host AS host, plugin AS plugin,
                        password_expired AS password_expired, account_locked AS account_locked
                 FROM mysql.user ORDER BY User, Host'
            );
        } catch (\Throwable $e) {
            throw new ApiError(
                'Tidak dapat membaca tabel mysql.user (butuh hak akses admin): ' . Db::cleanError($e->getMessage()),
                403
            );
        }

        $grants = [];
        foreach ($rows as &$row) {
            try {
                $g = Db::fetchAll("SHOW GRANTS FOR '" . str_replace("'", "''", $row['user'])
                    . "'@'" . str_replace("'", "''", $row['host']) . "'");
                $grants = array_merge($grants, array_column($g, 'Grants for ' . $row['user'] . '@' . $row['host']));
                $row['grants'] = array_values(array_map(static fn ($x) => reset($x), $g));
            } catch (\Throwable) {
                $row['grants'] = [];
            }
        }
        unset($row);

        return ['rows' => $rows, 'currentUser' => $currentUser, 'supported' => true];
    }

    public static function create(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        self::assertSupported();
        $user = trim((string) ($args['user'] ?? ''));
        $host = trim((string) ($args['host'] ?? '%'));
        $password = (string) ($args['password'] ?? '');
        $grantAll = (bool) ($args['grantAll'] ?? false);
        $databases = $args['databases'] ?? [];

        if (!preg_match('/^[A-Za-z0-9_\-.]{1,32}$/', $user)) {
            throw ApiError::badRequest('Nama user tidak valid (1-32 karakter: huruf, angka, _ - .).');
        }
        if ($host === '' || preg_match('/[\s;"\'\\\\]/', $host)) {
            throw ApiError::badRequest('Host user tidak valid.');
        }
        if (strlen($password) < 8) {
            throw ApiError::badRequest('Kata sandi minimal 8 karakter.');
        }

        $uq = "'" . str_replace("'", "''", $user) . "'";
        $hq = "'" . str_replace("'", "''", $host) . "'";

        Db::exec("CREATE USER IF NOT EXISTS {$uq}@{$hq} IDENTIFIED BY '" . str_replace("'", "''", $password) . "'");

        if ($grantAll) {
            Db::exec("GRANT ALL PRIVILEGES ON *.* TO {$uq}@{$hq} WITH GRANT OPTION");
        } elseif (is_array($databases)) {
            foreach ($databases as $db) {
                $db = trim((string) $db);
                if ($db === '' || !Db::isSafeName($db)) {
                    continue;
                }
                Db::exec('GRANT ALL PRIVILEGES ON ' . Db::dbId($db) . '.* TO ' . $uq . '@' . $hq);
            }
            Db::exec("GRANT SELECT ON information_schema.* TO {$uq}@{$hq}");
        }
        Db::exec('FLUSH PRIVILEGES');

        Core::log('mysqluser.create', $user . '@' . $host, 'warn');
        return ['created' => $user . '@' . $host];
    }

    public static function drop(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        self::assertSupported();
        $user = trim((string) ($args['user'] ?? ''));
        $host = trim((string) ($args['host'] ?? '%'));
        $confirm = (string) ($args['confirm'] ?? '');
        if ($confirm !== $user) {
            throw ApiError::badRequest('Konfirmasi nama user tidak cocok.');
        }
        $me = Db::meta()['username'] ?? '';
        if (strcasecmp($me, $user) === 0) {
            throw ApiError::forbidden('Tidak bisa menghapus user yang sedang terhubung.');
        }
        $uq = "'" . str_replace("'", "''", $user) . "'";
        $hq = "'" . str_replace("'", "''", $host) . "'";
        Db::exec("DROP USER IF EXISTS {$uq}@{$hq}");
        Db::exec('FLUSH PRIVILEGES');
        Core::log('mysqluser.drop', $user . '@' . $host, 'warn');
        return ['dropped' => $user . '@' . $host];
    }

    public static function grants(array $args): array
    {
        self::assertSupported();
        $user = trim((string) ($args['user'] ?? ''));
        $host = trim((string) ($args['host'] ?? '%'));
        $uq = "'" . str_replace("'", "''", $user) . "'";
        $hq = "'" . str_replace("'", "''", $host) . "'";
        $rows = Db::fetchAll("SHOW GRANTS FOR {$uq}@{$hq}");
        $list = [];
        foreach ($rows as $row) {
            $list[] = (string) reset($row);
        }
        return ['user' => $user, 'host' => $host, 'grants' => $list];
    }

    public static function password(array $args): array
    {
        if (Settings::isReadonly()) {
            throw ApiError::forbidden('Mode baca-saja aktif.');
        }
        self::assertSupported();
        $user = trim((string) ($args['user'] ?? ''));
        $host = trim((string) ($args['host'] ?? '%'));
        $password = (string) ($args['password'] ?? '');
        if (strlen($password) < 8) {
            throw ApiError::badRequest('Kata sandi minimal 8 karakter.');
        }
        $uq = "'" . str_replace("'", "''", $user) . "'";
        $hq = "'" . str_replace("'", "''", $host) . "'";
        $pw = "'" . str_replace("'", "''", $password) . "'";
        try {
            Db::exec("ALTER USER {$uq}@{$hq} IDENTIFIED BY {$pw}");
        } catch (\Throwable $e) {
            // fallback untuk server lama
            Db::exec("SET PASSWORD FOR {$uq}@{$hq} = PASSWORD({$pw})");
        }
        Db::exec('FLUSH PRIVILEGES');
        Core::log('mysqluser.password', $user . '@' . $host, 'warn');
        return ['updated' => $user . '@' . $host];
    }
}
