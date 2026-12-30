<?php

namespace App\Support;

use Closure;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Foto enviada pelo restaurante. Entra do jeito que saiu do celular (até 15 MB) e fica
 * guardada menor, de pé e em WebP, para o cardápio abrir rápido no 4G. Os dados embutidos
 * pela câmera (local, aparelho) não vão junto.
 *
 * Fotos do cardápio têm também uma versão pequena, ao lado da grande (abc.webp e
 * abc-p.webp): a lista usa a pequena, e o produto aberto usa a grande.
 */
class Photo
{
    /** Lado maior, em pixels. */
    public const LARGE = 1280;

    public const SMALL = 640;

    public const COVER = 1600;

    public const LOGO = 512;

    public const MAX_BYTES = 15 * 1024 * 1024;

    /** Acima disto, abrir a foto gastaria memória demais do servidor. */
    public const MAX_PIXELS = 50_000_000;

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /**
     * Regra de validação das telas que recebem foto, já com o que fazer em cada caso.
     *
     * @return list<string|Closure>
     */
    public static function rules(): array
    {
        return ['nullable', function (string $attribute, mixed $value, Closure $fail) {
            $problem = $value instanceof UploadedFile
                ? self::problem((string) $value->getRealPath(), (int) $value->getSize())
                : 'Escolha a foto de novo.';

            if ($problem) {
                $fail($problem);
            }
        }];
    }

    /** O que impede de usar esta foto; null quando está tudo certo. */
    private static function problem(string $file, int $bytes): ?string
    {
        if ($bytes > self::MAX_BYTES) {
            return 'Esta foto tem mais de 15 MB. Escolha uma menor.';
        }

        $info = is_file($file) ? @getimagesize($file) : false;

        return match (true) {
            ! $info || ! isset(self::MIMES[$info['mime']]) => 'Não conseguimos abrir esta foto. Envie em JPG, PNG ou WebP.',
            $info[0] * $info[1] > self::MAX_PIXELS => 'Esta foto tem resolução alta demais (mais de 50 megapixels). Tire uma no modo normal da câmera.',
            default => null,
        };
    }

    /** Extensão pelo conteúdo do arquivo (o nome não conta); null se não for foto aceita. */
    public static function extension(string $bytes): ?string
    {
        $info = @getimagesizefromstring($bytes);

        return $info && $info[0] * $info[1] <= self::MAX_PIXELS ? (self::MIMES[$info['mime']] ?? null) : null;
    }

    /** Já está em WebP e dentro do tamanho pedido. */
    public static function isReduced(string $bytes, int $size): bool
    {
        $info = @getimagesizefromstring($bytes);

        return $info && $info['mime'] === 'image/webp' && max($info[0], $info[1]) <= $size;
    }

    /**
     * Guarda a foto reduzida no disco do restaurante, com nome gerado aqui.
     *
     * @param  bool  $small  guarda também a versão pequena, usada nas listas
     */
    public static function store(UploadedFile|string $photo, string $directory, int $size = self::LARGE, bool $small = false): string
    {
        $bytes = $photo instanceof UploadedFile ? (string) $photo->get() : $photo;
        $disk = Storage::disk('tenant');
        $name = rtrim($directory, '/').'/'.Str::random(40);
        $image = self::extension($bytes) ? @imagecreatefromstring($bytes) : false;

        // WebP animado e afins: o servidor não abre, mas o navegador mostra. Fica como veio.
        if (! $image) {
            $disk->put($path = $name.'.'.(self::extension($bytes) ?? 'jpg'), $bytes);

            return $path;
        }

        $turned = self::orientation($bytes);
        $large = self::upright(self::fit($image, $size), $turned);
        $webp = self::webp($large, 80);
        unset($image);

        // Já era leve e estava pronta: refazer só tiraria qualidade.
        $asIs = strlen($webp) >= strlen($bytes) && $turned === 1 && imagesx($large) <= $size && getimagesizefromstring($bytes)[0] === imagesx($large);
        $path = $name.'.'.($asIs ? self::extension($bytes) : 'webp');
        $disk->put($path, $asIs ? $bytes : $webp);

        if ($small && max(imagesx($large), imagesy($large)) > self::SMALL) {
            $disk->put(self::smallPath($path), self::webp(self::fit($large, self::SMALL), 75));
        }

        return $path;
    }

