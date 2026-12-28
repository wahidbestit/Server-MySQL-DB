<?php
declare(strict_types=1);

namespace App;

/** Pengirim respons JSON. */
final class Response
{
    private static bool $sent = false;

    public static function json(array $data, int $status = 200): never
    {
        if (self::$sent) {
            exit;
        }
        self::$sent = true;
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate, private');
        header('Pragma: no-cache');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    public static function ok(mixed $data = [], string $message = ''): never
    {
        self::json(['ok' => true, 'data' => $data, 'message' => $message]);
    }

    public static function error(string $message, int $status = 400, array $extra = []): never
    {
        self::json(['ok' => false, 'error' => $message] + $extra, $status);
    }

    /** Stream file unduhan (backup/ekspor). */
    public static function download(string $path, string $filename, string $mime = 'application/octet-stream'): never
    {
        if (self::$sent) {
            exit;
        }
        self::$sent = true;
        if (!is_file($path)) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'File tidak ditemukan.']);
            exit;
        }
        $size = (int) filesize($path);
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $size);
        header('Content-Disposition: attachment; filename="' . rawurlencode($filename) . '"; filename*=UTF-8\'\'' . rawurlencode($filename));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        $fh = fopen($path, 'rb');
        while ($fh && !feof($fh)) {
            $chunk = fread($fh, 8192);
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            flush();
        }
        if ($fh) {
            fclose($fh);
        }
        exit;
    }
}
