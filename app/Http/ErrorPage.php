<?php

namespace App\Http;

use App\Tenancy\Enums\TenantStatus;
use App\Tenancy\Middleware\IdentifyTenant;
use App\Tenancy\Models\Tenant;
use App\Tenancy\Resolvers\DomainResolver;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Texto e saída das páginas de erro (resources/views/errors): quem caiu nela precisa saber o
 * que houve e ter um botão que funcione, seja o cliente no cardápio, a equipe no painel ou
 * alguém no site.
 */
final class ErrorPage
{
    /** Mensagens que o Laravel escreve sozinho, em inglês: não vão para a tela. */
    private const FRAMEWORK_MESSAGES = ['', 'Forbidden', 'This action is unauthorized.', 'Invalid signature.'];

    private readonly int $status;

    private readonly ?Tenant $tenant;

    private function __construct(private readonly Request $request, private readonly ?Throwable $exception)
    {
        $this->status = match (true) {
            $exception === null => 503,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };
        $this->tenant = $this->findTenant();
    }

    /**
     * Sem $exception é a página de manutenção: o deploy monta uma só, antes, para todos os endereços.
     *
     * @return array{status: int, name: ?string, title: string, text: string, actions: list<array{0: string, 1: string}>}
     */
    public static function for(Request $request, ?Throwable $exception): array
    {
        $page = new self($request, $exception);
        [$title, $text, $actions] = $page->content();

        return ['status' => $page->status, 'name' => $page->tenant?->name, 'title' => $title, 'text' => $text, 'actions' => $actions];
    }

    /**
     * Para quem pediu JSON (sacola, cupom, avaliação): a tela mostra "message" para a pessoa.
     *
     * @return array{title: string, message: string}
     */
    public static function json(Request $request, Throwable $exception): array
    {
        $page = self::for($request, $exception);

        return ['title' => $page['title'], 'message' => match (true) {
            $page['status'] === 419 => 'Esta página ficou aberta tempo demais. Atualize e tente de novo.',
            $page['status'] === 429 => 'Muitas tentativas seguidas. Espere um minuto e tente de novo.',
            $page['status'] === 503 => $page['text'],
            $page['status'] >= 500 => 'Algo deu errado do nosso lado. Tente de novo em instantes.',
            default => $page['text'],
        }];
    }

    /** @return array{0: string, 1: string, 2: list<array{0: string, 1: string}>} título, texto e botões [texto, endereço] */
    private function content(): array
    {
        return match (true) {
            $this->status === 404 => $this->notFound(),
            $this->status === 403 => [
                'Você não tem acesso a esta tela',
                $this->ownMessage() ?? ($this->tenant ? 'Peça ao responsável pelo restaurante para liberar no seu perfil.' : 'Fale com quem administra a sua conta.'),
                [['Voltar ao início', '/']],
            ],
            $this->status === 419 => [
                'Esta página ficou aberta tempo demais',
                'Por segurança, ela precisa ser atualizada. Toque no botão e tente de novo.',
                [['Atualizar a página', $this->retryUrl()]],
            ],
            $this->status === 429 => [
                'Muitas tentativas seguidas',
                'Espere um minuto e tente de novo.',
                [['Tentar de novo', $this->retryUrl()]],
            ],
            $this->status === 503 => [
                'Voltamos já',
                'O sistema está em uma manutenção rápida. Tente de novo em alguns minutos.',
                [['Tentar de novo', $this->retryUrl()]],
            ],
            $this->status >= 500 => [
                'Algo deu errado do nosso lado',
                $this->isMenu()
                    ? 'Não foi nada que você fez. Tente de novo em instantes. Se você estava enviando um pedido, veja antes na aba Pedidos se ele já chegou.'
                    : 'Não foi nada que você fez. Tente de novo em instantes.',
                [['Tentar de novo', $this->retryUrl()], ...($this->isMenu() ? [['Ver meus pedidos', $this->menuUrl().'#pedidos']] : [])],
            ],
            default => ['Não deu para abrir esta página', 'Volte e tente de novo.', [['Voltar', $this->retryUrl()]]],
        };
    }

