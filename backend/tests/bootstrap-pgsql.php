<?php

declare(strict_types=1);

/*
| Bootstrap de phpunit-pgsql.xml. La base se fija aquí y no en el XML porque env() mira antes en
| $_SERVER, que <env force="true"> no cambia: con DB_DATABASE ya definida (el contenedor de
| desarrollo), la suite vaciaría esa base.
*/
$database = (string) getenv('DB_DATABASE');

$testingEnv = [
    'DB_CONNECTION' => 'pgsql',
    'DB_DATABASE' => str_ends_with($database, '_test') ? $database : 'testing',
];

require __DIR__.'/bootstrap.php';
