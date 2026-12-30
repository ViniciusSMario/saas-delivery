<x-layouts.public :title="'Pedido da mesa '.$table->shortName().' · '.$establishment->trade_name">
    {{-- Fechamento do pedido feito pelo QR code da mesa: sem entrega nem pagamento (a conta é da mesa). --}}
    <header class="sticky top-0 z-20 flex items-center gap-2 border-b border-line bg-white px-2 py-2">
        <a href="{{ $tableUrl }}" class="btn-icon btn-ghost" aria-label="Voltar ao cardápio">
            <x-icon name="chevron-left" class="size-6" />
        </a>
        <div class="min-w-0">
            <p class="font-bold leading-tight">Pedido da mesa {{ $table->shortName() }}</p>
            <p class="truncate text-xs text-muted">{{ $establishment->trade_name }}</p>
        </div>
        <button type="button" x-data x-show="$store.cart.count > 0" @click="confirmDialog('Esvaziar o pedido? Os itens escolhidos saem dele.').then((ok) => ok && $store.cart.clear())" class="btn-ghost btn-sm ml-auto text-accent hover:bg-accent-tint hover:text-accent-deep">
            Limpar
        </button>
    </header>

    <main class="space-y-4 px-4 pt-4 pb-40" x-data x-init="$nextTick(() => $store.cart.check(@js($checkUrl)))">
        @if ($errors->any())
            <div class="alert-error">
                <x-icon name="alert" class="mt-0.5 size-4" />
                <div>
                    <p class="font-semibold">Não foi possível enviar o pedido:</p>
                    <ul class="mt-1 list-disc pl-5 font-normal">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        @unless ($state['ordering'])
            <div class="alert-warning"><x-icon name="info" class="mt-0.5 size-4" /> <span>{{ $state['reason'] }}</span></div>
        @endunless

        @include('public-menu.partials.cart-notice')

        <section class="card overflow-hidden">
            <template x-if="$store.cart.count === 0">
                <x-ui.empty icon="utensils" title="Nenhum item escolhido" text="Escolha no cardápio e volte aqui para enviar.">
                    <a href="{{ $tableUrl }}" class="btn-primary">Ver cardápio</a>
                </x-ui.empty>
            </template>
            @include('public-menu.partials.cart-lines')
            <a href="{{ $tableUrl }}" x-show="$store.cart.count > 0" class="flex items-center justify-center gap-1 border-t border-line py-3.5 text-sm font-extrabold text-accent hover:bg-surface">
                <x-icon name="plus" class="size-4" /> Adicionar mais itens
            </a>
        </section>

        <form method="POST" action="{{ $tableUrl }}/pedido" class="space-y-4" x-show="$store.cart.count > 0"
              x-init="$store.cart.fillDraft($el)" @input="$store.cart.saveDraft($el)" @submit="$store.cart.submit($event)">
            @csrf
            <input type="hidden" name="cart">
            <input type="hidden" name="request_key">
            <input type="hidden" name="seen_subtotal">

            <section class="card card-body space-y-4">
                <div>
                    <label for="name" class="label">Seu nome <span class="font-normal text-muted">(opcional)</span></label>
                    <input id="name" name="name" type="text" class="input h-11" value="{{ old('name') }}" autocomplete="given-name" maxlength="40" placeholder="Para o garçom saber de quem é">
                </div>
                <div>
                    <label for="notes" class="label">Observações <span class="font-normal text-muted">(opcional)</span></label>
                    <textarea id="notes" name="notes" rows="2" class="input" maxlength="500" placeholder="Ex.: trazer junto com as bebidas">{{ old('notes') }}</textarea>
                </div>
            </section>

            <p class="text-center text-xs text-muted">O pedido entra na conta da mesa {{ $table->shortName() }}. O pagamento é no final, com o garçom ou no caixa.</p>

            @include('public-menu.partials.send-bar', [
                'label' => 'Enviar para a cozinha', 'total' => '$store.cart.subtotal', 'disabled' => ($state['ordering'] ? '' : 'true || ').'$store.cart.blocked',
            ])
        </form>
    </main>

    @include('public-menu.partials.send-splash', [
        'sending' => 'Enviando para a cozinha', 'done' => 'Pedido enviado!', 'doneText' => 'já está com a cozinha.',
        'follow' => 'Ver a conta da mesa', 'back' => 'Voltar para o pedido', 'kept' => 'Os itens escolhidos continuam aqui.',
    ])

    <script>
        window.cartScope = @js('mesa-'.$table->id);
    </script>
    @include('public-menu.partials.cart-script')
</x-layouts.public>
