{{--
    Instalar o app no celular e ligar as notificações deste aparelho (Minha conta e primeiros passos).
    $embedded: dentro de outro cartão, sem moldura nem escolha dos avisos, e com o teste de som.
--}}
@php
    $embedded ??= false;
    $user = auth()->user();
    $receives = \App\Modules\Push\StaffAlerts::receivesAlerts($user);
    $choices = $embedded ? [] : \App\Modules\Push\StaffAlerts::choicesFor($user);
@endphp
<section @class(['space-y-4', 'card card-body' => ! $embedded]) x-data="appDevice" x-cloak>
    <div>
        <h2 class="section-title flex items-center gap-2"><x-icon name="phone" class="size-5 text-ink" /> App no celular</h2>
        <p class="mt-1 text-sm text-muted">Instale o painel como um app: abre direto pelo ícone do restaurante, em tela cheia.</p>
    </div>

    {{-- Instalação --}}
    <div class="rounded-2xl border border-line p-4">
        <template x-if="installed">
            <p class="flex items-center gap-2 font-semibold text-success-ink"><x-icon name="check" class="size-5" stroke="2.4" /> App instalado neste aparelho.</p>
        </template>
        <template x-if="! installed && canInstall">
            <button type="button" @click="install()" class="btn-primary btn-xl sm:w-auto"><x-icon name="download" class="size-5" /> Instalar app</button>
        </template>
        <div x-show="! installed && ! canInstall">
            <p class="mb-3 text-sm font-semibold" x-show="platform !== 'desktop'" x-text="platform === 'ios' ? 'Para instalar no iPhone:' : (platform === 'inapp' ? 'Primeiro, abra no navegador:' : 'Para instalar no Android:')"></p>
            @include('partials.install-steps', ['platform' => 'platform', 'after' => 'Abra pelo ícone novo e entre com seu e-mail e senha.'])
        </div>
    </div>

    @if ($receives)
        {{-- Notificações --}}
        <div class="space-y-3 rounded-2xl border border-line p-4">
            <div>
                <p class="flex items-center gap-2 font-semibold"><x-icon name="bell" class="size-5 text-ink" /> Notificações</p>
                <p class="mt-1 text-sm text-muted">Avisa no celular {{ \App\Modules\Push\StaffAlerts::summaryFor($user) }}, mesmo com a tela bloqueada.</p>
            </div>

            <template x-if="needsInstallForPush">
                <p class="alert-warning"><x-icon name="info" class="mt-0.5 size-4" /> No iPhone, as notificações só funcionam pelo app instalado: instale (acima), abra pelo ícone e ative por lá.</p>
            </template>
            <template x-if="! needsInstallForPush && ! pushSupported">
                <p class="text-sm text-muted">Este navegador não recebe notificações. Use o Chrome (Android) ou o app instalado (iPhone).</p>
            </template>
            <template x-if="pushSupported && permission === 'denied'">
                <p class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> Notificações bloqueadas neste aparelho. Libere nas configurações do site (Android: cadeado na barra de endereço) ou em Ajustes → Notificações (iPhone) e volte aqui.</p>
            </template>
            <template x-if="pushSupported && permission !== 'denied' && subscribed">
                <div class="space-y-3">
                    <p class="flex items-center gap-2 font-semibold text-success-ink"><x-icon name="check" class="size-5" stroke="2.4" /> Ativas neste celular.</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="test()" :disabled="busy" class="btn-secondary"><x-icon name="bell" class="size-4" /> Enviar teste</button>
                        <button type="button" @click="disable()" :disabled="busy" class="btn-ghost text-muted">Desativar neste celular</button>
                    </div>
                </div>
            </template>
            <template x-if="pushSupported && permission !== 'denied' && ! subscribed">
                <button type="button" @click="enable()" :disabled="busy" class="btn-primary btn-xl sm:w-auto"><x-icon name="bell" class="size-5" /> Ativar notificações</button>
            </template>

            @if ($embedded)
                <div class="flex items-center gap-3 border-t border-line pt-3" x-show="platform !== 'inapp'">
                    <p class="min-w-0 flex-1 text-sm text-muted"><strong class="text-ink">Confira o som.</strong> Com o painel aberto, o pedido novo toca aqui. Deixe o volume alto.</p>
                    <button type="button" @click="playSound()" class="btn-secondary btn-sm shrink-0"><x-icon name="volume" class="size-4" /> Tocar</button>
                </div>
            @endif

            <p x-show="message" x-text="message" class="text-sm font-medium text-success-ink"></p>
            <p x-show="error" x-text="error" class="field-error"></p>

            @if ($choices)
                {{-- Vale para todos os aparelhos da pessoa; salva ao marcar. --}}
                <fieldset class="space-y-2 border-t border-line pt-3" x-data="{ saved: false }" @alerts-saved.window="saved = true; setTimeout(() => saved = false, 2000)">
                    <legend class="flex w-full items-center justify-between text-sm font-semibold">
                        Quero ser avisado de
                        <span x-show="saved" x-transition.opacity class="text-xs font-medium text-success-ink">Salvo</span>
                    </legend>
                    @foreach ($choices as $type => $label)
                        <label class="flex items-center gap-2 text-sm" wire:key="alert-{{ $type }}">
                            <input type="checkbox" wire:model.live="alerts.{{ $type }}" class="checkbox"> {{ $label }}
                        </label>
                    @endforeach
                </fieldset>
            @endif
        </div>
    @endif
</section>
