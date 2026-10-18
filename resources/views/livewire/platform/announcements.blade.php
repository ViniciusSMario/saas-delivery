@php
    use App\Platform\Models\Announcement;

    $tz = 'America/Sao_Paulo';
    $states = ['live' => ['No ar', 'badge-green'], 'scheduled' => ['Agendado', 'badge-blue'], 'ended' => ['Encerrado', 'badge-gray']];
@endphp
<div class="space-y-6">
    <x-ui.page-header title="Avisos" subtitle="Uma faixa no topo do painel dos estabelecimentos: manutenção, instabilidade ou novidade.">
        @unless ($showForm)
            <button type="button" wire:click="create" class="btn-primary"><x-icon name="plus" class="size-4" /> Novo aviso</button>
        @endunless
    </x-ui.page-header>

    @if ($showForm)
        <form wire:submit="save" class="card card-body space-y-5">
            <h2 class="section-title">{{ $editingId ? 'Editar aviso' : 'Novo aviso' }}</h2>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="a-title" class="label">Título</label>
                    <input wire:model.live.debounce.300ms="title" id="a-title" type="text" class="input" maxlength="120" placeholder="Manutenção programada no domingo, das 2h às 3h">
                    @error('title') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="a-body" class="label">Texto (opcional)</label>
                    <textarea wire:model.live.debounce.300ms="body" id="a-body" rows="2" class="input" maxlength="600" placeholder="O cardápio online fica fora do ar por alguns minutos. Pedidos do balcão e das mesas funcionam normalmente."></textarea>
                    @error('body') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="a-tone" class="label">Tipo</label>
                    <select wire:model.live="tone" id="a-tone" class="input">
                        @foreach (Announcement::TONES as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="a-audience" class="label">Quem vê</label>
                    <select wire:model="audience" id="a-audience" class="input">
                        @foreach (Announcement::AUDIENCES as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <p class="label">Planos <span class="font-normal text-stone-500">(nenhum marcado = todos, inclusive cortesia)</span></p>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($plans as $plan)
                            <label class="flex items-center gap-2 rounded-xl border border-stone-200 px-3 py-1.5 text-sm">
                                <input wire:model="planIds" type="checkbox" value="{{ $plan->id }}" class="checkbox"> {{ $plan->name }}
                            </label>
                        @endforeach
                    </div>
                </div>
                <div>
                    <label for="a-link" class="label">Link (opcional)</label>
                    <input wire:model.live.debounce.300ms="linkUrl" id="a-link" type="url" class="input" placeholder="https://...">
                    @error('linkUrl') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="a-link-label" class="label">Texto do botão</label>
                    <input wire:model.live.debounce.300ms="linkLabel" id="a-link-label" type="text" class="input" maxlength="40" placeholder="Saiba mais">
                </div>
                <div>
                    <label for="a-start" class="label">Começa em</label>
                    <input wire:model="startsAt" id="a-start" type="datetime-local" class="input">
                    <p class="hint">Vazio: agora.</p>
                    @error('startsAt') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="a-end" class="label">Termina em</label>
                    <input wire:model="endsAt" id="a-end" type="datetime-local" class="input">
                    <p class="hint">Vazio: até encerrar à mão.</p>
                    @error('endsAt') <p class="field-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="flex items-start gap-2 text-sm">
                <input wire:model="dismissible" type="checkbox" class="checkbox mt-0.5">
                <span><span class="font-medium">Pode fechar ("Entendi")</span><span class="block text-xs text-stone-500">Desmarcado, o aviso fica até terminar (para manutenção em andamento).</span></span>
            </label>

            <div>
                <p class="label">Como aparece no painel</p>
                @include('partials.announcement-banner', ['announcement' => $preview, 'dismiss' => null])
            </div>

            <div class="flex justify-end gap-2">
                <button type="button" wire:click="cancel" class="btn-secondary">Cancelar</button>
                <button type="submit" class="btn-primary"><x-icon name="check" class="size-4" /> Salvar aviso</button>
            </div>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="table table-cards">
            <thead><tr><th>Aviso</th><th>Quem vê</th><th>Período</th><th class="text-right">Fecharam</th><th>Situação</th><th class="text-right">Ações</th></tr></thead>
            <tbody>
                @forelse ($announcements as $a)
                    @php
                        [$stateLabel, $stateBadge] = $states[$a->state()];
                    @endphp
                    <tr wire:key="a-{{ $a->id }}">
                        <td>
                            <p class="font-semibold text-stone-900">{{ $a->title }}</p>
                            <p class="text-xs text-stone-500">{{ Announcement::TONES[$a->tone] ?? $a->tone }} · por {{ $a->created_by ?? '—' }}</p>
                        </td>
                        <td class="text-sm text-stone-600">
                            {{ $a->audience === 'owners' ? 'Donos' : 'Todos' }}
                            @if ($a->plan_ids)<span class="block text-xs">{{ $plans->whereIn('id', $a->plan_ids)->pluck('name')->implode(', ') }}</span>@endif
                        </td>
                        <td class="text-xs whitespace-nowrap text-stone-600">
                            {{ $a->starts_at?->timezone($tz)->format('d/m H:i') ?? 'desde a criação' }}<br>
                            até {{ $a->ends_at?->timezone($tz)->format('d/m H:i') ?? 'encerrar' }}
                        </td>
                        <td class="text-right tabular-nums">{{ $a->dismissible ? $a->dismissals_count : '—' }}</td>
                        <td><span class="{{ $stateBadge }}">{{ $stateLabel }}</span></td>
                        <td class="text-right whitespace-nowrap">
                            <button type="button" wire:click="edit({{ $a->id }})" class="btn-link">Editar</button>
                            @if ($a->state() !== 'ended')
                                <button type="button" wire:click="end({{ $a->id }})" wire:confirm="Encerrar o aviso agora? Ele sai dos painéis." data-confirm-button="Encerrar" class="btn-link ml-3 text-amber-700">Encerrar</button>
                            @endif
                            <button type="button" wire:click="delete({{ $a->id }})" wire:confirm="Excluir o aviso {{ $a->title }}?" class="btn-link ml-3 text-red-700">Excluir</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">
                        <x-ui.empty icon="bell" title="Nenhum aviso ainda" text="Use para avisar de manutenção, instabilidade ou novidade. Aparece no topo do painel de cada estabelecimento.">
                            <button type="button" wire:click="create" class="btn-primary"><x-icon name="plus" class="size-4" /> Novo aviso</button>
                        </x-ui.empty>
                    </td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
