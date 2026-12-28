<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;

/** Aksi kelola VIEW (tampilan terdefinisi). */
final class ViewManager
{
    public static function list(array $args): array
    {
        $db = Db::id((string) ($args['db'] ?? ''));
        $rows = Db::fetchAll(
            "SELECT TABLE_NAME AS name, VIEW_DEFINITION AS definition,
                    CHECK_OPTION AS check_option, IS_UPDATABLE AS updatable
             FROM information_schema.VIEWS
             WHERE TABLE_SCHEMA = ?
             ORDER BY TABLE_NAME",
            [$db]
        );
        return ['views' => $rows, 'count' => count($rows)];
    }

    public static function create(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $definition = trim((string) ($args['definition'] ?? ''));
        $orReplace = !empty($args['or_replace']);

        if ($definition === '') {
            throw new ApiError('Definisi query wajib diisi.', 400);
        }
        // Validasi: harus SELECT
        if (!preg_match('/^\s*(SELECT|WITH)\b/i', $definition)) {
            throw new ApiError('Definisi view harus berupa SELECT atau WITH query.', 400);
        }

        $sql = ($orReplace ? 'CREATE OR REPLACE VIEW ' : 'CREATE VIEW ')
            . Db::id($db) . '.' . Db::id($name)
            . ' AS ' . $definition;

        Db::exec($sql);
        Core::log('view.create', "$db.$name", 'info');
        return ['ok' => true, 'name' => $name, 'db' => $db];
    }

    public static function alter(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $definition = trim((string) ($args['definition'] ?? ''));

        if ($definition === '') {
            throw new ApiError('Definisi query wajib diisi.', 400);
        }

        $sql = 'CREATE OR REPLACE VIEW ' . Db::id($db) . '.' . Db::id($name) . ' AS ' . $definition;
        Db::exec($sql);
        Core::log('view.alter', "$db.$name", 'info');
        return ['ok' => true, 'name' => $name, 'db' => $db];
    }

    public static function drop(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $confirm = (string) ($args['confirm'] ?? '');
        if ($confirm !== $name) {
            throw new ApiError('Konfirmasi tidak cocok.', 400);
        }
        Db::exec('DROP VIEW IF EXISTS ' . Db::id($db) . '.' . Db::id($name));
        Core::log('view.drop', "$db.$name", 'warn');
        return ['ok' => true, 'name' => $name];
    }

    public static function structure(array $args): array
    {
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));

        $definition = Db::fetchValue(
            'SELECT VIEW_DEFINITION FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$db, $name]
        );
        if ($definition === null) {
            throw new ApiError('View tidak ditemukan.', 404);
        }

        $columns = Db::fetchAll('SHOW FULL COLUMNS FROM ' . Db::id($db) . '.' . Db::id($name));

        return [
            'db'         => $db,
            'name'       => $name,
            'definition' => $definition,
            'columns'    => $columns,
        ];
    }
}
