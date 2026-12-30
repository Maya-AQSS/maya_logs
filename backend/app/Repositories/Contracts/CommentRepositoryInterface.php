<?php

declare(strict_types=1);

namespace App\Repositories\Contracts;

use App\Models\Comment;
use Illuminate\Support\LazyCollection;

interface CommentRepositoryInterface
{
    public function findOrFail(int $id): Comment;

    /**
     * Comentarios de un modelo, del más reciente al más antiguo. Se leen por tandas al recorrerlos:
     * todos a la vez pueden no caber en memoria.
     *
     * @return LazyCollection<int, Comment>
     */
    public function listForCommentable(string $commentableType, int $commentableId): LazyCollection;

    public function createForCommentable(
        string $commentableType,
        int $commentableId,
        string $userId,
        string $sanitizedContent,
    ): Comment;

    public function updateContent(int $id, string $sanitizedContent): Comment;

    public function delete(int $id): void;
}
