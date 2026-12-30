<?php

namespace App\Livewire\Tenant\Establishment;

use App\Modules\Access\Audit;
use App\Modules\Cash\CourierCash;
use App\Modules\Customers\Models\Customer;
use App\Modules\Establishment\Models\Establishment;
use App\Modules\Establishment\Models\Setting;
use App\Modules\Orders\Enums\PixKeyType;
use App\Modules\Orders\Models\PaymentMethod;
use App\Modules\Orders\OrderEta;
use App\Modules\Orders\OrderSchedule;
use App\Modules\Orders\PixAccount;
use App\Modules\Push\StaffAlerts;
use App\Support\QrCode;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Configurações')]
class EditSettings extends Component
{
    public string $welcome_message = '';

    public string $timezone = 'America/Sao_Paulo';

    public bool $accepts_online_orders = true;

    /** O cliente marca dia e hora, mesmo com o restaurante fechado. */
    public bool $accepts_scheduled_orders = false;

    public int $schedule_days = OrderSchedule::DAYS_DEFAULT;

    public bool $accepts_delivery = true;

    public bool $accepts_pickup = true;

    public bool $service_fee_enabled = true;

    public int $service_fee_percent = 10;

    public bool $stock_auto_sold_out = false;

    /** Mostra no caixa o dinheiro que está com cada entregador. */
    public bool $track_courier_cash = true;

    /** Minutos sem aceite até avisar a gerência no celular (0 = não avisa). */
    public int $order_waiting_alert_minutes = StaffAlerts::WAITING_MINUTES_DEFAULT;

    /** Previsão mostrada ao cliente (0 = não mostrar). */
    public int $eta_delivery_minutes = OrderEta::DELIVERY_DEFAULT;

    public int $eta_pickup_minutes = OrderEta::PICKUP_DEFAULT;

    /** @var array<int, bool> id da forma de pagamento => ativa */
    public array $paymentMethods = [];

    /** Pix no pedido online: sem chave, continua sendo pago na entrega ou na retirada. */
    public string $pix_key_type = PixKeyType::Phone->value;

    public string $pix_key = '';

    public string $pix_holder = '';

    public string $pix_whatsapp = '';

    /** Valores em reais na tela; gravados em centavos. */
    public string $min_order = '0,00';

    public string $delivery_fee = '0,00';

    public const TIMEZONES = [
        'America/Sao_Paulo' => 'Brasília (Sudeste, Sul, Nordeste, GO, DF)',
        'America/Manaus' => 'Amazonas, Rondônia, Roraima, MT, MS',
        'America/Rio_Branco' => 'Acre',
        'America/Noronha' => 'Fernando de Noronha',
    ];

    public function mount(): void
    {
        $this->welcome_message = (string) Setting::read('welcome_message', '');
        $this->timezone = (string) Setting::read('timezone', 'America/Sao_Paulo');
        $this->accepts_online_orders = (bool) Setting::read('accepts_online_orders', true);
        $this->accepts_scheduled_orders = OrderSchedule::switchedOn();
        $this->schedule_days = OrderSchedule::maxDays();
        $this->accepts_delivery = (bool) Setting::read('accepts_delivery', true);
        $this->paymentMethods = PaymentMethod::orderBy('position')->pluck('is_active', 'id')->map(fn ($v) => (bool) $v)->all();
        $this->accepts_pickup = (bool) Setting::read('accepts_pickup', true);
        $this->service_fee_enabled = (bool) Setting::read('service_fee_enabled', true);
        $this->service_fee_percent = (int) Setting::read('service_fee_percent', 10);
        $this->stock_auto_sold_out = (bool) Setting::read('stock_auto_sold_out', false);
        $this->track_courier_cash = CourierCash::enabled();
        $this->order_waiting_alert_minutes = StaffAlerts::waitingMinutes();
        $this->eta_delivery_minutes = (int) Setting::read(OrderEta::DELIVERY_SETTING, OrderEta::DELIVERY_DEFAULT);
        $this->eta_pickup_minutes = (int) Setting::read(OrderEta::PICKUP_SETTING, OrderEta::PICKUP_DEFAULT);
        $this->min_order = $this->toMoney((int) Setting::read('min_order_cents', 0));
        $this->delivery_fee = $this->toMoney((int) Setting::read('delivery_fee_cents', 0));

        $pix = PixAccount::current();
        $this->pix_key_type = ($pix?->type ?? PixKeyType::Phone)->value;
        $this->pix_key = $pix ? $pix->type->format($pix->key) : '';
        $this->pix_holder = (string) Setting::read(PixAccount::HOLDER, '');
        // Sugestão: o telefone do restaurante, se der para usar no WhatsApp.
        $phone = Setting::read(PixAccount::WHATSAPP) ?: Establishment::current()->phone;
        $this->pix_whatsapp = Customer::isValidPhone($phone) ? Customer::formatPhone($phone) : '';
    }

