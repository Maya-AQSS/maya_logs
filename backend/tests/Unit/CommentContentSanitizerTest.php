<?php

declare(strict_types=1);

use App\Services\CommentContentSanitizer;
use Illuminate\Validation\ValidationException;

uses(\Tests\TestCase::class);

beforeEach(function () {
    $this->sanitizer = new CommentContentSanitizer();
});

const PNG = "\x89PNG\r\n\x1A\n";

function embeddedImage(string $binary, string $type = 'png'): string
{
    return "data:image/{$type};base64,".base64_encode($binary);
}

// El perfil real de config/purifier.php, para que una subida de HTMLPurifier no lo cambie en silencio.
it('aplica el perfil rich_comment de verdad', function (string $html, string $expected) {
    expect($this->sanitizer->sanitize($html))->toBe($expected);
})->with([
    'quita scripts' => ['<script>alert(1)</script><p onclick="x()">a</p>', '<p>a</p>'],
    'quita enlaces javascript:' => ['<p><a href="javascript:alert(1)">x</a></p>', '<p><a>x</a></p>'],
    'solo deja los estilos permitidos' => ['<p style="text-align:center;position:fixed">c</p>', '<p style="text-align:center;">c</p>'],
    'conserva las listas de tareas de TipTap' => [
        '<ul data-type="taskList"><li data-type="taskItem" data-checked="true"><div><p>t</p></div></li></ul>',
        '<ul data-type="taskList"><li data-type="taskItem" data-checked="true"><div><p>t</p></div></li></ul>',
    ],
    'conserva el resaltado' => ['<p><mark data-color="#ff0">m</mark></p>', '<p><mark data-color="#ff0">m</mark></p>'],
]);

it('devuelve a su sitio las imágenes incrustadas', function (string $binary, string $declaredType, string $type) {
    $html = '<p>a</p><img src="%s" alt="foto" />';

    expect($this->sanitizer->sanitize(sprintf($html, embeddedImage($binary, $declaredType)).'<p>b</p>'))
        ->toBe(str_replace(' />', '>', sprintf($html, embeddedImage($binary, $type))).'<p>b</p>');
})->with([
    'PNG' => fn () => [PNG.str_repeat("\0", 20), 'png', 'png'],
    'JPEG' => fn () => ["\xFF\xD8\xFF".str_repeat("\0", 20), 'jpeg', 'jpeg'],
    'GIF' => fn () => ['GIF89a'.str_repeat("\0", 20), 'gif', 'gif'],
    'con otro tipo del que dice' => fn () => ["\xFF\xD8\xFF".str_repeat("\0", 20), 'png', 'jpeg'],
    'de casi 2 MB' => fn () => [PNG.random_bytes(2 * 1024 * 1024 - 8), 'png', 'png'],
]);

it('admite varias imágenes, en cualquier atributo o en el texto', function () {
    $images = array_map(fn (int $i): string => embeddedImage(PNG.str_repeat((string) $i, 200_000)), range(0, 11));
    $html = implode('', array_map(fn (string $src): string => "<img src=\"{$src}\" alt=\"\">", $images))
        ."<p><a href=\"{$images[1]}\">a</a> {$images[2]}</p>";

    expect($this->sanitizer->sanitize($html))->toBe($html);
});

it('quita lo que no es una imagen admitida', function (string $src) {
    expect($this->sanitizer->sanitize("<p>a</p><img src=\"{$src}\">"))->toBe('<p>a</p>')
        ->and(fn () => $this->sanitizer->sanitize("<img src=\"{$src}\">"))->toThrow(ValidationException::class);
})->with([
    'base64 no válido' => 'data:image/png;base64,!!!invalid!!!',
    'BMP' => fn () => embeddedImage(str_pad('BM', 20, "\0")),
    'WEBP' => fn () => embeddedImage('RIFF'."\0\0\0\0".'WEBP'.str_repeat("\0", 10), 'webp'),
    'SVG' => fn () => embeddedImage('<svg onload="alert(1)"></svg>', 'svg+xml'),
    'PNG que dice ser SVG' => fn () => embeddedImage(PNG.str_repeat("\0", 20), 'svg+xml'),
]);

