/*
 * Site do sistema: pedido de brincadeira, conta da comissão e barra de ação no celular.
 * Nada aqui fala com o servidor.
 */

const money = (cents) => (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function demo(root) {
    const $ = (selector) => root.querySelector(selector);
    const buttons = [...root.querySelectorAll('[data-item]')];
    const cart = new Map();
    const mascot = $('.tomate');
    const calm = mascot.src;

    // Cada passo: o que a cozinha lê, o botão que ela aperta e até onde o cliente já vê.
    const steps = {
        aceitar: { say: 'Chegou pedido novo.', button: 'Aceitar pedido', next: 'preparar' },
        preparar: { say: 'O cliente já viu que a cozinha aceitou.', button: 'Marcar pronto e enviar', next: 'sair' },
        sair: { say: 'O cliente acompanha sozinho.' },
    };

    const total = () => [...cart.values()].reduce((sum, { cents, quantity }) => sum + cents * quantity, 0);

    function count() {
        buttons.forEach((button) => {
            const quantity = cart.get(button.dataset.item)?.quantity ?? 0;
            button.querySelector('[data-qtd]').textContent = quantity || '';
            button.classList.toggle('tem', quantity > 0);
        });
        $('[data-soma]').textContent = `R$ ${money(total())}`;
        $('[data-enviar]').disabled = cart.size === 0;
    }

    function go(step) {
        const { say, button } = steps[step];
        const reached = Object.keys(steps).indexOf(step);
        root.dataset.passo = step;
        $('[data-fala]').textContent = say;
        $('[data-avancar]').hidden = !button;
        $('[data-avancar]').textContent = button ?? '';
        $('[data-fim]').hidden = Boolean(button);
        root.querySelectorAll('[data-etapa]').forEach((item, i) => item.classList.toggle('feito', i <= reached));
        mascot.src = button ? calm : mascot.dataset.feliz;
        mascot.classList.toggle('pula-alto', !button);
    }

    function show(ordering) {
        $('[data-quando="pedir"]').hidden = !ordering;
        $('[data-quando="acompanhar"]').hidden = ordering;
        $('[data-vazia]').hidden = !ordering;
        $('[data-via]').hidden = ordering;
    }

    buttons.forEach((button) => button.addEventListener('click', () => {
        const { item, cents } = button.dataset;
        const quantity = (cart.get(item)?.quantity ?? 0) % 9 + 1;
        cart.set(item, { cents: Number(cents), quantity });
        count();
    }));

    $('[data-enviar]').addEventListener('click', () => {
        $('[data-itens]').replaceChildren(...[...cart].map(([name, { quantity }]) => {
            const line = document.createElement('li');
            const number = document.createElement('b');
            number.textContent = quantity;
            line.append(number, ` ${name}`);

            return line;
        }));
        $('[data-total]').textContent = money(total());
        show(false);
        go('aceitar');
        // No celular a cozinha fica abaixo do telefone: leva o olho até a comanda.
        if (matchMedia('(max-width: 899px)').matches) {
            root.querySelector('.cozinha').scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
        $('[data-avancar]').focus({ preventScroll: true });
    });

    $('[data-avancar]').addEventListener('click', () => {
        go(steps[root.dataset.passo].next);
        // No fim o botão some: o foco do teclado vai para a frase, não se perde.
        if ($('[data-avancar]').hidden) $('[data-fala]').focus({ preventScroll: true });
    });

    $('[data-de-novo]').addEventListener('click', () => {
        cart.clear();
        count();
        show(true);
        root.dataset.passo = 'pedir';
        $('[data-fala]').textContent = 'Escolha algo no cardápio e envie o pedido.';
        $('[data-fim]').hidden = true;
        mascot.src = calm;
        mascot.classList.remove('pula-alto');
        buttons[0].focus();
    });

    count();
}

function calculator(root) {
    const $ = (selector) => root.querySelector(selector);
    const plans = JSON.parse(root.dataset.planos);
    const field = (name) => Number(root.querySelector(`[name="${name}"]`).value);

    function update() {
        const orders = field('pedidos');
        const sales = orders * field('medio') * 100;
        const fee = Math.round(sales * field('taxa') / 100);
        // O plano mais barato que aguenta esse movimento.
        const plan = plans.filter((p) => p.orders === null || p.orders >= orders).sort((a, b) => a.cents - b.cents)[0] ?? plans.at(-1);
        const keeps = fee - plan.cents;

        $('[data-de="pedidos"]').textContent = orders.toLocaleString('pt-BR');
        $('[data-de="medio"]').textContent = `R$ ${field('medio')}`;
        $('[data-de="taxa"]').textContent = `${field('taxa')}%`;
        $('[data-vendas]').textContent = money(sales);
        $('[data-comissao]').textContent = `-${money(fee)}`;
        $('[data-plano]').textContent = plan.name;
        $('[data-mensal]').textContent = money(plan.cents);
        $('[data-rotulo]').textContent = keeps >= 0 ? 'Fica com você' : 'Ainda faltam';
        $('[data-fica]').textContent = `R$ ${money(Math.abs(keeps))}`;
    }

    root.addEventListener('input', update);
    update();
}

function actionBar(bar) {
    const seen = new Map();
    const watcher = new IntersectionObserver((entries) => {
        entries.forEach((entry) => seen.set(entry.target, entry.isIntersecting));
        bar.hidden = [...seen.values()].some(Boolean);
    });
    // Some enquanto o topo, o pedido de brincadeira ou a última chamada já mostram o botão.
    document.querySelectorAll('.hero, .palco, .rodape').forEach((element) => watcher.observe(element));
}

document.querySelectorAll('[data-demo]').forEach(demo);
document.querySelectorAll('[data-conta]').forEach(calculator);
document.querySelectorAll('[data-barra]').forEach(actionBar);
