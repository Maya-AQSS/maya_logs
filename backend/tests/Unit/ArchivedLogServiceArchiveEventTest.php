<?php

declare(strict_types=1);

use App\Events\ArchivedLogFieldsWereUpdated;
use App\Events\ArchivedLogWasDeleted;
use App\Events\LogWasArchived;
use App\Models\ArchivedLog;
use App\Repositories\Contracts\ArchivedLogRepositoryInterface;
use App\Services\ArchivedFieldsValidator;
use App\Services\ArchivedLogService;
use App\Services\SeverityRankingService;
use Illuminate\Support\Facades\Event;
use Maya\Messaging\Publishers\LogPublisher;
use Maya\Messaging\Publishers\ResilientLogPublisher;
use Tests\TestCase;

uses(TestCase::class);

afterEach(function () {
    Mockery::close();
});

it('does not dispatch LogWasArchived when repository returns an existing archived log', function () {
    Event::fake([LogWasArchived::class]);

    $existing = new ArchivedLog;
    $existing->exists = true;
    $existing->id = 42;
    $existing->wasRecentlyCreated = false;

    $repo = Mockery::mock(ArchivedLogRepositoryInterface::class);
    $repo->shouldReceive('archiveFromLogId')
        ->once()
        ->with(7, 'user-subject')
        ->andReturn($existing);

    $publisher = new ResilientLogPublisher($this->createMock(LogPublisher::class));

    $sut = new ArchivedLogService($repo, $publisher, new SeverityRankingService, new ArchivedFieldsValidator);
    $out = $sut->archiveFromLogId(7, 'user-subject');

    expect($out->id)->toBe(42);
    Event::assertNotDispatched(LogWasArchived::class);
});

it('dispatches LogWasArchived when model indicates recent creation', function () {
    Event::fake([LogWasArchived::class]);

    $created = new ArchivedLog;
    $created->exists = true;
    $created->id = 99;
    $created->wasRecentlyCreated = true;

    $repo = Mockery::mock(ArchivedLogRepositoryInterface::class);
    $repo->shouldReceive('archiveFromLogId')
        ->once()
        ->andReturn($created);

    $publisher = new ResilientLogPublisher($this->createMock(LogPublisher::class));

    $sut = new ArchivedLogService($repo, $publisher, new SeverityRankingService, new ArchivedFieldsValidator);
    $sut->archiveFromLogId(1, 'actor-id');

    Event::assertDispatched(LogWasArchived::class, function (LogWasArchived $e) use ($created): bool {
        return $e->archivedLog->id === $created->id && $e->archivedByUserId === 'actor-id';
    });
});

it('does not emit event when update values match current values', function () {
    Event::fake([ArchivedLogFieldsWereUpdated::class]);

    $log = new ArchivedLog(['description' => 'igual', 'archived_by_id' => 'sub-1']);
    $log->id = 10;
    $log->exists = true;

    // Opción A: el Service resuelve el modelo por id vía repo; nunca lo recibe.
    $repo = Mockery::mock(ArchivedLogRepositoryInterface::class);
    $repo->shouldReceive('findOrFail')->once()->with(10)->andReturn($log);
    $repo->shouldReceive('updateArchivedFields')->never();

    $publisher = new ResilientLogPublisher($this->createMock(LogPublisher::class));
    $sut = new ArchivedLogService($repo, $publisher, new SeverityRankingService, new ArchivedFieldsValidator);

    $sut->updateArchivedFields(10, ['description' => 'igual'], 'quien-edita');

    Event::assertNotDispatched(ArchivedLogFieldsWereUpdated::class);
});

it('emits ArchivedLogFieldsWereUpdated when there is a change', function () {
    Event::fake([ArchivedLogFieldsWereUpdated::class]);

    $log = new ArchivedLog(['description' => 'viejo', 'archived_by_id' => 'sub-1']);
    $log->id = 11;
    $log->exists = true;

    $repo = Mockery::mock(ArchivedLogRepositoryInterface::class);
    $repo->shouldReceive('findOrFail')->once()->with(11)->andReturn($log);
    $repo->shouldReceive('updateArchivedFields')
        ->once()
        ->with($log, ['description' => 'nuevo']);

    $publisher = new ResilientLogPublisher($this->createMock(LogPublisher::class));
    $sut = new ArchivedLogService($repo, $publisher, new SeverityRankingService, new ArchivedFieldsValidator);

    $sut->updateArchivedFields(11, ['description' => 'nuevo'], 'quien-edita');

    Event::assertDispatched(ArchivedLogFieldsWereUpdated::class, function (ArchivedLogFieldsWereUpdated $e): bool {
        return $e->archivedLogId === 11
            && $e->actorUserId === 'quien-edita'
            && ($e->previousValue['description'] ?? null) === 'viejo'
            && ($e->newValue['description'] ?? null) === 'nuevo';
    });
});

it('does not emit ArchivedLogWasDeleted when repository returns false', function () {
    Event::fake([ArchivedLogWasDeleted::class]);

    $log = new ArchivedLog;
    $log->id = 3;
    $log->archived_by_id = 'u';
    $log->exists = true;

    $repo = Mockery::mock(ArchivedLogRepositoryInterface::class);
    $repo->shouldReceive('findOrFail')->once()->with(3)->andReturn($log);
    $repo->shouldReceive('delete')->once()->with($log)->andReturn(false);

    $publisher = new ResilientLogPublisher($this->createMock(LogPublisher::class));
    $sut = new ArchivedLogService($repo, $publisher, new SeverityRankingService, new ArchivedFieldsValidator);

    $sut->delete(3, 'quien-borra');

    Event::assertNotDispatched(ArchivedLogWasDeleted::class);
});

it('emits ArchivedLogWasDeleted when repository returns true', function () {
    Event::fake([ArchivedLogWasDeleted::class]);

    $log = new ArchivedLog;
    $log->id = 4;
    $log->archived_by_id = 'u2';
    $log->exists = true;

    $repo = Mockery::mock(ArchivedLogRepositoryInterface::class);
    $repo->shouldReceive('findOrFail')->once()->with(4)->andReturn($log);
    $repo->shouldReceive('delete')->once()->with($log)->andReturn(true);

    $publisher = new ResilientLogPublisher($this->createMock(LogPublisher::class));
    $sut = new ArchivedLogService($repo, $publisher, new SeverityRankingService, new ArchivedFieldsValidator);

    $sut->delete(4, 'quien-borra');

    Event::assertDispatched(ArchivedLogWasDeleted::class, function (ArchivedLogWasDeleted $e): bool {
        return $e->archivedLogId === 4 && $e->actorUserId === 'quien-borra';
    });
});