it('rechaza las imágenes que no caben o no son del tipo admitido', function (string $html, string $reason) {
    expect(fn () => $this->sanitizer->sanitize($html))
        ->toThrow(ValidationException::class, __("comments.editor.{$reason}"));
})->with([
    'más de 2 MB' => fn () => ['<img src="'.embeddedImage(PNG.str_repeat('a', 2 * 1024 * 1024)).'">', 'image_too_large'],
    'más de 2 MB, con otro src en el texto alternativo' => fn () => [
        '<img src="'.embeddedImage(PNG.str_repeat('a', 3 * 1024 * 1024)).'" alt=" src=\'x\'">', 'image_too_large',
    ],
    'HTML grande que dice ser una imagen' => fn () => [
        '<img src="'.embeddedImage(str_repeat('<b>', 100_000)).'" alt=" src=\'x\'">', 'image_invalid_type',
    ],
]);

it('un comentario sin texto ni imágenes no vale', function (string $html) {
    expect(fn () => $this->sanitizer->sanitize($html))->toThrow(ValidationException::class);
})->with(['<p>   </p>', '<p><br></p>', '<script>alert(1)</script>']);

it('el texto sin etiquetas puede llegar a 10 MB', function () {
    $text = str_repeat('línea de un log ', 600_000);

    expect($this->sanitizer->sanitize($text))->toBe($text)
        ->and(fn () => $this->sanitizer->sanitize($text.$text))
        ->toThrow(ValidationException::class, __('comments.editor.comment_too_large'));
});

/** Los MB y los segundos de CPU que gasta: con el corte de PHP serían 256 y 60. */
function expectCheap(Closure $work): void
{
    $cpu = function (): float {
        $usage = getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1e6;
    };
    memory_reset_peak_usage();
    $before = [$cpu(), memory_get_usage()];

    $work();

    expect($cpu() - $before[0])->toBeLessThan(5)
        ->and((memory_get_peak_usage() - $before[1]) / 1024 / 1024)->toBeLessThan(150);
}

it('rechaza enseguida el HTML que costaría demasiado sanear', function (string $html) {
    expectCheap(fn () => expect(fn () => $this->sanitizer->sanitize($html))
        ->toThrow(ValidationException::class, __('comments.editor.comment_too_large')));
})->with([
    'muchos atributos' => fn () => '<p '.implode(' ', array_map(fn (int $i): string => "a{$i}", range(1, 300_000))).'>hola</p>',
    'muchas etiquetas' => fn () => str_repeat('<b>a</b>', 20_001),
    'un enlace largo que se repetiría en cada párrafo' => fn () => '<a href="http://a/'.str_repeat('a', 50_000).'">'.str_repeat('<p>x', 12_000),
    'un enlace a una imagen que se repetiría en cada párrafo' => fn () => '<a href="'.embeddedImage(PNG.str_repeat('a', 1_000_000)).'">'.str_repeat('<p>x', 1_000),
    'mucho formato que se repetiría en cada lista' => fn () => str_repeat('<b><i>', 100).str_repeat('<ul><li>x</ul>', 7_000),
    'más de 10 MB en total' => fn () => '<img src="data:image/png;base64,'.str_repeat('A', 11 * 1024 * 1024).'">',
]);

it('sanea enseguida lo que más cuesta de lo que admite', function (string $html) {
    expectCheap(fn () => expect($this->sanitizer->sanitize($html))->toContain('x'));
})->with([
    'muchos atributos' => fn () => '<p '.implode(' ', array_map(fn (int $i): string => "a{$i}", range(1, 14_000))).'>x</p>',
    'muchos atributos entre los datos de una imagen' => fn () => '<p title="src="'.embeddedImage(PNG.'1234')
        .implode('/', array_map(fn (int $i): string => "a{$i}", range(1, 300_000))).'"">x</p>',
    'párrafos' => fn () => str_repeat('<p>x', 25_000),
    'formato alrededor de bloques' => fn () => '<b><i>'.str_repeat('<ul><li>x</ul>', 1_500),
    'listas anidadas del editor' => fn () => str_repeat(
        str_repeat('<ul data-type="taskList"><li data-type="taskItem" data-checked="true"><div>', 5).'<p><strong>x</strong></p>'.str_repeat('</div></li></ul>', 5),
        170,
    ),
]);
