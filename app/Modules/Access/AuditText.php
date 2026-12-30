<?php

namespace App\Modules\Access;

use App\Modules\Access\Models\AuditLog;
use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Cash\Models\CashSession;
use App\Modules\Customers\Models\Customer;
use App\Modules\Finance\Models\FinancialEntry;
use App\Modules\Fiscal\Models\FiscalProfile;
use App\Modules\Menu\MenuHours;
use App\Modules\Menu\Models\Addon;
use App\Modules\Menu\Models\Category;
use App\Modules\Menu\Models\Product;
use App\Modules\Menu\PromoPrice;
use App\Modules\Stock\Models\StockItem;
use App\Modules\Tables\Models\Command;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Str;

/**
 * Detalhes da auditoria em português. O registro guarda o nome da coluna e o valor cru
 * ("price_cents": 3990); quem lê a tela é o dono, que precisa de "Preço: R$ 39,90".
 */
final class AuditText
{
    /** Campo gravado => nome na tela. O que não está aqui aparece com o próprio nome, sem "_". */
    private const FIELDS = [
        // Textos gravados sem acento
        'descricao' => 'Descrição', 'preco' => 'Preço', 'numero' => 'Pedido', 'opcoes' => 'Opções', 'diferenca' => 'Diferença',
        'taxa_servico' => 'Taxa de serviço', 'permissoes' => 'Permissões', 'dominio' => 'Endereço', 'ja_concluido' => 'Já estava concluído',
        'fundo' => 'Fundo de troco', 'via_suporte' => 'Pelo suporte', 'equipe' => 'Pessoa do suporte', 'whatsapp' => 'WhatsApp',
        'taxa_de_entrega' => 'Taxa de entrega', 'precos_por_tamanho' => 'Preços por tamanho', 'para' => 'Para',
        'modo' => 'Pedido pelo celular', 'created' => 'Novos', 'updated' => 'Atualizados', 'same' => 'Sem mudança', 'skipped' => 'Ignorados',
        // Colunas
        'name' => 'Nome', 'description' => 'Descrição', 'email' => 'E-mail', 'phone' => 'Telefone', 'notes' => 'Observações',
        'code' => 'Código', 'position' => 'Ordem', 'price_cents' => 'Preço', 'is_active' => 'Ativo', 'is_available' => 'Disponível',
        'is_featured' => 'Destaque', 'menu_hours' => 'Horário de venda', 'promo' => 'Preço promocional', 'category_id' => 'Categoria', 'print_station_id' => 'Setor de impressão', 'unit_id' => 'Unidade',
        'fiscal_profile_id' => 'Grupo fiscal', 'max_flavors' => 'Sabores por item', 'flavor_price_rule' => 'Preço com sabores diferentes',
        'min_quantity' => 'Estoque mínimo', 'trade_name' => 'Nome do restaurante', 'legal_name' => 'Razão social', 'document' => 'CNPJ',
        'zip_code' => 'CEP', 'street' => 'Rua', 'number' => 'Número', 'complement' => 'Complemento', 'district' => 'Bairro', 'city' => 'Cidade',
        'state' => 'UF', 'logo_path' => 'Logo', 'cover_path' => 'Foto de capa', 'amount_cents' => 'Valor', 'due_date' => 'Vencimento',
        'paid_on' => 'Pago em', 'kind' => 'Tipo', 'recurrence' => 'Repetição', 'counterparty' => 'Fornecedor ou cliente',
        'financial_category_id' => 'Categoria', 'financial_account_id' => 'Conta', 'tax_regime' => 'Regime tributário',
        'state_registration' => 'Inscrição estadual', 'city_code' => 'Código do município', 'ncm' => 'NCM', 'cest' => 'CEST', 'origin' => 'Origem',
        'cfop' => 'CFOP', 'icms_code' => 'Situação do ICMS', 'icms_rate' => 'Alíquota do ICMS (%)', 'icms_reduction' => 'Redução da base (%)',
        'pis_cofins_cst' => 'PIS e COFINS', 'ibs_cbs_class' => 'IBS e CBS',
        // Configurações
        'welcome_message' => 'Mensagem de boas-vindas', 'timezone' => 'Fuso horário', 'accepts_online_orders' => 'Pedidos online',
        'accepts_scheduled_orders' => 'Pedidos agendados', 'schedule_days' => 'Agendar com até (dias)',
        'accepts_delivery' => 'Entrega', 'accepts_pickup' => 'Retirada', 'service_fee_enabled' => 'Taxa de serviço',
        'service_fee_percent' => 'Taxa de serviço (%)', 'stock_auto_sold_out' => 'Esgotar pelo estoque', 'track_courier_cash' => 'Controle do dinheiro com entregadores',
        'order_waiting_alert_minutes' => 'Aviso de pedido sem aceite (min)', 'eta_delivery_minutes' => 'Tempo de entrega (min)',
        'eta_pickup_minutes' => 'Tempo para retirada (min)', 'min_order_cents' => 'Pedido mínimo', 'delivery_fee_cents' => 'Taxa de entrega',
        'pix_key_type' => 'Tipo da chave Pix', 'pix_key' => 'Chave Pix', 'pix_holder' => 'Titular do Pix', 'pix_whatsapp' => 'WhatsApp dos comprovantes',
        // Importação do cardápio
        'products_created' => 'Produtos criados', 'products_updated' => 'Produtos atualizados', 'categories_created' => 'Categorias criadas',
    ];

