/*
 * App instalável e notificações no celular (painel do restaurante).
 * - registra o service worker (/sw.js);
 * - convida a instalar o app e ligar os avisos, com o passo a passo de cada aparelho;
 * - liga/desliga as notificações deste celular e mantém a inscrição ligada ao usuário logado;
 * - ao abrir o app, limpa as notificações já vistas (a tela mostra a situação atual).
 */
import { askInstall, canInstall, currentSubscription, isStandalone, meta, platform, pushSupported, send, store, subscribeDevice, worker } from './device';

const HOUR = 3600 * 1000;
const BANNER_KEY = 'push-banner-dismissed'; // guarda até quando o aviso do topo fica escondido
const SETUP_KEY = 'preparar-celular'; // guarda até quando a folha "Prepare este celular" não abre sozinha
const isLater = (key) => Number(store.get(key) || 0) > Date.now();

const registration = worker();

async function save(subscription) {
    const response = await send('/notificacoes/assinatura', 'POST', subscription.toJSON());
    if (!response.ok) throw new Error('Não foi possível salvar a inscrição.');
}

const appPush = {
    async enable() {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') return permission;

        const subscription = await subscribeDevice();
        await save(subscription);

        return 'granted';
    },
    async disable() {
        const subscription = await currentSubscription();
        if (!subscription) return;
        await send('/notificacoes/assinatura', 'DELETE', { endpoint: subscription.endpoint });
        await subscription.unsubscribe();
    },
    async test() {
        const response = await send('/notificacoes/teste', 'POST');
        return response.ok;
    },
};
window.appPush = appPush;

// Celular já autorizado: liga a inscrição ao usuário logado (uma vez por sessão do navegador).
(async () => {
    const user = meta('push-user');
    if (!user || !pushSupported || Notification.permission !== 'granted') return;

    const flag = `push-sync:${user}`;
    try {
        if (sessionStorage.getItem(flag)) return;
    } catch (e) { /* armazenamento bloqueado: sincroniza de novo */ }

    const subscription = await currentSubscription();
    if (!subscription) return;

    try {
        await save(subscription);
        sessionStorage.setItem(flag, '1');
    } catch (e) { /* tenta na próxima página */ }
})();

// Ao abrir ou voltar para o app, as notificações dele saem da bandeja.
function clearNotifications() {
    registration.then((reg) => reg?.getNotifications?.().then((list) => list.forEach((n) => n.close()))).catch(() => {});
}
document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') clearNotifications();
});
clearNotifications();

// Cartão "App no celular" (Minha conta), aviso no topo e a folha "Prepare este celular".
document.addEventListener('alpine:init', () => {
    window.Alpine.data('appDevice', ({ autoOpen = false, snoozeHours = 24 * 7 } = {}) => ({
        platform,
        standalone: isStandalone(),
        canInstall: canInstall(),
        installed: isStandalone(),
        pushSupported,
        permission: pushSupported ? Notification.permission : 'unsupported',
        subscribed: false,
        ready: false,
        busy: false,
        message: '',
        error: '',
        dismissed: isLater(BANNER_KEY),
        sheet: false,
        alarms: null,

        async init() {
            this.onInstallable = () => { this.canInstall = true; };
            this.onInstalled = () => { this.canInstall = false; this.installed = true; };
            document.addEventListener('app-installable', this.onInstallable);
            document.addEventListener('app-installed', this.onInstalled);

            this.subscribed = this.permission === 'granted' && Boolean(await currentSubscription());
            this.ready = true;

            // Primeira vez neste celular: abre sozinha, depois de dar tempo de a tela e os pedidos aparecerem.
            if (autoOpen && !isLater(SETUP_KEY) && window.matchMedia('(pointer: coarse)').matches) {
                this.timer = setTimeout(() => {
                    const busyScreen = [...document.querySelectorAll('[role=dialog], [role=alertdialog]')].some((el) => el.getClientRects().length);
                    if (this.pending && !this.alarms?.length && !busyScreen) this.openSheet();
                }, 1500);
            }
        },
        destroy() {
            clearTimeout(this.timer);
            document.removeEventListener('app-installable', this.onInstallable);
            document.removeEventListener('app-installed', this.onInstalled);
        },

        // iPhone só recebe notificação com o app na Tela de Início.
        get needsInstallForPush() { return this.platform === 'ios' && !this.standalone; },
        get canEnable() { return this.pushSupported && !this.needsInstallForPush && !this.subscribed && this.permission !== 'denied'; },
        get blocked() { return this.pushSupported && !this.needsInstallForPush && this.permission === 'denied'; },
        // Falta alguma coisa que dê para fazer neste aparelho.
        get pending() {
            return this.needsInstallForPush || this.canEnable || this.blocked || this.platform === 'inapp' || (this.canInstall && !this.installed);
        },
        // Aviso no topo: "install" (iPhone fora da Tela de Início), "browser" (dentro de outro app), "enable", "blocked" ou nada.
        get bannerMode() {
            if (!this.ready || this.dismissed) return null;
            if (this.platform === 'inapp') return 'browser';
            if (this.needsInstallForPush) return 'install';
            if (this.canEnable) return 'enable';
            return this.blocked && autoOpen ? 'blocked' : null;
        },

        openSheet() {
            store.set(SETUP_KEY, String(Date.now() + 72 * HOUR));
            this.sheet = true;
            this.$nextTick(() => this.$refs.sheet?.focus());
        },

        // Tocou um pedido novo com a folha aberta: ela sai da frente.
        alarm(detail) {
            const now = Object.entries(detail ?? {}).flatMap(([type, list]) => (Array.isArray(list) ? list.map((id) => `${type}:${id}`) : []));
            if (this.alarms && now.some((key) => !this.alarms.includes(key))) this.sheet = false;
            this.alarms = now;
        },

        // Libera o som do navegador e toca uma vez, para a pessoa ajustar o volume.
        async playSound() {
            await window.orderAlarm?.unlock();
            window.orderAlarm?.beep();
        },

        async install() {
            if (await askInstall()) this.installed = true;
            this.canInstall = canInstall();
        },

        async enable() {
            this.busy = true;
            this.message = '';
            this.error = '';
            try {
                this.permission = await appPush.enable();
                this.subscribed = this.permission === 'granted';
                if (this.subscribed) this.message = 'Notificações ativadas neste celular.';
                else if (this.permission === 'denied') this.error = 'Você bloqueou as notificações. Libere nas configurações do navegador ou do celular.';
            } catch (e) {
                this.error = 'Não foi possível ativar agora. Tente de novo.';
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            this.busy = true;
            this.message = '';
            try {
                await appPush.disable();
                this.subscribed = false;
                this.message = 'Notificações desativadas neste celular.';
            } finally {
                this.busy = false;
            }
        },

        async test() {
            this.busy = true;
            this.message = '';
            this.error = '';
            const ok = await appPush.test();
            this.busy = false;
            if (ok) this.message = 'Aviso de teste enviado. Ele chega em alguns segundos.';
            else this.error = 'Não foi possível enviar o teste.';
        },

        dismiss() {
            this.dismissed = true;
            store.set(BANNER_KEY, String(Date.now() + snoozeHours * HOUR));
        },
    }));
});
