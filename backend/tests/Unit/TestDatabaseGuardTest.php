<?php

declare(strict_types=1);

uses(Tests\TestCase::class);

use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\AssertionFailedError;

it('la suite se niega a usar una base que no es de pruebas antes de tocarla', function (array $connection) {
    $cached = sys_get_temp_dir().'/maya-config-'.getmypid().'.php';
    // Lo que deja `php artisan config:cache` con el .env de desarrollo.
    file_put_contents($cached, '<?php return '.var_export(array_replace_recursive(config()->all(), [
        'app' => ['env' => 'local'],
        'messaging' => ['connection' => ['user' => 'u', 'password' => 'p']],
        'database' => ['default' => 'pgsql', 'connections' => ['pgsql' => $connection]],
    ]), true).';');
    $_SERVER['APP_CONFIG_CACHE'] = $cached;

    try {
        expect(fn () => $this->refreshApplication())->toThrow(AssertionFailedError::class, 'log_mgmt_db');
    } finally {
        unset($_SERVER['APP_CONFIG_CACHE']);
        unlink($cached);
        $this->refreshApplication();
    }
})->with([
    'por nombre' => [['database' => 'log_mgmt_db', 'url' => '']],
    'por DB_URL' => [['database' => 'testing', 'url' => 'pgsql://u:p@127.0.0.1/log_mgmt_db']],
]);

it('phpunit-pgsql.xml no usa la base que ya traiga el entorno si no es de pruebas', function (string $inherited, string $used) {
    $code = 'require "tests/bootstrap-pgsql.php"; echo json_encode([getenv("DB_DATABASE"), $_ENV["DB_DATABASE"], $_SERVER["DB_DATABASE"], $_SERVER["DB_CONNECTION"], $_SERVER["DB_URL"], $_SERVER["APP_ENV"]]);';

    $output = Process::path(base_path())
        ->env(['DB_DATABASE' => $inherited, 'DB_CONNECTION' => 'sqlite', 'DB_URL' => 'pgsql://u:p@h/log_mgmt_db', 'APP_ENV' => 'local'])
        ->run([PHP_BINARY, '-r', $code])->throw()->output();

    expect(json_decode($output))->toBe([$used, $used, $used, 'pgsql', '', 'testing']);
})->with([
    ['log_mgmt_db', 'testing'],
    ['maya_logs_test', 'maya_logs_test'],
]);
