<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\Contracts\CommentContentSanitizerInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Mews\Purifier\Facades\Purifier;
use OverflowException;

/**
 * Sanea el HTML de un comentario con el perfil `rich_comment` de config/purifier.php.
 *
 * Analizar una etiqueta cuesta el cuadrado de sus atributos, así que el HTML se acota antes. Las
 * imágenes incrustadas no cuentan: se sacan, se sanea el resto y se devuelven a su sitio.
 */
final class CommentContentSanitizer implements CommentContentSanitizerInterface
{
    private const MAX_COMMENT_BYTES = 10 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 2 * 1024 * 1024;

    /** Sin las imágenes. El texto sin ninguna etiqueta no cuesta y solo tiene el tope del comentario. */
    private const MAX_HTML_BYTES = 100 * 1024;

    public function sanitize(string $rawContent): string
    {
        if (strlen($rawContent) > self::MAX_COMMENT_BYTES) {
            $this->reject('comment_too_large');
        }

        [$html, $images] = $this->extractImages($rawContent);

        if (strlen($html) > self::MAX_HTML_BYTES && str_contains($html, '<')) {
            $this->reject('comment_too_large');
        }

        try {
            $sanitized = (string) Purifier::clean(
                $html,
                ['Core.LexerImpl' => new CommentHtmlLexer] + config('purifier.settings.rich_comment'),
            );
        } catch (OverflowException) {
            $this->reject('comment_too_large');
        }

        $this->assertNotBlank($sanitized);

        return $this->restoreImages($sanitized, $images);
    }

    /**
     * Cambia cada imagen incrustada por una dirección que no existe. Se buscan sus datos y no la
     * etiqueta: qué es una etiqueta y qué no solo lo sabe quien analiza el HTML.
     *
     * Lo que no es una imagen admitida se queda donde está y lo quita HTMLPurifier, salvo que no quepa.
     *
     * @return array{0: string, 1: array<string, string>} el HTML y lo que va en cada dirección
     */
    private function extractImages(string $html): array
    {
        $images = [];
        $host = Str::lower(Str::random(32)).'.invalid';

        $html = preg_replace_callback(
            '~data:image/([\w.+-]++);base64,([A-Za-z0-9+/]++={0,2})~',
            function (array $match) use (&$images, $host): string {
                [$whole, $declaredType, $data] = $match;
                $type = in_array($declaredType, ['png', 'jpeg', 'gif'], true) ? $this->imageType($data) : null;

                if ($type === null && strlen($data) <= self::MAX_HTML_BYTES) {
                    return $whole;
                }

                if ($type === null) {
                    $this->reject('image_invalid_type');
                }

                if (intdiv(strlen(rtrim($data, '=')) * 3, 4) > self::MAX_IMAGE_BYTES) {
                    $this->reject('image_too_large');
                }

                // HTMLPurifier usa el final como texto alternativo si la imagen no lo trae.
                $url = sprintf('https://%s/%d/imagen', $host, count($images));
                $images[$url] = "data:{$type};base64,{$data}";

                return $url;
            },
            $html,
        );

        return [$html ?? $this->reject('comment_too_large'), $images];
    }

    /**
     * @param  array<string, string>  $images
     */
    private function restoreImages(string $html, array $images): string
    {
        // Se mide antes: al sanear, una dirección puede haber quedado repetida.
        $bytes = strlen($html);
        foreach ($images as $url => $image) {
            $bytes += substr_count($html, $url) * strlen($image);
        }

        if ($bytes > self::MAX_COMMENT_BYTES) {
            $this->reject('comment_too_large');
        }

        return strtr($html, $images);
    }

    /** El tipo de verdad, por sus primeros bytes: el que dice traer puede ser otro. */
    private function imageType(string $base64): ?string
    {
        $header = (string) base64_decode(substr($base64, 0, 16), true);

        return match (true) {
            strlen($header) < 12 => null,
            str_starts_with($header, "\x89PNG\r\n\x1A\n") => 'image/png',
            str_starts_with($header, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($header, 'GIF8') => 'image/gif',
            default => null,
        };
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

    private function reject(string $reason): never
    {
        throw ValidationException::withMessages(['content' => __("comments.editor.{$reason}")]);
    }
}