    protected function rules(): array
    {
        return [
            'welcome_message' => ['required', 'string', 'max:160'],
            'timezone' => ['required', 'in:'.implode(',', array_keys(self::TIMEZONES))],
            'accepts_online_orders' => ['boolean'],
            'accepts_scheduled_orders' => ['boolean'],
            'schedule_days' => ['required', 'integer', Rule::in(array_keys(OrderSchedule::DAYS))],
            'accepts_delivery' => ['boolean'],
            'paymentMethods' => ['array', fn ($a, $v, $fail) => in_array(true, (array) $v, true) ? null : $fail('Deixe pelo menos uma forma de pagamento ativa.')],
            'pix_key_type' => ['required', Rule::enum(PixKeyType::class)],
            'pix_key' => ['nullable', 'string', 'max:100', function ($a, $v, $fail) {
                $type = PixKeyType::tryFrom($this->pix_key_type);
                $type && $type->normalize($v) === null && $fail("Isto não parece uma chave do tipo {$type->label()}. Exemplo: {$type->example()}.");
            }],
            'pix_holder' => ['nullable', 'required_with:pix_key', 'string', 'max:60'],
            'pix_whatsapp' => ['nullable', 'required_with:pix_key', 'string', 'max:20', fn ($a, $v, $fail) => trim($this->pix_key) === '' || Customer::isValidPhone($v) ? null : $fail('Telefone inválido. Use DDD + número.')],
            'accepts_pickup' => ['boolean'],
            'service_fee_enabled' => ['boolean'],
            'service_fee_percent' => ['required', 'integer', 'min:0', 'max:30'],
            'stock_auto_sold_out' => ['boolean'],
            'track_courier_cash' => ['boolean'],
            'order_waiting_alert_minutes' => ['required', 'integer', 'min:0', 'max:60'],
            'eta_delivery_minutes' => ['required', 'integer', 'min:0', 'max:300'],
            'eta_pickup_minutes' => ['required', 'integer', 'min:0', 'max:300'],
            'min_order' => ['required', 'regex:/^\d{1,6}([,.]\d{1,2})?$/'],
            'delivery_fee' => ['required', 'regex:/^\d{1,6}([,.]\d{1,2})?$/'],
        ];
    }

    protected function messages(): array
    {
        return [
            'pix_holder.required_with' => 'Informe o nome do titular: o cliente confere antes de pagar.',
            'pix_whatsapp.required_with' => 'Informe o WhatsApp que recebe os comprovantes.',
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'welcome_message' => 'mensagem de boas-vindas',
            'timezone' => 'fuso horário',
            'min_order' => 'pedido mínimo',
            'delivery_fee' => 'taxa de entrega',
            'order_waiting_alert_minutes' => 'minutos sem aceite',
            'eta_delivery_minutes' => 'tempo de entrega',
            'eta_pickup_minutes' => 'tempo de retirada',
            'pix_key_type' => 'tipo da chave',
            'pix_key' => 'chave Pix',
            'pix_holder' => 'nome do titular',
            'pix_whatsapp' => 'WhatsApp dos comprovantes',
        ];
    }

