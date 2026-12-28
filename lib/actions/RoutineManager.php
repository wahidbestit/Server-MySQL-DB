<?php
declare(strict_types=1);

namespace App\actions;

use App\ApiError;
use App\Core;
use App\Db;
use App\Settings;

/** Aksi kelola Stored Procedure, Function, dan Event. */
final class RoutineManager
{
    /** Daftar semua routine (procedure/function). */
    public static function list(array $args): array
    {
        $db = Db::id((string) ($args['db'] ?? ''));
        $type = (string) ($args['type'] ?? ''); // '', 'PROCEDURE', 'FUNCTION'

        $sql = "SELECT ROUTINE_NAME AS name, ROUTINE_TYPE AS type,
                       DATA_TYPE AS return_type, ROUTINE_DEFINITION AS definition,
                       CREATED AS created, LAST_ALTERED AS modified
                FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA = ?";
        $params = [$db];
        if ($type !== '') {
            $sql .= ' AND ROUTINE_TYPE = ?';
            $params[] = $type;
        }
        $sql .= ' ORDER BY ROUTINE_TYPE, ROUTINE_NAME';

        $rows = Db::fetchAll($sql, $params);
        return ['routines' => $rows, 'count' => count($rows)];
    }

    /** Daftar semua events. */
    public static function events(array $args): array
    {
        $db = Db::id((string) ($args['db'] ?? ''));
        $rows = Db::fetchAll(
            "SELECT EVENT_NAME AS name, STATUS AS status, EVENT_TYPE AS event_type,
                    EVENT_DEFINITION AS definition, EXECUTE_AT AS execute_at,
                    INTERVAL_VALUE AS interval_value, INTERVAL_FIELD AS interval_field,
                    STARTS AS starts, ENDS AS ends, CREATED AS created
             FROM information_schema.EVENTS
             WHERE EVENT_SCHEMA = ?
             ORDER BY EVENT_NAME",
            [$db]
        );
        return ['events' => $rows, 'count' => count($rows)];
    }

    /** Detail satu routine. */
    public static function detail(array $args): array
    {
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $type = (string) ($args['type'] ?? '');

        $sql = "SELECT ROUTINE_NAME AS name, ROUTINE_TYPE AS type,
                       DATA_TYPE AS return_type, ROUTINE_DEFINITION AS definition,
                       EXTERNAL_LANGUAGE AS language, SECURITY_TYPE AS security_type,
                       IS_DETERMINISTIC AS deterministic, CREATED AS created
                FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA = ? AND ROUTINE_NAME = ?";
        $params = [$db, $name];
        if ($type !== '') {
            $sql .= ' AND ROUTINE_TYPE = ?';
            $params[] = $type;
        }

        $row = Db::fetchOne($sql, $params);
        if ($row === null) {
            throw new ApiError('Routine tidak ditemukan.', 404);
        }

        // Parameter
        $params2 = Db::fetchAll(
            "SELECT PARAMETER_NAME AS name, DTD_IDENTIFIER AS data_type,
                    PARAMETER_MODE AS mode
             FROM information_schema.PARAMETERS
             WHERE SPECIFIC_SCHEMA = ? AND SPECIFIC_NAME = ?
             ORDER BY ORDINAL_POSITION",
            [$db, $name]
        );

        return ['routine' => $row, 'parameters' => $params2];
    }

    /** Buat routine baru. */
    public static function create(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $type = strtoupper((string) ($args['type'] ?? 'PROCEDURE')); // PROCEDURE | FUNCTION
        $definition = trim((string) ($args['definition'] ?? ''));

        if (!in_array($type, ['PROCEDURE', 'FUNCTION'], true)) {
            throw new ApiError('Tipe harus PROCEDURE atau FUNCTION.', 400);
        }
        if ($definition === '') {
            throw new ApiError('Body routine wajib diisi.', 400);
        }

        // Validasi body minimal
        if (!preg_match('/\b(BEGIN|RETURN|SELECT|INSERT|UPDATE|DELETE|SET|DECLARE)\b/i', $definition)) {
            throw new ApiError('Body routine tidak valid.', 400);
        }

        $sql = 'CREATE DEFINER=CURRENT_USER ' . $type . ' ' . Db::id($db) . '.' . Db::id($name)
            . ' ' . $definition;

        Db::exec($sql);
        Core::log('routine.create', "$db.$name ($type)", 'info');
        return ['ok' => true, 'name' => $name, 'type' => $type, 'db' => $db];
    }

