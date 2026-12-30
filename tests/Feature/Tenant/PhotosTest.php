<?php

use App\Livewire\Tenant\Establishment\EditEstablishment;
use App\Livewire\Tenant\Menu\Combos\Form as ComboForm;
use App\Livewire\Tenant\Menu\Products\Form as ProductForm;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Menu\Actions\SaveProduct;
use App\Modules\Menu\Models\Combo;
use App\Support\Photo;
use App\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = tenantBySlug('teste1');
});

/** Foto com detalhe (granulado), como a de um celular: não comprime de graça. Metade de cima vermelha, a de baixo azul. */
function cameraPhoto(int $width, int $height, string $format = 'jpeg'): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, intdiv($height, 2), imagecolorallocate($image, 220, 30, 30));
    imagefilledrectangle($image, 0, intdiv($height, 2), $width, $height, imagecolorallocate($image, 30, 30, 220));
    mt_srand(7);

    for ($i = 0; $i < $width * $height / 40; $i++) {
        $x = mt_rand(0, $width);
        $y = mt_rand(0, $height);
        imagefilledrectangle($image, $x, $y, $x + 2, $y + 2, imagecolorallocate($image, $y < $height / 2 ? mt_rand(170, 255) : mt_rand(0, 70), mt_rand(0, 70), $y < $height / 2 ? mt_rand(0, 70) : mt_rand(170, 255)));
    }

    ob_start();
    $format === 'png' ? imagepng($image) : imagejpeg($image, null, 95);

    return ob_get_clean();
}

