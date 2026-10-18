<?php

namespace App\Livewire\Platform;

use App\Livewire\Tenant\Concerns\Toasts;
use App\Platform\Models\Announcement;
use App\Platform\Models\Plan;
use App\Platform\Models\PlatformAuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Avisos para os estabelecimentos: faixa no topo do painel deles, com período e público. */
#[Layout('components.layouts.platform')]
#[Title('Avisos')]
class Announcements extends Component
{
    use Toasts;

    public const TZ = 'America/Sao_Paulo';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $title = '';

    public string $body = '';

    public string $tone = 'info';

    public string $audience = 'all';

    /** @var list<string> */
    public array $planIds = [];

    public string $linkUrl = '';

    public string $linkLabel = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public bool $dismissible = true;

    public function boot(): void
    {
        $this->authorize('platform.manage-tenants');
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $a = Announcement::findOrFail($id);
        $this->resetForm();
        $this->editingId = $a->id;
        $this->title = $a->title;
        $this->body = (string) $a->body;
        $this->tone = $a->tone;
        $this->audience = $a->audience;
        $this->planIds = array_map('strval', $a->plan_ids ?? []);
        $this->linkUrl = (string) $a->link_url;
        $this->linkLabel = (string) $a->link_label;
        $this->startsAt = $a->starts_at?->timezone(self::TZ)->format('Y-m-d\TH:i') ?? '';
        $this->endsAt = $a->ends_at?->timezone(self::TZ)->format('Y-m-d\TH:i') ?? '';
        $this->dismissible = $a->dismissible;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $this->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['nullable', 'string', 'max:600'],
            'tone' => ['required', Rule::in(array_keys(Announcement::TONES))],
            'audience' => ['required', Rule::in(array_keys(Announcement::AUDIENCES))],
            'planIds.*' => ['integer', Rule::exists('central.plans', 'id')],
            'linkUrl' => ['nullable', 'url:https,http', 'max:255'],
            'linkLabel' => ['nullable', 'string', 'max:40'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
        ], ['endsAt.after' => 'O fim precisa ser depois do início.'], ['title' => 'título', 'body' => 'texto', 'linkUrl' => 'link', 'linkLabel' => 'texto do botão', 'startsAt' => 'início', 'endsAt' => 'fim']);

        $data = [
            'title' => trim($this->title),
            'body' => trim($this->body) ?: null,
            'tone' => $this->tone,
            'audience' => $this->audience,
            'plan_ids' => $this->planIds ? array_map('intval', $this->planIds) : null,
            'link_url' => trim($this->linkUrl) ?: null,
            'link_label' => trim($this->linkLabel) ?: null,
            'starts_at' => $this->startsAt ? CarbonImmutable::parse($this->startsAt, self::TZ)->utc() : null,
            'ends_at' => $this->endsAt ? CarbonImmutable::parse($this->endsAt, self::TZ)->utc() : null,
            'dismissible' => $this->dismissible,
        ];

        $announcement = $this->editingId ? Announcement::findOrFail($this->editingId) : new Announcement(['created_by' => auth('platform')->user()->email]);
        $creating = ! $announcement->exists;
        $announcement->fill($data)->save();
        PlatformAuditLog::record($creating ? 'announcement.created' : 'announcement.updated', $announcement->title, ['público' => Announcement::AUDIENCES[$announcement->audience]]);

        $this->resetForm();
        $this->toast($announcement->state() === 'scheduled' ? 'Aviso agendado.' : 'Aviso no ar nos painéis dos estabelecimentos.');
    }

    public function end(int $id): void
    {
        $a = Announcement::findOrFail($id);
        $a->update(['ends_at' => now()]);
        PlatformAuditLog::record('announcement.ended', $a->title);
        $this->toast('Aviso encerrado: saiu dos painéis.', 'info');
    }

    public function delete(int $id): void
    {
        $a = Announcement::findOrFail($id);
        $a->delete();
        PlatformAuditLog::record('announcement.deleted', $a->title);
        $this->toast('Aviso excluído.', 'info');
    }

    private function resetForm(): void
    {
        $this->reset('showForm', 'editingId', 'title', 'body', 'tone', 'audience', 'planIds', 'linkUrl', 'linkLabel', 'startsAt', 'endsAt', 'dismissible');
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.platform.announcements', [
            'announcements' => Announcement::query()->withCount('dismissals')->latest()->get(),
            'plans' => Plan::query()->orderBy('sort')->orderBy('price_cents')->get(['id', 'name']),
            'preview' => (object) ['title' => $this->title ?: 'Título do aviso', 'body' => $this->body, 'tone' => $this->tone, 'link_url' => $this->linkUrl, 'link_label' => $this->linkLabel],
        ]);
    }
}
