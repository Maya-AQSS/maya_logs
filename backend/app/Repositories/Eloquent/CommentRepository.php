<?php

declare(strict_types=1);

namespace App\Repositories\Eloquent;

use App\Models\ArchivedLog;
use App\Models\Comment;
use App\Models\ErrorCode;
use App\Repositories\Contracts\CommentRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

class CommentRepository implements CommentRepositoryInterface
{
    /** Un comentario puede ocupar 10 MB. */
    private const LIST_CHUNK = 5;

    /**
     * Busca un comentario por su id. No encuentra los de un archivado borrado, que tampoco se listan.
     */
    public function findOrFail(int $id): Comment
    {
        return Comment::query()
            ->whereHasMorph('commentable', [ArchivedLog::class, ErrorCode::class])
            ->findOrFail($id);
    }

    /**
     * {@inheritDoc}
     */
    public function listForCommentable(string $commentableType, int $commentableId): LazyCollection
    {
        $newestFirst = fn (): Builder => Comment::query()->latest()->latest('id');

        $ids = $newestFirst()
            ->where('commentable_type', $commentableType)
            ->where('commentable_id', $commentableId)
            ->pluck('id');

        return LazyCollection::make($ids)
            ->chunk(self::LIST_CHUNK)
            ->flatMap(fn (LazyCollection $chunk) => $newestFirst()->with('user')->findMany($chunk->all()));
    }

    /**
     * Crea un comentario para un modelo comentable.
     */
    public function createForCommentable(
        string $commentableType,
        int $commentableId,
        string $userId,
        string $sanitizedContent,
    ): Comment {
        $comment = Comment::create([
            'commentable_type' => $commentableType,
            'commentable_id' => $commentableId,
            'user_id' => $userId,
            'content' => $sanitizedContent,
        ]);

        // Eager-load user relation
        return $comment->load('user');
    }

    /**
     * Actualiza el contenido de un comentario.
     */
    public function updateContent(int $id, string $sanitizedContent): Comment
    {
        $comment = $this->findOrFail($id);
        $comment->update(['content' => $sanitizedContent]);

        // Return with user relation eager-loaded
        return $comment->refresh()->load('user');
    }

    /**
     * Elimina un comentario.
     */
    public function delete(int $id): void
    {
        $comment = $this->findOrFail($id);
        $comment->delete();
    }
}
