<?php
declare(strict_types=1);

namespace App;

/** Enkripsi simetris AES-256-GCM untuk kredensial koneksi & data sensitif. */
final class Crypto
{
    private const CIPHER = 'aes-256-gcm';

    /** Ambil (atau buat) kunci enkripsi aplikasi. */
    public static function key(): string
    {
        if (is_file(KEY_FILE)) {
            $key = file_get_contents(KEY_FILE);
            if (is_string($key) && strlen($key) === 32) {
                return $key;
            }
        }
        $key = random_bytes(32);
        @file_put_contents(KEY_FILE, $key, LOCK_EX);
        @chmod(KEY_FILE, 0600);
        return $key;
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new ApiError('Gagal mengenkripsi data.', 500);
        }
        return base64_encode($iv . $tag . $cipher);
    }

    public static function decrypt(string $payload): string
    {
        if ($payload === '') {
            return '';
        }
        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $cipher = substr($raw, 28);
        $plain = openssl_decrypt($cipher, self::CIPHER, self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }
}
