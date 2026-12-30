{{-- Preço de um produto, com o de antes riscado quando há promoção valendo. $regular: preço de um tamanho. --}}
@props(['product', 'regular' => null, 'now' => null])
@php($regular ??= $product->price_cents)
@php($price = $product->priceNow($regular, $now))
@if ($regular->greaterThan($price))<s class="mr-1 font-normal text-muted"><span class="sr-only">de </span>{{ $regular->format() }}</s><span class="sr-only">por </span>@endif{{ $price->format() }}