    /** Valores gravados em código. */
    private const VALUES = [
        'kind' => ['payable' => 'a pagar', 'receivable' => 'a receber'],
        'recurrence' => ['monthly' => 'todo mês', 'none' => 'não'],
        'flavor_price_rule' => ['average' => 'a média dos sabores', 'highest' => 'o sabor mais caro'],
        'tax_regime' => ['1' => 'Simples Nacional', '2' => 'Simples Nacional, acima do sublimite', '3' => 'Regime normal', '4' => 'MEI'],
        'pix_key_type' => ['phone' => 'celular', 'cpf' => 'CPF', 'cnpj' => 'CNPJ', 'email' => 'e-mail', 'random' => 'aleatória'],
        'modo' => ['off' => 'desligado', 'open' => 'só com a mesa aberta', 'any' => 'sempre'],
        'timezone' => ['America/Sao_Paulo' => 'Brasília', 'America/Manaus' => 'Amazonas, Rondônia, Roraima, MT e MS', 'America/Rio_Branco' => 'Acre', 'America/Noronha' => 'Fernando de Noronha'],
    ];

    /** Colunas de controle, sem interesse para quem lê. */
    private const HIDDEN = ['updated_at', 'last_order_at', 'anonymized_at'];

    /** @return list<array{0: string, 1: string}> [campo, texto] */
    public static function lines(AuditLog $log): array
    {
        $lines = [];

        foreach ($log->changes ?? [] as $field => $change) {
            if (! in_array($field, self::HIDDEN, true)) {
                $lines[] = [self::field((string) $field), self::change((string) $field, $change)];
            }
        }

        return $lines;
    }

    /**
     * Nome do que foi alterado, para os registros que só guardam o número ("Alterou produto" de
     * qual produto?). Uma consulta por tipo.
     *
     * @param  iterable<AuditLog>  $logs
     * @return array<int, string> id do registro => nome
     */
    public static function subjects(iterable $logs): array
    {
        $names = [];

        foreach (collect($logs)->whereNotNull('subject_id')->groupBy('subject_type') as $type => $group) {
            $found = self::names((string) $type, $group->pluck('subject_id')->unique()->all());

            foreach ($group as $log) {
                $name = $found[$log->subject_id] ?? null;

                // Sem repetir quem fez ("Marina entrou · Marina") nem o que já está nos detalhes.
                $self = $type === 'User' && $log->subject_id === $log->user_id;

                if ($name && ! $self && ! in_array($name, array_filter((array) $log->changes, 'is_string'), true)) {
                    $names[$log->id] = $name;
                }
            }
        }

        return $names;
    }

