<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Dtos\CommentDto;
use Illuminate\Support\LazyCollection;

interface CommentServiceInterface
{
    public function findOrFail(int $id): CommentDto;

    /**
     * @return LazyCollection<int, CommentDto> se leen al recorrerlos
     */
    public function listForCommentable(string $commentableType, int $commentableId): LazyCollection;

    public function createForCommentable(string $commentableType, int $commentableId, string $userId, string $rawContent): CommentDto;

    public function updateContent(int $id, string $rawContent): CommentDto;

    public function delete(int $id): void;
}
