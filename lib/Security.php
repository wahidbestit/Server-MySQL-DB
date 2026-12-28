<?php
declare(strict_types=1);

namespace App;

/** Autentikasi aplikasi, proteksi CSRF, dan pembatas percobaan masuk. */
final class Security
{
    private const PEPPER = 'DBMaster::v1::';

    /* ------------------------- Pengguna aplikasi ------------------------- */

    public static function usersFileExists(): bool
    {
        return is_file(USERS_FILE);
    }

    private static function readUsers(): array
    {
        if (!is_file(USERS_FILE)) {
            return [];
        }
        $raw = file_get_contents(USERS_FILE);
        $data = $raw !== false ? json_decode($raw, true) : null;
        return is_array($data) ? $data : [];
    }

    private static function writeUsers(array $users): void
    {
        $json = json_encode($users, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $fp = @fopen(USERS_FILE, 'c+');
        if (!$fp) {
            throw new ApiError('Gagal menyimpan pengguna.', 500);
        }
        flock($fp, LOCK_EX);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, $json);
        flock($fp, LOCK_UN);
        fclose($fp);
        @chmod(USERS_FILE, 0600);
    }

    public static function hashPassword(string $password): string
    {
        return password_hash(self::PEPPER . $password, PASSWORD_DEFAULT);
    }

    public static function needsSetup(): bool
    {
        return !self::usersFileExists() || self::readUsers() === [];
    }

    public static function createUser(string $username, string $password): array
    {
        $username = trim($username);
        if (!preg_match('/^[a-zA-Z0-9_.\-]{3,32}$/', $username)) {
            throw ApiError::badRequest('Nama pengguna 3-32 karakter (huruf, angka, _ . -).');
        }
        if (strlen($password) < 8) {
            throw ApiError::badRequest('Kata sandi minimal 8 karakter.');
        }
        $users = self::readUsers();
        foreach ($users as $u) {
            if (strcasecmp($u['username'], $username) === 0) {
                throw ApiError::conflict('Nama pengguna sudah digunakan.');
            }
        }
        $user = [
            'id'       => bin2hex(random_bytes(8)),
            'username' => $username,
            'hash'     => self::hashPassword($password),
            'role'     => $users === [] ? 'admin' : 'operator',
            'created'  => date('c'),
            'last'     => null,
        ];
        $users[] = $user;
        self::writeUsers($users);
        Core::log('user.create', $username);
        return self::publicUser($user);
    }

    public static function publicUser(array $user): array
    {
        return [
            'id'       => $user['id'] ?? '',
            'username' => $user['username'] ?? '',
            'role'     => $user['role'] ?? 'operator',
            'created'  => $user['created'] ?? null,
            'last'     => $user['last'] ?? null,
        ];
    }

    public static function verifyCredentials(string $username, string $password): ?array
    {
        foreach (self::readUsers() as $user) {
            if (strcasecmp($user['username'], $username) !== 0) {
                continue;
            }
            if (password_verify(self::PEPPER . $password, $user['hash'] ?? '')) {
                return $user;
            }
            return null;
        }
        // Habiskan waktu agar timing serupa (anti user enumeration)
        password_verify(self::PEPPER . $password, '$2y$10$usesomethinginvalidsalt.........................');
        return null;
    }

    public static function changePassword(string $username, string $old, string $new): void
    {
        $users = self::readUsers();
        $found = false;
        foreach ($users as &$user) {
            if (strcasecmp($user['username'], $username) !== 0) {
                continue;
            }
            if (!password_verify(self::PEPPER . $old, $user['hash'] ?? '')) {
                throw ApiError::badRequest('Kata sandi lama tidak sesuai.');
            }
            if (strlen($new) < 8) {
                throw ApiError::badRequest('Kata sandi baru minimal 8 karakter.');
            }
            $user['hash'] = self::hashPassword($new);
            $user['rotated'] = date('c');
            $found = true;
        }
        unset($user);
        if (!$found) {
            throw ApiError::notFound('Pengguna tidak ditemukan.');
        }
        self::writeUsers($users);
        Core::log('user.password', $username, 'warn');
    }

    /* --------------------------- Sesi & CSRF ---------------------------- */

    public static function csrfToken(): string
    {
        return (string) ($_SESSION['csrf'] ?? '');
    }

    public static function validateCsrf(?string $token): void
    {
        $expected = self::csrfToken();
        if ($expected === '' || !is_string($token) || $token === '' || !hash_equals($expected, $token)) {
            throw ApiError::forbidden('Token keamanan tidak valid (CSRF). Muat ulang halaman.');
        }
    }

    public static function requireAuth(): array
    {
        if (empty($_SESSION['user'])) {
            throw ApiError::unauthorized();
        }
        return $_SESSION['user'];
    }

    public static function attemptLogin(string $username, string $password, array $meta): array
    {
        $key = 'login:' . strtolower($username) . ':' . Core::ip();
        $bucket = self::rateBucket($key);
        if ($bucket['locked_until'] > time()) {
            $wait = $bucket['locked_until'] - time();
            throw new ApiError("Terlalu banyak percobaan. Coba lagi dalam {$wait} detik.", 429);
        }

        $user = self::verifyCredentials($username, $password);
        if ($user === null) {
            $bucket['fails']++;
            if ($bucket['fails'] >= LOGIN_MAX_ATTEMPTS) {
                $bucket['locked_until'] = time() + LOGIN_LOCK_SECONDS;
                $bucket['fails'] = 0;
                Core::log('login.locked', $username, 'warn');
            }
            self::saveBucket($key, $bucket);
            usleep(random_int(150000, 400000)); // jeda anti brute-force
            throw ApiError::badRequest('Nama pengguna atau kata sandi salah.');
        }

        self::clearBucket($key);
        session_regenerate_id(true);
        $_SESSION['user'] = self::publicUser($user);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['last_activity'] = time();

        $users = self::readUsers();
        foreach ($users as &$u) {
            if (strcasecmp($u['username'], $username) === 0) {
                $u['last'] = date('c');
                $u['last_ip'] = Core::ip();
            }
        }
        unset($u);
        self::writeUsers($users);

        Core::log('login.ok', $username . ' ' . json_encode($meta));
        return $_SESSION['user'];
    }

    public static function logout(): void
    {
        if (!empty($_SESSION['user'])) {
            Core::log('logout', $_SESSION['user']['username'] ?? '');
        }
        Core::destroySession();
    }

    /* --------------------------- Rate limiting -------------------------- */

    private static function bucketPath(string $key): string
    {
        return RATE_DIR . '/' . hash('sha256', $key) . '.json';
    }

    private static function rateBucket(string $key): array
    {
        $path = self::bucketPath($key);
        if (!is_file($path)) {
            return ['fails' => 0, 'locked_until' => 0, 'first' => time()];
        }
        $raw = file_get_contents($path);
        $data = $raw !== false ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            return ['fails' => 0, 'locked_until' => 0, 'first' => time()];
        }
        // Reset jendela setelah 1 jam tanpa kegagalan
        if (time() - (int) ($data['first'] ?? 0) > 3600) {
            return ['fails' => 0, 'locked_until' => 0, 'first' => time()];
        }
        return $data;
    }

    private static function saveBucket(string $key, array $bucket): void
    {
        @file_put_contents(self::bucketPath($key), json_encode($bucket), LOCK_EX);
    }

    private static function clearBucket(string $key): void
    {
        @unlink(self::bucketPath($key));
    }
}
