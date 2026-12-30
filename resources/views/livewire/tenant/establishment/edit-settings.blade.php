<form wire:submit="save" data-guard class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="page-title">Configurações</h1>
        <button type="submit" class="btn-primary" wire:loading.attr="disabled"><x-icon name="check" class="size-4" /> Salvar</button>
    </div>

    <section class="card card-body space-y-4">
        <h2 class="section-title">Cardápio online</h2>

        <div>
            <label for="welcome_message" class="label">Mensagem de boas-vindas</label>
            <input wire:model="welcome_message" id="welcome_message" type="text" maxlength="160" class="input">
            <p class="hint">Aparece no topo do cardápio público.</p>
            @error('welcome_message') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" wire:model="accepts_online_orders" class="checkbox"> Receber pedidos online pelo cardápio</label>
        <p class="hint -mt-2">Desligado, o cardápio continua visível, mas ninguém consegue pedir. Os pedidos também só entram no horário de funcionamento.</p>

        <div class="space-y-2">
            <label class="flex items-center gap-2 text-sm font-medium"><input type="checkbox" wire:model.live="accepts_scheduled_orders" class="checkbox"> Aceitar pedidos agendados</label>
            <p class="hint">O cliente marca o dia e a hora, mesmo com o restaurante fechado ou com os pedidos pausados. Você confirma o horário quando o pedido chega, e ele volta a tocar e imprime na hora de preparar.</p>
            @if ($accepts_scheduled_orders)
                <div class="max-w-xs">
                    <label for="schedule_days" class="label">Com quanta antecedência</label>
                    <select wire:model="schedule_days" id="schedule_days" class="input">
                        @foreach (\App\Modules\Orders\OrderSchedule::DAYS as $days => $label)<option value="{{ $days }}">{{ $label }}</option>@endforeach
                    </select>
                    @error('schedule_days') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        <div>
            <label class="flex flex-wrap items-center gap-2 text-sm">
                Avisar a gerência no celular quando um pedido ficar
                <input wire:model="order_waiting_alert_minutes" type="number" min="0" max="60" class="input w-20" aria-label="Minutos sem aceite">
                minutos sem ninguém aceitar
            </label>
            <p class="hint">0 = não avisar. O painel toca um alarme desde a chegada do pedido; este aviso vai para quem pode cancelar pedidos e ativou as notificações.</p>
            @error('order_waiting_alert_minutes') <p class="field-error">{{ $message }}</p> @enderror
        </div>

        <div class="flex flex-wrap gap-6">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="accepts_delivery" class="checkbox"> Aceita entrega</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="accepts_pickup" class="checkbox"> Aceita retirada no local</label>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="min_order" class="label">Pedido mínimo (R$)</label>
                <input wire:model="min_order" id="min_order" type="text" inputmode="decimal" class="input">
                @error('min_order') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="delivery_fee" class="label">Taxa de entrega padrão (R$)</label>
                <input wire:model="delivery_fee" id="delivery_fee" type="text" inputmode="decimal" class="input">
                @error('delivery_fee') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="eta_delivery_minutes" class="label">Tempo estimado de entrega (min)</label>
                <input wire:model="eta_delivery_minutes" id="eta_delivery_minutes" type="number" min="0" max="300" class="input">
                @error('eta_delivery_minutes') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="eta_pickup_minutes" class="label">Tempo estimado para retirada (min)</label>
                <input wire:model="eta_pickup_minutes" id="eta_pickup_minutes" type="number" min="0" max="300" class="input">
                @error('eta_pickup_minutes') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
        <p class="hint -mt-2">O cliente vê no cardápio e a previsão de horário no acompanhamento do pedido. Com taxa por bairro, vale o tempo do bairro quando ele tiver um. 0 = não mostrar.</p>
    </section>

    <section class="card card-body space-y-3">
        <h2 class="section-title">Mesas</h2>
        <div class="flex flex-wrap items-center gap-4">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="service_fee_enabled" class="checkbox"> Cobrar taxa de serviço nas comandas</label>
            <label class="flex items-center gap-2 text-sm">
                <input wire:model="service_fee_percent" type="number" min="0" max="30" class="input w-20"> %
            </label>
        </div>
        <p class="hint">Quem tem permissão de desconto pode tirar a taxa no fechamento da conta.</p>
        @error('service_fee_percent') <p class="field-error">{{ $message }}</p> @enderror
    </section>

    <section class="card card-body space-y-2">
        <h2 class="section-title">Estoque</h2>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="stock_auto_sold_out" class="checkbox"> Marcar o produto como esgotado quando um insumo da ficha técnica zerar</label>
        <p class="hint">Desligado, a venda continua mesmo com estoque negativo, e o insumo fica em alerta.</p>
    </section>

    <section class="card card-body scroll-mt-24 space-y-2" id="entregadores">
        <h2 class="section-title">Entregadores</h2>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="track_courier_cash" class="checkbox"> Controlar o dinheiro que fica com os entregadores</label>
        <p class="hint">A tela do Caixa mostra quanto cada um está trazendo das entregas pagas em dinheiro, e você dá baixa quando ele entrega.</p>
    </section>

    <section class="card card-body">
        <h2 class="section-title">Formas de pagamento aceitas</h2>
        <p class="hint">Pagamento na entrega, na retirada ou no balcão. Para receber o Pix antes, cadastre a chave logo abaixo.</p>
        <div class="mt-3 flex flex-wrap gap-6">
            @foreach ($methods as $method)
                <label class="flex items-center gap-2 text-sm" wire:key="pm-{{ $method->id }}"><input type="checkbox" wire:model="paymentMethods.{{ $method->id }}" class="checkbox"> {{ $method->name }}</label>
            @endforeach
        </div>
        @error('paymentMethods') <p class="field-error">{{ $message }}</p> @enderror
    </section>

    <section class="card card-body space-y-4" id="pix">
        <div>
            <h2 class="section-title">Pix no pedido online</h2>
            <p class="hint">Com a chave cadastrada, quem escolhe Pix recebe o QR code e o código já com o valor do pedido, e um botão para mandar o comprovante no seu WhatsApp. O pedido aparece no painel como "Pix a conferir" até alguém confirmar. Sem chave, o Pix continua sendo pago na entrega ou na retirada.</p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="pix_key_type" class="label">Tipo da chave</label>
                <select wire:model.live="pix_key_type" id="pix_key_type" class="input">
                    @foreach ($pixTypes as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
                @error('pix_key_type') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pix_key" class="label">Chave Pix</label>
                <input wire:model="pix_key" id="pix_key" type="text" maxlength="100" class="input" placeholder="{{ $pixType->example() }}" autocomplete="off" autocapitalize="none" spellcheck="false">
                @error('pix_key') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pix_holder" class="label">Nome do titular</label>
                <input wire:model="pix_holder" id="pix_holder" type="text" maxlength="60" class="input" placeholder="Como aparece no app do banco" autocomplete="off">
                @error('pix_holder') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pix_whatsapp" class="label">WhatsApp que recebe os comprovantes</label>
                <input wire:model="pix_whatsapp" id="pix_whatsapp" type="tel" maxlength="20" class="input" placeholder="(11) 98888-7777" autocomplete="off">
                @error('pix_whatsapp') <p class="field-error">{{ $message }}</p> @enderror
            </div>
        </div>
        @if (in_array($pixType->value, ['cpf', 'phone', 'email'], true))
            <p class="hint -mt-2">O cliente vê esta chave. Se não quiser mostrar {{ ['cpf' => 'seu CPF', 'phone' => 'seu celular', 'email' => 'seu e-mail'][$pixType->value] }}, crie uma chave aleatória no app do banco e use aqui.</p>
        @endif

        @if ($pixQr)
            <div class="flex flex-wrap items-center gap-4 rounded-xl border border-line p-4">
                <div class="size-32 shrink-0 bg-white [&_svg]:size-full" role="img" aria-label="QR code da chave Pix salva">{!! $pixQr !!}</div>
                <p class="min-w-56 flex-1 text-sm text-muted"><strong class="block text-ink">Teste a chave salva</strong> Leia este QR code com o app do banco, de outra conta, e veja se o nome que aparece é o seu. Não precisa pagar. No pedido do cliente, o valor já vai preenchido.</p>
            </div>
        @endif
        <p class="hint">O dinheiro cai direto na sua conta, e o banco não avisa o sistema. Confira no app do banco antes de confirmar: comprovante pode ser falso ou de um Pix só agendado.</p>
    </section>

    <section class="card card-body">
        <h2 class="section-title">Regional</h2>
        <div class="mt-4 max-w-md">
            <label for="timezone" class="label">Fuso horário</label>
            <select wire:model="timezone" id="timezone" class="input">
                @foreach ($timezones as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            @error('timezone') <p class="field-error">{{ $message }}</p> @enderror
        </div>
    </section>
</form>
