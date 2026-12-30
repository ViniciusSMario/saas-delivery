/**
 * Impressão em bobina (80 ou 58 mm): estação da cozinha e botões "Imprimir".
 *
 * - O navegador só usa o papel certo se a página disser a largura E a altura em milímetros
 *   ("80mm auto" não é aceito e cai no A4). Por isso cada cupom é medido e impresso como uma
 *   folha do tamanho exato dele: sai em tamanho real, sem sobra, e a guilhotina corta no fim.
 * - Cada via é uma impressão separada, porque cada uma tem a sua altura.
 * - Só o cupom vai para o papel: o resto da página some durante a impressão (app.css).
 *
 * window.printTickets(html, aoImprimir) devolve uma promessa; aoImprimir(id) é chamado quando a
 * última via daquele cupom (data-job) saiu. Do servidor: evento "print-tickets" com { html }.
 */
const MM = 96 / 25.4; // pixels de CSS por milímetro
const GIVE_UP = 120_000; // navegador antigo que não avisa que a impressão terminou

let last = Promise.resolve();

function printPage() {
    return new Promise((resolve) => {
        const timer = setTimeout(resolve, GIVE_UP);
        window.addEventListener('afterprint', () => { clearTimeout(timer); resolve(); }, { once: true });
        window.print();
    });
}

async function run(html, onPrinted) {
    const paper = document.createElement('div');
    paper.id = 'ticket-paper';
    paper.setAttribute('aria-hidden', 'true');
    paper.innerHTML = html;

    const page = document.createElement('style');
    document.head.append(page);
    document.body.append(paper);
    document.documentElement.classList.add('printing-ticket');

    try {
        const tickets = [...paper.querySelectorAll('.ticket')];

        for (const [i, ticket] of tickets.entries()) {
            tickets.forEach((other) => { other.hidden = other !== ticket; });

            const box = ticket.getBoundingClientRect();
            const width = Math.round(box.width / MM);
            // Folha mais larga que alta seria impressa deitada. A folga evita uma 2ª folha em branco.
            const height = Math.max(Math.ceil(box.height / MM) + 1, width + 1);
            page.textContent = `@page { size: ${width}mm ${height}mm; margin: 0; }`;

            await printPage();

            const job = ticket.dataset.job;
            if (job && job !== tickets[i + 1]?.dataset.job) await onPrinted?.(Number(job));
        }
    } finally {
        document.documentElement.classList.remove('printing-ticket');
        page.remove();
        paper.remove();
    }
}

window.printTickets = (html, onPrinted) => {
    // Uma impressão por vez: a próxima espera a janela de impressão da anterior fechar.
    const mine = last.then(() => run(html, onPrinted));
    last = mine.catch(() => {});

    return mine;
};

window.addEventListener('print-tickets', (event) => window.printTickets(event.detail.html));