    /** Ubah routine. */
    public static function alter(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $type = strtoupper((string) ($args['type'] ?? 'PROCEDURE'));
        $definition = trim((string) ($args['definition'] ?? ''));

        if ($definition === '') {
            throw new ApiError('Body routine wajib diisi.', 400);
        }

        $sql = 'CREATE OR REPLACE DEFINER=CURRENT_USER ' . $type . ' '
            . Db::id($db) . '.' . Db::id($name) . ' ' . $definition;

        Db::exec($sql);
        Core::log('routine.alter', "$db.$name ($type)", 'info');
        return ['ok' => true, 'name' => $name, 'type' => $type];
    }

    /** Hapus routine. */
    public static function drop(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $type = strtoupper((string) ($args['type'] ?? 'PROCEDURE'));
        $confirm = (string) ($args['confirm'] ?? '');

        if ($confirm !== $name) {
            throw new ApiError('Konfirmasi tidak cocok.', 400);
        }

        $sql = 'DROP ' . $type . ' IF EXISTS ' . Db::id($db) . '.' . Db::id($name);
        Db::exec($sql);
        Core::log('routine.drop', "$db.$name ($type)", 'warn');
        return ['ok' => true, 'name' => $name, 'type' => $type];
    }

    /** Buat event baru. */
    public static function createEvent(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $definition = trim((string) ($args['definition'] ?? ''));
        $schedule = (string) ($args['schedule'] ?? ''); // ON SCHEDULE ...
        $starts = trim((string) ($args['starts'] ?? ''));
        $ends = trim((string) ($args['ends'] ?? ''));
        $status = strtoupper((string) ($args['status'] ?? 'ENABLE')); // ENABLE | DISABLE | DISABLE ON SLAVE

        if ($definition === '') {
            throw new ApiError('Body event wajib diisi.', 400);
        }
        if ($schedule === '') {
            throw new ApiError('Jadwal wajib diisi.', 400);
        }

        $sql = 'CREATE EVENT ' . Db::id($db) . '.' . Db::id($name)
            . ' ON SCHEDULE ' . $schedule;

        if ($starts !== '') $sql .= ' STARTS ' . $starts;
        if ($ends !== '') $sql .= ' ENDS ' . $ends;
        $sql .= ' ' . $status;
        $sql .= ' DO ' . $definition;

        Db::exec($sql);
        Core::log('event.create', "$db.$name", 'info');
        return ['ok' => true, 'name' => $name, 'db' => $db];
    }

    /** Hapus event. */
    public static function dropEvent(array $args): array
    {
        Settings::assertWritable();
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $confirm = (string) ($args['confirm'] ?? '');

        if ($confirm !== $name) {
            throw new ApiError('Konfirmasi tidak cocok.', 400);
        }

        Db::exec('DROP EVENT IF EXISTS ' . Db::id($db) . '.' . Db::id($name));
        Core::log('event.drop', "$db.$name", 'warn');
        return ['ok' => true, 'name' => $name];
    }

    /** Jalankan routine. */
    public static function run(array $args): array
    {
        $db = Db::id((string) ($args['db'] ?? ''));
        $name = Db::id((string) ($args['name'] ?? ''));
        $type = strtoupper((string) ($args['type'] ?? 'PROCEDURE'));
        $params = (string) ($args['params'] ?? '');

        if ($type === 'FUNCTION') {
            $sql = 'SELECT ' . Db::id($db) . '.' . Db::id($name) . '(' . $params . ')';
            $rows = Db::fetchAll($sql);
        } else {
            $sql = 'CALL ' . Db::id($db) . '.' . Db::id($name) . '(' . $params . ')';
            $rows = Db::fetchAll($sql);
        }

        return ['rows' => $rows, 'count' => count($rows), 'sql' => $sql];
    }
}
