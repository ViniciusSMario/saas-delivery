/**
 * O menu fica onde a pessoa deixou. Trocar de tela (wire:navigate) refaz a página inteira,
 * e a lista nova nasceria no topo.
 *
 * Marque a lista com data-keep-scroll="nome" e o item da tela atual com aria-current="page": se a tela
 * foi aberta por outro caminho (busca, atalho, link), o item dela é trazido para a vista.
 */

const KEY = 'menu-scroll:';
const memory = {};
let placed = new WeakSet();

function recall(name) {
    try {
        return memory[name] ?? JSON.parse(sessionStorage.getItem(KEY + name));
    } catch {
        return null;
    }
}

function remember({ target }) {
    const name = target.dataset?.keepScroll;
    if (! name || ! target.isConnected) return;

    memory[name] = { top: target.scrollTop, left: target.scrollLeft };
    try {
        sessionStorage.setItem(KEY + name, JSON.stringify(memory[name]));
    } catch { /* navegador sem armazenamento: vale enquanto a aba não recarrega */ }
}

/** Traz o item da tela atual para o meio da lista, só se ele estiver escondido. */
function reveal(menu) {
    const current = menu.querySelector('[aria-current="page"]');
    if (! current) return;

    const box = menu.getBoundingClientRect();
    const item = current.getBoundingClientRect();

    if (item.top < box.top || item.bottom > box.bottom) {
        menu.scrollTop += item.top - box.top - (box.height - item.height) / 2;
    }
    if (item.left < box.left || item.right > box.right) {
        menu.scrollLeft += item.left - box.left - (box.width - item.width) / 2;
    }
}

function place() {
    document.querySelectorAll('[data-keep-scroll]').forEach((menu) => {
        if (placed.has(menu)) return;
        placed.add(menu);

        const last = recall(menu.dataset.keepScroll);
        if (last) {
            menu.scrollTop = last.top;
            menu.scrollLeft = last.left;
        }
        reveal(menu);
    });
}

document.addEventListener('scroll', remember, { capture: true, passive: true });

// A troca de tela substitui o <body>: aqui a posição volta antes de o navegador desenhar.
new MutationObserver(place).observe(document.documentElement, { childList: true });
document.addEventListener('livewire:navigated', place);
// Recolher ou abrir muda a altura da lista.
document.addEventListener('menu:resized', () => document.querySelectorAll('[data-keep-scroll]').forEach(reveal));
place();
