<?php

declare(strict_types=1);

use App\Dtos\CommentDto;
use App\Http\Resources\CommentResource;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maya\Auth\Middleware\JwtMiddleware;
use Maya\Auth\Middleware\RequirePermissionMiddleware;
use Maya\Profile\Dtos\UserProfileDto;
use Maya\Profile\Enums\Locale;
use Maya\Profile\Services\Contracts\UserProfileServiceInterface;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutMiddleware([JwtMiddleware::class, RequirePermissionMiddleware::class]);

    $this->userId = (string) Str::uuid();
    $this->user = User::forceCreate([
        'id'         => $this->userId,
        'email'      => 'cc-test@maya.localhost',
        'name'       => 'CC User',
        'first_name' => 'CC',
        'last_name'  => 'User',
        'username'   => 'ccuser',
        'is_active'  => true,
    ]);

    $userId = $this->userId;
    $this->app['events']->listen(RouteMatched::class, function ($event) use ($userId) {
        $event->request->attributes->set('jwt_user', ['id' => $userId, 'sub' => $userId]);
    });

    $this->appId = DB::table('applications')->insertGetId([
        'name'       => 'CC App',
        'slug'       => 'cc-app-' . Str::random(4),
        'is_active'  => true,
        'created_at' => now(),
    ]);

    $this->archivedLogId = DB::table('archived_logs')->insertGetId([
        'application_id'      => $this->appId,
        'archived_by_id'      => $this->userId,
        'severity'            => 'high',
        'message'             => 'For comment ctrl test',
        'metadata'            => json_encode([]),
        'archived_at'         => now(),
        'original_created_at' => now(),
        'updated_at'          => now(),
    ]);

    seedLogsLoginForTests();
});

function makeComment(int $archivedLogId, string $userId, string $content = 'Original comment'): int
{
    return DB::table('comments')->insertGetId([
        'commentable_type' => \App\Models\ArchivedLog::class,
        'commentable_id'   => $archivedLogId,
        'user_id'          => $userId,
        'content'          => $content,
        'created_at'       => now(),
        'updated_at'       => now(),
    ]);
}

// ─── update ──────────────────────────────────────────────────────────────────

it('allows owner to update their comment', function () {
    $commentId = makeComment($this->archivedLogId, $this->userId, 'Old content');

    $response = $this->patchJson("/api/v1/comments/{$commentId}", [
        'content' => 'Updated content here',
    ]);

    $response->assertOk();
    expect($response->json('data.content'))->toBe('Updated content here');

    $this->assertDatabaseHas('comments', ['id' => $commentId, 'content' => 'Updated content here']);
});

it('returns 403 when another user tries to update a comment', function () {
    $otherId = (string) Str::uuid();
    User::forceCreate([
        'id'         => $otherId,
        'email'      => 'other@maya.localhost',
        'name'       => 'Other User',
        'first_name' => 'Other',
        'last_name'  => 'User',
        'username'   => 'otheruser',
        'is_active'  => true,
    ]);
    $commentId = makeComment($this->archivedLogId, $otherId, 'Other user comment');

    $response = $this->patchJson("/api/v1/comments/{$commentId}", [
        'content' => 'Should not succeed',
    ]);

    $response->assertForbidden()->assertExactJson([
        'error' => ['code' => 'forbidden', 'message' => __('api.auth.forbidden')],
    ]);
});

it('returns 404 when updating non-existent comment', function () {
    $response = $this->patchJson('/api/v1/comments/99999', [
        'content' => 'Updated content here',
    ]);

    $response->assertNotFound();
});

it('returns 422 when update comment content is missing', function () {
    $commentId = makeComment($this->archivedLogId, $this->userId);

    $response = $this->patchJson("/api/v1/comments/{$commentId}", []);

    $response->assertUnprocessable();
    expect($response->json('errors'))->toHaveKey('content');
});

// ─── destroy ─────────────────────────────────────────────────────────────────

