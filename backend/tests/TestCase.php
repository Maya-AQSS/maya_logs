<?php

namespace Tests;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * La comprobación va aquí y no en setUp(): RefreshDatabase, que borra la base entera, se ejecuta
     * dentro de parent::setUp().
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();
        $this->assertTestingDatabaseIsIsolated();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Vite no compila assets en CI. withoutVite() reemplaza @vite() con
        // un stub para que los Feature tests que renderizan vistas no fallen.
        $this->withoutVite();
        // CSRF está cubierto por los tests de Dusk. Los feature tests verifican
        // lógica de negocio, no tokens de formulario.
        $this->withoutMiddleware(PreventRequestForgery::class);
    }

    /**
     * Con la configuración en caché no cuentan ni tests/bootstrap.php ni phpunit.xml: la suite
     * recibiría la base de desarrollo, y con otro APP_ENV. Por eso se mira la conexión y no el entorno.
     */
    protected function assertTestingDatabaseIsIsolated(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();

        if ($database === ':memory:' || $database === 'testing' || str_ends_with($database, '_test')) {
            return;
        }

        $this->fail(sprintf(
            'Los tests no deben usar la BD de desarrollo [%s/%s]. Ejecuta `php artisan config:clear` y `make test`, o `pest -c phpunit-pgsql.xml`.',
            $connection->getName(),
            $database
        ));
    }
}