    /** @return array<int, string> */
    private static function names(string $type, array $ids): array
    {
        return match ($type) {
            'Product' => Product::withTrashed()->whereKey($ids)->pluck('name', 'id')->all(),
            'Category' => Category::whereKey($ids)->pluck('name', 'id')->all(),
            'Addon' => Addon::whereKey($ids)->pluck('name', 'id')->all(),
            'Customer' => Customer::withTrashed()->whereKey($ids)->pluck('name', 'id')->filter()->all(),
            'StockItem' => StockItem::whereKey($ids)->pluck('name', 'id')->all(),
            'FinancialEntry' => FinancialEntry::whereKey($ids)->pluck('description', 'id')->all(),
            'FiscalProfile' => FiscalProfile::whereKey($ids)->pluck('name', 'id')->all(),
            'User' => User::whereKey($ids)->pluck('name', 'id')->all(),
            'Role' => Role::whereKey($ids)->pluck('name', 'id')->all(),
            'Command' => Command::with('diningTable')->findMany($ids)->mapWithKeys(fn (Command $c) => [$c->id => $c->displayName()])->all(),
            'CashSession' => CashSession::with('register')->findMany($ids)->mapWithKeys(fn (CashSession $s) => [$s->id => (string) $s->register?->name])->filter()->all(),
            default => [],
        };
    }

    private static function field(string $field): string
    {
        return self::FIELDS[$field] ?? Str::ucfirst(str_replace(['pagamento: ', '_'], ['Pagamento em ', ' '], $field));
    }

    private static function change(string $field, mixed $change): string
    {
        if (! is_array($change) || ! array_key_exists('para', $change)) {
            return self::value($field, $change);
        }

        ['de' => $from, 'para' => $to] = $change + ['de' => null];

        // Número de outro cadastro ou nome de arquivo: não diz nada a quem lê.
        if (preg_match('/_(id|path)$/', $field)) {
            return $to === null ? 'removido' : ($from === null ? 'definido' : 'trocado');
        }

        if ($field === 'permissoes') {
            return implode('; ', array_filter([
                ($added = array_diff((array) $to, (array) $from)) ? 'liberou '.self::value($field, array_values($added)) : null,
                ($removed = array_diff((array) $from, (array) $to)) ? 'tirou '.self::value($field, array_values($removed)) : null,
            ]));
        }

        return self::value($field, $from).' → '.self::value($field, $to);
    }

    private static function value(string $field, mixed $value): string
    {
        if ($field === 'menu_hours') {
            return MenuHours::fromArray(is_string($value) ? json_decode($value, true) : $value)?->label() ?? 'sempre';
        }

        if ($field === 'promo') {
            return PromoPrice::fromArray(is_string($value) ? json_decode($value, true) : $value)?->label() ?? 'sem promoção';
        }

        if (is_array($value)) {
            return $value === [] ? 'nenhum' : implode(', ', array_map(fn ($v) => self::value($field, $v), $value));
        }

        return match (true) {
            $value === null || $value === '' => 'vazio',
            is_bool($value) || preg_match('/^(is|accepts|track)_|_enabled$|^stock_auto/', $field) === 1 => $value ? 'sim' : 'não',
            isset(self::VALUES[$field][(string) $value]) => self::VALUES[$field][(string) $value],
            $field === 'permissoes' => Str::lcfirst(Permission::tryFrom((string) $value)?->label() ?? (string) $value),
            str_ends_with($field, '_cents') => Money::cents((int) $value)->format(),
            str_ends_with($field, '_quantity') => Quantity::format((string) $value),
            in_array($field, ['phone', 'pix_whatsapp'], true) => Customer::formatPhone((string) $value),
            in_array($field, ['icms_rate', 'icms_reduction'], true) => str_replace('.', ',', (string) $value),
            $field === 'foto_removida' => 'sim',
            preg_match('/^(\d{4})-(\d{2})-(\d{2})( 00:00:00)?$/', (string) $value, $date) === 1 => "{$date[3]}/{$date[2]}/{$date[1]}",
            default => (string) $value,
        };
    }
}
