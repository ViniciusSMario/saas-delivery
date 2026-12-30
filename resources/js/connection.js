/**
 * Sessão vencida, queda de internet e servidor fora do ar: ninguém recomeça do zero.
 *
 * - Página aberta há muito tempo (erro 419): o servidor não fez nada, só recusou o código de
 *   segurança. Buscamos um código novo e o mesmo envio sai de novo, sem a pessoa perceber. Vale
 *   para a sacola, o cupom, a avaliação e as telas do painel (o Livewire também usa fetch).
 * - Formulário comum (cadastro, chamar o garçom): renova o código antes de sair da página e, sem
 *   internet, nem sai: o que foi digitado fica.
 * - Painel: em vez da janela em inglês do Livewire, um aviso com o que fazer. O que estava na tela
 *   continua, porque o Livewire guarda no navegador o que não conseguiu enviar.
 */

const RENEW_AFTER = 60 * 60 * 1000; // a sessão dura 2 horas (SESSION_LIFETIME)
const nativeFetch = window.fetch.bind(window);

let freshAt = Date.now();
let renewing = null;

/** Código de segurança novo. Vem da própria página: quem precisar entrar de novo volta para ela depois. */
function renewToken() {
    renewing ??= nativeFetch(location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store' })
        .then((response) => response.text())
        .then((html) => {
            const token = new DOMParser().parseFromString(html, 'text/html').querySelector('meta[name="csrf-token"]')?.content;
            if (! token) return false;

            document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
            document.querySelectorAll('input[name="_token"]').forEach((input) => { input.value = token; });
            freshAt = Date.now();

            return token;
        })
        .catch(() => false)
        .finally(() => { renewing = null; });

    return renewing;
}

/** O mesmo envio com o código novo, esteja ele no cabeçalho, no formulário ou no JSON. */
function withToken(options, token) {
    const headers = new Headers(options.headers || {});
    if (headers.has('X-CSRF-TOKEN')) headers.set('X-CSRF-TOKEN', token);

    let { body } = options;
    if (body instanceof FormData && body.has('_token')) {
        body.set('_token', token);
    } else if (typeof body === 'string' && body.includes('"_token"')) {
        body = JSON.stringify({ ...JSON.parse(body), _token: token });
    }

    return { ...options, headers, body };
}

window.fetch = async (input, options = {}) => {
    const response = await nativeFetch(input, options);
    if (response.status !== 419 || input instanceof Request) return response;

    const token = await renewToken();

    return token ? nativeFetch(input, withToken(options, token)) : response;
};

// Formulário comum: por último, depois de quem trata o envio por conta própria (Alpine, Livewire).
window.addEventListener('submit', async (event) => {
    const form = event.target;
    if (event.defaultPrevented || form.method.toLowerCase() !== 'post' || ! form.elements._token) return;

    if (navigator.onLine === false) {
        event.preventDefault();
        window.toast?.('Você está sem internet. Nada se perdeu: tente de novo quando a conexão voltar.', { tone: 'error' });
        return;
    }

    if (Date.now() - freshAt < RENEW_AFTER) return;

    event.preventDefault();
    await renewToken();
    if (event.submitter?.name) {
        const chosen = Object.assign(document.createElement('input'), { type: 'hidden', name: event.submitter.name, value: event.submitter.value });
        form.append(chosen);
    }
    HTMLFormElement.prototype.submit.call(form);
});

// Quem mexeu na tela agora há pouco espera uma resposta; a atualização automática falha calada e tenta de novo sozinha.
let touchedAt = 0;
['pointerdown', 'keydown', 'change', 'submit'].forEach((type) => {
    document.addEventListener(type, () => { touchedAt = Date.now(); }, { capture: true, passive: true });
});

const KEPT = 'O que está na tela continua aqui.';

/** O que dizer quando o envio do painel falha; null = detalhe técnico, que só existe no ambiente de desenvolvimento. */
function explain(status, content) {
    if (status === 419) return `Sua sessão venceu e não deu para renovar. ${KEPT} Atualize a página para continuar.`;
    if (content === null) return `Sem conexão: isto não foi salvo. ${KEPT} Tente de novo quando a internet voltar.`;

    const page = new DOMParser().parseFromString(content, 'text/html').querySelector('[data-error-page]');
    if (page) {
        const text = `${page.querySelector('h1').textContent}. ${page.querySelector('p').textContent}`;
        return status >= 500 ? `${text} ${KEPT}` : text;
    }

    return [502, 503, 504].includes(status) || ! content ? `O sistema não respondeu. ${KEPT} Tente de novo em instantes.` : null;
}

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ fail }) => {
        const asked = Date.now() - touchedAt < 3000;

        fail(({ status, content, preventDefault }) => {
            const message = explain(status, content);
            if (! message) return;

            preventDefault();
            if (asked) window.toast?.(message, { tone: 'error', duration: 9000, ...(status === 419 ? { action: { label: 'Atualizar', run: () => location.reload() } } : {}) });
        });
    });
});
