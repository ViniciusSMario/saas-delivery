<?php

namespace App\Modules\Menu\Actions;

use App\Modules\Establishment\Models\Establishment;
use App\Modules\Menu\Models\Combo;
use App\Modules\Menu\Models\ProductImage;
use App\Support\Photo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Reduz as fotos enviadas antes de o sistema passar a guardá-las menores. Pode rodar quantas
 * vezes quiser: a foto que já está leve, ou que não ficaria menor, continua como está.
 */
class ShrinkPhotos
{
    /** Até este tamanho a foto já abre rápido: não vale refazer. */
    private const LIGHT = 80 * 1024;

    /** @return array{photos: int, before: int, after: int} fotos trocadas e bytes antes e depois */
    public function handle(bool $dryRun = false): array
    {
        $done = ['photos' => 0, 'before' => 0, 'after' => 0];
        $track = function (?array $sizes) use (&$done) {
            if ($sizes) {
                $done['photos']++;
                $done['before'] += $sizes[0];
                $done['after'] += $sizes[1];
            }
        };

        ProductImage::query()->eachById(fn (ProductImage $image) => $track($this->shrink($image, 'path', Photo::LARGE, true, $dryRun)));
        Combo::withTrashed()->whereNotNull('image_path')->eachById(fn (Combo $combo) => $track($this->shrink($combo, 'image_path', Photo::LARGE, true, $dryRun)));

        $establishment = Establishment::current();

        if ($establishment->exists) {
            $track($this->shrink($establishment, 'logo_path', Photo::LOGO, false, $dryRun));
            $track($this->shrink($establishment, 'cover_path', Photo::COVER, false, $dryRun));
        }

        return $done;
    }

    /** @return array{0: int, 1: int}|null bytes antes e depois; null quando ficou como estava */
    private function shrink(Model $model, string $column, int $size, bool $small, bool $dryRun): ?array
    {
        $disk = Storage::disk('tenant');
        $old = $model->{$column};

        if (! $old || ! $disk->exists($old) || $disk->exists(Photo::smallPath($old))) {
            return null;
        }

        $before = $disk->size($old);

        if ($before <= self::LIGHT) {
            return null;
        }

        $bytes = (string) $disk->get($old);

        // Logo, capa e foto pequena já reduzidos não têm versão "-p" ao lado: regravar só tiraria qualidade.
        if (Photo::isReduced($bytes, $small ? Photo::SMALL : $size)) {
            return null;
        }

        $new = Photo::store($bytes, dirname($old), $size, $small);
        $after = $disk->size($new);

        if ($dryRun || $after > $before * 0.9) {
            Photo::delete($new);

            return $dryRun && $after <= $before * 0.9 ? [$before, $after] : null;
        }

        // Primeiro o cadastro aponta para a foto nova; só depois a antiga sai do disco.
        $model->forceFill([$column => $new])->saveQuietly();
        Photo::delete($old);

        return [$before, $after];
    }
}
