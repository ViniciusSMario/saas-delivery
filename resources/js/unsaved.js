/**
 * "Sair sem salvar?": formulário com data-guard que mudou e ainda não foi salvo.
 *
 * - Outro menu, busca rápida ou o voltar do navegador: abre o nosso modal.
 * - Fechar a aba, atualizar ou sair do sistema: o aviso é o do próprio navegador (o único
 *   que ele permite nessa hora).
 * - Salvou, ou o próprio sistema mudou de tela (excluir, por exemplo): não pergunta nada.
 */

import { confirmDialog } from './dialogs';

let form = null; // formulário com mudança por salvar
let here = null; // esta tela no histórico, para refazer se o "voltar" for desistido
let changes = 0;

function isBound(el) {
    return el.getAttributeNames?.().some((name) => name.startsWith('wire:model') || name.startsWith('x-model'));
}

function touched(event) {
    // A foto reduzida (photos.js) repete o evento; o resto só conta se foi a pessoa que mexeu.
    if (! event.isTrusted && event.target.type !== 'file') return;

    const guarded = event.target.closest?.('form[data-guard]');
    // data-changes-form: botão que preenche um campo pela pessoa.
    if (! guarded || ! (event.type === 'click' ? event.target.closest('[data-changes-form]') : isBound(event.target))) return;

    form = guarded;
    here ??= { state: window.history.state, url: location.href };
    changes++;
}

function forget() {
    form = null;
    here = null;
}

/** Erro à vista: há mensagens que ficam na página escondidas (x-show), como a da foto. */
function hasErrors(el) {
    return [...el.querySelectorAll('.field-error')].some((error) => error.offsetParent && error.textContent.trim());
}

function isDirty() {
    return Boolean(form?.isConnected);
}

document.addEventListener('input', touched, true);
document.addEventListener('change', touched, true);
document.addEventListener('click', touched, true);

document.addEventListener('livewire:init', () => {
    // Quem mandou sair foi o servidor (salvou, excluiu): roda antes de o Livewire trocar de tela.
    window.Livewire.hook('effects', (component, effects) => {
        if (effects.redirect) forget();
    });

    // Salvou e ficou na mesma tela: sem erro nos campos, não há mais nada por salvar.
    window.Livewire.hook('commit', ({ component, commit, succeed }) => {
        const saving = form;
        const method = saving?.getAttribute('wire:submit')?.match(/^\w+/)?.[0];
        if (! method || ! component.el.contains(saving) || ! commit.calls.some((call) => call.method === method)) return;

        const sent = changes;
        succeed(() => setTimeout(() => {
            if (form === saving && changes === sent && ! hasErrors(saving)) forget();
        }));
    });
});

document.addEventListener('livewire:navigate', (event) => {
    if (! isDirty()) return;

    event.preventDefault();
    const { url, history: goingBack } = event.detail;
    // O navegador já trocou o endereço: põe esta tela de volta enquanto a pessoa decide.
    if (goingBack) window.history.pushState(here.state, '', here.url);

    confirmDialog({
        title: 'Sair sem salvar?',
        text: 'O que você mudou nesta tela será perdido.',
        confirm: 'Sair sem salvar',
        cancel: 'Continuar aqui',
        tone: 'danger',
    }).then((leave) => {
        if (! leave) return;
        forget();
        goingBack ? window.history.back() : window.Livewire.navigate(String(url));
    });
});

document.addEventListener('livewire:navigated', forget);

window.addEventListener('beforeunload', (event) => {
    if (! isDirty()) return;
    event.preventDefault();
    event.returnValue = '';
});
