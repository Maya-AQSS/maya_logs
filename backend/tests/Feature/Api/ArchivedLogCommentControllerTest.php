<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;
use Maya\Auth\Middleware\RequirePermissionMiddleware;
use Maya\Messaging\Publishers\NotificationPublisher;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware([JwtMiddleware::class, RequirePermissionMiddleware::class]);

    $this->userId = (string) Str::uuid();
    $this->user = User::forceCreate([
        'id'         => $this->userId,
        'email'      => 'alc-test@maya.localhost',
        'name'       => 'ALC User',
        'first_name' => 'ALC',
        'last_name'  => 'User',
        'username'   => 'alcuser',
        'is_active'  => true,
    ]);

    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });

    $this->appId = DB::table('applications')->insertGetId([
        'name'       => 'ALC App',
        'slug'       => 'alc-app-' . Str::random(4),
        'is_active'  => true,
        'created_at' => now(),
    ]);

    $this->archivedLogId = DB::table('archived_logs')->insertGetId([
        'application_id'      => $this->appId,
        'archived_by_id'      => $this->userId,
        'severity'            => 'high',
        'message'             => 'Archived for comment test',
        'metadata'            => json_encode([]),
        'archived_at'         => now(),
        'original_created_at' => now(),
        'updated_at'          => now(),
    ]);
});

// ─── index ────────────────────────────────────────────────────────────────────

it('returns empty comment list for archived log with no comments', function () {
    $response = $this->getJson("/api/v1/archived-logs/{$this->archivedLogId}/comments");

    $response->assertOk();
    expect($response->json('data'))->toBeArray()
        ->and($response->json('data'))->toHaveCount(0);
});

it('returns comments for an archived log', function () {
    DB::table('comments')->insert([
        'commentable_type' => \App\Models\ArchivedLog::class,
        'commentable_id'   => $this->archivedLogId,
        'user_id'          => $this->userId,
        'content'          => 'First comment',
        'created_at'       => now(),
        'updated_at'       => now(),
    ]);
    DB::table('comments')->insert([
        'commentable_type' => \App\Models\ArchivedLog::class,
        'commentable_id'   => $this->archivedLogId,
        'user_id'          => $this->userId,
        'content'          => 'Second comment',
        'created_at'       => now(),
        'updated_at'       => now(),
    ]);

    $response = $this->getJson("/api/v1/archived-logs/{$this->archivedLogId}/comments");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(2);
});

