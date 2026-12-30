/**
 * Recolher o menu lateral do painel (computador). A escolha vai num cookie, e não no
 * localStorage, para o servidor já desenhar o menu certo: sem pulo ao atualizar a página.
 * Recolhido, o nome do item (data-tip) aparece ao lado do ícone, no mouse e no teclado.
 */

const COOKIE = 'menu_recolhido';
const YEAR = 60 * 60 * 24 * 365;

let collapsed = null; // null = nesta aba ainda vale o que o servidor desenhou
let tip = null;

const sidebar = () => document.querySelector('[data-sidebar]');

function hideTip() {
    tip?.remove();
    tip = null;
}

function apply() {
    const menu = sidebar();
    if (! menu || collapsed === null) return;

    menu.toggleAttribute('data-collapsed', collapsed);

    const button = menu.querySelector('[data-menu-toggle]');
    const label = collapsed ? 'Abrir menu' : 'Recolher menu';
    button.setAttribute('aria-expanded', String(! collapsed));
    button.setAttribute('aria-label', label);
    button.dataset.tip = label;
}

document.addEventListener('click', (event) => {
    if (! event.target.closest?.('[data-menu-toggle]')) return;

    collapsed = ! sidebar().hasAttribute('data-collapsed');
    const secure = location.protocol === 'https:' ? '; secure' : '';
    document.cookie = `${COOKIE}=${collapsed ? 1 : ''}; path=/; max-age=${collapsed ? YEAR : 0}; samesite=lax${secure}`;
    apply();
    hideTip();
    document.dispatchEvent(new Event('menu:resized'));
});

// Voltar no navegador traz a página como estava antes de recolher ou abrir.
new MutationObserver(() => {
    hideTip();
    apply();
}).observe(document.documentElement, { childList: true });

function showTip(event) {
    const item = event.target.closest?.('[data-sidebar] [data-tip]');
    if (item === tip?.item) return;

    hideTip();
    // Aberto, os nomes já estão à vista; o do próprio botão de recolher aparece sempre.
    if (! item || ! matchMedia('(min-width: 64rem)').matches) return;
    if (! sidebar().hasAttribute('data-collapsed') && ! item.matches('[data-menu-toggle]')) return;
    if (event.type === 'focusin' && ! item.matches(':focus-visible')) return;

    const box = item.getBoundingClientRect();
    tip = document.createElement('span');
    tip.item = item;
    tip.className = 'pointer-events-none fixed z-[60] -translate-y-1/2 rounded-lg bg-ink px-2.5 py-1.5 text-xs font-bold whitespace-nowrap text-white print:hidden';
    tip.style.left = `${box.right + 10}px`;
    tip.style.top = `${box.top + box.height / 2}px`;
    tip.setAttribute('aria-hidden', 'true'); // o leitor de tela já lê o nome no próprio item
    tip.textContent = item.dataset.tip;
    document.body.appendChild(tip);
}

document.addEventListener('pointerover', (event) => event.pointerType !== 'touch' && showTip(event));
document.addEventListener('focusin', showTip);
document.addEventListener('focusout', hideTip);
document.addEventListener('scroll', hideTip, { capture: true, passive: true });
