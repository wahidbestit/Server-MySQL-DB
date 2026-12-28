<?php
declare(strict_types=1);

namespace App\actions;

use App\Connections;
use App\Crypto;
use App\Db;
use App\Response;

/** Aksi koneksi database. */
final class Connection
{
    public static function test(array $args): array
    {
        $cred = [
            'host'     => (string) ($args['host'] ?? '127.0.0.1'),
            'port'     => (int) ($args['port'] ?? 3306),
            'username' => (string) ($args['username'] ?? 'root'),
            'password' => (string) ($args['password'] ?? ''),
            'database' => (string) ($args['database'] ?? ''),
        ];
        return Db::test($cred);
    }

    public static function connect(array $args): array
    {
        $profileId = (string) ($args['profileId'] ?? '');
        if ($profileId !== '') {
            $item = Connections::find($profileId);
            if ($item === null) {
                throw \App\ApiError::notFound('Profil koneksi tidak ditemukan.');
            }
            $cred = Connections::credentials($item);
            Connections::markUsed($profileId);
        } else {
            $cred = [
                'host'     => (string) ($args['host'] ?? '127.0.0.1'),
                'port'     => (int) ($args['port'] ?? 3306),
                'username' => (string) ($args['username'] ?? 'root'),
                'password' => (string) ($args['password'] ?? ''),
                'database' => (string) ($args['database'] ?? ''),
            ];
        }

        $info = Db::test($cred);
        // Sertakan identitas koneksi agar klien bisa menampilkan user@host:port
        $info += [
            'host'     => $cred['host'],
            'port'     => $cred['port'],
            'username' => $cred['username'],
            'database' => $cred['database'],
        ];
        Db::setSessionConnection($cred);

        $databases = [];
        try {
            $databases = array_column(Db::fetchAll(
                'SELECT SCHEMA_NAME AS name FROM information_schema.SCHEMATA ORDER BY SCHEMA_NAME'
            ), 'name');
        } catch (\Throwable) {
            // izin terbatas, biarkan kosong
        }

        return [
            'connected' => true,
            'info'      => $info,
            'databases' => $databases,
            'profileId' => $profileId,
        ];
    }

    public static function disconnect(array $args): array
    {
        Db::clearSessionConnection();
        return ['disconnected' => true];
    }

    public static function state(array $args): array
    {
        $connected = Db::isConnected();
        $out = ['connected' => $connected];
        if ($connected) {
            try {
                $out['meta'] = Db::meta();
                $out['server'] = Db::serverInfo();
            } catch (\Throwable) {
                $out['connected'] = false;
                $out['stale'] = true;
            }
        }
        return $out;
    }

    public static function status(array $args): array
    {
        // Uji ulang koneksi aktif
        $start = microtime(true);
        $version = Db::fetchValue('SELECT VERSION()');
        $ms = (int) round((microtime(true) - $start) * 1000);
        return ['ok' => true, 'latencyMs' => $ms, 'version' => (string) $version];
    }

    public static function list(array $args): array
    {
        return ['profiles' => Connections::summary()];
    }

    public static function save(array $args): array
    {
        $created = Connections::create($args);
        Response::ok($created, 'Profil koneksi disimpan.');
        return [];
    }

    public static function delete(array $args): array
    {
        Connections::delete((string) ($args['id'] ?? ''));
        Response::ok([], 'Profil koneksi dihapus.');
        return [];
    }

    public static function use(array $args): array
    {
        $item = Connections::find((string) ($args['id'] ?? ''));
        if ($item === null) {
            throw \App\ApiError::notFound('Profil koneksi tidak ditemukan.');
        }
        $cred = Connections::credentials($item);
        $info = Db::test($cred);
        $info += [
            'host'     => $cred['host'],
            'port'     => $cred['port'],
            'username' => $cred['username'],
            'database' => $cred['database'],
        ];
        Db::setSessionConnection($cred);
        Connections::markUsed($item['id']);
        return ['connected' => true, 'info' => $info, 'profileId' => $item['id']];
    }
}