    public function save(): void
    {
        $this->authorize('settings.manage');
        $this->validate();

        $values = [
            'welcome_message' => $this->welcome_message,
            'timezone' => $this->timezone,
            'accepts_online_orders' => $this->accepts_online_orders,
            'accepts_delivery' => $this->accepts_delivery,
            'accepts_pickup' => $this->accepts_pickup,
            'service_fee_enabled' => $this->service_fee_enabled,
            'service_fee_percent' => $this->service_fee_percent,
            'stock_auto_sold_out' => $this->stock_auto_sold_out,
            StaffAlerts::WAITING_MINUTES_SETTING => $this->order_waiting_alert_minutes,
            OrderEta::DELIVERY_SETTING => $this->eta_delivery_minutes,
            OrderEta::PICKUP_SETTING => $this->eta_pickup_minutes,
            'min_order_cents' => $this->toCents($this->min_order),
            'delivery_fee_cents' => $this->toCents($this->delivery_fee),
        ];

        // Quem nunca cadastrou uma chave não ganha linhas vazias na auditoria.
        if (trim($this->pix_key) !== '' || Setting::read(PixAccount::KEY)) {
            $type = PixKeyType::from($this->pix_key_type);
            $values += [
                PixAccount::TYPE => $type->value,
                PixAccount::KEY => (string) $type->normalize($this->pix_key),
                PixAccount::HOLDER => trim($this->pix_holder),
                PixAccount::WHATSAPP => Customer::normalizePhone($this->pix_whatsapp),
            ];
        }

        // Quem nunca mexeu nisso não ganha linha na auditoria.
        if ($this->accepts_scheduled_orders !== OrderSchedule::switchedOn()) {
            $values[OrderSchedule::SETTING] = $this->accepts_scheduled_orders;
        }

        if ($this->schedule_days !== OrderSchedule::maxDays()) {
            $values[OrderSchedule::DAYS_SETTING] = $this->schedule_days;
        }

        // Quem nunca mexeu nisso não ganha linha na auditoria; ao religar, começa do zero.
        if ($this->track_courier_cash !== CourierCash::enabled()) {
            $values[CourierCash::SETTING] = $this->track_courier_cash;
            $this->track_courier_cash && CourierCash::startFresh();
        }

        $changes = [];

        foreach ($values as $key => $value) {
            $old = Setting::read($key);

            if ($old !== $value) {
                Setting::write($key, $value);
                $changes[$key] = ['de' => $old, 'para' => $value];
            }
        }

        foreach (PaymentMethod::all() as $method) {
            $active = (bool) ($this->paymentMethods[$method->id] ?? false);

            if ($method->is_active !== $active) {
                $method->update(['is_active' => $active]);
                $changes['pagamento: '.$method->name] = $active ? 'ativado' : 'desativado';
            }
        }

        if ($changes !== []) {
            Audit::record('settings.updated', null, $changes);
        }

        session()->flash('status', 'Configurações salvas.');
        $this->redirectRoute('settings.edit', navigate: true);
    }

    private function toCents(string $value): int
    {
        return (int) round(((float) str_replace(',', '.', $value)) * 100);
    }

    private function toMoney(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }

    public function render()
    {
        return view('livewire.tenant.establishment.edit-settings', [
            'timezones' => self::TIMEZONES,
            'methods' => PaymentMethod::orderBy('position')->get(),
            'pixTypes' => PixKeyType::cases(),
            'pixType' => PixKeyType::tryFrom($this->pix_key_type) ?? PixKeyType::Phone,
            // Só da chave já salva: é a que o cliente recebe.
            'pixQr' => ($pix = PixAccount::current()) ? QrCode::svg($pix->code(), 200) : null,
        ]);
    }
}