    private function notFound(): array
    {
        if (! $this->tenant) {
            return $this->isOurHost()
                ? ['Página não encontrada', 'O endereço pode ter mudado ou estar incompleto.', [['Ir para o início', '/']]]
                : ['Este endereço não está em uso', 'Confira se o link está escrito certo ou peça um novo ao restaurante.', []];
        }

        $path = $this->request->path();

        return match (true) {
            $this->isMenu() && preg_match('#/mesa/[^/]+#', $path) === 1 => [
                'Este QR code não vale mais',
                'O restaurante pode ter trocado o código desta mesa. Chame o garçom ou veja o cardápio.',
                [['Ver o cardápio', $this->menuUrl()]],
            ],
            $this->isMenu() && preg_match('#/pedido/[^/]+#', $path) === 1 => [
                'Pedido não encontrado',
                'Confira se o link está completo. Os pedidos feitos neste aparelho ficam na aba Pedidos do cardápio.',
                [['Ver meus pedidos', $this->menuUrl().'#pedidos'], ['Ver o cardápio', $this->menuUrl()]],
            ],
            $this->isMenu() => [
                'Página não encontrada',
                'O endereço pode ter mudado ou estar incompleto. O cardápio continua no ar.',
                [['Ver o cardápio', $this->menuUrl()]],
            ],
            default => [
                'Página não encontrada',
                'O endereço pode ter mudado ou estar incompleto.',
                [['Ver o cardápio', $this->menuUrl()], ['Entrar no painel', '/']],
            ],
        };
    }

    /** Texto escrito por nós no abort(403, '...'). */
    private function ownMessage(): ?string
    {
        $message = trim((string) $this->exception?->getMessage());

        return in_array($message, self::FRAMEWORK_MESSAGES, true) ? null : $message;
    }

    private function isMenu(): bool
    {
        return $this->request->is('cardapio', 'cardapio/*');
    }

    /** Site ou admin: endereços nossos, sem restaurante. */
    private function isOurHost(): bool
    {
        return in_array(mb_strtolower($this->request->getHost()), [...config('tenancy.central_domains'), config('tenancy.platform_domain')], true);
    }

    private function menuUrl(): string
    {
        return $this->isOurHost() && $this->tenant ? '/cardapio/'.$this->tenant->slug : '/cardapio';
    }

    /** A própria página; se o erro veio de um envio, a página de onde ele saiu. */
    private function retryUrl(): string
    {
        // Endereço vazio num link abre de novo a página em que a pessoa está.
        if (! $this->exception) {
            return '';
        }

        if ($this->request->isMethod('GET')) {
            return $this->request->getRequestUri();
        }

        $from = (string) $this->request->headers->get('referer');

        return parse_url($from, PHP_URL_HOST) === $this->request->getHost() ? $from : '/';
    }

    /** Só restaurante no ar: o botão "Ver o cardápio" não pode levar a outro erro. */
    private function findTenant(): ?Tenant
    {
        $tenant = tenant() ?? $this->request->attributes->get(IdentifyTenant::ATTRIBUTE);

        // Endereço que não existe nem passa pelos middlewares. No erro 500 o banco pode ser
        // justamente o problema: aí vale só o que já se sabe.
        if (! $tenant && $this->status < 500) {
            $tenant = rescue(fn () => app(DomainResolver::class)->resolve($this->request) ?? $this->tenantInPath(), null, false);
        }

        return $tenant instanceof Tenant && $tenant->status === TenantStatus::Active ? $tenant : null;
    }

    /** meusistema.com/cardapio/{slug}/... */
    private function tenantInPath(): ?Tenant
    {
        return $this->isOurHost() && preg_match('#^cardapio/([^/]+)#', $this->request->path(), $match)
            ? Tenant::query()->where('slug', mb_strtolower($match[1]))->first()
            : null;
    }
}
