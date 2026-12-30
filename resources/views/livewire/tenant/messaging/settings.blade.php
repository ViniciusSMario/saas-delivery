@php
    use App\Modules\Customers\Models\Customer;
    use App\Modules\Messaging\OrderMessages;
    use App\Modules\Messaging\WhatsAppSettings;
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Avisos ao cliente" subtitle="Como o cliente fica sabendo que o pedido foi aceito, ficou pronto, saiu, chegou ou foi cancelado." />

    <section class="card card-body">
        <div class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="bell" class="size-5" /></span>
            <div class="min-w-0 flex-1">
                <h2 class="section-title flex flex-wrap items-center gap-2">Notificação no celular <span class="badge-green">Sempre ligada</span></h2>
                <p class="mt-1 text-sm text-muted">É o aviso principal e não tem custo por mensagem. Depois de pedir, o cliente toca em “Receber avisos” e o celular dele avisa a cada etapa. Nos próximos pedidos já vem ligado.</p>
            </div>
        </div>
        <ul class="mt-4 space-y-2 border-t border-line pt-4 text-sm">
            <li class="flex items-start gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-success-ink" /> <span>No pedido, a equipe vê se o cliente recebe os avisos ou se é melhor ligar.</span></li>
            <li class="flex items-start gap-2"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-ink" /> <span>No iPhone, só funciona com o cardápio adicionado à Tela de Início. A página do pedido ensina como.</span></li>
            <li class="flex items-start gap-2"><x-icon name="info" class="mt-0.5 size-4 shrink-0 text-ink" /> <span>Pedido feito por telefone ou no balcão não tem esse aviso: o cliente não abre a página do pedido.</span></li>
        </ul>
    </section>

    <form wire:submit="save" data-guard class="space-y-6">
        <section class="card card-body space-y-5">
            <label class="flex items-center justify-between gap-4">
                <span>
                    <span class="block font-semibold">WhatsApp <span class="font-medium text-muted">(opcional)</span></span>
                    <span class="text-sm text-muted">Para quem também quer avisar por mensagem. Desligado, os botões de WhatsApp somem dos pedidos e das entregas.</span>
                </span>
                <input type="checkbox" wire:model.live="enabled" class="checkbox size-5">
            </label>

            @if ($enabled)
            <div class="space-y-4">
                <p class="label">Como enviar</p>
                <x-ui.choice wire:model.live="provider" value="manual" :selected="$provider === 'manual'" label="Botão no pedido"
                    hint="Grátis. No pedido aparece “Avisar no WhatsApp” com a mensagem pronta: a equipe toca e envia." />

                {{-- Exige conta em outro serviço e dados técnicos: fica fechado para não assustar quem só quer o botão. --}}
                <details wire:ignore.self class="rounded-2xl border border-line" @if ($provider !== 'manual') open @endif>
                    <summary class="flex cursor-pointer items-center justify-between gap-3 px-4 py-3 text-sm font-semibold">
                        Envio automático (avançado) <x-icon name="chevron-down" class="size-4 shrink-0" />
                    </summary>
                    <div class="space-y-5 border-t border-line p-4">
                        <p class="text-sm text-muted">O sistema manda a mensagem sozinho, sem ninguém tocar em nada. Precisa de uma conta em outro serviço e de dados técnicos dela: se você não tem quem configure, fique com o botão no pedido.</p>
                        <div class="grid gap-3 lg:grid-cols-2">
                            <x-ui.choice wire:model.live="provider" value="evolution" :selected="$provider === 'evolution'" label="Evolution API"
                                hint="Sem custo por mensagem, com o seu número conectado por QR code. Precisa de um servidor próprio e não é oficial: o WhatsApp pode bloquear o número." />
                            <x-ui.choice wire:model.live="provider" value="cloud" :selected="$provider === 'cloud'" label="WhatsApp oficial (Meta)"
                                hint="A Meta cobra pelas mensagens e exige conta Meta Business e um modelo aprovado." />
                        </div>
                        @if ($provider === 'evolution')
                            <div class="grid gap-4 sm:grid-cols-3">
                                <div class="sm:col-span-3">
                                    <label for="evolutionUrl" class="label">Endereço do servidor</label>
                                    <input wire:model="evolutionUrl" id="evolutionUrl" type="url" class="input" placeholder="https://evolution.seudominio.com.br">
                                    @error('evolutionUrl') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="evolutionInstance" class="label">Nome da instância</label>
                                    <input wire:model="evolutionInstance" id="evolutionInstance" type="text" class="input" placeholder="pizzaria">
                                    @error('evolutionInstance') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div class="sm:col-span-2">
                                    <label for="evolutionKey" class="label">Chave de acesso</label>
                                    <input wire:model="evolutionKey" id="evolutionKey" type="password" class="input" autocomplete="off" placeholder="{{ $hasEvolutionKey ? '•••••••• (salva; deixe em branco para manter)' : '' }}">
                                </div>
                            </div>
                        @elseif ($provider === 'cloud')
                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="cloudPhoneId" class="label">ID do número de telefone</label>
                                    <input wire:model="cloudPhoneId" id="cloudPhoneId" type="text" class="input" placeholder="123456789012345">
                                    @error('cloudPhoneId') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="cloudToken" class="label">Token de acesso</label>
                                    <input wire:model="cloudToken" id="cloudToken" type="password" class="input" autocomplete="off" placeholder="{{ $hasCloudToken ? '•••••••• (salvo; deixe em branco para manter)' : '' }}">
                                </div>
                                <div>
                                    <label for="cloudTemplate" class="label">Nome do modelo aprovado</label>
                                    <input wire:model="cloudTemplate" id="cloudTemplate" type="text" class="input" placeholder="atualizacao_pedido">
                                    <p class="hint">Modelo com uma variável no corpo, ex.: “Atualização do seu pedido: @{{1}}”.</p>
                                    @error('cloudTemplate') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label for="cloudLanguage" class="label">Idioma do modelo</label>
                                    <input wire:model="cloudLanguage" id="cloudLanguage" type="text" class="input" placeholder="pt_BR">
                                    @error('cloudLanguage') <p class="field-error">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif

                        @if ($provider !== 'manual')
                            <label class="flex items-start gap-3 border-t border-line pt-5">
                                <input type="checkbox" wire:model="onlyWithoutPush" class="checkbox mt-0.5">
                                <span>
                                    <span class="block text-sm font-semibold">Mandar só para quem não ativou as notificações</span>
                                    <span class="text-xs text-muted">Quem já é avisado pelo celular não recebe a mesma coisa por mensagem. O “Pedido recebido” sai para todos, porque vem antes de o cliente ativar.</span>
                                </span>
                            </label>
                        @endif
                    </div>
                </details>
                @error('provider') <p class="field-error">{{ $message }}</p> @enderror
            </div>
            @endif
            <div class="flex justify-end border-t border-line pt-5">
                <button type="submit" class="btn-primary"><x-icon name="check" class="size-4" /> Salvar</button>
            </div>
        </section>

        @if ($enabled)
        <section class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="section-title">Mensagens do WhatsApp</h2>
                    <p class="text-xs text-muted">Use {{ implode(', ', array_keys(OrderMessages::PLACEHOLDERS)) }}.</p>
                </div>
            </div>
            <div class="divide-y divide-line">
                @foreach (WhatsAppSettings::EVENTS as $event => [$label])
                    <div class="grid gap-3 p-5 lg:grid-cols-[14rem_1fr]" wire:key="ev-{{ $event }}">
                        <label class="flex items-start gap-2">
                            <input type="checkbox" wire:model="events.{{ $event }}" class="checkbox mt-0.5">
                            <span class="font-semibold">{{ $label }}</span>
                        </label>
                        <div>
                            <textarea wire:model="templates.{{ $event }}" rows="2" class="input" maxlength="600"></textarea>
                            @error("templates.$event") <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end border-t border-line bg-surface px-5 py-4">
                <button type="submit" class="btn-primary"><x-icon name="check" class="size-4" /> Salvar mensagens</button>
            </div>
        </section>
        @endif
    </form>

    @if ($enabled && $provider !== 'manual')
        <section class="card card-body">
            <h2 class="section-title">Testar o envio</h2>
            <form wire:submit="sendTest" class="mt-3 flex flex-wrap items-start gap-2">
                <div class="min-w-60 flex-1">
                    <input wire:model="testPhone" type="tel" data-mask="phone" class="input" placeholder="Seu celular com DDD" aria-label="Celular para o teste">
                    @error('testPhone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn-secondary" wire:loading.attr="disabled"><x-icon name="phone" class="size-4" /> Enviar teste</button>
            </form>
        </section>
    @endif

    @if ($recent->isNotEmpty() || ($enabled && $provider !== 'manual'))
    <section class="card overflow-hidden">
        <div class="card-header"><h2 class="section-title">Últimas mensagens do WhatsApp</h2></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Quando</th><th>Pedido</th><th>Aviso</th><th>Telefone</th><th>Situação</th></tr></thead>
                <tbody>
                    @forelse ($recent as $message)
                        <tr>
                            <td class="whitespace-nowrap text-muted">{{ $message->created_at->timezone($timezone)->format('d/m H:i') }}</td>
                            <td>{{ $message->order ? '#'.$message->order->number : '—' }}</td>
                            <td>{{ WhatsAppSettings::EVENTS[$message->event][0] ?? 'Teste' }}</td>
                            <td class="text-muted">{{ Customer::formatPhone($message->phone) }}</td>
                            <td>
                                @switch($message->status)
                                    @case('sent') <span class="badge-green">Enviado</span> @break
                                    @case('failed') <span class="badge-red" title="{{ $message->error }}">Falhou</span> @break
                                    @default <span class="badge-amber">Na fila</span>
                                @endswitch
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-ui.empty icon="phone" title="Nenhuma mensagem enviada ainda" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>
