<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;

/** Aksi File Manager — jelajahi, baca, tulis, hapus file. */
final class FileManager
{
    /** Root aman: hanya di dalam BASE_DIR. */
    private static function resolvePath(string $path): string
    {
        $base = realpath(BASE_DIR);
        if ($base === false) {
            throw new ApiError('Direktori basis tidak valid.', 500);
        }
        $target = $path === '' ? $base : rtrim($base, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . ltrim($path, '/\\');
        $real = realpath($target);
        if ($real === false) {
            // Path belum ada (untuk operasi tulis) — cek parent
            $parent = realpath(dirname($target));
            if ($parent === false || !str_starts_with($parent, $base)) {
                throw new ApiError('Akses ditolak: di luar direktori aplikasi.', 403);
            }
            return $target;
        }
        if (!str_starts_with($real, $base)) {
            throw new ApiError('Akses ditolak: di luar direktori aplikasi.', 403);
        }
        return $real;
    }

    private static function relPath(string $full): string
    {
        $base = realpath(BASE_DIR) ?: BASE_DIR;
        return ltrim(substr($full, strlen($base)), DIRECTORY_SEPARATOR);
    }

    /** Daftar isi direktori. */
    public static function list(array $args): array
    {
        $path = (string) ($args['path'] ?? '');
        $dir = self::resolvePath($path);
        if (!is_dir($dir)) {
            throw new ApiError('Bukan direktori.', 400);
        }

        $items = [];
        $entries = @scandir($dir) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;
            $full = $dir . DIRECTORY_SEPARATOR . $entry;
            $isDir = is_dir($full);
            $items[] = [
                'name'  => $entry,
                'path'  => self::relPath($full),
                'type'  => $isDir ? 'dir' : 'file',
                'size'  => $isDir ? 0 : (int) @filesize($full),
                'mtime' => @filemtime($full) ?: 0,
                'ext'   => $isDir ? '' : strtolower(pathinfo($entry, PATHINFO_EXTENSION)),
            ];
        }

        // Urutkan: direktori dulu, lalu file
        usort($items, function ($a, $b) {
            if ($a['type'] !== $b['type']) return $a['type'] === 'dir' ? -1 : 1;
            return strcasecmp($a['name'], $b['name']);
        });

        $parent = dirname(self::relPath($dir));
        $parent = $parent === '.' ? '' : $parent;

        return [
            'path'   => self::relPath($dir),
            'parent' => $parent,
            'items'  => $items,
            'count'  => count($items),
        ];
    }

    /** Baca isi file teks. */
    public static function read(array $args): array
    {
        $path = (string) ($args['path'] ?? '');
        if ($path === '') throw new ApiError('Path wajib diisi.', 400);
        $file = self::resolvePath($path);
        if (!is_file($file)) throw new ApiError('File tidak ditemukan.', 404);

        $size = (int) filesize($file);
        if ($size > 5 * 1024 * 1024) {
            throw new ApiError('File terlalu besar untuk diedit (>5 MB).', 400);
        }

        $content = @file_get_contents($file);
        if ($content === false) throw new ApiError('Gagal membaca file.', 500);

        return [
            'path'    => self::relPath($file),
            'content' => $content,
            'size'    => $size,
            'mtime'   => @filemtime($file) ?: 0,
            'writable'=> is_writable($file),
        ];
    }

    /** Tulis / simpan file. */
    public static function write(array $args): array
    {
        $path = (string) ($args['path'] ?? '');
        $content = (string) ($args['content'] ?? '');
        if ($path === '') throw new ApiError('Path wajib diisi.', 400);

        $file = self::resolvePath($path);
        $isNew = !is_file($file);

        if ($isNew) {
            $parent = dirname($file);
            if (!is_dir($parent)) {
                @mkdir($parent, 0770, true);
            }
        } elseif (!is_writable($file)) {
            throw new ApiError('File tidak dapat ditulis.', 403);
        }

        $bytes = @file_put_contents($file, $content);
        if ($bytes === false) throw new ApiError('Gagal menyimpan file.', 500);

        Core::log('file.write', self::relPath($file), 'info');

        return ['ok' => true, 'bytes' => $bytes, 'path' => self::relPath($file)];
    }