    public static function smallPath(string $path): string
    {
        return preg_replace('/\.\w+$/', '', $path).'-p.webp';
    }

    /** Caminho a servir: a versão pequena, se pedida e se existir. */
    public static function pick(string $path, bool $small): string
    {
        return $small && Storage::disk('tenant')->exists(self::smallPath($path)) ? self::smallPath($path) : $path;
    }

    /** Endereço que muda junto com a foto: o celular guarda a imagem e só baixa de novo se ela mudar. */
    public static function version(?string $path): string
    {
        return substr(md5((string) $path), 0, 8);
    }

    /** @param  string|iterable<string|null>|null  $paths  apaga cada foto com a sua versão pequena */
    public static function delete(string|iterable|null $paths): void
    {
        $all = collect(is_iterable($paths) ? $paths : [$paths])
            ->filter()
            ->flatMap(fn (string $path) => [$path, self::smallPath($path)])
            ->all();

        if ($all !== []) {
            Storage::disk('tenant')->delete($all);
        }
    }

    /** Cópia com o lado maior em até $size, sem ampliar e mantendo o fundo transparente. */
    private static function fit(GdImage $image, int $size): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $ratio = min(1, $size / max($width, $height));
        $w = max(1, (int) round($width * $ratio));
        $h = max(1, (int) round($height * $ratio));

        $copy = imagecreatetruecolor($w, $h);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagefill($copy, 0, 0, imagecolorallocatealpha($copy, 0, 0, 0, 127));
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);

        return $copy;
    }

    /** Câmeras gravam a foto deitada com uma etiqueta "gire": aqui ela é girada de verdade. */
    private static function upright(GdImage $image, int $orientation): GdImage
    {
        $angle = match ($orientation) {
            3 => 180, 5, 6 => 270, 7, 8 => 90, default => 0,
        };

        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0);
        }

        match ($orientation) {
            2, 5, 7 => imageflip($image, IMG_FLIP_HORIZONTAL),
            4 => imageflip($image, IMG_FLIP_VERTICAL),
            default => null,
        };

        return $image;
    }

    /** Etiqueta de orientação do JPEG (EXIF 0x0112), de 1 a 8. 1 é a normal. */
    private static function orientation(string $bytes): int
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return 1;
        }

        for ($i = 2, $end = strlen($bytes) - 4; $i < $end && $bytes[$i] === "\xFF"; $i += 2 + $length) {
            $marker = ord($bytes[$i + 1]);
            $length = unpack('n', $bytes, $i + 2)[1];

            // 0xDA: começa a imagem, não há mais etiquetas.
            if ($marker === 0xDA) {
                break;
            }

            if ($marker === 0xE1 && substr($bytes, $i + 4, 6) === "Exif\0\0") {
                return self::exifOrientation(substr($bytes, $i + 10, max(0, $length - 8)));
            }
        }

        return 1;
    }

    private static function exifOrientation(string $tiff): int
    {
        $size = strlen($tiff);

        if ($size < 14) {
            return 1;
        }

        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $start = unpack($long, $tiff, 4)[1];

        if ($start + 2 > $size) {
            return 1;
        }

        $entries = unpack($short, $tiff, $start)[1];

        for ($n = 0; $n < $entries && ($at = $start + 2 + $n * 12) + 12 <= $size; $n++) {
            if (unpack($short, $tiff, $at)[1] === 0x0112) {
                $value = unpack($short, $tiff, $at + 8)[1];

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }

    private static function webp(GdImage $image, int $quality): string
    {
        imagesavealpha($image, true);
        ob_start();
        imagewebp($image, null, $quality);

        return (string) ob_get_clean();
    }
}