it('lista muchos comentarios del más reciente al más antiguo, sin tenerlos todos en memoria', function () {
    foreach (range(1, 20) as $i) {
        DB::table('comments')->insert([
            'commentable_type' => \App\Models\ArchivedLog::class,
            'commentable_id'   => $this->archivedLogId,
            'user_id'          => $this->userId,
            'content'          => $i.str_repeat('x', 1024 * 1024),
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
    }

    $response = $this->getJson("/api/v1/archived-logs/{$this->archivedLogId}/comments")->assertOk();
    $orden = [];
    memory_reset_peak_usage();
    $antes = memory_get_usage();
    ob_start(function (string $trozo) use (&$orden): string {
        preg_match_all('/"content":"(\d+)/', $trozo, $m);
        array_push($orden, ...$m[1]);

        return '';
    }, 1);
    $response->baseResponse->sendContent();
    ob_end_clean();

    expect($orden)->toBe(array_map(strval(...), range(20, 1)))
        ->and((memory_get_peak_usage() - $antes) / 1024 / 1024)->toBeLessThan(20);
});

it('si la base de datos falla al leer los comentarios, da un error y no un 200 a medias', function () {
    DB::table('comments')->insert([
        'commentable_type' => \App\Models\ArchivedLog::class, 'commentable_id' => $this->archivedLogId,
        'user_id' => $this->userId, 'content' => 'x', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::listen(function ($query): void {
        // Ya se sabe qué comentarios hay, y falta leerlos.
        if (str_starts_with($query->sql, 'select "id" from "comments"')) {
            Schema::rename('comments', 'comments_averiada');
        }
    });

    $this->getJson("/api/v1/archived-logs/{$this->archivedLogId}/comments")->assertStatus(500);
});

it('returns 404 when archived log does not exist', function () {
    $response = $this->getJson('/api/v1/archived-logs/99999/comments');

    $response->assertNotFound();
});

// ─── store ────────────────────────────────────────────────────────────────────

it('creates a comment on an archived log', function () {
    $response = $this->postJson("/api/v1/archived-logs/{$this->archivedLogId}/comments", [
        'content' => 'This is a new comment',
    ]);

    $response->assertCreated();
    // ArchivedLogCommentController::storeResponse devuelve el recurso sin envelope
    // `data` (wire histórico), a diferencia de AbstractCommentController.
    expect($response->json('content'))->toBe('This is a new comment');

    $this->assertDatabaseHas('comments', [
        'commentable_id'   => $this->archivedLogId,
        'content'          => 'This is a new comment',
    ]);
});

it('el aviso a quien archivó el log no copia el mensaje entero', function () {
    DB::table('archived_logs')->where('id', $this->archivedLogId)
        ->update(['archived_by_id' => (string) Str::uuid(), 'message' => str_repeat('ñ', 120_000)]);
    $body = null;
    $this->mock(NotificationPublisher::class)->shouldReceive('send')->once()->andReturnUsing(
        function (string $type, ?string $recipientId = null, string $title = '', string $text = '') use (&$body): void {
            $body = $text;
        },
    );

    $this->postJson("/api/v1/archived-logs/{$this->archivedLogId}/comments", ['content' => 'un comentario'])->assertCreated();

    expect($body)->toBe('Se ha añadido un comentario en el log "'.str_repeat('ñ', 100).'..."');
});

it('returns 422 when comment content is missing', function () {
    $response = $this->postJson("/api/v1/archived-logs/{$this->archivedLogId}/comments", []);

    $response->assertUnprocessable();
    expect($response->json('errors'))->toHaveKey('content');
});

it('returns 422 when comment content is too short', function () {
    $response = $this->postJson("/api/v1/archived-logs/{$this->archivedLogId}/comments", [
        'content' => 'ab',
    ]);

    $response->assertUnprocessable();
    expect($response->json('errors'))->toHaveKey('content');
});

it('returns 404 when posting comment to non-existent archived log', function () {
    $response = $this->postJson('/api/v1/archived-logs/99999/comments', [
        'content' => 'This comment has no parent',
    ]);

    $response->assertNotFound();
});

it('cada persona puede escribir 20 comentarios por minuto, entre nuevos y editados', function () {
    $url = "/api/v1/archived-logs/{$this->archivedLogId}/comments";
    $id = $this->postJson($url, ['content' => 'uno'])->assertCreated()->json('id');
    foreach (range(2, 20) as $i) {
        $this->patchJson("/api/v1/comments/{$id}", ['content' => "edición {$i}"])->assertOk();
    }

    $this->postJson($url, ['content' => 'veintiuno'])->assertTooManyRequests();
    $this->patchJson("/api/v1/comments/{$id}", ['content' => 'veintiuno'])->assertTooManyRequests();
    $this->getJson($url)->assertOk();

    $otra = User::forceCreate([
        'id' => (string) Str::uuid(), 'email' => 'otra@maya.localhost', 'name' => 'Otra', 'first_name' => 'Otra',
        'last_name' => 'Persona', 'username' => 'otra', 'is_active' => true,
    ]);
    app('events')->listen(RouteMatched::class, fn ($event) => $event->request->attributes->set('jwt_user', ['id' => $otra->id]));
    $this->postJson($url, ['content' => 'de otra persona'])->assertCreated();
});

it('el límite de comentarios se aplica cuando ya se sabe quién llama', function (string $method, string $uri) {
    // El kernel pasa al router los alias y el orden de bootstrap/app.php.
    app(Illuminate\Contracts\Http\Kernel::class);
    $route = app('router')->getRoutes()->match(Illuminate\Http\Request::create("/api/v1/{$uri}", $method));
    $middleware = app('router')->gatherRouteMiddleware($route);
    $throttle = array_search(Illuminate\Routing\Middleware\ThrottleRequests::class.':comments', $middleware, true);

    expect($throttle)->toBeInt()
        ->and(array_search(JwtMiddleware::class, $middleware, true))->toBeLessThan($throttle);
})->with([['POST', 'archived-logs/1/comments'], ['POST', 'error-codes/1/comments'], ['PATCH', 'comments/1'], ['PUT', 'comments/1']]);