it('allows owner to delete their comment without delete slug', function () {
    $commentId = makeComment($this->archivedLogId, $this->userId);

    $response = $this->deleteJson("/api/v1/comments/{$commentId}");

    $response->assertNoContent();
    $this->assertDatabaseMissing('comments', ['id' => $commentId]);
});

it('allows delete when user has archived-logs.comment.delete but is not the author', function () {
    grantLogsPermission('archived-logs.comment.delete');
    $otherId = (string) Str::uuid();
    User::forceCreate([
        'id'         => $otherId,
        'email'      => 'other-author@maya.localhost',
        'name'       => 'Other Author',
        'first_name' => 'Other',
        'last_name'  => 'Author',
        'username'   => 'otherauthor',
        'is_active'  => true,
    ]);
    $commentId = makeComment($this->archivedLogId, $otherId);

    $response = $this->deleteJson("/api/v1/comments/{$commentId}");

    $response->assertNoContent();
    $this->assertDatabaseMissing('comments', ['id' => $commentId]);
});

it('returns 403 when another user tries to delete a comment', function () {
    $otherId = (string) Str::uuid();
    User::forceCreate([
        'id'         => $otherId,
        'email'      => 'other2@maya.localhost',
        'name'       => 'Other User 2',
        'first_name' => 'Other',
        'last_name'  => 'User2',
        'username'   => 'otheruser2',
        'is_active'  => true,
    ]);
    $commentId = makeComment($this->archivedLogId, $otherId);

    $response = $this->deleteJson("/api/v1/comments/{$commentId}");

    $response->assertForbidden()->assertExactJson([
        'error' => ['code' => 'forbidden', 'message' => __('api.auth.forbidden')],
    ]);
});

it('returns 404 when deleting non-existent comment', function () {
    $response = $this->deleteJson('/api/v1/comments/99999');

    $response->assertNotFound();
});

// ─── casos límite ─────────────────────────────────────────────────────────────

it('guarda saneado un comentario al editarlo', function () {
    $id = makeComment($this->archivedLogId, $this->userId);

    $this->patchJson("/api/v1/comments/{$id}", ['content' => '<p onclick="x()">hola</p><script>alert(1)</script>'])->assertOk();

    $this->assertDatabaseHas('comments', ['id' => $id, 'content' => '<p>hola</p>']);
});

it('los comentarios de un archivado borrado no se leen, ni se editan, ni se borran', function () {
    $id = makeComment($this->archivedLogId, $this->userId);
    DB::table('archived_logs')->update(['deleted_at' => now()]);

    $this->getJson("/api/v1/archived-logs/{$this->archivedLogId}/comments")->assertNotFound();
    $this->patchJson("/api/v1/comments/{$id}", ['content' => 'Otro texto'])->assertNotFound();
    $this->deleteJson("/api/v1/comments/{$id}")->assertNotFound();

    $this->assertDatabaseHas('comments', ['id' => $id, 'content' => 'Original comment']);
});

it('sabe si quien mira puede editar aunque la petición solo traiga el JWT', function () {
    $comment = CommentDto::fromModel(Comment::query()->findOrFail(makeComment($this->archivedLogId, $this->userId)));
    $request = Request::create('/');
    $request->attributes->set('jwt_user', ['id' => $this->userId]);

    expect((new CommentResource($comment))->resolve($request)['can_edit'])->toBeTrue();
});

it('si no se pueden leer los permisos, una acción da 503 y el listado se muestra sin borrar', function () {
    $id = makeComment($this->archivedLogId, 'otra-persona');
    $this->mock(UserProfileServiceInterface::class)->shouldReceive('getProfile')->andReturn(new UserProfileDto(
        id: $this->userId, email: '', name: '', locale: Locale::Spanish,
        extra: ['permissions' => [], '_status' => ['permissions' => 'unavailable']],
    ));

    $this->getJson("/api/v1/archived-logs/{$this->archivedLogId}/comments")->assertOk()->assertJsonPath('data.0.can_delete', false);
    $this->deleteJson("/api/v1/comments/{$id}")->assertStatus(503);
    $this->deleteJson("/api/v1/archived-logs/{$this->archivedLogId}")->assertStatus(503);
});
