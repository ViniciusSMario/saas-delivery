/*
 * Cardápio do cliente como app: convite para instalar e para ligar os avisos do pedido, com o
 * passo a passo de cada aparelho. O estado é um só na página ($store.device).
 */
import { askInstall, canInstall, isStandalone, meta, platform, pushSupported, store, subscribeDevice } from './device';

const restaurant = meta('menu-app');
const ALERTS_KEY = `avisos:${restaurant}`; // aceitou os avisos: os próximos pedidos já se inscrevem (order-push.js)
const LATER_KEY = `convite-app:${restaurant}`; // fechou o convite: até quando ele não volta
const INSTALLED_KEY = `app-instalado:${restaurant}`;
const LATER_DAYS = 30;

document.addEventListener('alpine:init', () => {
    window.Alpine.store('device', {
        platform,
        standalone: isStandalone(),
        canInstall: canInstall(),
        installed: isStandalone() || store.get(INSTALLED_KEY) === '1',
        pushSupported,
        permission: pushSupported ? Notification.permission : 'unsupported',
        alertsOn: pushSupported && Notification.permission === 'granted' && store.get(ALERTS_KEY) === '1',
        later: Number(store.get(LATER_KEY) || 0) > Date.now(),
        guide: false,
        busy: false,
        error: '',

        init() {
            document.addEventListener('app-installable', () => {
                this.canInstall = true;
                this.installed = false; // desinstalou: o navegador volta a oferecer
                store.set(INSTALLED_KEY, null);
            });
            document.addEventListener('app-installed', () => this.markInstalled());
        },

        get needsBrowser() { return this.platform === 'inapp'; },
        get needsHomeScreen() { return this.platform === 'ios' && !this.standalone; },
        get canEnable() { return this.pushSupported && !this.needsHomeScreen && !this.alertsOn && this.permission !== 'denied'; },

        // Convite no topo do cardápio. No Android comum, só quando o navegador deixa instalar: os
        // avisos são oferecidos na página do pedido, que é quando o cliente quer saber dele.
        get mode() {
            if (this.later) return null;
            if (this.standalone) return this.canEnable ? 'alerts' : null;
            if (this.needsBrowser) return 'browser';
            if (this.installed) return null;
            if (this.platform === 'ios') return 'ios';
            return this.platform === 'android' && this.canInstall ? 'install' : null;
        },

        dismiss() {
            this.later = true;
            store.set(LATER_KEY, String(Date.now() + LATER_DAYS * 24 * 3600 * 1000));
        },

        markInstalled() {
            this.canInstall = false;
            this.installed = true;
            store.set(INSTALLED_KEY, '1');
        },

        /** Android com o convite do navegador: instala na hora. Senão, mostra o passo a passo. */
        async install() {
            if (!canInstall()) {
                this.guide = true;
                return;
            }
            if (await askInstall()) this.markInstalled();
            this.canInstall = canInstall();
        },

        async enableAlerts() {
            this.busy = true;
            this.error = '';
            try {
                this.permission = await Notification.requestPermission();
                if (this.permission === 'granted') {
                    await subscribeDevice();
                    this.alertsChanged(true);
                } else if (this.permission === 'denied') {
                    this.error = 'As notificações estão bloqueadas neste aparelho.';
                }
            } catch (e) {
                this.error = 'Não foi possível ligar agora. Tente de novo.';
            } finally {
                this.busy = false;
            }
        },

        alertsChanged(on) {
            this.alertsOn = on;
            store.set(ALERTS_KEY, on ? '1' : null);
        },
    });
});
