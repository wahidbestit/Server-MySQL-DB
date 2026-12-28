<?php
declare(strict_types=1);

namespace App;

/** Router API: memetakan `action` ke handler kelas aksi. */
final class Router
{
    /** Peta versi huruf kecil (action dinormalisasi dengan strtolower). */
    private static ?array $lower = null;

    /** @var array<string, array{0:class-string,1:string}> */
    private const MAP = [
        // Autentikasi & sesi
        'auth.status'      => [\App\actions\Auth::class, 'status'],
        'auth.setup'       => [\App\actions\Auth::class, 'setup'],
        'auth.login'       => [\App\actions\Auth::class, 'login'],
        'auth.logout'      => [\App\actions\Auth::class, 'logout'],
        'auth.me'          => [\App\actions\Auth::class, 'me'],
        'auth.changePass'  => [\App\actions\Auth::class, 'changePass'],
        'auth.csrf'        => [\App\actions\Auth::class, 'csrf'],

        // Koneksi database
        'conn.test'        => [\App\actions\Connection::class, 'test'],
        'conn.connect'     => [\App\actions\Connection::class, 'connect'],
        'conn.disconnect'  => [\App\actions\Connection::class, 'disconnect'],
        'conn.state'       => [\App\actions\Connection::class, 'state'],
        'conn.list'        => [\App\actions\Connection::class, 'list'],
        'conn.save'        => [\App\actions\Connection::class, 'save'],
        'conn.delete'      => [\App\actions\Connection::class, 'delete'],
        'conn.use'         => [\App\actions\Connection::class, 'use'],
        'conn.status'      => [\App\actions\Connection::class, 'status'],

        // Server
        'server.overview'  => [\App\actions\Server::class, 'overview'],
        'server.variables' => [\App\actions\Server::class, 'variables'],
        'server.statusVars' => [\App\actions\Server::class, 'statusVars'],
        'server.processes' => [\App\actions\Server::class, 'processes'],
        'server.kill'      => [\App\actions\Server::class, 'kill'],
        'server.engines'   => [\App\actions\Server::class, 'engines'],
        'server.grants'    => [\App\actions\Server::class, 'grants'],
        'server.extensions' => [\App\actions\Server::class, 'extensions'],

        // Database
        'db.list'          => [\App\actions\Database::class, 'list'],
        'db.create'        => [\App\actions\Database::class, 'create'],
        'db.drop'          => [\App\actions\Database::class, 'drop'],
        'db.rename'        => [\App\actions\Database::class, 'rename'],
        'db.optimize'      => [\App\actions\Database::class, 'optimize'],
        'db.check'         => [\App\actions\Database::class, 'check'],
        'db.stats'         => [\App\actions\Database::class, 'stats'],
        'db.search'        => [\App\actions\Database::class, 'search'],

        // Tabel & struktur
        'table.list'       => [\App\actions\Table::class, 'list'],
        'table.structure'  => [\App\actions\Table::class, 'structure'],
        'table.create'     => [\App\actions\Table::class, 'create'],
        'table.alter'      => [\App\actions\Table::class, 'alter'],
        'table.drop'       => [\App\actions\Table::class, 'drop'],
        'table.truncate'   => [\App\actions\Table::class, 'truncate'],
        'table.rename'     => [\App\actions\Table::class, 'rename'],
        'table.copy'       => [\App\actions\Table::class, 'copy'],
        'table.empty'      => [\App\actions\Table::class, 'empty'],
        'table.maintenance' => [\App\actions\Table::class, 'maintenance'],
        'table.ddl'        => [\App\actions\Table::class, 'ddl'],
        'table.status'     => [\App\actions\Table::class, 'status'],

        // Data
        'data.read'        => [\App\actions\Data::class, 'read'],
        'data.insert'      => [\App\actions\Data::class, 'insert'],
        'data.update'      => [\App\actions\Data::class, 'update'],
        'data.delete'      => [\App\actions\Data::class, 'delete'],
        'data.duplicate'   => [\App\actions\Data::class, 'duplicate'],
        'data.distinct'    => [\App\actions\Data::class, 'distinct'],

        // SQL
        'sql.run'          => [\App\actions\Query::class, 'run'],
        'sql.explain'      => [\App\actions\Query::class, 'explain'],
        'sql.format'       => [\App\actions\Query::class, 'format'],
        'sql.history'      => [\App\actions\Query::class, 'history'],

        // Ekspor / Impor
        'export.table'     => [\App\actions\Export::class, 'table'],
        'export.database'  => [\App\actions\Export::class, 'database'],
        'export.query'     => [\App\actions\Export::class, 'query'],
        'import.sql'       => [\App\actions\Export::class, 'import'],

        // Backup
        'backup.list'      => [\App\actions\Backup::class, 'list'],
        'backup.create'    => [\App\actions\Backup::class, 'create'],
        'backup.delete'    => [\App\actions\Backup::class, 'delete'],
        'backup.download'  => [\App\actions\Backup::class, 'download'],
        'backup.restore'   => [\App\actions\Backup::class, 'restore'],
        'backup.info'      => [\App\actions\Backup::class, 'info'],

        // User MySQL
        'mysqluser.list'   => [\App\actions\MySqlUser::class, 'list'],
        'mysqluser.create' => [\App\actions\MySqlUser::class, 'create'],
        'mysqluser.drop'   => [\App\actions\MySqlUser::class, 'drop'],
        'mysqluser.grants' => [\App\actions\MySqlUser::class, 'grants'],
        'mysqluser.password' => [\App\actions\MySqlUser::class, 'password'],

        // File Manager
        'file.list'        => [\App\actions\FileManager::class, 'list'],
        'file.read'        => [\App\actions\FileManager::class, 'read'],
        'file.write'       => [\App\actions\FileManager::class, 'write'],
        'file.create'      => [\App\actions\FileManager::class, 'create'],
        'file.delete'      => [\App\actions\FileManager::class, 'delete'],
        'file.rename'      => [\App\actions\FileManager::class, 'rename'],
        'file.info'        => [\App\actions\FileManager::class, 'info'],
        'file.download'    => [\App\actions\FileManager::class, 'download'],

        // Kontrol Layanan
        'svc.list'         => [\App\actions\ServiceControl::class, 'list'],
        'svc.start'        => [\App\actions\ServiceControl::class, 'start'],
        'svc.stop'         => [\App\actions\ServiceControl::class, 'stop'],
        'svc.status'       => [\App\actions\ServiceControl::class, 'status'],

        // Info PHP
        'php.overview'     => [\App\actions\PhpInfo::class, 'overview'],
        'php.extension'    => [\App\actions\PhpInfo::class, 'extension'],
        'php.search'       => [\App\actions\PhpInfo::class, 'search'],

        // View Manager
        'view.list'        => [\App\actions\ViewManager::class, 'list'],
        'view.create'      => [\App\actions\ViewManager::class, 'create'],
        'view.alter'       => [\App\actions\ViewManager::class, 'alter'],
        'view.drop'        => [\App\actions\ViewManager::class, 'drop'],
        'view.structure'   => [\App\actions\ViewManager::class, 'structure'],

        // Routine Manager (Procedure/Function/Event)
        'routine.list'     => [\App\actions\RoutineManager::class, 'list'],
        'routine.detail'   => [\App\actions\RoutineManager::class, 'detail'],
        'routine.create'   => [\App\actions\RoutineManager::class, 'create'],
        'routine.alter'    => [\App\actions\RoutineManager::class, 'alter'],
        'routine.drop'     => [\App\actions\RoutineManager::class, 'drop'],
        'routine.run'      => [\App\actions\RoutineManager::class, 'run'],
        'event.list'       => [\App\actions\RoutineManager::class, 'events'],
        'event.create'     => [\App\actions\RoutineManager::class, 'createEvent'],
        'event.drop'       => [\App\actions\RoutineManager::class, 'dropEvent'],

        // Database Compare
        'cmp.structure'    => [\App\actions\DatabaseCompare::class, 'structure'],
        'cmp.data'         => [\App\actions\DatabaseCompare::class, 'data'],
        'cmp.syncSql'      => [\App\actions\DatabaseCompare::class, 'syncSql'],

        // Automation
        'auto.list'        => [\App\actions\Automation::class, 'list'],
        'auto.create'      => [\App\actions\Automation::class, 'create'],
        'auto.update'      => [\App\actions\Automation::class, 'update'],
        'auto.delete'      => [\App\actions\Automation::class, 'delete'],
        'auto.run'         => [\App\actions\Automation::class, 'run'],
        'auto.tick'        => [\App\actions\Automation::class, 'tick'],

        // SQL Autocomplete
        'sql.suggest'      => [\App\actions\SqlAutocomplete::class, 'suggest'],

        // Pengaturan & log
        'settings.get'     => [\App\actions\SettingsAction::class, 'get'],
        'settings.save'    => [\App\actions\SettingsAction::class, 'save'],
        'log.read'         => [\App\actions\SettingsAction::class, 'log'],
        'app.info'         => [\App\actions\SettingsAction::class, 'info'],
    ];

    public static function dispatch(string $action, array $args): mixed
    {
        if (self::$lower === null) {
            self::$lower = array_change_key_case(self::MAP, CASE_LOWER);
        }
        $key = strtolower($action);
        if (!isset(self::$lower[$key])) {
            throw ApiError::notFound("Aksi tidak dikenal: {$action}");
        }
        [$class, $method] = self::$lower[$key];
        return $class::$method($args);
    }

    /** Untuk keperluan debug: daftar aksi yang didukung. */
    public static function actions(): array
    {
        return array_keys(self::MAP);
    }
}
