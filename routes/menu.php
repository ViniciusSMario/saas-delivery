<?php

// Cardápio público: empresa1.meusistema.com/cardapio ou meusistema.com/cardapio/{slug}.
// O slug é consumido pelo PathResolver; as rotas não o recebem.
// Este arquivo é registrado nos dois formatos, por isso as rotas não têm nome:
// a view monta os links a partir da URL atual.

use App\Http\Controllers\Tenant\AppManifestController;
use App\Http\Controllers\Tenant\EstablishmentCoverController;
use App\Http\Controllers\Tenant\EstablishmentLogoController;
use App\Http\Controllers\Tenant\OrderPushController;
use App\Http\Controllers\Tenant\PublicMenuController;
use App\Http\Controllers\Tenant\PublicOrderController;
use App\Http\Controllers\Tenant\PublicTableController;
use App\Tenancy\Middleware\EnsureTenantVerified;
use Illuminate\Support\Facades\Route;

// Cadastro self-service: o cardápio só vai ao ar depois da confirmação do e-mail do dono.
Route::middleware(EnsureTenantVerified::class)->group(function () {
    Route::get('/', [PublicMenuController::class, 'index']);
    Route::get('/manifest.webmanifest', [PublicMenuController::class, 'manifest']);
    Route::get('/app-icon/{variant}.png', [AppManifestController::class, 'icon'])->whereIn('variant', ['192', '512', 'maskable', 'apple']);
    Route::get('/logo', EstablishmentLogoController::class);
    Route::get('/capa', EstablishmentCoverController::class);
    Route::get('/imagens/{image}', [PublicMenuController::class, 'productImage'])->whereNumber('image');
    Route::get('/combos/{combo}/imagem', [PublicMenuController::class, 'comboImage'])->whereNumber('combo');

    // Pedido online
    Route::get('/pedido', [PublicOrderController::class, 'checkout']);
    Route::post('/pedido', [PublicOrderController::class, 'store']);
    // Preço que mudou ou item que esgotou depois de ir para a sacola (site e mesa).
    Route::post('/pedido/conferir', [PublicOrderController::class, 'check'])->middleware('throttle:60,1');
    // Prévia do cupom no checkout (limite contra tentativa e erro de códigos).
    Route::post('/pedido/cupom', [PublicOrderController::class, 'coupon'])->middleware('throttle:20,1');
    Route::get('/pedido/{token}', [PublicOrderController::class, 'show']);
    Route::get('/pedido/{token}/status', [PublicOrderController::class, 'status']);
    Route::get('/pedido/{token}/repetir', [PublicOrderController::class, 'reorder'])->middleware('throttle:30,1');
    Route::post('/pedido/{token}/cancelar', [PublicOrderController::class, 'cancel'])->middleware('throttle:10,1');
    Route::post('/pedido/{token}/avaliacao', [PublicOrderController::class, 'review'])->middleware('throttle:10,1');

    // Pedido pela mesa (QR code da mesa): cardápio, fechamento, envio para a comanda e chamar o garçom.
    Route::get('/mesa/{token}', [PublicMenuController::class, 'table']);
    Route::get('/mesa/{token}/pedido', [PublicTableController::class, 'checkout']);
    Route::post('/mesa/{token}/pedido', [PublicTableController::class, 'store'])->middleware('throttle:10,1');
    Route::post('/mesa/{token}/chamar', [PublicTableController::class, 'call'])->middleware('throttle:6,1');

    // Avisos do andamento no celular do cliente (Web Push).
    Route::post('/pedido/{token}/avisos', [OrderPushController::class, 'store'])->middleware('throttle:20,1');
    Route::delete('/pedido/{token}/avisos', [OrderPushController::class, 'destroy'])->middleware('throttle:20,1');
});