/** A mesma foto com a etiqueta "gire" que a câmera põe quando o celular está em pé. */
function withOrientation(string $jpeg, int $orientation): string
{
    $tiff = 'MM'.pack('n', 42).pack('N', 8).pack('n', 1).pack('nnNnn', 0x0112, 3, 1, $orientation, 0).pack('N', 0);
    $exif = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

function photoUpload(string $bytes, string $name = 'foto.jpg'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

/** @return array{0: int, 1: int, 2: string} largura, altura e tipo do que ficou guardado */
function storedPhoto(string $path): array
{
    $info = getimagesizefromstring(Storage::disk('tenant')->get($path));

    return [$info[0], $info[1], $info['mime']];
}

it('aceita foto grande do celular, guarda reduzida e usa a versão pequena na lista', function () {
    $owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);
    $product = menuProduct($this->tenant);
    $bytes = cameraPhoto(3000, 2250);

    // Passa dos 4 MB de antes.
    Livewire::actingAs($owner)->test(ProductForm::class, ['product' => $product->id])
        ->set('newImages', [photoUpload($bytes.str_repeat("\0", 5 * 1024 * 1024))])
        ->assertHasNoErrors()
        ->call('save')
        ->assertHasNoErrors();

    $image = $product->images()->sole();
    $disk = Storage::disk('tenant');
    $small = Photo::smallPath($image->path);

    expect(storedPhoto($image->path))->toBe([1280, 960, 'image/webp'])
        ->and(storedPhoto($small))->toBe([640, 480, 'image/webp'])
        ->and($disk->size($image->path))->toBeLessThan(strlen($bytes) / 3)
        ->and($disk->size($small))->toBeLessThan($disk->size($image->path));

    $largeSize = $disk->size($image->path);
    $smallSize = $disk->size($small);
    $url = '/imagens/'.$image->id.'?v='.Photo::version($image->path);
    app(TenantContext::class)->reset();

    $menu = $this->get(tenantUrl($this->tenant, '/cardapio'))->assertOk()->assertSee('/cardapio'.$url.'&amp;p=1"', false);
    expect($menu->getContent())->not->toContain('/cardapio'.$url.'"');

    expect(strlen($this->get(tenantUrl($this->tenant, '/cardapio'.$url.'&p=1'))->assertOk()->streamedContent()))->toBe($smallSize);
    $large = $this->get(tenantUrl($this->tenant, '/cardapio'.$url))->assertOk();
    expect(strlen($large->streamedContent()))->toBe($largeSize)
        ->and($large->headers->get('Cache-Control'))->toContain('max-age=2592000');

    // Sem o ?v=, o celular não pode guardar por tanto tempo.
    expect($this->get(tenantUrl($this->tenant, '/cardapio/imagens/'.$image->id))->headers->get('Cache-Control'))->toContain('max-age=3600');

    // Tirar a foto apaga as duas versões.
    inTenant($this->tenant, function () use ($image, $small) {
        app(SaveProduct::class)->removeImage($image);
        expect(Storage::disk('tenant')->exists($image->path))->toBeFalse()
            ->and(Storage::disk('tenant')->exists($small))->toBeFalse();
    });
});

it('gira de verdade a foto que a câmera gravou deitada', function (int $orientation, array $size, string $redCorner) {
    activateTenant($this->tenant);
    // 1200 × 800 com o vermelho em cima.
    $path = Photo::store(withOrientation(cameraPhoto(1200, 800), $orientation), 'products/teste');

    expect(storedPhoto($path))->toBe([...$size, 'image/webp']);

    $image = imagecreatefromstring(Storage::disk('tenant')->get($path));
    [$w, $h] = $size;
    [$x, $y] = ['topo' => [$w / 2, 40], 'base' => [$w / 2, $h - 40], 'direita' => [$w - 40, $h / 2], 'esquerda' => [40, $h / 2]][$redCorner];
    $color = imagecolorsforindex($image, imagecolorat($image, (int) $x, (int) $y));

    expect($color['red'])->toBeGreaterThan($color['blue']);
})->with([
    'normal' => [1, [1200, 800], 'topo'],
    'de cabeça para baixo' => [3, [1200, 800], 'base'],
    'em pé' => [6, [800, 1200], 'direita'],
    'em pé, do outro lado' => [8, [800, 1200], 'esquerda'],
]);

it('não leva junto os dados que a câmera embutiu', function () {
    activateTenant($this->tenant);
    $path = Photo::store(withOrientation(cameraPhoto(900, 600), 1), 'products/teste');

    expect(Storage::disk('tenant')->get($path))->not->toContain('Exif');
});

it('mantém o fundo transparente do logo e reduz a capa', function () {
    $owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);

    $logo = imagecreatetruecolor(1400, 1400);
    imagesavealpha($logo, true);
    imagefill($logo, 0, 0, imagecolorallocatealpha($logo, 0, 0, 0, 127));
    imagefilledellipse($logo, 700, 700, 900, 900, imagecolorallocate($logo, 200, 30, 30));
    ob_start();
    imagepng($logo);

    Livewire::actingAs($owner)->test(EditEstablishment::class)
        ->set('form.trade_name', 'Teste')
        ->set('logo', photoUpload(ob_get_clean(), 'logo.png'))
        ->set('cover', photoUpload(cameraPhoto(2600, 900), 'capa.jpg'))
        ->call('save')
        ->assertHasNoErrors();

    $establishment = Establishment::current();
    $saved = imagecreatefromstring(Storage::disk('tenant')->get($establishment->logo_path));

    expect(imagesx($saved))->toBe(Photo::LOGO)
        ->and(imagecolorsforindex($saved, imagecolorat($saved, 3, 3))['alpha'])->toBe(127)
        ->and(imagecolorsforindex($saved, imagecolorat($saved, 256, 256))['alpha'])->toBe(0)
        ->and(storedPhoto($establishment->cover_path)[0])->toBe(Photo::COVER);
});

