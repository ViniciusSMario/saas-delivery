{{--
    Estado do app do cardápio público (Alpine, que vem junto com o script do Livewire).
    Carrinho e "meus pedidos" ficam no localStorage do navegador, separados por estabelecimento.
    Os preços aqui são só para exibição: o servidor recalcula tudo ao receber o pedido.
--}}
<script>
    document.addEventListener('alpine:init', () => {
        const tenant = '{{ tenant()->getKey() }}';
        const read = (key, fallback) => { try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch (e) { return fallback; } };
        const write = (key, value) => { try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) {} };

        // Cupom escolhido no cardápio ("Usar", "Pedir de novo"): o checkout aplica sozinho.
        window.saveCoupon = (code) => { try { localStorage.setItem('cupom:' + tenant, code); } catch (e) {} };

        // "Pedir de novo": itens do pedido (conferidos no servidor) vão para o carrinho e abre o checkout.
        window.reorder = async (orderUrl, checkoutUrl, coupon = null) => {
            const cart = Alpine.store('cart');
            try {
                const response = await fetch(orderUrl + '/repetir', { headers: { Accept: 'application/json' } });
                if (! response.ok) throw new Error('falhou');
                const { lines, skipped } = await response.json();
                if (! lines.length) {
                    cart.notify('Os itens desse pedido não estão disponíveis agora.');
                    return;
                }
                cart.addMany(lines);
                if (coupon) window.saveCoupon(coupon);
                try {
                    sessionStorage.setItem('reorder-note:' + tenant, skipped.length ? 'Fora do cardápio agora (não entraram): ' + skipped.join(', ') + '.' : '');
                } catch (e) {}
                location.href = checkoutUrl;
            } catch (e) {
                cart.notify(navigator.onLine === false ? 'Você está sem internet. Tente de novo quando ela voltar.' : 'Não deu para repetir o pedido agora. Tente de novo.');
            }
        };

        window.money = (cents) => 'R$ ' + (cents / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        // Mesmo item no carrinho: tamanho e sabores só entram na conta quando existem (carrinho antigo continua valendo).
        window.lineSignature = (item) => [
            item.type, item.id, item.addons.map((a) => a.id).sort().join('.'), item.notes || '',
            ...(item.size_id || item.flavors?.length ? [item.size_id || '', [...(item.flavors || [])].sort().join('.')] : []),
        ].join('|');
        window.normalize = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

        let sentForm = null; // formulário do último envio

        Alpine.store('cart', {
            // A mesa (QR code) tem o carrinho dela: não mistura com o pedido de entrega/retirada.
            key: 'cart:' + tenant + (window.cartScope ? ':' + window.cartScope : ''),
            items: [],
            toast: '',
            pulse: false,
            sending: null,
            send: { state: '' }, // tela de envio: '', sending, done ou failed
            changes: {}, // por item: quanto a unidade custava antes de o cardápio mudar
            problems: {}, // por item: por que não dá para vender agora
            init() {
                this.items = read(this.key, []);

                // Link com cupom (ex.: mensagem de "sentimos sua falta"): guarda o código e avisa.
                const params = new URLSearchParams(location.search);
                const linked = (params.get('cupom') || '').toUpperCase().replace(/[^A-Z0-9-]/g, '');
                if (linked) {
                    window.saveCoupon(linked);
                    params.delete('cupom');
                    history.replaceState(null, '', location.pathname + (params.toString() ? '?' + params : '') + location.hash);
                    setTimeout(() => this.notify('Cupom ' + linked + ' guardado: ele entra no fechamento do pedido'), 400);
                }
            },
            save() {
                write(this.key, this.items);
            },
            add(item) {
                const sig = lineSignature(item);
                const found = this.items.find((i) => i.sig === sig);
                if (found) {
                    found.quantity = Math.min(99, found.quantity + item.quantity);
                } else {
                    this.items.push({ ...item, sig });
                }
                this.save();
                this.notify(item.name + (window.cartScope ? ' no pedido' : ' na sacola'));
                navigator.vibrate?.(15);
                // A barra do carrinho "pula" para mostrar onde o item foi parar.
                this.pulse = true;
                clearTimeout(this.pulseTimer);
                this.pulseTimer = setTimeout(() => { this.pulse = false; }, 350);
            },
            // Vários itens de uma vez ("Pedir de novo"), somando aos que já estão no carrinho.
            addMany(lines) {
                for (const item of lines) {
                    const sig = lineSignature(item);
                    const found = this.items.find((i) => i.sig === sig);
                    if (found) found.quantity = Math.min(99, found.quantity + item.quantity);
                    else this.items.push({ ...item, sig });
                }
                this.save();
            },
            // Quantas unidades do produto (ou combo) já estão no carrinho, somando as variações.
            qty(id, type = 'product') {
                return this.items.filter((i) => i.type === type && i.id === id).reduce((sum, i) => sum + i.quantity, 0);
            },
            notify(message) {
                this.toast = message;
                clearTimeout(this.timer);
                this.timer = setTimeout(() => { this.toast = ''; }, Math.max(1800, message.length * 70));
            },
            setQuantity(index, quantity) {
                if (quantity <= 0) {
                    this.items.splice(index, 1);
                } else {
                    this.items[index].quantity = Math.min(99, quantity);
                }
                this.save();
            },
            clear() {
                this.items = [];
                this.sending = null;
                try { localStorage.removeItem('envio:' + this.key); } catch (e) {}
                this.save();
            },
            // Rascunho do formulário: incluir mais um item, atualizar a página ou fechar o app não apaga o que
            // foi digitado. Vale por 6 horas e some com o pedido. O CPF fica fora: só fica no aparelho se a
            // pessoa marcar.
            get draftKey() {
                return 'rascunho:' + this.key;
            },
            saveDraft(form) {
                const values = Object.fromEntries([...new FormData(form)].filter(([name, value]) =>
                    typeof value === 'string' && ! ['_token', 'cart', 'request_key', 'seen_subtotal', 'seen_fee', 'scheduled_for', 'coupon', 'cpf'].includes(name)));
                write(this.draftKey, { at: Date.now(), values });
            },
            // Preenche os campos de texto e lista; devolve tudo, para a página cuidar das opções.
            fillDraft(form) {
                const saved = read(this.draftKey, null);
                if (! saved || Date.now() - saved.at > 6 * 60 * 60 * 1000) return {};
                Object.entries(saved.values).forEach(([name, value]) => {
                    const el = form.elements[name];
                    if (el && 'value' in el && ! (el instanceof RadioNodeList) && el.type !== 'radio') el.value = value;
                });
                return saved.values;
            },
            forgetDraft() {
                try { localStorage.removeItem(this.draftKey); } catch (e) {}
            },
            // Envio do pedido. A tela de envio (partials/send-splash) cobre tudo até a resposta e mostra se deu
            // certo ou qual foi o problema. Devolve a resposta da recusa, para a página se atualizar.
            async submit(event) {
                event.preventDefault();
                if (this.send.state) return null;
                sentForm = event.target;
                sentForm.elements.cart.value = this.payload();
                sentForm.elements.request_key.value = this.requestKey();
                sentForm.elements.seen_subtotal.value = this.subtotal;
                const body = new FormData(sentForm);

                if (navigator.onLine === false) {
                    this.splash({ state: 'failed', title: 'Você está sem internet', messages: ['O pedido não foi enviado. Quando a conexão voltar, tente de novo.'], retry: true });
                    return null;
                }

                this.splash({ state: 'sending' });
                // Resposta rápida demais: a tela só piscaria.
                const [result] = await Promise.all([this.post(sentForm.action, body), new Promise((done) => setTimeout(done, 900))]);

                if (result.url) {
                    this.splash({ state: 'done', number: result.number, url: result.url, repeated: result.repeated, pix: result.pix });
                    navigator.vibrate?.([20, 60, 40]);
                    setTimeout(() => {
                        this.clear();
                        this.forgetDraft();
                        location.assign(result.url);
                    }, 2000);
                    return null;
                }

                const keys = Object.keys(result.errors || {});
                this.splash({
                    state: 'failed', title: result.title || 'O pedido não foi enviado', retry: result.retry, reload: result.reload,
                    messages: result.messages || [...new Set(Object.values(result.errors).flat())], field: keys[0] || '',
                });
                if (keys.some((key) => key.startsWith('lines')) && this.checkUrl) this.check(this.checkUrl);
                return result;
            },
            // Resposta do servidor ou, sem ela, o que dizer. Tentar de novo é seguro: o código do envio não
            // deixa o pedido entrar duas vezes.
            async post(url, body) {
                const unsure = (message) => ({ title: 'Não deu para confirmar o envio', messages: [message + ' Se o pedido já tiver entrado, ele não se repete.'], retry: true });
                const stop = new AbortController();
                const timer = setTimeout(() => stop.abort(), 25000);
                try {
                    const response = await fetch(url, { method: 'POST', headers: { Accept: 'application/json' }, body, signal: stop.signal });
                    const data = await response.json().catch(() => ({}));
                    if ((response.ok && data.url) || (response.status === 422 && data.errors)) return data;
                    // O código de segurança venceu e não deu para renovar sozinho (resources/js/connection.js).
                    if (response.status === 419) return { messages: ['Esta página ficou aberta por muito tempo. Atualize e envie de novo.'], reload: true };
                    if (response.status === 429) return { messages: ['Foram muitos envios seguidos. Espere um minuto e tente de novo.'], retry: true };
                    // QR code trocado, restaurante fora do ar: repetir não adianta.
                    if ([403, 404].includes(response.status)) return { title: data.title, messages: [data.message || 'Os pedidos por aqui estão indisponíveis agora. Fale com o restaurante.'] };
                    return unsure('O sistema não respondeu como devia. Tente de novo em instantes.');
                } catch (e) {
                    return unsure('A resposta não chegou. Confira a internet e tente de novo.');
                } finally {
                    clearTimeout(timer);
                }
            },
            splash(send) {
                this.send = { state: '', title: '', messages: [], number: null, url: '', repeated: false, pix: false, retry: false, reload: false, field: '', ...send };
                const open = this.send.state !== '';
                document.body.classList.toggle('overflow-hidden', open);
                document.querySelectorAll('header, main').forEach((el) => { el.inert = open; });
                if (open) setTimeout(() => document.querySelector('.send-splash [data-focus]:not([hidden])')?.focus(), 50);
            },
            // Fecha o aviso do problema e leva ao campo que precisa de atenção.
            dismiss() {
                if (this.send.reload) return location.reload();
                const field = this.send.field;
                this.splash({});
                if (field.startsWith('lines')) return window.scrollTo({ top: 0, behavior: 'smooth' });
                const name = field.replace(/^customer\./, '').replace(/^address\.(\w+)$/, 'address[$1]');
                const el = name ? sentForm.querySelector(`[name='${name}']:not([type=hidden]), [data-field='${name}']`) : null;
                el?.scrollIntoView({ block: 'center' });
                el?.focus({ preventScroll: true });
            },
            retry() {
                this.splash({});
                sentForm.querySelector('[type=submit]').click();
            },
            // Código deste envio. Se a resposta se perder (internet caiu) e a pessoa enviar de novo, o
            // servidor reconhece o código e mostra o pedido que já entrou. Some quando o carrinho é
            // esvaziado ou o pedido é confirmado; depois de 30 minutos parado, começa outro.
            requestKey() {
                const saved = this.sending || read('envio:' + this.key, null);
                if (saved && Date.now() - saved.at < 30 * 60 * 1000) {
                    this.sending = saved;
                } else {
                    const bytes = crypto.getRandomValues(new Uint8Array(16));
                    this.sending = { key: Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join(''), at: Date.now() };
                }
                write('envio:' + this.key, this.sending);
                return this.sending.key;
            },
            // Confere os itens com o cardápio de agora: atualiza o que mudou e guarda o que mostrar. Se não
            // der para conferir (sem internet), fica como está: o servidor confere de novo no envio.
            // at: hora marcada, em que valem os itens e as promoções; vazio = agora.
            async check(url, at = this.checkAt) {
                this.checkUrl = url;
                this.checkAt = at;
                if (! this.items.length) return;
                const turn = this.checkTurn = (this.checkTurn || 0) + 1;
                const checked = this.items.map((i) => i.sig);
                try {
                    const response = await fetch(url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                        body: JSON.stringify({ cart: this.payload(), scheduled_for: at || null }),
                    });
                    if (! response.ok) return;
                    const { lines } = await response.json();
                    // Trocou de horário enquanto a resposta vinha: vale a última conferência.
                    if (turn !== this.checkTurn) return;
                    this.problems = {};
                    lines.forEach((line, index) => {
                        // O item pode ter saído da sacola enquanto a resposta vinha.
                        const item = this.items.find((i) => i.sig === checked[index]);
                        if (! item) return;
                        if (line.problem) {
                            this.problems[item.sig] = line.problem;
                            return;
                        }
                        const before = this.changes[item.sig] ?? this.unitTotal(item);
                        Object.assign(item, line);
                        if (this.unitTotal(item) !== before) this.changes[item.sig] = before;
                        else delete this.changes[item.sig];
                    });
                    this.save();
                } catch (e) {}
            },
            get changed() {
                return this.items.some((i) => this.changes[i.sig] !== undefined);
            },
            get blocked() {
                return this.items.some((i) => this.problems[i.sig]);
            },
            unitTotal(item) {
                return item.unit + item.addons.reduce((sum, a) => sum + a.price, 0);
            },
            lineTotal(item) {
                return this.unitTotal(item) * item.quantity;
            },
            get count() {
                return this.items.reduce((sum, i) => sum + i.quantity, 0);
            },
            get subtotal() {
                return this.items.reduce((sum, i) => sum + this.lineTotal(i), 0);
            },
            payload() {
                return JSON.stringify(this.items.map((i) => ({
                    type: i.type, id: i.id, quantity: i.quantity, addons: i.addons.map((a) => a.id), notes: i.notes || null,
                    size_id: i.size_id || null, flavors: i.flavors || [],
                })));
            },
        });

        // Voltar pelo navegador com a página em cache: sem a tela de envio e com a sacola de agora.
        window.addEventListener('pageshow', (event) => {
            if (! event.persisted) return;
            Alpine.store('cart').splash({});
            Alpine.store('cart').items = read(Alpine.store('cart').key, []);
        });

        // Pedidos feitos neste aparelho (aba "Pedidos"). A situação vem de {pedido}/status.
        Alpine.store('orders', {
            key: 'pedidos:' + tenant,
            list: [],
            loading: false,
            init() {
                this.list = read(this.key, []);
            },
            get active() {
                return this.list.filter((o) => ! o.final).length;
            },
            remember(order) {
                const previous = this.list.find((o) => o.url === order.url) || {};
                this.list = [{ ...previous, ...order }, ...this.list.filter((o) => o.url !== order.url)].slice(0, 15);
                write(this.key, this.list);
            },
            async refresh() {
                if (this.loading || ! this.list.length) return;
                this.loading = true;
                const updated = await Promise.all(this.list.map(async (order) => {
                    if (order.final) return order;
                    try {
                        const response = await fetch(order.url + '/status', { headers: { Accept: 'application/json' } });
                        if (response.status === 404) return null;
                        return response.ok ? { ...order, ...(await response.json()) } : order;
                    } catch (e) {
                        return order;
                    }
                }));
                this.list = updated.filter(Boolean);
                write(this.key, this.list);
                this.loading = false;
            },
        });

        // Folha (bottom sheet) de detalhe do produto: fotos, tamanho, sabores, adicionais, observação e quantidade.
        Alpine.data('picker', () => ({
            product: null,
            open: false,
            quantity: 1,
            notes: '',
            selected: {},
            sizeId: null,
            parts: 1, // em quantos sabores dividir
            flavors: [], // ids dos outros sabores
            flavorTerm: '',
            photo: 0,
            show(id) {
                const product = (window.menuCatalog || {})[id];
                if (! product) return;
                Object.assign(this, {
                    product, quantity: 1, notes: '', selected: {}, photo: 0, open: true,
                    sizeId: product.sizes.length === 1 ? product.sizes[0].id : null, parts: 1, flavors: [], flavorTerm: '',
                });
                document.body.classList.add('overflow-hidden');
                history.pushState({ sheet: true }, '');
            },
            // Fechar pelo botão volta o histórico; o "voltar" do celular também fecha a folha.
            close() {
                if (history.state?.sheet) history.back(); else this.hide();
            },
            hide() {
                this.open = false;
                document.body.classList.remove('overflow-hidden');
            },
            get canOrder() {
                return window.menuOrdering && this.product?.available;
            },
            get size() {
                return this.product.sizes.find((s) => s.id === this.sizeId) || null;
            },
            get maxFlavors() {
                return this.size ? this.size.maxFlavors : (this.product.sizes.length ? 1 : this.product.maxFlavors);
            },
            // Preço do item inteiro neste sabor; null se ele não é vendido no tamanho escolhido.
            priceIn(product) {
                if (this.size) return product.sizes.find((s) => s.id === this.sizeId)?.price ?? null;
                return product.sizes.length ? null : product.price;
            },
            // Outros sabores da mesma categoria que podem ir junto.
            get flavorOptions() {
                return Object.values(window.menuCatalog)
                    .filter((p) => p.categoryId === this.product.categoryId && p.id !== this.product.id && p.available && this.priceIn(p) !== null)
                    .sort((a, b) => a.name.localeCompare(b.name, 'pt-BR'));
            },
            get flavorResults() {
                const term = normalize(this.flavorTerm.trim());
                return this.flavorOptions.filter((p) => ! this.flavors.includes(p.id) && normalize(p.name + ' ' + (p.description || '')).includes(term));
            },
            get chosenFlavors() {
                return [this.product, ...this.flavors.map((id) => window.menuCatalog[id])];
            },
            pickSize(id) {
                if (! this.canOrder) return;
                this.sizeId = id;
                this.setParts(Math.min(this.parts, this.maxFlavors));
                this.flavors = this.flavors.filter((flavor) => this.flavorOptions.some((p) => p.id === flavor));
            },
            setParts(parts) {
                if (! this.canOrder) return;
                this.parts = parts;
                this.flavors = this.flavors.slice(0, parts - 1);
            },
            addFlavor(id) {
                if (this.flavors.length < this.parts - 1) this.flavors = [...this.flavors, id];
                this.flavorTerm = '';
            },
            removeFlavor(id) {
                this.flavors = this.flavors.filter((flavor) => flavor !== id);
            },
            // A mesma regra do servidor (App\Modules\Menu\FlavorPriceRule).
            get unit() {
                if (this.product.sizes.length && ! this.size) return this.product.price;
                const prices = this.chosenFlavors.map((p) => this.priceIn(p));
                return this.product.flavorRule === 'average'
                    ? Math.round(prices.reduce((sum, price) => sum + price, 0) / prices.length)
                    : Math.max(...prices);
            },
            // Preço de antes da promoção, riscado. Meio a meio não mostra: cada sabor pode ter o seu.
            get unitWas() {
                return this.flavors.length ? null : (this.product.sizes.length && this.size ? this.size.was : this.product.was);
            },
            get itemName() {
                const flavors = this.chosenFlavors;
                const names = flavors.map((p) => (flavors.length > 1 ? '1/' + flavors.length + ' ' : '') + p.name);
                return names.join(' + ') + (this.size ? ' (' + this.size.name + ')' : '');
            },
            findGroup(id) {
                return this.product.groups.find((g) => g.id === id);
            },
            has(groupId, addonId) {
                return (this.selected[groupId] || []).includes(addonId);
            },
            toggle(groupId, addonId) {
                if (! this.canOrder) return;
                const g = this.findGroup(groupId);
                let current = this.selected[groupId] || [];
                if (g.max === 1) {
                    current = current.includes(addonId) && g.min === 0 ? [] : [addonId];
                } else if (current.includes(addonId)) {
                    current = current.filter((id) => id !== addonId);
                } else if (current.length < g.max) {
                    current = [...current, addonId];
                }
                this.selected = { ...this.selected, [groupId]: current };
            },
            full(groupId) {
                const g = this.findGroup(groupId);
                return g.max > 1 && (this.selected[groupId] || []).length >= g.max;
            },
            get missing() {
                if (! this.product) return [];
                const left = this.parts - 1 - this.flavors.length;
                return [
                    ...(this.product.sizes.length && ! this.size ? [{ name: 'Tamanho' }] : []),
                    ...(left > 0 ? [{ name: left === 1 ? 'mais 1 sabor' : 'mais ' + left + ' sabores' }] : []),
                    ...this.product.groups.filter((g) => (this.selected[g.id] || []).length < g.min),
                ];
            },
            get chosen() {
                return this.product.groups.flatMap((g) => g.addons.filter((a) => this.has(g.id, a.id)));
            },
            get total() {
                return (this.unit + this.chosen.reduce((s, a) => s + a.price, 0)) * this.quantity;
            },
            add() {
                if (this.missing.length || ! this.canOrder) return;
                Alpine.store('cart').add({
                    type: 'product', id: this.product.id, size_id: this.sizeId, flavors: [...this.flavors], name: this.itemName, unit: this.unit,
                    addons: this.chosen.map((a) => ({ id: a.id, name: a.name, price: a.price })),
                    quantity: this.quantity, notes: this.notes.trim(),
                });
                this.close();
            },
        }));
    });
</script>
