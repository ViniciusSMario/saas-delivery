@php
    use App\Tenancy\Enums\TenantStatus;

    $port = parse_url(config('app.url'), PHP_URL_PORT);
    $tz = 'America/Sao_Paulo';
    $operable = in_array($tenant->status, [TenantStatus::Active, TenantStatus::Suspended], true);
@endphp
<div class="space-y-6">
    <x-ui.page-header :title="$tenant->name" :back="route('platform.tenants.index')" back-label="Estabelecimentos">
        <x-slot:subtitle>
            <span class="{{ $tenant->status->badge() }}">{{ $tenant->status->label() }}</span>
            <span class="ml-1">{{ $tenant->slug }}</span>
        </x-slot:subtitle>
    </x-ui.page-header>

    @error('status') <div class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> {{ $message }}</div> @enderror
    @error('plan') <div class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> {{ $message }}</div> @enderror

    @if (! $tenant->email_verified_at)
        <div class="alert-warning items-center">
            <x-icon name="alert" class="size-5" />
            <span class="flex-1">O dono ainda não confirmou o e-mail ({{ $tenant->billing_email }}): o cardápio online está fora do ar.</span>
            @can('platform.manage-tenants')
                <button type="button" wire:click="resendVerification" class="btn-secondary btn-sm">Reenviar link</button>
                <button type="button" wire:click="startEditing" class="btn-secondary btn-sm">Corrigir e-mail</button>
                <button type="button" wire:click="markEmailVerified" wire:confirm="Marcar o e-mail como confirmado?" class="btn-secondary btn-sm">Marcar como confirmado</button>
            @endcan
        </div>
    @endif
    @error('backup') <div class="alert-error"><x-icon name="alert" class="mt-0.5 size-4" /> {{ $message }}</div> @enderror

    @if ($editing)
        <form wire:submit="saveDetails" class="card card-body space-y-4">
            <h2 class="section-title">Dados do estabelecimento</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="name" class="label">Nome</label>
                    <input wire:model="name" id="name" type="text" class="input" maxlength="120">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="document" class="label">CPF ou CNPJ</label>
                    <input wire:model="document" id="document" type="text" data-mask="doc" class="input" placeholder="00.000.000/0000-00">
                    @error('document') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="billingEmail" class="label">E-mail do responsável</label>
                    <input wire:model="billingEmail" id="billingEmail" type="email" class="input" maxlength="255">
                    @error('billingEmail') <p class="field-error">{{ $message }}</p> @enderror
                    <p class="hint">Recebe a confirmação, as faturas e os avisos da plataforma. {{ $tenant->email_verified_at ? '' : 'Ao trocar, o link de confirmação vai para o endereço novo.' }}</p>
                </div>
            </div>
            <p class="text-xs text-stone-500">O login do dono no painel não muda: ele troca o próprio e-mail em Minha conta.</p>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('editing', false)" class="btn-secondary">Cancelar</button>
                <button type="submit" class="btn-primary"><x-icon name="check" class="size-4" /> Salvar</button>
            </div>
        </form>
    @endif

    <section class="card card-body">
        @can('platform.manage-tenants')
            @unless ($editing)
                <button type="button" wire:click="startEditing" class="btn-secondary btn-sm float-right ml-3"><x-icon name="edit" class="size-4" /> Editar dados</button>
            @endunless
        @endcan
        <dl class="grid gap-4 text-sm sm:grid-cols-3">
            <div><dt class="stat-label">E-mail do responsável</dt><dd class="mt-1 font-medium break-all">{{ $tenant->billing_email ?? '—' }} @if ($tenant->billing_email && ! $tenant->email_verified_at)<span class="badge-amber">não confirmado</span>@endif</dd></div>
            <div><dt class="stat-label">CNPJ</dt><dd class="mt-1 font-medium">{{ $tenant->document ?? '—' }}</dd></div>
            <div><dt class="stat-label">Plano</dt><dd class="mt-1 font-medium">{{ $tenant->plan?->name ?? '—' }}</dd></div>
            <div><dt class="stat-label">Criado em</dt><dd class="mt-1 font-medium">{{ $tenant->created_at->timezone($tz)->format('d/m/Y') }}</dd></div>
            <div><dt class="stat-label">Schema</dt><dd class="mt-1 font-mono text-xs">{{ $tenant->schema_name }}</dd></div>
            <div><dt class="stat-label">Versão do schema</dt><dd class="mt-1 font-mono text-xs">{{ $tenant->schema_version ?? '—' }}</dd></div>
            <div>
                <dt class="stat-label">Domínios</dt>
                <dd class="mt-1">
                    @forelse ($tenant->domains as $domain)
                        <a href="http://{{ $domain->domain }}{{ $port ? ':'.$port : '' }}" target="_blank" class="mr-3 font-medium text-brand-700 hover:underline">{{ $domain->domain }}</a>
                    @empty
                        —
                    @endforelse
                </dd>
            </div>
        </dl>
    </section>

    {{-- Como está indo: uso real, lido do schema do estabelecimento ao abrir esta tela --}}
    @if ($activity = $tenant->activity)
        <section class="card overflow-hidden">
            <div class="card-header">
                <h2 class="section-title">Como está indo</h2>
                <span class="text-xs text-stone-500">Lido {{ $activity->collected_at->diffInSeconds(now()) < 60 ? 'agora há pouco' : $activity->collected_at->diffForHumans() }}</span>
            </div>
            <div class="grid gap-4 p-5 text-sm sm:grid-cols-3 sm:p-6 lg:grid-cols-6">
                <div><p class="stat-label">Pedidos (30 dias)</p><p class="mt-1 text-lg font-bold tabular-nums">{{ number_format($activity->orders_30d, 0, ',', '.') }}</p></div>
                <div><p class="stat-label">Vendido (30 dias)</p><p class="mt-1 text-lg font-bold tabular-nums">{{ $activity->revenue_30d_cents->format() }}</p></div>
                <div><p class="stat-label">Último pedido</p><p class="mt-1 font-medium">{{ $activity->last_order_at?->diffForHumans() ?? 'nunca' }}</p></div>
                <div><p class="stat-label">Último acesso</p><p class="mt-1 font-medium">{{ $activity->last_login_at?->diffForHumans() ?? 'nunca' }}</p></div>
                <div><p class="stat-label">Produtos</p><p class="mt-1 font-medium tabular-nums">{{ $activity->products }}</p></div>
                <div><p class="stat-label">Usuários ativos</p><p class="mt-1 font-medium tabular-nums">{{ $activity->active_users }}</p></div>
            </div>
            @if ($steps)
                <div class="border-t border-stone-100 px-5 py-4 sm:px-6">
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-sm font-semibold text-stone-800">Primeiros passos: {{ $activity->onboarding_done }} de {{ $activity->onboarding_total }}</p>
                        @include('livewire.platform.partials.onboarding-bar', ['activity' => $activity])
                    </div>
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($steps as $step)
                            <li @class(['flex items-start gap-2 rounded-xl border px-3 py-2 text-sm', 'border-emerald-200 bg-emerald-50/60' => $step['done'], 'border-stone-200 bg-stone-50' => $step['skipped'], 'border-amber-200 bg-amber-50/60' => ! $step['done'] && ! $step['skipped']])>
                                <x-icon :name="$step['done'] ? 'check' : ($step['skipped'] ? 'minus' : 'clock')" @class(['mt-0.5 size-4 shrink-0', 'text-emerald-600' => $step['done'], 'text-stone-400' => $step['skipped'], 'text-amber-600' => ! $step['done'] && ! $step['skipped']]) />
                                <span class="min-w-0">
                                    <span class="block font-medium text-stone-900">{{ $step['title'] }}</span>
                                    <span class="block text-xs text-stone-500">{{ $step['done'] ? 'Feito' : ($step['skipped'] ? 'Pulado' : 'Falta') }}{{ $step['optional'] ? ' · opcional' : '' }}</span>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    @can('platform.manage-tenants')
        {{-- Situação --}}
        @if (in_array($tenant->status, [TenantStatus::Active, TenantStatus::Suspended], true))
            <section class="card card-body">
                <h2 class="section-title">Situação</h2>
                @if ($tenant->status === TenantStatus::Active)
                    <p class="mt-1 text-sm text-stone-500">Suspender bloqueia o app e o cardápio; nenhum dado é apagado.</p>
                    <div class="mt-4 flex flex-wrap items-end gap-3">
                        <div class="min-w-64 flex-1">
                            <label for="reason" class="label">Motivo (opcional)</label>
                            <input wire:model="reason" id="reason" type="text" class="input" placeholder="Ex.: inadimplência">
                        </div>
                        <button type="button" wire:click="suspend" wire:confirm="Suspender {{ $tenant->name }}?" class="btn-danger">Suspender</button>
                    </div>
                @else
                    <p class="mt-1 text-sm text-stone-500">
                        Suspenso desde {{ $tenant->suspended_at?->timezone($tz)->format('d/m/Y H:i') }}{{ $tenant->suspension_reason === 'billing' ? ' por falta de pagamento (reativa sozinho quando a fatura for paga)' : '' }}.
                    </p>
                    <button type="button" wire:click="reactivate" wire:confirm="Reativar {{ $tenant->name }}?" class="btn-primary mt-4">Reativar</button>
                @endif
            </section>
        @endif
    @endcan

    {{-- Suporte --}}
    @if ($tenantUsers->isNotEmpty())
        <section class="card overflow-hidden">
            <div class="card-header">
                <div>
                    <h2 class="section-title flex items-center gap-2"><x-icon name="shield" class="size-5 text-violet-600" /> Entrar como suporte</h2>
                    <p class="text-xs text-stone-500">Abre o sistema do estabelecimento logado como o usuário escolhido. O acesso, o motivo e cada ação ficam na auditoria dele e aqui.</p>
                </div>
            </div>
            <form wire:submit="impersonate" class="flex flex-wrap items-end gap-3 p-5 sm:px-6">
                <div>
                    <label for="supportUserId" class="label">Usuário</label>
                    <select wire:model="supportUserId" id="supportUserId" class="input w-auto">
                        <option value="">Escolha</option>
                        @foreach ($tenantUsers as $user)
                            <option value="{{ $user->id }}">{{ $user->name }} · {{ $user->roles->pluck('name')->implode(', ') }}</option>
                        @endforeach
                    </select>
                    @error('supportUserId') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="min-w-64 flex-1">
                    <label for="supportReason" class="label">Motivo</label>
                    <input wire:model="supportReason" id="supportReason" type="text" class="input" placeholder="Ex.: chamado #123, ajuda para montar o cardápio" maxlength="300">
                    @error('supportReason') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn bg-violet-700 text-white hover:bg-violet-800"><x-icon name="external" class="size-4" /> Entrar</button>
            </form>
            @if ($supportAccesses->isNotEmpty())
                <div class="overflow-x-auto border-t border-stone-100">
                    <table class="table table-cards">
                        <thead><tr><th>Quando</th><th>Equipe</th><th>Como</th><th>Motivo</th><th>Duração</th></tr></thead>
                        <tbody>
                            @foreach ($supportAccesses as $access)
                                <tr>
                                    <td class="whitespace-nowrap text-stone-500">{{ $access->created_at->timezone($tz)->format('d/m H:i') }}</td>
                                    <td>{{ $access->platform_email }}</td>
                                    <td>{{ $access->tenant_user_name }}</td>
                                    <td class="max-w-xs truncate text-stone-600" title="{{ $access->reason }}">{{ $access->reason }}</td>
                                    <td class="whitespace-nowrap text-stone-500">
                                        @if (! $access->used_at) <span class="badge-gray">link não usado</span>
                                        @elseif ($access->ended_at) {{ $access->used_at->diffForHumans($access->ended_at, true) }}
                                        @else <span class="badge-violet">em andamento</span> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    {{-- Assinatura --}}
    @php
        $subLabels = \App\Platform\Billing\Portal::STATUS_LABELS;
        $subBadges = ['trialing' => 'badge-blue', 'active' => 'badge-green', 'past_due' => 'badge-red', 'canceled' => 'badge-gray'];
    @endphp
    <section class="card overflow-hidden">
        <div class="card-header">
            <h2 class="section-title">Assinatura</h2>
            <span class="{{ $subBadges[$tenant->subscription_status] ?? 'badge-violet' }}">{{ $subLabels[$tenant->subscription_status] ?? 'Cortesia (sem cobrança)' }}</span>
        </div>
        <div class="grid gap-4 p-5 text-sm sm:grid-cols-4 sm:p-6">
            <div><p class="stat-label">Teste até</p><p class="mt-1 font-medium">{{ $tenant->trial_ends_at?->timezone($tz)->format('d/m/Y') ?? '—' }}</p></div>
            <div><p class="stat-label">Pago até</p><p class="mt-1 font-medium">{{ $tenant->current_period_ends_at?->timezone($tz)->format('d/m/Y') ?? '—' }}</p></div>
            <div><p class="stat-label">E-mail de cobrança</p><p class="mt-1 truncate font-medium">{{ $tenant->billing_email ?? '—' }}</p></div>
            <div><p class="stat-label">Assinatura no gateway</p><p class="mt-1 truncate font-mono text-xs">{{ $tenant->billing_subscription_id ?? '—' }}</p></div>
        </div>
        @if ($invoices->isNotEmpty())
            <div class="overflow-x-auto border-t border-stone-100">
                <table class="table table-cards">
                    <thead><tr><th>Vencimento</th><th>Descrição</th><th>Situação</th><th class="text-right">Valor</th></tr></thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td class="whitespace-nowrap">{{ $invoice->due_date->format('d/m/Y') }}</td>
                                <td class="text-stone-600">{{ $invoice->description }}</td>
                                <td><span class="{{ $invoice->statusBadge() }}">{{ $invoice->statusLabel() }}</span></td>
                                <td class="text-right font-semibold tabular-nums">{{ $invoice->amount()->format() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @can('platform.manage-tenants')
            @if ($operable)
                <div class="flex flex-wrap items-end gap-3 border-t border-stone-100 bg-stone-50/60 p-5 sm:px-6">
                    <div>
                        <label for="planId" class="label">Plano</label>
                        <div class="flex gap-2">
                            <select wire:model="planId" id="planId" class="input w-auto">
                                <option value="" disabled>Escolha</option>
                                @foreach ($plans as $plan)
                                    <option value="{{ $plan->id }}">{{ $plan->name }} · {{ $plan->price()->format() }}</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="setPlan" class="btn-secondary">Trocar</button>
                        </div>
                    </div>
                    <button type="button" wire:click="extendTrial" wire:confirm="Estender o teste grátis de {{ $tenant->name }} por 7 dias?" class="btn-secondary">+7 dias de teste</button>
                    @if ($tenant->subscription_status)
                        <button type="button" wire:click="makeCourtesy" wire:confirm="Tirar {{ $tenant->name }} da cobrança (cortesia)? Faturas em aberto são canceladas." class="btn-ghost">Cortesia (sem cobrança)</button>
                    @endif
                </div>
            @endif
        @endcan
    </section>

    {{-- Backups --}}
    <section class="card overflow-hidden">
        <div class="card-header">
            <div>
                <h2 class="section-title">Backups</h2>
                <p class="text-xs text-stone-500">Diário às 03:00. Ficam {{ config('platform.backups.keep_daily') }} diários, o de domingo das últimas {{ config('platform.backups.keep_weekly') }} semanas e os demais por {{ config('platform.backups.keep_other_days') }} dias.</p>
            </div>
            @can('platform.manage-tenants')
                @if ($operable)
                    <button type="button" wire:click="backupNow" wire:loading.attr="disabled" class="btn-secondary">
                        <x-icon name="download" class="size-4" />
                        <span wire:loading.remove wire:target="backupNow">Fazer backup agora</span>
                        <span wire:loading wire:target="backupNow">Fazendo backup...</span>
                    </button>
                @endif
            @endcan
        </div>
        <div class="overflow-x-auto">
            <table class="table table-cards">
                <thead><tr><th>Data</th><th>Tipo</th><th>Situação</th><th class="text-right">Tamanho</th><th>Por</th><th class="text-right">Ações</th></tr></thead>
                <tbody>
                    @forelse ($backups as $backup)
                        <tr wire:key="backup-{{ $backup->id }}">
                            <td class="whitespace-nowrap">{{ $backup->created_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                            <td><span @class(['badge-gray' => $backup->kind === 'daily', 'badge-blue' => $backup->kind === 'manual', 'badge-amber' => $backup->kind === 'pre_restore', 'badge-violet' => $backup->kind === 'final'])>{{ $backup->kindLabel() }}</span></td>
                            <td>
                                @if ($backup->status === 'done') <span class="badge-green">Concluído</span>
                                    @if ($backup->offsite_at)<span class="badge-blue ml-1" title="Cópia fora do servidor em {{ $backup->offsite_at->timezone($tz)->format('d/m H:i') }}">no bucket</span>@endif
                                @elseif ($backup->status === 'running') <span class="badge-amber">Em andamento</span>
                                @else <span class="badge-red" title="{{ $backup->error }}">Falhou</span> @endif
                            </td>
                            <td class="text-right whitespace-nowrap tabular-nums">{{ $backup->status === 'done' ? $backup->humanSize() : '—' }}</td>
                            <td class="text-xs text-stone-500">{{ $backup->created_by ?? 'agendado' }}</td>
                            <td class="text-right whitespace-nowrap">
                                @can('platform.manage-tenants')
                                    @if ($backup->status === 'done')
                                        <a href="{{ route('platform.backups.download', $backup) }}" class="btn-ghost btn-sm" title="Baixar .zip"><x-icon name="download" class="size-4" /> Baixar</a>
                                        @if ($operable)
                                            <button type="button" wire:click="restore({{ $backup->id }})"
                                                    wire:confirm="Restaurar {{ $tenant->name }} para {{ $backup->created_at->timezone($tz)->format('d/m/Y H:i') }}? O app fica em manutenção por alguns instantes e o estado atual vira um backup &quot;antes da restauração&quot;."
                                                    class="btn-ghost btn-sm text-amber-700 hover:bg-amber-50"><x-icon name="refresh" class="size-4" /> Restaurar</button>
                                        @endif
                                    @endif
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-ui.empty icon="download" title="Nenhum backup ainda" text="O primeiro backup diário roda às 03:00." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- Exclusão --}}
    @can('platform.manage-tenants')
        @if ($operable)
            <section class="card border-red-200">
                <div class="card-header border-red-100 bg-red-50/50"><h2 class="section-title text-red-800">Excluir estabelecimento</h2></div>
                <div class="space-y-3 p-5 sm:p-6">
                    <p class="text-sm text-stone-600">
                        O acesso é bloqueado na hora e o dono recebe um e-mail. Os dados são apagados de vez em {{ config('platform.deletion_grace_days') }} dias (com um backup final);
                        até lá dá para cancelar.
                    </p>
                    <div class="flex flex-wrap items-end gap-3">
                        <div class="min-w-64">
                            <label for="confirmSlug" class="label">Digite <span class="font-mono">{{ $tenant->slug }}</span> para confirmar</label>
                            <input wire:model="confirmSlug" id="confirmSlug" type="text" class="input" autocomplete="off">
                            @error('confirmSlug') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                        <button type="button" wire:click="scheduleDeletion" class="btn-danger"><x-icon name="trash" class="size-4" /> Agendar exclusão</button>
                    </div>
                </div>
            </section>
        @elseif ($tenant->status === TenantStatus::PendingDeletion)
            <section class="alert-warning items-center">
                <x-icon name="alert" class="size-5" />
                <span class="flex-1">Exclusão agendada para <strong>{{ $tenant->deletion_scheduled_at?->timezone($tz)->format('d/m/Y') }}</strong>. Até lá o acesso fica bloqueado.</span>
                <button type="button" wire:click="cancelDeletion" wire:confirm="Cancelar a exclusão de {{ $tenant->name }}?" class="btn-secondary btn-sm">Cancelar exclusão</button>
            </section>
        @endif
    @endcan

    <section class="card overflow-hidden">
        <div class="card-header"><h2 class="section-title">Eventos</h2></div>
        <div class="overflow-x-auto">
            <table class="table table-cards">
                <thead>
                    <tr><th>Quando</th><th>Evento</th><th>Quem</th><th>Detalhes</th></tr>
                </thead>
                <tbody>
                    @foreach ($events as $event)
                        <tr wire:key="event-{{ $event->id }}">
                            <td class="whitespace-nowrap text-stone-500">{{ $event->created_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                            <td class="font-medium">{{ \App\Platform\Models\PlatformAuditLog::LABELS[$event->type] ?? $event->type }}</td>
                            <td>{{ $event->actor ?? '—' }}</td>
                            <td class="max-w-md truncate text-xs text-stone-500">{{ $event->payload ? json_encode($event->payload, JSON_UNESCAPED_UNICODE) : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
