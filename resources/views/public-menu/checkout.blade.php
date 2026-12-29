<x-layouts.public :title="'Finalizar pedido · '.$establishment->trade_name">
    @php
        $menuUrl = \Illuminate\Support\Str::beforeLast($base, '/pedido');
        $ordering = $isOpen && $acceptsOnline && ! $pausedUntil && ($acceptsDelivery || $acceptsPickup);
        $defaultFulfillment = old('fulfillment', $acceptsDelivery ? 'delivery' : 'pickup');
        $cashCodes = $paymentMethods->where('accepts_change', true)->pluck('code')->values();
        $asksCpf = $cpfMode !== \App\Modules\Fiscal\CheckoutCpf::Off;
        $cpfRequired = $cpfMode->requiredFor(\App\Modules\Orders\Enums\Fulfillment::Delivery);
        $option = 'flex cursor-pointer items-center gap-3 rounded-xl border-[1.5px] p-3.5 transition duration-150 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ink';
    @endphp

    <x-slot:head>
        @include('public-menu.partials.app-head', ['base' => $menuUrl])
    </x-slot:head>

    {{-- Barra superior do app --}}
    <header class="sticky top-0 z-20 flex items-center gap-2 border-b border-line bg-white px-2 py-2">
        <a href="{{ $menuUrl }}" class="btn-icon btn-ghost" aria-label="Voltar ao cardápio">
            <x-icon name="chevron-left" class="size-6" />
        </a>
        <div class="min-w-0">
            <p class="font-bold leading-tight">Sacola</p>
            <p class="truncate text-xs text-muted">{{ $establishment->trade_name }}</p>
        </div>
        <button type="button" x-data x-show="$store.cart.count > 0" @click="confirmDialog('Esvaziar a sacola? Os itens escolhidos saem do pedido.').then((ok) => ok && $store.cart.clear())" class="btn-ghost btn-sm ml-auto text-accent hover:bg-accent-tint hover:text-accent-deep">
            Limpar
        </button>
    </header>

    <main class="space-y-4 px-4 pt-4 pb-40"
          x-data="{
              fulfillment: @js($defaultFulfillment),
              payment: @js(old('payment_method', $paymentMethods->first()?->code)),
              cashCodes: @js($cashCodes),
              baseFee: {{ $deliveryFee->cents }},
              // Taxa por bairro: {bairro: {fee, min}}; vazio = taxa única.
              zones: @js($zones->mapWithKeys(fn ($z) => [$z->name => ['fee' => $z->fee_cents->cents, 'min' => $z->min_order_cents?->cents]])),
              district: @js(old('address.district') ?? ''),
              baseMinimum: {{ $minOrder->cents }},
              sending: false,
              profileKey: 'cliente:{{ tenant()->getKey() }}',
              get byZone() { return Object.keys(this.zones).length > 0 },
              get fee() { return this.byZone ? (this.zones[this.district]?.fee ?? 0) : this.baseFee },
              get minimum() { return (this.fulfillment === 'delivery' && this.zones[this.district]?.min) || this.baseMinimum },
              get deliveryFee() { return this.fulfillment === 'delivery' ? this.fee : 0 },
              get fullTotal() { return this.$store.cart.subtotal - this.discount + this.deliveryFee },
              // Cupom: o servidor diz se vale e devolve a regra; o desconto é recalculado aqui a cada mudança.
              couponCode: @js(old('coupon') ?? ''),
              coupon: null,
              couponError: '',
              couponBusy: false,
              couponKey: 'cupom:{{ tenant()->getKey() }}',
              get couponShort() {
                  const c = this.coupon;
                  if (! c) return '';
                  if (this.$store.cart.subtotal < c.min) return 'Faltam ' + money(c.min - this.$store.cart.subtotal) + ' para usar este cupom.';
                  if (c.type === 'free_delivery' && this.fulfillment !== 'delivery') return 'Cupom de entrega grátis: vale só com entrega.';
                  return '';
              },
              get discount() {
                  const c = this.coupon, subtotal = this.$store.cart.subtotal;
                  if (! c || this.couponShort) return 0;
                  let value = c.type === 'percent' ? Math.floor(subtotal * c.percent / 100) : (c.type === 'fixed' ? c.amount : this.deliveryFee);
                  if (c.type === 'percent' && c.max) value = Math.min(value, c.max);
                  return Math.min(value, c.type === 'free_delivery' ? this.deliveryFee : subtotal);
              },
              async applyCoupon() {
                  const code = this.couponCode.trim();
                  if (! code) return;
                  this.couponBusy = true;
                  this.couponError = '';
                  try {
                      const response = await fetch(@js($base.'/cupom'), {
                          method: 'POST',
                          headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                          body: JSON.stringify({ code, subtotal: this.$store.cart.subtotal, fulfillment: this.fulfillment, phone: this.$root.querySelector('[name=phone]')?.value || '' }),
                      });
                      const data = await response.json().catch(() => ({}));
                      if (! response.ok) {
                          this.couponError = data.message || 'Não foi possível conferir o cupom agora.';
                          this.coupon = null;
                          return;
                      }
                      this.coupon = data;
                      this.couponCode = data.code;
                      try { localStorage.setItem(this.couponKey, data.code); } catch (e) {}
                  } catch (e) {
                      this.couponError = 'Sem conexão. Tente de novo.';
                  } finally {
                      this.couponBusy = false;
                  }
              },
              removeCoupon() {
                  this.coupon = null;
                  this.couponCode = '';
                  this.couponError = '';
                  try { localStorage.removeItem(this.couponKey); } catch (e) {}
              },
              // Veio do Pedir de novo: avisa o que ficou de fora.
              reorderNote: '',
              loadReorderNote() {
                  const key = 'reorder-note:{{ tenant()->getKey() }}';
                  try {
                      this.reorderNote = sessionStorage.getItem(key) || '';
                      sessionStorage.removeItem(key);
                  } catch (e) {}
              },
              loadCoupon() {
                  // Veio do banner do cardápio (ou voltou com erro): já aplica o código.
                  if (! this.couponCode) {
                      try { this.couponCode = localStorage.getItem(this.couponKey) || ''; } catch (e) {}
                  }
                  if (this.couponCode && this.$store.cart.count > 0) this.applyCoupon();
              },
              // O CPF só fica no aparelho se a pessoa marcar.
              rememberCpf: false,
              loadProfile() {
                  try {
                      const p = JSON.parse(localStorage.getItem(this.profileKey)) || {};
                      this.rememberCpf = !! p.cpf;
                      if (@js((bool) old('name'))) return;
                      // Cidade, UF e código andam juntos, no lugar dos do restaurante.
                      const place = ['address[city]', 'address[state]', 'address[city_code]'];
                      const field = (name) => this.$root.querySelector(`[name='${name}']`);
                      if (p['address[city]'] && (p['address[state]'] || ! field('address[state]'))) place.forEach((n) => { if (field(n)) field(n).value = p[n] || ''; });
                      for (const [name, value] of Object.entries(p)) {
                          if (place.includes(name)) continue;
                          if (name === 'address[district]' && this.byZone) {
                              if (this.zones[value]) this.district = value;
                              continue;
                          }
                          const el = field(name);
                          if (el && ! el.value) el.value = value;
                      }
                  } catch (e) {}
              },
              saveProfile(form) {
                  const p = {};
                  ['name', 'phone', 'address[zip_code]', 'address[street]', 'address[number]', 'address[complement]', 'address[district]', 'address[city]', 'address[state]', 'address[city_code]', 'address[reference]']
                      .forEach((n) => { p[n] = form.querySelector(`[name='${n}']`)?.value || ''; });
                  if (this.rememberCpf) p.cpf = form.querySelector(`[name='cpf']`)?.value || '';
                  try { localStorage.setItem(this.profileKey, JSON.stringify(p)); } catch (e) {}
              },
          }"
          x-init="loadProfile(); loadReorderNote(); $nextTick(() => loadCoupon())">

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

        <div class="alert-warning" x-show="reorderNote" x-cloak>
            <x-icon name="info" class="mt-0.5 size-4" />
            <span x-text="reorderNote"></span>
        </div>

        @unless ($ordering)
            <div class="alert-warning">
                <x-icon name="clock" class="mt-0.5 size-4" />
                <span>{{ match (true) {
                    ! $isOpen => 'Estamos fechados agora. Os pedidos voltam no próximo horário de funcionamento.',
                    $acceptsOnline && (bool) $pausedUntil => 'Estamos com muitos pedidos e pausamos os pedidos online por alguns minutos. Voltamos às '.$pausedUntil->timezone($timezone)->format('H:i').'.',
                    default => 'Pedidos online indisponíveis no momento.',
                } }}</span>
            </div>
        @endunless

        {{-- Itens --}}
        <section class="card overflow-hidden">
            <template x-if="$store.cart.count === 0">
                <x-ui.empty icon="bag" title="Sua sacola está vazia" text="Escolha seus itens no cardápio e volte aqui para finalizar.">
                    <a href="{{ $menuUrl }}" class="btn-primary">Ver cardápio</a>
                </x-ui.empty>
            </template>
            <ul class="divide-y divide-line">
                <template x-for="(item, index) in $store.cart.items" :key="item.sig">
                    <li class="flex gap-3 p-4">
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold" x-text="item.name"></p>
                            <p class="text-xs text-muted" x-show="item.addons.length" x-text="item.addons.map(a => a.name).join(', ')"></p>
                            <p class="text-xs text-muted" x-show="item.notes" x-text="'Obs.: ' + item.notes"></p>
                            <p class="mt-1 text-sm font-bold" x-text="money($store.cart.lineTotal(item))"></p>
                        </div>
                        <div class="flex h-9 items-center self-center rounded-full border-[1.5px] border-line text-ink">
                            <button type="button" class="flex size-9 items-center justify-center" @click="$store.cart.setQuantity(index, item.quantity - 1)" :aria-label="item.quantity === 1 ? 'Remover' : 'Diminuir'">
                                <x-icon name="trash" class="size-4" x-show="item.quantity === 1" />
                                <x-icon name="minus" class="size-4" stroke="2.4" x-show="item.quantity > 1" />
                            </button>
                            <span class="w-6 text-center text-sm font-bold text-ink" x-text="item.quantity"></span>
                            <button type="button" class="flex size-9 items-center justify-center" @click="$store.cart.setQuantity(index, item.quantity + 1)" aria-label="Aumentar">
                                <x-icon name="plus" class="size-4" stroke="2.4" />
                            </button>
                        </div>
                    </li>
                </template>
            </ul>
            <a href="{{ $menuUrl }}" x-show="$store.cart.count > 0" class="flex items-center justify-center gap-1 border-t border-line py-3.5 text-sm font-extrabold text-accent hover:bg-surface">
                <x-icon name="plus" class="size-4" /> Adicionar mais itens
            </a>
        </section>

        <form method="POST" action="{{ $base }}" class="space-y-4" x-show="$store.cart.count > 0"
              @submit="$refs.cart.value = $store.cart.payload(); $refs.requestKey.value = $store.cart.requestKey(); saveProfile($el); sending = true">
            @csrf
            <input type="hidden" name="cart" x-ref="cart">
            <input type="hidden" name="request_key" x-ref="requestKey">

            <section class="card card-body space-y-4">
                <h2 class="section-title flex items-center gap-2"><x-icon name="user" class="size-5 text-ink" /> Seus dados</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="label">Nome</label>
                        <input id="name" name="name" type="text" class="input h-11" value="{{ old('name') }}" autocomplete="name" required maxlength="120">
                    </div>
                    <div>
                        <label for="phone" class="label">Telefone</label>
                        <input id="phone" name="phone" type="tel" data-mask="phone" class="input h-11" value="{{ old('phone') }}" autocomplete="tel" placeholder="(11) 98888-7777" required>
                    </div>
                    @if ($asksCpf)
                        <div class="sm:col-span-2">
                            <label for="cpf" class="label">CPF <span class="font-normal text-muted" @if ($cpfRequired) x-show="fulfillment !== 'delivery'" @endif>(opcional)</span></label>
                            <input id="cpf" name="cpf" type="text" inputmode="numeric" data-mask="cpf" class="input h-11 sm:max-w-56" value="{{ old('cpf') }}" autocomplete="off" placeholder="000.000.000-00" @if ($cpfRequired) :required="fulfillment === 'delivery'" @endif>
                            <p class="hint">Só para a nota fiscal deste pedido.</p>
                            <label class="mt-2 flex w-fit items-center gap-2 text-sm text-muted"><input type="checkbox" class="checkbox" x-model="rememberCpf"> Lembrar meu CPF neste aparelho</label>
                        </div>
                    @endif
                </div>
            </section>

            <section class="card card-body space-y-4">
                <h2 class="section-title flex items-center gap-2"><x-icon name="truck" class="size-5 text-ink" /> Como você quer receber?</h2>
                <div class="grid grid-cols-2 gap-3">
                    @if ($acceptsDelivery)
                        <label class="{{ $option }}" :class="fulfillment === 'delivery' ? 'border-primary bg-primary-tint ring-1 ring-primary' : 'border-line hover:bg-surface'">
                            <input type="radio" name="fulfillment" value="delivery" x-model="fulfillment" class="sr-only">
                            <x-icon name="truck" class="size-6 text-ink" />
                            <span><span class="block font-semibold">Entrega</span><span class="block text-xs text-muted">{{ $zones->isNotEmpty() ? 'Taxa por bairro' : ($deliveryFee->isZero() ? 'Grátis' : $deliveryFee->format()) }}</span></span>
                        </label>
                    @endif
                    @if ($acceptsPickup)
                        <label class="{{ $option }}" :class="fulfillment === 'pickup' ? 'border-primary bg-primary-tint ring-1 ring-primary' : 'border-line hover:bg-surface'">
                            <input type="radio" name="fulfillment" value="pickup" x-model="fulfillment" class="sr-only">
                            <x-icon name="store" class="size-6 text-ink" />
                            <span><span class="block font-semibold">Retirada</span><span class="block text-xs text-muted">No local</span></span>
                        </label>
                    @endif
                </div>
                <p x-show="fulfillment === 'pickup'" class="flex items-start gap-2 rounded-xl bg-surface p-3 text-sm text-muted">
                    <x-icon name="pin" class="mt-0.5 size-4 text-faint" /> {{ $establishment->address() ?: 'Retire no estabelecimento.' }}
                </p>

                <div class="grid grid-cols-6 gap-4" x-show="fulfillment === 'delivery'" data-cep-scope>
                    <div class="col-span-6 sm:col-span-2">
                        <label for="zip_code" class="label">CEP</label>
                        <input id="zip_code" name="address[zip_code]" type="text" data-mask="cep" data-cep class="input h-11" value="{{ old('address.zip_code') }}" autocomplete="postal-code" placeholder="00000-000">
                    </div>
                    <p data-cep-status hidden class="col-span-6 -mt-2 text-xs font-medium text-muted data-[tone=error]:text-warning-ink sm:col-span-4 sm:mt-8"></p>
                    <div class="col-span-4">
                        <label for="street" class="label">Rua</label>
                        <input id="street" name="address[street]" type="text" data-cep-field="street" class="input h-11" value="{{ old('address.street') }}" autocomplete="address-line1" :required="fulfillment === 'delivery'">
                    </div>
                    <div class="col-span-2">
                        <label for="number" class="label">Número</label>
                        <input id="number" name="address[number]" type="text" data-cep-field="number" class="input h-11" value="{{ old('address.number') }}" :required="fulfillment === 'delivery'">
                    </div>
                    <div class="col-span-6 sm:col-span-3">
                        <label for="complement" class="label">Complemento</label>
                        <input id="complement" name="address[complement]" type="text" class="input h-11" value="{{ old('address.complement') }}" placeholder="Apto, bloco...">
                    </div>
                    <div class="col-span-6 sm:col-span-3">
                        <label for="district" class="label">Bairro</label>
                        @if ($zones->isNotEmpty())
                            <select id="district" name="address[district]" data-cep-field="district" class="input h-11" x-model="district" :required="fulfillment === 'delivery'">
                                <option value="">Escolha o bairro</option>
                                @foreach ($zones as $zone)
                                    <option value="{{ $zone->name }}">{{ $zone->name }} · {{ $zone->fee_cents->isZero() ? 'grátis' : $zone->fee_cents->format() }}</option>
                                @endforeach
                            </select>
                            <p class="hint">Não achou seu bairro? Ainda não entregamos aí; você pode retirar no local.</p>
                        @else
                            <input id="district" name="address[district]" type="text" data-cep-field="district" class="input h-11" value="{{ old('address.district') }}" :required="fulfillment === 'delivery'">
                        @endif
                    </div>
                    <div class="{{ $asksState ? 'col-span-4 sm:col-span-2' : 'col-span-6 sm:col-span-3' }}">
                        <label for="city" class="label">Cidade</label>
                        <input id="city" name="address[city]" type="text" data-cep-field="city" class="input h-11" value="{{ old('address.city', $homeCity['city']) }}" autocomplete="address-level2" maxlength="120" @if ($asksState) :required="fulfillment === 'delivery'" @endif>
                        @if ($asksState)
                            {{-- Código do município, que vem com o CEP (para a nota). --}}
                            <input type="hidden" name="address[city_code]" data-cep-field="city_code" value="{{ old('address.city_code') }}">
                        @endif
                    </div>
                    @if ($asksState)
                    <div class="col-span-2 sm:col-span-1">
                        <label for="state" class="label">UF</label>
                        <select id="state" name="address[state]" data-cep-field="state" class="input h-11" autocomplete="address-level1" :required="fulfillment === 'delivery'">
                            <option value=""></option>
                            @foreach ($states as $state)
                                <option value="{{ $state }}" @selected(old('address.state', $homeCity['state']) === $state)>{{ $state }}</option>
                            @endforeach
                        </select>
                    </div>
                    @endif
                    <div class="col-span-6 sm:col-span-3">
                        <label for="reference" class="label">Ponto de referência</label>
                        <input id="reference" name="address[reference]" type="text" class="input h-11" value="{{ old('address.reference') }}">
                    </div>
                </div>
            </section>

            <section class="card card-body space-y-4">
                <div>
                    <h2 class="section-title flex items-center gap-2"><x-icon name="wallet" class="size-5 text-ink" /> Pagamento</h2>
                    <p class="mt-1 text-xs text-muted">Você paga na entrega ou na retirada.</p>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ($paymentMethods as $method)
                        <label class="{{ $option }}" :class="payment === @js($method->code) ? 'border-primary bg-primary-tint ring-1 ring-primary' : 'border-line hover:bg-surface'">
                            <input type="radio" name="payment_method" value="{{ $method->code }}" x-model="payment" class="sr-only">
                            <span class="flex size-5 shrink-0 items-center justify-center rounded-full border-2" :class="payment === @js($method->code) ? 'border-primary bg-primary text-on-primary' : 'border-faint'">
                                <span x-show="payment === @js($method->code)"><x-icon name="check" class="size-3" stroke="3.5" /></span>
                            </span>
                            <span class="text-sm font-semibold">{{ $method->name }}</span>
                        </label>
                    @endforeach
                </div>
                <div x-show="cashCodes.includes(payment)">
                    <label for="change_for" class="label">Troco para quanto? (opcional)</label>
                    <input id="change_for" name="change_for" type="text" inputmode="decimal" class="input h-11 max-w-48" value="{{ old('change_for') }}" placeholder="Ex.: 100,00">
                </div>
                <div>
                    <label for="notes" class="label">Observações do pedido</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="500" class="input" placeholder="Ex.: interfone quebrado, ligar ao chegar">{{ old('notes') }}</textarea>
                </div>
            </section>

            {{-- Cupom de desconto --}}
            <section class="card card-body space-y-3">
                <h2 class="section-title flex items-center gap-2"><x-icon name="ticket" class="size-5 text-ink" /> Cupom de desconto</h2>
                <input type="hidden" name="coupon" :value="coupon ? coupon.code : ''">
                <template x-if="! coupon">
                    <div class="flex gap-2">
                        <input x-model="couponCode" type="text" class="input h-11 min-w-0 flex-1 uppercase" placeholder="Digite o código" autocomplete="off" autocapitalize="characters"
                               aria-label="Código do cupom" @keydown.enter.prevent="applyCoupon()">
                        <button type="button" class="btn-secondary h-13 shrink-0 sm:h-11" @click="applyCoupon()" :disabled="couponBusy || ! couponCode.trim()">
                            <span x-text="couponBusy ? 'Conferindo...' : 'Aplicar'">Aplicar</span>
                        </button>
                    </div>
                </template>
                <template x-if="coupon">
                    <div class="flex items-center gap-3 rounded-xl border-[1.5px] border-dashed border-success bg-success-tint p-3">
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-success-strong text-white"><x-icon name="ticket" class="size-5" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-bold tracking-wide text-success-ink" x-text="coupon.code"></span>
                            <span class="block text-sm text-success-ink" x-text="coupon.benefit"></span>
                        </span>
                        <button type="button" class="btn-ghost btn-sm text-muted" @click="removeCoupon()">Remover</button>
                    </div>
                </template>
                <p x-show="couponShort" x-text="couponShort" class="flex items-center gap-1.5 text-sm font-medium text-warning-ink"></p>
                <p x-show="couponError" x-text="couponError" class="field-error"></p>
            </section>

            <section class="card card-body space-y-2 text-sm">
                <div class="flex justify-between text-muted"><span>Subtotal</span><span x-text="money($store.cart.subtotal)"></span></div>
                <div class="flex justify-between text-muted" x-show="fulfillment === 'delivery'"><span>Taxa de entrega</span><span x-text="byZone && ! district ? 'escolha o bairro' : (fee ? money(fee) : 'Grátis')"></span></div>
                <div class="flex justify-between font-medium text-success-ink" x-show="discount > 0"><span x-text="'Cupom ' + (coupon ? coupon.code : '')"></span><span x-text="'− ' + money(discount)"></span></div>
                <div class="flex justify-between border-t border-line pt-2 text-base font-bold"><span>Total</span><span x-text="money(fullTotal)"></span></div>
                <p class="flex items-center gap-1.5 pt-1 font-medium text-warning-ink" x-show="$store.cart.subtotal < minimum">
                    <x-icon name="alert" class="size-4" />
                    <span x-text="'Pedido mínimo: ' + money(minimum) + ' (sem a taxa de entrega).'"></span>
                </p>
            </section>

            <p class="text-center text-xs text-muted">O valor final é conferido pelo estabelecimento ao receber o pedido.</p>
            <p class="text-center text-xs text-muted">Seus dados vão para {{ $establishment->trade_name }}, para atender este pedido. <a href="{{ route('legal.privacy') }}" target="_blank" class="underline">Política de privacidade</a></p>

            {{-- Barra fixa de envio --}}
            <div class="fixed inset-x-0 bottom-0 z-30 mx-auto max-w-xl border-t border-line bg-white px-4 pt-3 shadow-sheet" style="padding-bottom: max(env(safe-area-inset-bottom), 0.75rem)">
                <button type="submit" class="btn-primary btn-lg w-full justify-between" :disabled="{{ $ordering ? 'false' : 'true' }} || $store.cart.subtotal < minimum || sending">
                    <span x-text="sending ? 'Enviando...' : 'Enviar pedido'">Enviar pedido</span>
                    <span x-text="money(fullTotal)"></span>
                </button>
            </div>
        </form>
    </main>

    @include('public-menu.partials.cart-script')
</x-layouts.public>
