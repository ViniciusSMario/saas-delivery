<?php

namespace App\Livewire\Platform;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformAuditLog;
use App\Support\Money;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Planos de assinatura na tela: preço, teste grátis, limites, recursos, vitrine e ordem.
 * Plano com assinantes não é apagado: desativar tira da vitrine e de novas assinaturas.
 */
#[Layout('components.layouts.platform')]
#[Title('Planos')]
class Plans extends Component
{
    use Toasts;

    public ?int $editingId = null;

    public bool $showForm = false;

    public string $name = '';

    public string $slug = '';

    public string $description = '';

    public string $price = '';

    public string $trialDays = '14';

    /** @var array<string, string> vazio = ilimitado */
    public array $limits = [];

    /** @var array<string, bool> */
    public array $features = [];

    public bool $isPublic = true;

    public bool $isActive = true;

    public string $sort = '0';

    public function create(): void
    {
        $this->authorize('platform.manage-tenants');
        $this->resetForm();
        $this->sort = (string) ((int) Plan::max('sort') + 1);
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorize('platform.manage-tenants');
        $plan = Plan::findOrFail($id);
        $this->resetErrorBag();
        $this->editingId = $plan->id;
        $this->name = $plan->name;
        $this->slug = (string) $plan->slug;
        $this->description = (string) $plan->description;
        $this->price = number_format($plan->price_cents / 100, 2, ',', '.');
        $this->trialDays = (string) $plan->trial_days;
        $this->limits = collect(Plan::LIMIT_LABELS)->mapWithKeys(fn ($l, $key) => [$key => $plan->limit($key) === null ? '' : (string) $plan->limit($key)])->all();
        $this->features = collect(Plan::FEATURE_LABELS)->mapWithKeys(fn ($l, $key) => [$key => $plan->hasFeature($key)])->all();
        $this->isPublic = $plan->is_public;
        $this->isActive = $plan->is_active;
        $this->sort = (string) $plan->sort;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorize('platform.manage-tenants');

        if (! $this->editingId) {
            $this->slug = Str::slug($this->slug ?: $this->name);
        }

        $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/', Rule::unique('central.plans', 'slug')->ignore($this->editingId)],
            'description' => ['nullable', 'string', 'max:300'],
            'price' => ['required', fn ($attr, $value, $fail) => Money::isValid($value) ? null : $fail('Preço inválido (ex.: 99,90).')],
            'trialDays' => ['required', 'integer', 'min:0', 'max:90'],
            'limits.*' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'sort' => ['required', 'integer', 'min:0', 'max:999'],
        ], [], ['name' => 'nome', 'slug' => 'identificador', 'price' => 'preço', 'trialDays' => 'dias de teste', 'limits.*' => 'limite', 'sort' => 'ordem']);

        $data = [
            'name' => trim($this->name),
            'slug' => $this->slug,
            'description' => trim($this->description) ?: null,
            'price_cents' => Money::parse($this->price)->cents,
            'trial_days' => (int) $this->trialDays,
            'limits' => collect(Plan::LIMIT_LABELS)->mapWithKeys(fn ($l, $key) => [$key => filled($this->limits[$key] ?? null) ? (int) $this->limits[$key] : null])->all(),
            'features' => collect(Plan::FEATURE_LABELS)->mapWithKeys(fn ($l, $key) => [$key => (bool) ($this->features[$key] ?? false)])->all(),
            'is_public' => $this->isPublic,
            'is_active' => $this->isActive,
            'sort' => (int) $this->sort,
        ];

        $plan = $this->editingId ? Plan::findOrFail($this->editingId) : new Plan;
        $before = $plan->exists ? $plan->only(array_keys($data)) : null;
        $plan->fill($data)->save();

        $changes = $before === null ? $data : collect($data)->filter(fn ($value, $key) => $before[$key] != $value)
            ->map(fn ($value, $key) => ['antes' => $before[$key], 'depois' => $value])->all();

        if ($before === null || $changes) {
            PlatformAuditLog::record($before === null ? 'plan.created' : 'plan.updated', $plan->name, $changes);
        }

        $this->resetForm();
        $this->toast("Plano {$plan->name} salvo.");
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'showForm', 'name', 'slug', 'description', 'price', 'isPublic', 'isActive', 'sort');
        $this->trialDays = '14';
        $this->limits = array_fill_keys(array_keys(Plan::LIMIT_LABELS), '');
        $this->features = array_fill_keys(array_keys(Plan::FEATURE_LABELS), true);
        $this->resetErrorBag();
    }

    public function mount(): void
    {
        $this->resetForm();
    }

    public function render()
    {
        return view('livewire.platform.plans', [
            'plans' => Plan::query()
                ->withCount(['tenants as subscribers_count' => fn ($q) => $q->whereNotNull('subscription_status')->whereNot('subscription_status', 'canceled')])
                ->orderBy('sort')->orderBy('price_cents')->get(),
        ]);
    }
}