it('explica por que a foto não serve', function () {
    $owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);
    $message = fn (UploadedFile $file) => Livewire::actingAs($owner)->test(ComboForm::class)
        ->set('image', $file)->call('save')->errors()->first('image');

    // Nome de foto, conteúdo de outra coisa (é o que chega de um HEIC renomeado).
    expect($message(photoUpload('isto não é uma imagem')))->toBe('Não conseguimos abrir esta foto. Envie em JPG, PNG ou WebP.');

    // PNG minúsculo que diz ter 30.000 × 30.000 pixels: abrir derrubaria o servidor.
    $bomb = substr_replace(cameraPhoto(4, 4, 'png'), pack('NN', 30000, 30000), 16, 8);
    expect($message(photoUpload($bomb, 'x.png')))->toContain('mais de 50 megapixels');

    expect($message(photoUpload(cameraPhoto(10, 10).str_repeat("\0", 16 * 1024 * 1024))))->toContain('mais de 15 MB');
});

it('reduz as fotos antigas uma vez só, e só simula quando pedido', function () {
    $owner = createTenantUser($this->tenant);
    activateTenant($this->tenant);
    $disk = Storage::disk('tenant');
    $product = menuProduct($this->tenant);

    $disk->put('products/antiga.jpg', cameraPhoto(2400, 1800));
    $disk->put('products/leve.jpg', cameraPhoto(200, 150));
    $disk->put('combos/antigo.jpg', cameraPhoto(1800, 1800));
    $old = $product->images()->create(['path' => 'products/antiga.jpg', 'position' => 1]);
    $light = $product->images()->create(['path' => 'products/leve.jpg', 'position' => 2]);
    $gone = $product->images()->create(['path' => 'products/sumiu.jpg', 'position' => 3]);
    $combo = Combo::create(['name' => 'Combo', 'price_cents' => 1000, 'position' => 1, 'image_path' => 'combos/antigo.jpg']);

    // Capa já em WebP e no tamanho certo, mesmo pesada: não pode perder qualidade a cada vez que o comando roda.
    $cover = 'establishment/capa.webp';
    ob_start();
    imagewebp(imagecreatefromstring(cameraPhoto(Photo::COVER, 800)), null, 100);
    $disk->put($cover, ob_get_clean());
    expect($disk->size($cover))->toBeGreaterThan(80 * 1024);
    $establishment = Establishment::current();
    $establishment->forceFill(['trade_name' => $establishment->trade_name ?: 'Teste', 'cover_path' => $cover])->save();
    $files = fn () => inTenant($this->tenant, fn () => collect(Storage::disk('tenant')->allFiles())->filter(fn ($f) => preg_match('#^(products|combos)/#', $f))->sort()->values()->all());
    $before = $files();
    app(TenantContext::class)->reset();

    $this->artisan('tenants:photos', ['--tenant' => 'teste1', '--dry-run' => true])->expectsOutputToContain('2 foto(s)')->assertSuccessful();
    expect($files())->toBe($before);

    $this->artisan('tenants:photos', ['--tenant' => 'teste1'])->expectsOutputToContain('2 foto(s)')->assertSuccessful();

    inTenant($this->tenant, function () use ($old, $light, $gone, $combo, $cover) {
        $disk = Storage::disk('tenant');
        expect(storedPhoto($old->refresh()->path))->toBe([1280, 960, 'image/webp'])
            ->and($disk->exists(Photo::smallPath($old->path)))->toBeTrue()
            ->and($disk->exists('products/antiga.jpg'))->toBeFalse()
            ->and($light->refresh()->path)->toBe('products/leve.jpg')
            ->and($gone->refresh()->path)->toBe('products/sumiu.jpg')
            ->and(storedPhoto($combo->refresh()->image_path))->toBe([1280, 1280, 'image/webp'])
            ->and($disk->exists('combos/antigo.jpg'))->toBeFalse()
            ->and(Establishment::current()->cover_path)->toBe($cover);
    });

    $after = $files();
    $this->artisan('tenants:photos', ['--tenant' => 'teste1'])->doesntExpectOutputToContain('foto(s)')->assertSuccessful();
    expect($files())->toBe($after);
});
