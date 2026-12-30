<?php

use Illuminate\Support\Str;
use Pdo\Mysql;

// ─── Conexión FDW a Odoo (maya_erp) ──────────────────────────────────────────
// Compartida por los catálogos federados (usuarios, equipos, estudios...) que
// crean las migraciones de ceedcv-maya/shared-profile-laravel. En desarrollo
// apunta al Postgres de maya_infra con el superusuario; en producción FDW_ODOO_*
// apunta a la VIP de Patroni con el rol lector maya_fdw_reader.
$odooFdw = [
    'host'     => env('FDW_ODOO_HOST', env('DB_HOST', 'maya_infra_postgres')),
    'port'     => env('FDW_ODOO_PORT', '5432'),
    'database' => env('FDW_ODOO_DATABASE', 'odoo'),
    'username' => env('FDW_ODOO_USERNAME', 'maya'),
    'password' => env('FDW_ODOO_PASSWORD', 'secret'),
    'schema'   => env('FDW_ODOO_SCHEMA', 'public'),
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Database Connection Name
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the database connections below you wish
    | to use as your default connection for database operations. This is
    | the connection which will be utilized unless another connection
    | is explicitly specified when you execute a query / statement.
    |
    */

    'default' => env('DB_CONNECTION', 'pgsql'),

    /*
    |--------------------------------------------------------------------------
    | Database Connections
    |--------------------------------------------------------------------------
    |
    | Below are all of the database connections defined for your application.
    | An example configuration is provided for each database system which
    | is supported by Laravel. You're free to add / remove connections.
    |
    */

    'connections' => [

        'sqlite' => [
            'driver' => 'sqlite',
            'url' => env('DB_URL'),
            'database' => env('DB_DATABASE', database_path('database.sqlite')),
            'prefix' => '',
            'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
            'busy_timeout' => null,
            'journal_mode' => null,
            'synchronous' => null,
            'transaction_mode' => 'DEFERRED',
            'mask_bindings_in_exception_messages' => true,
        ],

        'mysql' => [
            'driver' => 'mysql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'mariadb' => [
            'driver' => 'mariadb',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''),
            'charset' => env('DB_CHARSET', 'utf8mb4'),
            'collation' => env('DB_COLLATION', 'utf8mb4_unicode_ci'),
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => extension_loaded('pdo_mysql') ? array_filter([
                (PHP_VERSION_ID >= 80500 ? Mysql::ATTR_SSL_CA : PDO::MYSQL_ATTR_SSL_CA) => env('MYSQL_ATTR_SSL_CA'),
            ]) : [],
        ],

        'pgsql' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
            // Lo que se guarda aquí puede llevar datos personales: el error de una consulta no los copia al log.
            'mask_bindings_in_exception_messages' => true,
        ],

        'sqlsrv' => [
            'driver' => 'sqlsrv',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', 'localhost'),
            'port' => env('DB_PORT', '1433'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_USERNAME', 'root'),
            'password' => env('DB_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            // 'encrypt' => env('DB_ENCRYPT', 'yes'),
            // 'trust_server_certificate' => env('DB_TRUST_SERVER_CERTIFICATE', 'false'),
        ],

        'panel' => [
            'driver' => 'pgsql',
            'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'),
            'port' => env('DB_PORT', '5432'),
            'database' => env('DB_DATABASE', 'laravel'),
            'username' => env('DB_PANEL_USERNAME', ''),
            'password' => env('DB_PANEL_PASSWORD', ''),
            'charset' => env('DB_CHARSET', 'utf8'),
            'prefix' => '',
            'prefix_indexes' => true,
            'search_path' => 'public',
            'sslmode' => env('DB_SSLMODE', 'prefer'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Migration Repository Table
    |--------------------------------------------------------------------------
    |
    | This table keeps track of all the migrations that have already run for
    | your application. Using this information, we can determine which of
    | the migrations on disk haven't actually been run on the database.
    |
    */

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | FDW — Foreign Data Wrapper connections (read-only)
    |--------------------------------------------------------------------------
    |
    | Cada app del ecosistema proyecta sus FDW desde Odoo (datos académicos /
    | de equipos) y maya_authorization (permisos resueltos). El paquete
    | `maya/shared-profile-laravel` consume estos bloques.
    */

    'fdw' => [
        // ─── Fuente Odoo (maya_erp): grupos leídos por las migraciones FDW compartidas ───
        // El usuario se enlaza por res_users.oauth_uid (= `sub` de Keycloak = v_app_users.id),
        // igual en todos los entornos (D26 R4); keycloak_user_id no existe en producción.
        'users'          => $odooFdw + ['table' => env('FDW_USERS_TABLE', 'v_app_users')],
        'teams'          => $odooFdw + ['table' => env('FDW_TEAMS_TABLE', 'v_dms_teams')],
        'team_members'   => $odooFdw + ['table' => env('FDW_TEAM_MEMBERS_TABLE', 'v_dms_team_members')],
        'studies'        => $odooFdw,
        'study_types'    => $odooFdw,
        'course_modules' => $odooFdw,
        'languages'      => $odooFdw,
        // Reglas de notificación programadas — FDW read-only sobre la vista
        // contrato maya_dashboard.public.v_notification_rules (level B).
        'notification_rules' => [
            'host'     => env('FDW_NOTIFICATION_RULES_HOST', env('DB_HOST', 'maya_infra_postgres')),
            'port'     => env('FDW_NOTIFICATION_RULES_PORT', '5432'),
            'database' => env('FDW_NOTIFICATION_RULES_DATABASE', 'maya_dashboard'),
            'username' => env('FDW_NOTIFICATION_RULES_USERNAME', 'maya'),
            'password' => env('FDW_NOTIFICATION_RULES_PASSWORD', 'secret'),
            'schema'   => env('FDW_NOTIFICATION_RULES_SCHEMA', 'public'),
            'table'    => env('FDW_NOTIFICATION_RULES_TABLE', 'v_notification_rules'),
        ],

        // Vista de permisos resueltos por maya_authorization. Todas las apps
        // consumen `v_portal_user_permissions` (cross-app: incluye todos los
        // slugs `*.login` para decidir acceso/redirect al portal).
        'user_permissions' => [
            'host'        => env('FDW_USER_PERMISSIONS_HOST', env('DB_HOST', 'maya_infra_postgres')),
            'port'        => env('FDW_USER_PERMISSIONS_PORT', '5432'),
            'database'    => env('FDW_USER_PERMISSIONS_DATABASE', 'maya_auth'),
            'username'    => env('FDW_USER_PERMISSIONS_USERNAME', 'maya'),
            'password'    => env('FDW_USER_PERMISSIONS_PASSWORD', 'secret'),
            'schema'      => env('FDW_USER_PERMISSIONS_SCHEMA', 'public'),
            'remote_view' => env('FDW_USER_PERMISSIONS_REMOTE_VIEW', 'v_portal_user_permissions'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Redis Databases
    |--------------------------------------------------------------------------
    |
    | Redis is an open source, fast, and advanced key-value store that also
    | provides a richer body of commands than a typical key-value system
    | such as Memcached. You may define your connection settings here.
    |
    */

    'redis' => [

        'client' => env('REDIS_CLIENT', 'phpredis'),

        'options' => [
            'cluster' => env('REDIS_CLUSTER', 'redis'),
            'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
            'persistent' => env('REDIS_PERSISTENT', false),
        ],

        'default' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_DB', '0'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

        'cache' => [
            'url' => env('REDIS_URL'),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'username' => env('REDIS_USERNAME'),
            'password' => env('REDIS_PASSWORD'),
            'port' => env('REDIS_PORT', '6379'),
            'database' => env('REDIS_CACHE_DB', '1'),
            'max_retries' => env('REDIS_MAX_RETRIES', 3),
            'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
            'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
            'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
        ],

    ],

];
