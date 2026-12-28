<?php
declare(strict_types=1);

namespace App;

use PDO;
use PDOException;
use PDOStatement;

/**
 * Lapisan akses database: koneksi, sanitasi identitas SQL, dan helper kueri.
 * Semua nama objek (database/tabel/kolom) divalidasi + di-backtick,
 * semua nilai selalu lewat prepared statement.
 */
final class Db
{
    private static ?PDO $pdo = null;
    private static array $meta = [];   // info koneksi aktif
    private static array $pool = [];   // koneksi latihan (test koneksi)
    private static array $activeCredentials = [];
    private static string $driver = 'mysql';

    public static function driver(): string
    {
        return self::$driver;
    }

    public static function normalizeDriver(mixed $driver): string
    {
        $driver = strtolower((string) ($driver ?? 'mysql'));
        if (!in_array($driver, ['mysql', 'pgsql'], true)) {
            throw ApiError::badRequest('Jenis database tidak valid.');
        }
        return $driver;
    }

    /** Buka database tujuan pada server yang sama untuk satu request. */
    public static function selectDatabase(string $database): void
    {
        self::pdo();
        if (self::$driver !== 'pgsql' || (self::$meta['database'] ?? '') === $database) {
            return;
        }
        if (!self::isSafeName($database)) {
            throw ApiError::badRequest('Nama database tidak valid.');
        }
        self::connect(array_replace(self::$activeCredentials, ['database' => $database]), true);
    }

    private const NAME_MAX = 64;
    private const FORBIDDEN_WORDS = [
        'information_schema', 'performance_schema', 'mysql', 'sys',
    ];

    /* --------------------------- Koneksi ------------------------------- */

    public static function connect(array $cred, bool $remember = true): PDO
    {
        $host = trim((string) ($cred['host'] ?? '127.0.0.1'));
        $driver = self::normalizeDriver($cred['driver'] ?? null);
        $port = (int) ($cred['port'] ?? ($driver === 'pgsql' ? 5432 : 3306));
        $user = (string) ($cred['username'] ?? 'root');
        $pass = (string) ($cred['password'] ?? '');
        $db   = (string) ($cred['database'] ?? '');

        if ($host === '' || strlen($host) > 255 || preg_match('/[;\x00-\x20]/', $host)) {
            throw ApiError::badRequest('Host tidak valid.');
        }
        if ($port < 1 || $port > 65535) {
            throw ApiError::badRequest('Port tidak valid.');
        }
        if ($db !== '' && !self::isSafeName($db)) {
            throw ApiError::badRequest('Nama database tidak valid.');
        }

        $dsn = $driver === 'pgsql'
            ? "pgsql:host={$host};port={$port};dbname=" . ($db !== '' ? $db : 'postgres') . ";connect_timeout=8"
            : "mysql:host={$host};port={$port};charset=utf8mb4";
        if ($driver === 'mysql' && $db !== '') {
            $dsn .= ';dbname=' . $db;
        }

        try {
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 8,
            ];
            if ($driver === 'mysql') {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'";
            }
            $pdo = new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            Core::log('db.connect.fail', $host . ':' . $port . ' user=' . $user . ' :: ' . self::cleanError($e->getMessage()), 'warn');
            $message = $driver === 'pgsql'
                ? (str_contains($e->getMessage(), 'password authentication failed') ? 'Autentikasi PostgreSQL gagal. Periksa username/password.' : 'Koneksi PostgreSQL gagal: ' . self::cleanError($e->getMessage()))
                : self::friendlyConnectError($e, $host, $port);
            throw new ApiError($message, 400, ['code' => 'CONNECT_FAILED']);
        }

