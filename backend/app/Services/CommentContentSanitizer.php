<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contracts\CommentContentSanitizerInterface;
use Illuminate\Validation\ValidationException;
use Mews\Purifier\Facades\Purifier;

final class CommentContentSanitizer implements CommentContentSanitizerInterface
{
    private const MAX_COMMENT_BYTES = 10 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 2 * 1024 * 1024;

    /**
     * Cada etiqueta le cuesta a HTMLPurifier hasta 2 KB de memoria: con 1 MB de etiquetas cortas
     * agotaba los 256 MB de PHP. El texto y las imágenes incrustadas apenas cuentan.
     */
    private const MAX_TAGS = 40_000;

    public function sanitize(string $rawContent): string
    {
        $this->assertContentSize($rawContent);
        $this->assertTagCount($rawContent);

        $sanitized = (string) Purifier::clean($rawContent, 'rich_comment');

        $this->assertNotBlank($sanitized);
        $this->assertContentSize($sanitized);
        $this->assertEmbeddedImages($sanitized);

        return $sanitized;
    }

    private function assertNotBlank(string $html): void
    {
        $textOnly = trim(strip_tags(str_ireplace(['<br>', '<br/>', '<br />'], ' ', $html)));

        if ($textOnly !== '' || str_contains($html, '<img')) {
            return;
        }

        throw ValidationException::withMessages([
            'content' => __('validation.required', ['attribute' => 'content']),
        ]);
    }

    private function assertContentSize(string $html): void
    {
        if (strlen($html) <= self::MAX_COMMENT_BYTES) {
            return;
        }

        throw ValidationException::withMessages([
            'content' => __('comments.editor.comment_too_large'),
        ]);
    }

    private function assertTagCount(string $html): void
    {
        if (substr_count($html, '<') <= self::MAX_TAGS) {
            return;
        }

        throw ValidationException::withMessages([
            'content' => __('comments.editor.comment_too_large'),
        ]);
    }

    private function assertEmbeddedImages(string $html): void
    {
        preg_match_all('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $matches);
        $sources = $matches[1] ?? [];

        foreach ($sources as $src) {
            if (preg_match('/^data:(image\/[a-zA-Z0-9.+-]+);base64,(.+)$/s', $src, $parts) !== 1) {
                continue;
            }

            $decoded = base64_decode($parts[2], true);
            if ($decoded === false) {
                throw ValidationException::withMessages([
                    'content' => __('comments.editor.image_invalid_type'),
                ]);
            }

            if (strlen($decoded) > self::MAX_IMAGE_BYTES) {
                throw ValidationException::withMessages([
                    'content' => __('comments.editor.image_too_large'),
                ]);
            }

            if (! $this->isAllowedImageByMagicBytes($decoded)) {
                throw ValidationException::withMessages([
                    'content' => __('comments.editor.image_invalid_type'),
                ]);
            }
        }
    }

    private function isAllowedImageByMagicBytes(string $binary): bool
    {
        $header = substr($binary, 0, 12);

        if (str_starts_with($header, "\x89PNG")) {
            return true;
        }

        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            return true;
        }

        if (str_starts_with($header, 'GIF8')) {
            return true;
        }

        return str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP';
    }
}
