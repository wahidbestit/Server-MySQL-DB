<?php
declare(strict_types=1);

namespace App;

/** Manajemen profil koneksi database (tersimpan terenkripsi). */
final class Connections
{
    public static function all(): array
    {
        if (!is_file(CONNS_FILE)) {
            return [];
        }
        $raw = file_get_contents(CONNS_FILE);
        $data = $raw !== false ? json_decode($raw, true) : null;
        return is_array($data) ? $data : [];
    }

    private static function save(array $list): void
    {
        $json = json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $fp = @fopen(CONNS_FILE, 'c+');
        if (!$fp) {
            throw new ApiError('Gagal menyimpan profil koneksi.', 500);
        }
        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $json);
        flock($fp, LOCK_UN);
        fclose($fp);
        @chmod(CONNS_FILE, 0600);
    }

    /** Profil untuk ditampilkan (tanpa kredensial rahasia). */
    public static function summary(): array
    {
        $out = [];
        foreach (self::all() as $item) {
            $out[] = [
                'id'       => $item['id'],
                'name'     => $item['name'],
                'host'     => $item['host'],
                'port'     => (int) $item['port'],
                'username' => $item['username'],
                'database' => $item['database'] ?? '',
                'color'    => $item['color'] ?? 'blue',
                'created'  => $item['created'] ?? null,
                'lastUsed' => $item['lastUsed'] ?? null,
            ];
        }
        return $out;
    }

    public static function create(array $input): array
    {
        $name = trim((string) ($input['name'] ?? ''));
        $host = trim((string) ($input['host'] ?? '127.0.0.1'));
        $port = (int) ($input['port'] ?? 3306);
        $user = trim((string) ($input['username'] ?? 'root'));
        $pass = (string) ($input['password'] ?? '');
        $db   = trim((string) ($input['database'] ?? ''));

        if ($name === '' || strlen($name) > 40) {
            throw ApiError::badRequest('Nama profil wajib diisi (maks 40 karakter).');
        }
        if ($host === '' || strlen($host) > 255 || preg_match('/[\s;"\']/', $host)) {
            throw ApiError::badRequest('Host tidak valid.');
        }
        if ($port < 1 || $port > 65535) {
            throw ApiError::badRequest('Port tidak valid (1-65535).');
        }
        if ($user === '' || strlen($user) > 32) {
            throw ApiError::badRequest('Username tidak valid.');
        }
        if ($db !== '' && !Db::isSafeName($db)) {
            throw ApiError::badRequest('Nama database tidak valid.');
        }

        $list = self::all();
        $item = [
            'id'       => bin2hex(random_bytes(6)),
            'name'     => $name,
            'host'     => $host,
            'port'     => $port,
            'username' => $user,
            'pass_enc' => Crypto::encrypt($pass),
            'database' => $db,
            'color'    => (string) ($input['color'] ?? 'blue'),
            'created'  => date('c'),
            'lastUsed' => null,
        ];
        $list[] = $item;
        self::save($list);
        Core::log('conn.create', $name . '@' . $host . ':' . $port);
        return ['id' => $item['id'], 'name' => $name];
    }

    public static function find(string $id): ?array
    {
        foreach (self::all() as $item) {
            if (hash_equals((string) ($item['id'] ?? ''), $id)) {
                return $item;
            }
        }
        return null;
    }

    public static function markUsed(string $id): void
    {
        $list = self::all();
        foreach ($list as &$item) {
            if (hash_equals((string) ($item['id'] ?? ''), $id)) {
                $item['lastUsed'] = date('c');
            }
        }
        unset($item);
        self::save($list);
    }

    public static function delete(string $id): void
    {
        $list = self::all();
        $kept = array_values(array_filter($list, static fn ($i) => !hash_equals((string) ($i['id'] ?? ''), $id)));
        if (count($kept) === count($list)) {
            throw ApiError::notFound('Profil koneksi tidak ditemukan.');
        }
        self::save($kept);
        Core::log('conn.delete', $id, 'warn');
    }

    /** Ubah profil menjadi kredensial siap pakai. */
    public static function credentials(array $item): array
    {
        return [
            'host'     => (string) $item['host'],
            'port'     => (int) $item['port'],
            'username' => (string) $item['username'],
            'password' => Crypto::decrypt((string) ($item['pass_enc'] ?? '')),
            'database' => (string) ($item['database'] ?? ''),
        ];
    }
}
