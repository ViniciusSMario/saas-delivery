{{--
    Convite para instalar o app e ligar as notificações: aviso no topo e a folha "Prepare este
    celular", com o passo a passo de cada aparelho.
    $what: do que a pessoa é avisada. $auto: a folha abre sozinha na primeira vez (garçom e entregador)
    e o aviso fechado volta no turno seguinte; no painel, só na outra semana.
--}}
@php($auto = ($auto ?? false) && ! session('support_access'))
<div x-data="appDevice({ autoOpen: {{ $auto ? 'true' : 'false' }}, snoozeHours: {{ $auto ? 12 : 168 }} })" @order-alarm.window="alarm($event.detail)" class="print:hidden">
    <div x-show="bannerMode" x-cloak class="{{ $class ?? 'mb-4' }} flex items-start gap-3 rounded-2xl bg-surface p-3 sm:items-center">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary text-on-primary"><x-icon name="bell" class="size-5" /></span>
        {{-- No celular o botão desce para baixo do texto: lado a lado, sobra uma coluna fina demais. --}}
        <div class="min-w-0 flex-1 sm:flex sm:items-center sm:gap-3">
            <p class="text-sm text-ink sm:flex-1">
                <span x-show="bannerMode === 'enable'">Ative as notificações para saber na hora {{ $what }}.</span>
                <span x-show="bannerMode === 'install'">Instale o app na Tela de Início para ser avisado {{ $what }}.</span>
                <span x-show="bannerMode === 'browser'">Abra no navegador do celular para ser avisado {{ $what }}.</span>
                <span x-show="bannerMode === 'blocked'">As notificações estão bloqueadas: você não é avisado {{ $what }}.</span>
                <span x-show="error" x-text="error" class="mt-1 block font-medium text-accent-deep"></span>
            </p>
            <button type="button" x-show="bannerMode === 'enable'" @click="{{ $auto ? 'openSheet()' : 'enable()' }}" :disabled="busy" class="btn-primary btn-sm mt-2.5 shrink-0 sm:mt-0">Ativar</button>
            <button type="button" x-show="bannerMode && bannerMode !== 'enable'" @click="openSheet()" class="btn-primary btn-sm mt-2.5 shrink-0 sm:mt-0">Como fazer</button>
        </div>
        <button type="button" @click="dismiss()" class="btn-icon -mr-1 size-9 shrink-0" aria-label="Fechar aviso"><x-icon name="x" class="size-5" /></button>
    </div>

    <div x-cloak x-show="sheet" x-transition.opacity class="fixed inset-0 z-40 bg-ink/50" @click="sheet = false"></div>
    <section x-cloak x-show="sheet" x-ref="sheet" tabindex="-1" role="dialog" aria-modal="true" aria-label="Prepare este celular" @keydown.escape.window="sheet = false"
             x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             class="fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[92vh] max-w-lg flex-col overflow-hidden rounded-t-3xl bg-white shadow-sheet outline-none">
        <header class="flex items-start gap-3 px-5 pt-5 pb-3">
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-black tracking-[-0.018em]">Prepare este celular</h2>
                <p class="mt-1 text-sm text-muted">Leva um minuto: é o que falta para ele avisar você.</p>
            </div>
            <button type="button" @click="sheet = false" class="btn-icon -mt-1 -mr-1 size-11 shrink-0" aria-label="Fechar"><x-icon name="x" class="size-5" /></button>
        </header>

        <div class="min-h-0 flex-1 divide-y divide-line overflow-y-auto overscroll-contain px-5">
            {{-- 1. App na tela do celular --}}
            <div class="py-4">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full" :class="installed ? 'bg-success-tint text-success-ink' : 'bg-primary-tint text-ink'">
                        <span x-show="! installed && platform !== 'inapp'"><x-icon name="download" class="size-5" /></span><span x-show="! installed && platform === 'inapp'"><x-icon name="external" class="size-5" /></span><span x-show="installed"><x-icon name="check" class="size-5" stroke="2.4" /></span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="font-extrabold" x-text="installed ? 'App instalado' : (platform === 'inapp' ? 'Abra no navegador' : 'Instale o app')">Instale o app</p>
                        <p class="text-sm text-muted" x-show="! installed" x-text="platform === 'inapp' ? 'Dentro de outro aplicativo, o celular não instala nem avisa.' : 'Abre direto pelo ícone do restaurante, em tela cheia.'"></p>
                    </div>
                </div>
                <button type="button" x-show="! installed && canInstall" @click="install()" class="btn-primary mt-3 w-full"><x-icon name="download" class="size-4" /> Instalar</button>
                <div x-show="! installed && ! canInstall" class="mt-3">
                    @include('partials.install-steps', ['platform' => 'platform', 'after' => 'Abra pelo ícone novo, entre com seu e-mail e senha e ligue os avisos.'])
                </div>
            </div>

            {{-- 2. Notificações --}}
            <div class="py-4" x-show="platform !== 'inapp'">
                <div class="flex items-start gap-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full" :class="subscribed ? 'bg-success-tint text-success-ink' : 'bg-primary-tint text-ink'">
                        <span x-show="! subscribed"><x-icon name="bell" class="size-5" /></span><span x-show="subscribed"><x-icon name="check" class="size-5" stroke="2.4" /></span>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="font-extrabold" x-text="subscribed ? 'Avisos ligados' : 'Ligue os avisos'">Ligue os avisos</p>
                        <p class="text-sm text-muted">O celular avisa {{ $what }}, mesmo com a tela bloqueada.</p>
                        <p x-show="needsInstallForPush" class="mt-1 text-sm font-semibold">No iPhone, primeiro instale o app. Depois ligue os avisos por ele.</p>
                        <p x-show="! pushSupported && ! needsInstallForPush" class="mt-1 text-sm font-semibold">Este navegador não recebe avisos. Use o Chrome.</p>
                        <p x-show="blocked" class="mt-1 text-sm font-semibold" x-text="platform === 'ios' ? 'Estão bloqueados. Abra Ajustes, Notificações, escolha este app e permita.' : 'Estão bloqueados. Toque no ícone ao lado do endereço do site, abra Permissões e permita as notificações.'"></p>
                    </div>
                </div>
                <button type="button" x-show="canEnable" @click="enable()" :disabled="busy" class="mt-3 w-full" :class="canInstall && ! installed ? 'btn-secondary' : 'btn-primary'"><x-icon name="bell" class="size-4" /> Ligar avisos</button>
                <button type="button" x-show="subscribed" @click="test()" :disabled="busy" class="btn-secondary mt-3 w-full"><x-icon name="bell" class="size-4" /> Enviar um teste</button>
                <p x-show="message" x-text="message" class="mt-2 text-sm font-medium text-success-ink" role="status"></p>
                <p x-show="error" x-text="error" class="field-error mt-2" role="alert"></p>
            </div>

            {{-- 3. Som --}}
            <div class="flex items-center gap-3 py-4" x-show="platform !== 'inapp'">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary-tint text-ink"><x-icon name="volume" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <p class="font-extrabold">Confira o som</p>
                    <p class="text-sm text-muted">Com o app aberto, ele também toca. Deixe o volume alto.</p>
                </div>
                <button type="button" @click="playSound()" class="btn-secondary btn-sm shrink-0">Tocar</button>
            </div>
        </div>

        <footer class="border-t border-line px-5 pt-3 pb-safe">
            <button type="button" @click="sheet = false" class="btn-ghost mb-1 h-11 w-full" x-text="pending ? 'Agora não' : 'Tudo pronto'">Agora não</button>
        </footer>
    </section>
</div>
