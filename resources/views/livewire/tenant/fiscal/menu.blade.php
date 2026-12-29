<div class="space-y-6">
    <x-ui.page-header title="Grupos fiscais no cardápio" subtitle="Escolha o grupo de cada categoria. Produto diferente dos outros pode ter um grupo só dele." />
    @include('livewire.tenant.fiscal.tabs', ['current' => 'fiscal.menu'])

    @if ($profiles->isEmpty())
        <x-ui.empty icon="shield" title="Crie os grupos fiscais primeiro" text="Depois é só escolher aqui qual grupo vale para cada categoria.">
            <a href="{{ route('fiscal.profiles') }}" class="btn-primary" wire:navigate><x-icon name="plus" class="size-4" /> Criar grupos</a>
        </x-ui.empty>
    @else
        <section class="card">
            <div class="card-header flex-wrap gap-2">
                <h2 class="section-title">Categorias</h2>
                <div class="flex flex-wrap items-center gap-4 text-sm">
                    <span @class(['font-medium', 'text-amber-700' => $pending, 'text-emerald-700' => ! $pending])>{{ $pending === 0 ? 'Todos os produtos ativos têm grupo' : ($pending === 1 ? '1 produto sem grupo' : "{$pending} produtos sem grupo") }}</span>
                    <label class="flex items-center gap-2"><input type="checkbox" wire:model.live="onlyPending" class="checkbox"> Só o que falta</label>
                </div>
            </div>
            <ul class="divide-y divide-stone-100">
                @forelse ($categories as $category)
                    <li wire:key="cat-{{ $category->id }}" class="px-5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium text-stone-900">{{ $category->name }}
                                    @unless ($category->is_active)<span class="badge-gray ml-1">inativa</span>@endunless
                                    @if ($category->pending_count)<span class="badge-amber ml-1">{{ $category->pending_count }} sem grupo</span>@endif
                                </p>
                                <p class="text-xs text-stone-500">
                                    {{ $category->active_count === 1 ? '1 produto ativo' : $category->active_count.' produtos ativos' }}{{ $category->own_count ? ', '.$category->own_count.' com grupo próprio' : '' }}
                                    @if ($category->active_count)
                                        · <button type="button" wire:click="toggleCategory({{ $category->id }})" class="btn-link text-xs" aria-expanded="{{ $openCategoryId === $category->id ? 'true' : 'false' }}">{{ $openCategoryId === $category->id ? 'Esconder produtos' : 'Ver produtos' }}</button>
                                    @endif
                                </p>
                            </div>
                            <select wire:change="assignCategory({{ $category->id }}, $event.target.value)" class="input w-full sm:w-72" aria-label="Grupo fiscal de {{ $category->name }}">
                                <option value="">Sem grupo</option>
                                @foreach ($profiles as $id => $name)
                                    <option value="{{ $id }}" @selected($category->fiscal_profile_id === $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if ($openCategoryId === $category->id)
                            <ul class="mt-3 divide-y divide-stone-100 rounded-xl border border-stone-200 bg-stone-50/50">
                                @foreach ($products as $product)
                                    <li wire:key="prod-{{ $product->id }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5 text-sm">
                                        <span class="min-w-0">{{ $product->name }}</span>
                                        <select wire:change="assignProduct({{ $product->id }}, $event.target.value)" class="input w-full sm:w-72" aria-label="Grupo fiscal de {{ $product->name }}">
                                            <option value="">Segue a categoria ({{ $category->fiscalProfile?->name ?? 'sem grupo' }})</option>
                                            @foreach ($profiles as $id => $name)
                                                <option value="{{ $id }}" @selected($product->fiscal_profile_id === $id)>{{ $name }}</option>
                                            @endforeach
                                        </select>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @empty
                    <li class="px-5 py-8 text-center text-sm text-stone-500">{{ $onlyPending ? 'Nada pendente nas categorias.' : 'O cardápio ainda não tem categorias.' }}</li>
                @endforelse
            </ul>
        </section>

        @if ($addonGroups->isNotEmpty())
            <section class="card">
                <div class="card-header"><h2 class="section-title">Adicionais</h2></div>
                <p class="hint px-5 pt-3">Borda, molho e ponto da carne entram no preço do prato e seguem o grupo dele. Escolha um grupo só quando o adicional é outro produto, como uma bebida.</p>
                <ul class="divide-y divide-stone-100">
                    @foreach ($addonGroups as $group)
                        <li wire:key="addon-{{ $group->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                            <span class="font-medium text-stone-900">{{ $group->name }}</span>
                            <select wire:change="assignAddonGroup({{ $group->id }}, $event.target.value)" class="input w-full sm:w-72" aria-label="Grupo fiscal de {{ $group->name }}">
                                <option value="">Segue o produto</option>
                                @foreach ($profiles as $id => $name)
                                    <option value="{{ $id }}" @selected($group->fiscal_profile_id === $id)>{{ $name }}</option>
                                @endforeach
                            </select>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <p class="text-sm text-stone-500">Os combos não precisam de grupo: na nota, o valor é dividido entre os produtos que fazem parte deles.</p>
    @endif
</div>
