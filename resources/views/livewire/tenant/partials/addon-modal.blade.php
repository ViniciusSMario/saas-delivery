{{-- Tamanho, sabores e adicionais: folha que sobe de baixo no celular, janela no computador.
     Espera: $picking, $pickingFlavors, $pickingPrice, $picked, $pickSizeId, $pickFlavors. --}}
@if ($picking)
    <div class="fixed inset-0 z-50 flex items-end justify-center bg-ink/50 sm:items-center sm:p-4" wire:click.self="$set('pickingId', null)" role="dialog" aria-modal="true" aria-label="{{ $picking->name }}">
        <div class="relative flex max-h-[92vh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl bg-white shadow-sheet sm:rounded-3xl">
            <div class="flex items-start justify-between gap-3 border-b border-line px-5 pt-6 pb-4 sm:pt-4">
                <div>
                    <div class="absolute top-2 left-1/2 h-1.5 w-10 -translate-x-1/2 rounded-full bg-surface-2 sm:hidden"></div>
                    <h3 class="text-xl font-black tracking-[-0.018em]">{{ $picking->name }}</h3>
                    <p class="text-sm text-muted">{{ $pickingPrice }}</p>
                </div>
                <button type="button" wire:click="$set('pickingId', null)" data-hotkey="esc" data-hotkey-label="Fechar sem adicionar" class="btn-icon btn-ghost mt-2" aria-label="Fechar"><x-icon name="x" class="size-6" /></button>
            </div>

            <div class="flex-1 space-y-5 overflow-y-auto p-5">
                @error('picked') <div class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> {{ $message }}</div> @enderror

                @php($choiceButton = fn (bool $on) => 'flex min-h-12 items-center justify-between gap-2 rounded-xl border-[1.5px] px-3 py-2 text-left text-sm transition '.($on ? 'border-primary bg-primary-tint ring-1 ring-primary' : 'border-line hover:border-faint'))
                @if ($picking->isSized())
                    <div>
                        <p class="flex items-center justify-between gap-2 text-sm font-semibold">
                            <span>Tamanho</span>
                            <span class="{{ $pickSizeId ? 'badge-green' : 'badge-gray' }}">{{ $pickSizeId ? 'OK' : 'obrigatório' }}</span>
                        </p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach ($picking->sizeOptions() as $row)
                                <button type="button" wire:key="size-{{ $row->category_size_id }}" wire:click="pickSize({{ $row->category_size_id }})" aria-pressed="{{ $pickSizeId === $row->category_size_id ? 'true' : 'false' }}" class="{{ $choiceButton($pickSizeId === $row->category_size_id) }}">
                                    <span>
                                        <span class="block font-medium">{{ $row->size->name }}</span>
                                        <span class="block text-xs text-muted"><x-ui.price :product="$picking" :regular="$row->price_cents" /></span>
                                    </span>
                                    @if ($pickSizeId === $row->category_size_id)<x-icon name="check" class="size-4 text-ink" stroke="3" />@endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($pickingFlavors->isNotEmpty())
                    @php($maxFlavors = $picking->maxFlavors($picking->sizeOptions()->firstWhere('category_size_id', $pickSizeId)?->size))
                    <div wire:key="flavors-{{ $pickSizeId }}" x-data="{ term: '' }">
                        <p class="text-sm font-semibold">{{ $maxFlavors === 2 ? 'Meio a meio com' : 'Dividir com' }}
                            <span class="text-xs font-normal text-muted">{{ $maxFlavors === 2 ? 'opcional' : 'até mais '.($maxFlavors - 1).' sabores' }} · {{ mb_strtolower($picking->category->flavor_price_rule->customerText()) }}</span>
                        </p>
                        @if ($pickingFlavors->count() > 8)
                            <input x-model="term" type="search" class="input mt-2" placeholder="Buscar sabor" aria-label="Buscar sabor">
                        @endif
                        <div class="-mx-0.5 mt-1.5 grid max-h-64 grid-cols-2 gap-2 overflow-y-auto p-0.5">
                            @foreach ($pickingFlavors as $flavor)
                                @php($on = in_array($flavor->id, $pickFlavors, true))
                                <button type="button" wire:key="flavor-{{ $flavor->id }}" wire:click="toggleFlavor({{ $flavor->id }})" aria-pressed="{{ $on ? 'true' : 'false' }}"
                                        x-show="@js(mb_strtolower(\Illuminate\Support\Str::ascii($flavor->name))).includes(term.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''))"
                                        class="{{ $choiceButton($on) }}">
                                    <span>
                                        <span class="block font-medium">{{ $flavor->name }}</span>
                                        <span class="block text-xs text-muted"><x-ui.price :product="$flavor" :regular="($flavor->sizes->firstWhere('category_size_id', $pickSizeId) ?? $flavor)->price_cents" /></span>
                                    </span>
                                    @if ($on)<x-icon name="check" class="size-4 text-ink" stroke="3" />@endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                @foreach ($picking->addonGroups as $group)
                    @continue($group->addons->isEmpty())
                    @php($count = count($picked[$group->id] ?? []))
                    <div>
                        <p class="flex items-center justify-between gap-2 text-sm font-semibold">
                            <span>{{ $group->name }} <span class="text-xs font-normal text-muted">{{ $group->rule() }}</span></span>
                            @if ($group->isRequired())
                                <span @class(['badge-green' => $count >= $group->min_choices, 'badge-gray' => $count < $group->min_choices])>{{ $count >= $group->min_choices ? 'OK' : 'obrigatório' }}</span>
                            @endif
                        </p>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            @foreach ($group->addons as $addon)
                                @php($on = in_array($addon->id, $picked[$group->id] ?? [], true))
                                <button type="button" wire:click="togglePick({{ $group->id }}, {{ $addon->id }})"
                                        @class(['flex min-h-12 items-center justify-between gap-2 rounded-xl border-[1.5px] px-3 py-2 text-left text-sm transition', 'border-primary bg-primary-tint ring-1 ring-primary' => $on, 'border-line hover:border-faint' => ! $on])>
                                    <span>
                                        <span class="block font-medium">{{ $addon->name }}</span>
                                        @unless ($addon->price_cents->isZero())<span class="block text-xs text-muted">+ {{ $addon->price_cents->format() }}</span>@endunless
                                    </span>
                                    @if ($on)<x-icon name="check" class="size-4 text-ink" stroke="3" />@endif
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endforeach

                <div>
                    <label class="label" for="pick-notes">Observação</label>
                    <input wire:model="pickNotes" id="pick-notes" type="text" class="input h-12" placeholder="Ex.: sem cebola">
                </div>
            </div>

            <div class="flex items-center gap-3 border-t border-line px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))]" x-data="{ qty: $wire.entangle('pickQuantity') }">
                <div class="flex h-14 shrink-0 items-center rounded-full border-[1.5px] border-line bg-white">
                    <button type="button" @click="qty = Math.max(1, qty - 1)" class="flex size-12 items-center justify-center text-ink" aria-label="Diminuir"><x-icon name="minus" class="size-5" stroke="2.4" /></button>
                    <span class="w-7 text-center text-lg font-bold tabular-nums" x-text="qty">{{ $pickQuantity }}</span>
                    <button type="button" @click="qty = Math.min(99, qty + 1)" class="flex size-12 items-center justify-center text-ink" aria-label="Aumentar"><x-icon name="plus" class="size-5" stroke="2.4" /></button>
                </div>
                <button type="button" wire:click="confirmPick" data-hotkey="ctrl+enter" data-hotkey-label="Adicionar ao pedido" class="btn-primary h-14 min-w-0 flex-1 px-3 text-base font-extrabold"><x-icon name="plus" class="size-5 max-[359px]:hidden" /> Adicionar <span class="kbd">Ctrl Enter</span></button>
            </div>
        </div>
    </div>
@endif
