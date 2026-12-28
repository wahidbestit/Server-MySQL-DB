<?php
declare(strict_types=1);

namespace App;

/** Bootstrap inti: header keamanan, sesi, dan utilitas umum. */
final class Core
{
    public static function boot(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }

        self::securityHeaders();

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;

        session_name('DBMSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();

        // Logout otomatis karena tidak aktif
        $last = (int) ($_SESSION['last_activity'] ?? 0);
        if ($last > 0 && (time() - $last) > SESSION_IDLE_TIMEOUT) {
            self::destroySession();
            session_start();
        }
        $_SESSION['last_activity'] = time();

        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        if (empty($_SESSION['started'])) {
            $_SESSION['started'] = time();
        }
    }

    private static function securityHeaders(): void
    {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        header('X-Permitted-Cross-Domain-Policies: none');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; "
            . "font-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; "
            . "base-uri 'self'; form-action 'self'; object-src 'none'"
        );
    }

    public static function destroySession(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires'  => time() - 42000,
                'path'     => $p['path'],
                'secure'   => $p['secure'],
                'httponly' => $p['httponly'],
                'samesite' => $p['samesite'] ?? 'Strict',
            ]);
        }
        session_destroy();
    }

    /** IP klien asli (aman di balik proxy lokal). */
    public static function ip(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return preg_replace('/[^0-9a-fA-F:.,]/', '', $ip) ?: '0.0.0.0';
    }

    /** Input JSON dari body request. */
    public static function input(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true);
        $cache = is_array($data) ? $data : [];
        return $cache;
    }

    /** Cek apakah request berasal dari origin yang sama. */
    public static function sameOrigin(): bool
    {
        $origin = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
        if ($origin === '') {
            return true; // request tanpa Origin (mis. fetch same-origin lama) -> lanjut, CSRF tetap divalidasi
        }
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        return in_array($origin, ["{$scheme}://{$host}", "http://{$host}", "https://{$host}"], true);
    }

    public static function log(string $event, string $detail = '', string $level = 'info'): void
    {
        $line = sprintf(
            "[%s] %-5s %s | ip=%s | %s\n",
            date('Y-m-d H:i:s'),
            strtoupper($level),
            $event,
            self::ip(),
            str_replace(["\r", "\n"], ' ', $detail)
        );
        @file_put_contents(LOG_FILE, $line, FILE_APPEND | LOCK_EX);
    }
}