    /** Hapus file atau direktori (rekursif). */
    public static function delete(array $args): array
    {
        $path = (string) ($args['path'] ?? '');
        if ($path === '') throw new ApiError('Path wajib diisi.', 400);
        $target = self::resolvePath($path);
        if ($target === (realpath(BASE_DIR) ?: BASE_DIR)) {
            throw new ApiError('Tidak bisa menghapus direktori aplikasi.', 403);
        }

        if (is_dir($target)) {
            self::rrmdir($target);
        } elseif (is_file($target)) {
            if (!@unlink($target)) throw new ApiError('Gagal menghapus file.', 500);
        } else {
            throw new ApiError('Tidak ditemukan.', 404);
        }

        Core::log('file.delete', $path, 'warn');
        return ['ok' => true, 'path' => $path];
    }

    /** Buat file atau direktori baru. */
    public static function create(array $args): array
    {
        $path = (string) ($args['path'] ?? '');
        $type = (string) ($args['type'] ?? 'file');
        if ($path === '') throw new ApiError('Path wajib diisi.', 400);
        $target = self::resolvePath($path);
        if (file_exists($target)) throw new ApiError('Sudah ada.', 409);

        if ($type === 'dir') {
            if (!@mkdir($target, 0770, true)) throw new ApiError('Gagal membuat direktori.', 500);
        } else {
            $parent = dirname($target);
            if (!is_dir($parent)) @mkdir($parent, 0770, true);
            if (@file_put_contents($target, '') === false) throw new ApiError('Gagal membuat file.', 500);
        }

        Core::log('file.create', $path, 'info');
        return ['ok' => true, 'path' => $path, 'type' => $type];
    }

    /** Rename / pindah file atau direktori. */
    public static function rename(array $args): array
    {
        $from = (string) ($args['from'] ?? '');
        $to = (string) ($args['to'] ?? '');
        if ($from === '' || $to === '') throw new ApiError('Path asal dan tujuan wajib diisi.', 400);

        $src = self::resolvePath($from);
        $dst = self::resolvePath($to);
        if (!file_exists($src)) throw new ApiError('Sumber tidak ditemukan.', 404);
        if (file_exists($dst)) throw new ApiError('Tujuan sudah ada.', 409);

        $parent = dirname($dst);
        if (!is_dir($parent)) @mkdir($parent, 0770, true);

        if (!@rename($src, $dst)) throw new ApiError('Gagal rename.', 500);

        Core::log('file.rename', "$from → $to", 'info');
        return ['ok' => true, 'from' => $from, 'to' => $to];
    }

    /** Info detail file. */
    public static function info(array $args): array
    {
        $path = (string) ($args['path'] ?? '');
        if ($path === '') throw new ApiError('Path wajib diisi.', 400);
        $file = self::resolvePath($path);
        if (!file_exists($file)) throw new ApiError('Tidak ditemukan.', 404);

        $stat = stat($file);
        $ext = is_file($file) ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : '';

        $mime = 'inode/directory';
        if (is_file($file)) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? (@finfo_file($finfo, $file) ?: 'application/octet-stream') : 'application/octet-stream';
            if ($finfo) finfo_close($finfo);
        }

        return [
            'path'     => self::relPath($file),
            'name'     => basename($file),
            'type'     => is_dir($file) ? 'dir' : 'file',
            'size'     => (int) ($stat['size'] ?? 0),
            'mtime'    => (int) ($stat['mtime'] ?? 0),
            'ctime'    => (int) ($stat['ctime'] ?? 0),
            'perm'     => substr(sprintf('%o', $stat['mode'] ?? 0), -4),
            'ext'      => $ext,
            'mime'     => $mime,
            'writable' => is_writable($file),
            'readable' => is_readable($file),
        ];
    }

    /** Download file. */
    public static function download(array $args): never
    {
        $path = (string) ($args['path'] ?? '');
        if ($path === '') throw new ApiError('Path wajib diisi.', 400);
        $file = self::resolvePath($path);
        if (!is_file($file)) throw new ApiError('File tidak ditemukan.', 404);

        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (@finfo_file($finfo, $file) ?: 'application/octet-stream') : 'application/octet-stream';
        if ($finfo) finfo_close($finfo);

        Core::log('file.download', self::relPath($file), 'info');
        \App\Response::download($file, basename($file), $mime);
    }

    /** Hapus direktori rekursif. */
    private static function rrmdir(string $dir): void
    {
        $items = @scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $full = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($full)) {
                self::rrmdir($full);
            } else {
                @unlink($full);
            }
        }
        @rmdir($dir);
    }
}
