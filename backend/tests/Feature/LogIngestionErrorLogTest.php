<?php

declare(strict_types=1);

use App\Repositories\Contracts\LogIngestionRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('el error al guardar un log no lleva su contenido', function () {
    Schema::drop('logs');

    expect(fn () => app(LogIngestionRepositoryInterface::class)->insertLogs([
        ['message' => 'alumna 00000000T', 'severity' => 'high'],
    ]))->toThrow(function (QueryException $e) {
        expect($e->getMessage())->toContain('logs')->not->toContain('00000000T');
    });
});
