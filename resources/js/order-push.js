/*
 * Página do pedido no cardápio público: "Receber avisos" (Web Push, sem conta) e
 * atualização ao vivo. O service worker é o mesmo do painel (/sw.js), sem cache.
 */
import { currentSubscription, pushSupported, send, store, subscribeDevice, worker } from './device';

const registration = pushSupported ? worker() : Promise.resolve(null);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('orderTracking', ({ url, statusUrl, token, orderId, status, paid, edit, final }) => ({
        status,
        paid,
        edit,
        pushSupported,
        permission: pushSupported ? Notification.permission : 'unsupported',
        subscribed: false,
        // Já se sabe se este aparelho recebe os avisos (antes disso o convite piscaria na tela).
        ready: false,
        busy: false,
        error: '',
        key: `order-push:${token}`,

        get canInvite() {
            return !this.subscribed && this.pushSupported && this.permission !== 'denied';
        },

        async init() {
            this.clearNotifications();

            if (final) {
                store.set(this.key, null);
                return;
            }

            this.track();
            // O navegador pode demorar para responder: o convite não fica esperando para sempre.
            setTimeout(() => { this.ready = true; }, 4000);
            await this.restore();
            this.ready = true;
        },

        // Enquanto o pedido anda: confere a cada 10 s e ao voltar para a aba; recarrega quando muda.
        track() {
            const check = async () => {
                try {
                    const data = await (await fetch(statusUrl, { headers: { Accept: 'application/json' } })).json();
                    if (data.status !== this.status || data.paid !== this.paid || data.edit !== this.edit) location.reload();
                } catch (e) { /* sem internet: tenta de novo */ }
            };
            setInterval(check, 10000);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    check();
                    this.clearNotifications();
                }
            });
        },

        // Avisos já ligados neste pedido, ou ligados sozinhos: quem aceitou uma vez neste
        // restaurante não precisa pedir de novo. Só no pedido que acabou de fazer aqui, e não em
        // qualquer link de pedido que abrir.
        async restore() {
            if (!pushSupported || this.permission !== 'granted') return;

            const known = store.get(this.key) === '1';
            const auto = this.$store.device.alertsOn && new URLSearchParams(location.search).has('novo');
            if (!known && !auto) return;

            try {
                if (known && await currentSubscription()) {
                    this.subscribed = true;
                } else if (auto) {
                    await this.subscribe();
                }
            } catch (e) { /* não deu: o convite continua na tela */ }
        },

        async subscribe() {
            const subscription = await subscribeDevice();
            const response = await send(`${url}/avisos`, 'POST', subscription.toJSON());
            if (!response.ok) throw new Error('falhou');
            store.set(this.key, '1');
            this.subscribed = true;
        },

        // Abriu a página: o aviso deste pedido sai da bandeja (a tela já mostra a situação).
        clearNotifications() {
            registration.then((reg) => reg?.getNotifications?.({ tag: `acompanhar-${orderId}` }).then((list) => list.forEach((n) => n.close()))).catch(() => {});
        },

        async enable() {
            this.busy = true;
            this.error = '';
            try {
                this.permission = await Notification.requestPermission();
                if (this.permission !== 'granted') {
                    if (this.permission === 'denied') this.error = 'As notificações estão bloqueadas neste navegador.';
                    return;
                }
                await this.subscribe();
                this.$store.device.alertsChanged(true);
            } catch (e) {
                this.error = 'Não foi possível ativar agora. Tente de novo.';
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;
            try {
                const subscription = await currentSubscription();
                // Só desliga este pedido: a inscrição do navegador pode servir a outros pedidos.
                if (subscription) await send(`${url}/avisos`, 'DELETE', { endpoint: subscription.endpoint });
                store.set(this.key, null);
                this.$store.device.alertsChanged(false); // e os próximos pedidos voltam a perguntar
                this.subscribed = false;
            } finally {
                this.busy = false;
            }
        },
    }));

    // Pedido que ninguém aceitou ainda: avisa que está demorando e deixa o cliente desistir.
    window.Alpine.data('waitingOrder', ({ url, lateIn }) => ({
        late: lateIn <= 0,
        asking: false,
        busy: false,
        error: '',

        init() {
            if (! this.late) setTimeout(() => { this.late = true; }, lateIn * 1000);
        },

        async cancel() {
            this.busy = true;
            this.error = '';

            try {
                const response = await send(`${url}/cancelar`, 'POST', {});

                if (response.ok) {
                    location.replace(url);
                    return;
                }

                const data = await response.json().catch(() => ({}));
                this.error = data.message || 'Não deu para cancelar agora. Tente de novo.';
                this.asking = false;
                // O restaurante aceitou nesse meio-tempo: mostra a situação de agora.
                if (response.status === 422) setTimeout(() => location.replace(url), 5000);
            } catch (e) {
                this.error = 'Sem internet. O pedido continua valendo; tente de novo quando a conexão voltar.';
            }

            this.busy = false;
        },
    }));
});
