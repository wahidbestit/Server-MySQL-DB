<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Response;
use App\Security;

/** Aksi autentikasi aplikasi. */
final class Auth
{
    public static function status(array $args): array
    {
        return [
            'needsSetup' => Security::needsSetup(),
            'loggedIn'   => !empty($_SESSION['user']),
            'user'       => $_SESSION['user'] ?? null,
            'csrf'       => Security::csrfToken(),
            'idleTimeout' => SESSION_IDLE_TIMEOUT,
        ];
    }

    public static function csrf(array $args): array
    {
        return ['csrf' => Security::csrfToken()];
    }

    public static function setup(array $args): array
    {
        if (!Security::needsSetup()) {
            throw ApiError::conflict('Setup sudah pernah dijalankan.');
        }
        $user = Security::createUser(
            (string) ($args['username'] ?? ''),
            (string) ($args['password'] ?? '')
        );
        $_SESSION['user'] = $user;
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return ['user' => $user, 'csrf' => Security::csrfToken()];
    }

    public static function login(array $args): array
    {
        $username = trim((string) ($args['username'] ?? ''));
        $password = (string) ($args['password'] ?? '');
        if ($username === '' || $password === '') {
            throw ApiError::badRequest('Nama pengguna dan kata sandi wajib diisi.');
        }
        $user = Security::attemptLogin($username, $password, [
            'ua' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 120),
        ]);
        return ['user' => $user, 'csrf' => Security::csrfToken()];
    }

    public static function logout(array $args): array
    {
        Security::logout();
        return ['loggedOut' => true];
    }

    public static function me(array $args): array
    {
        $user = Security::requireAuth();
        return ['user' => $user, 'csrf' => Security::csrfToken()];
    }

    public static function changePass(array $args): array
    {
        $user = Security::requireAuth();
        Security::changePassword(
            (string) $user['username'],
            (string) ($args['oldPassword'] ?? ''),
            (string) ($args['newPassword'] ?? '')
        );
        Response::ok(['changed' => true], 'Kata sandi berhasil diubah.');
        return []; // unreachable
    }
}
