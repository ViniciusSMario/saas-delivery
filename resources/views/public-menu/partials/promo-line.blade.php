{{-- Promoção com dia, horário ou prazo: até quando vale ou, fora dela, quando começa (happy hour). --}}
@php($promo = $product->promoPrice())
@if ($promo?->when() && $product->canBeSold() && ! $promo->hasEnded($now))
    <p class="mt-1 text-xs font-semibold text-success-ink">{{ $product->promoPercentNow($now) ? 'Promoção '.$promo->when() : ($promo->cents ? 'Por '.$promo->apply($product->price_cents)->format() : "{$promo->percent}% de desconto").' '.$promo->when() }}</p>
@endif