        if ($remember) {
            self::$pdo = $pdo;
            self::$driver = $driver;
            self::$activeCredentials = $cred;
            self::$meta = [
                'driver' => $driver,
                'host' => $host, 'port' => $port, 'username' => $user,
                'database' => $db, 'connectedAt' => date('c'),
            ];
        } else {
            self::$pool[] = $pdo;
        }
        Core::log('db.connect.ok', $host . ':' . $port . ' user=' . $user);
        return $pdo;
    }

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $state = self::sessionConnection();
            if ($state === null) {
                // 409, bukan 401: koneksi DB belum ada bukan berarti sesi berakhir.
                throw new ApiError('Belum ada koneksi database aktif.', 409, ['code' => 'NO_CONNECTION']);
            }
            self::connect($state, true);
        }
        return self::$pdo;
    }

    public static function isConnected(): bool
    {
        return self::$pdo !== null || self::sessionConnection() !== null;
    }

    public static function meta(): array
    {
        if (self::$pdo !== null) {
            return self::$meta;
        }
        return self::sessionConnection() ?? [];
    }

    /** Simpan kredensial koneksi pada sesi (terenkripsi). */
    public static function setSessionConnection(array $cred): void
    {
        $_SESSION['conn'] = [
            'driver'   => self::normalizeDriver($cred['driver'] ?? null),
            'host'     => (string) ($cred['host'] ?? '127.0.0.1'),
            'port'     => (int) ($cred['port'] ?? 3306),
            'username' => (string) ($cred['username'] ?? 'root'),
            'pass_enc' => Crypto::encrypt((string) ($cred['password'] ?? '')),
            'database' => (string) ($cred['database'] ?? ''),
            'at'       => date('c'),
        ];
        self::$pdo = null;
        self::$meta = [];
    }

    private static function sessionConnection(): ?array
    {
        if (empty($_SESSION['conn'])) {
            return null;
        }
        $c = $_SESSION['conn'];
        return [
            'driver'   => self::normalizeDriver($c['driver'] ?? null),
            'host'     => (string) ($c['host'] ?? ''),
            'port'     => (int) ($c['port'] ?? 3306),
            'username' => (string) ($c['username'] ?? ''),
            'password' => Crypto::decrypt((string) ($c['pass_enc'] ?? '')),
            'database' => (string) ($c['database'] ?? ''),
        ];
    }

    public static function clearSessionConnection(): void
    {
        unset($_SESSION['conn']);
        self::$pdo = null;
        self::$meta = [];
    }

    /** Uji koneksi tanpa mengubah sesi aktif. */
    public static function test(array $cred): array
    {
        $start = microtime(true);
        $pdo = self::connect($cred, false);
        if (self::normalizeDriver($cred['driver'] ?? null) === 'pgsql') {
            $row = $pdo->query("SELECT version() AS version, inet_server_addr()::text AS hostname, current_setting('server_encoding') AS charset, current_setting('lc_collate') AS collation")->fetch();
            return [
                'ok' => true, 'driver' => 'pgsql', 'version' => $row['version'],
                'hostname' => $row['hostname'] ?? '', 'charset' => $row['charset'],
                'collation' => $row['collation'], 'comment' => 'PostgreSQL',
                'latencyMs' => (int) round((microtime(true) - $start) * 1000),
                'serverTime' => date('c'),
            ];
        }
        $row = $pdo->query(
            'SELECT VERSION() AS version, @@version_comment AS comment, @@hostname AS hostname, '
            . 'CONNECTION_ID() AS conn_id, @@character_set_server AS charset, @@collation_server AS collation'
        )->fetch();
        $uptime = $pdo->query('SHOW GLOBAL STATUS LIKE "Uptime"')->fetch();
        $ms = (int) round((microtime(true) - $start) * 1000);
        return [
            'ok'          => true,
            'latencyMs'   => $ms,
            'version'     => (string) ($row['version'] ?? ''),
            'comment'     => (string) ($row['comment'] ?? ''),
            'hostname'    => (string) ($row['hostname'] ?? ''),
            'charset'     => (string) ($row['charset'] ?? ''),
            'collation'   => (string) ($row['collation'] ?? ''),
            'uptime'      => (int) ($uptime['Value'] ?? 0),
            'serverTime'  => date('c'),
        ];
    }

    private static function friendlyConnectError(PDOException $e, string $host, int $port): string
    {
        $code = (string) $e->getCode();
        $msg = $e->getMessage();
        if (str_contains($msg, '1045')) {
            return 'Autentikasi gagal (access denied). Periksa username/password.';
        }
        if (str_contains($msg, '1040') || str_contains($msg, 'Too many connections')) {
            return 'Server penuh (too many connections). Coba lagi nanti.';
        }
        if (str_contains($msg, '1049') || str_contains($msg, 'Unknown database')) {
            return 'Database tidak ditemukan di server.';
        }
        if (str_contains($msg, '2002') || str_contains($msg, '2003') || str_contains($msg, 'Connection refused')
            || str_contains($msg, 'No route to host') || str_contains($msg, 'timed out')) {
            return "Tidak dapat terhubung ke {$host}:{$port}. Pastikan server berjalan dan port terbuka.";
        }
        if (str_contains($msg, '1146')) {
            return 'Tabel tidak ada.';
        }
        if (str_contains($msg, '1044')) {
            return 'Permission denied untuk user ini pada resource tersebut.';
        }
        if (str_contains($msg, '1046')) {
            return 'Belum ada database dipilih.';
        }
        if (str_contains($msg, '1064') || str_contains($msg, 'SQL syntax')) {
            return 'Syntax SQL salah: ' . self::cleanError($msg);
        }
        return 'Gagal: ' . self::cleanError($msg);
    }

    /** Buang bagian pesan error yang bisa membocorkan kredensial/jalur sensitif. */
    public static function cleanError(string $msg): string
    {
        $msg = preg_replace('/password\s*=\s*\S+/i', 'password=***', $msg) ?? $msg;
        $msg = preg_replace('/\b(?:\/[^\s\'"]+)+\.(?:sql|frm|ibd)\b/', '[path]', $msg) ?? $msg;
        $msg = str_replace(["\r", "\n"], ' ', $msg);
        return trim(mb_substr($msg, 0, 800));
    }

    /* ------------------------ Sanitasi identitas ------------------------ */

    /** Validasi nama database/tabel/kolom (tanpa backtick/kutip/ kontrol). */
    public static function isSafeName(string $name): bool
    {
        $len = strlen($name);
        if ($len < 1 || $len > self::NAME_MAX) {
            return false;
        }
        if (preg_match('/[\x00-\x20\x7f`"\'\\\\;]/', $name)) {
            return false;
        }
        return true;
    }

    /** Validasi + bungkus backtick. Melempar ApiError bila tidak aman. */
    public static function id(string $name, string $label = 'nama objek'): string
    {
        if (!self::isSafeName($name)) {
            throw ApiError::badRequest("Identifier {$label} tidak valid (maks " . self::NAME_MAX . ' karakter, tanpa spasi/kutip/backtick).');
        }
        return '`' . $name . '`';
    }

    /** Validasi nama database (boleh termasuk karakter khusus yang wajar). */
    public static function dbId(string $name): string
    {
        return self::id($name, 'database');
    }

    /** Kolom identitas untuk SELECT (diambil dari metadata, aman). */
    public static function quoteColumns(array $columns): string
    {
        $parts = [];
        foreach ($columns as $col) {
            $parts[] = self::id((string) $col, 'kolom');
        }
        return implode(', ', $parts);
    }

    /* ---------------------------- Query -------------------------------- */

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $pdo = self::pdo();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public static function all(string $sql, array $params = []): array
    {
        return self::run($sql, $params)->fetchAll();
    }

    public static function one(string $sql, array $params = []): ?array
    {
        $row = self::run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    public static function value(string $sql, array $params = []): mixed
    {
        $row = self::run($sql, $params)->fetch(PDO::FETCH_NUM);
        return $row === false ? null : $row[0];
    }

    public static function exec(string $sql): int
    {
        return (int) self::pdo()->exec($sql);
    }

    /** Query baca (SELECT/SHOW/DESCRIBE/EXPLAIN) tanpa prepared statement. */
    public static function queryRaw(string $sql): PDOStatement
    {
        return self::pdo()->query($sql);
    }

    public static function fetchAll(string $sql): array
    {
        return self::queryRaw($sql)->fetchAll();
    }

    public static function fetchOne(string $sql): ?array
    {
        $row = self::queryRaw($sql)->fetch();
        return $row === false ? null : $row;
    }

    public static function fetchValue(string $sql, array $params = []): mixed
    {
        $row = self::run($sql, $params)->fetch(PDO::FETCH_NUM);
        return $row === false ? null : $row[0];
    }

    /** Status satu tabel via information_schema (parameter binding, tanpa LIKE wildcard). */
    public static function tableStatus(string $schema, string $table): ?array
    {
        $row = self::one(
            "SELECT TABLE_NAME AS Name, ENGINE AS Engine, VERSION AS Version, TABLE_COLLATION AS Collation,
                    TABLE_ROWS AS `Rows`, AVG_ROW_LENGTH AS Avg_row_length, DATA_LENGTH AS Data_length,
                    MAX_DATA_LENGTH AS Max_data_length, INDEX_LENGTH AS Index_length,
                    DATA_FREE AS Data_free, AUTO_INCREMENT AS Auto_increment,
                    CREATE_TIME AS Create_time, UPDATE_TIME AS Update_time, CHECK_TIME AS Check_time,
                    TABLE_COMMENT AS Comment, TABLE_SCHEMA AS Db
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?",
            [$schema, $table]
        );
        return $row;
    }

    public static function serverInfo(): array
    {
        $pdo = self::pdo();
        $out = [
            'version'    => (string) $pdo->getAttribute(PDO::ATTR_SERVER_VERSION),
            'driver'     => (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME),
            'clientInfo' => (string) $pdo->getAttribute(PDO::ATTR_CLIENT_VERSION),
            'serverInfo' => (string) $pdo->getAttribute(PDO::ATTR_SERVER_INFO),
            'connectedAt' => self::$meta['connectedAt'] ?? date('c'),
        ];
        return $out;
    }
}
