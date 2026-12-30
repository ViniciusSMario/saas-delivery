/*
 * O que este aparelho consegue fazer: instalar o app e receber notificações.
 * Usado pelo painel e pelos apps da equipe (pwa.js) e pelo cardápio do cliente (menu-app.js, order-push.js).
 */
const ua = navigator.userAgent;

export const isStandalone = () => window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
export const pushSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;

const isIos = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
// Link aberto por dentro do Instagram, Facebook e parecidos: não instala nem recebe notificação.
const insideApp = /Instagram|FBAN|FBAV|FB_IAB|Line\/|TikTok|musical_ly|Bytedance|Snapchat|; wv\)/i.test(ua) || (isIos && !/safari\//i.test(ua));

/** ios | android | inapp (dentro de outro aplicativo) | desktop: qual passo a passo mostrar. */
export const platform = insideApp && !isStandalone() ? 'inapp' : (isIos ? 'ios' : (/android/i.test(ua) ? 'android' : 'desktop'));

export const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';

export const store = {
    get: (key) => { try { return localStorage.getItem(key); } catch (e) { return null; } },
    set: (key, value) => { try { value === null ? localStorage.removeItem(key) : localStorage.setItem(key, value); } catch (e) { /* sem armazenamento */ } },
};

// O Android entrega o convite de instalação uma vez, quando quer: fica guardado para o botão "Instalar".
let installPrompt = null;
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installPrompt = event;
    document.dispatchEvent(new CustomEvent('app-installable'));
});
window.addEventListener('appinstalled', () => {
    installPrompt = null;
    document.dispatchEvent(new CustomEvent('app-installed'));
});

export const canInstall = () => Boolean(installPrompt);

/** Abre a janela de instalação do Android. Devolve true se a pessoa aceitou. */
export async function askInstall() {
    if (!installPrompt) return false;
    const prompt = installPrompt;
    installPrompt = null;
    prompt.prompt();

    return (await prompt.userChoice).outcome === 'accepted';
}

let registration = null;
/** Service worker do domínio (/sw.js), registrado só quando alguém precisa dele. */
export function worker() {
    registration ??= 'serviceWorker' in navigator ? navigator.serviceWorker.register('/sw.js').catch(() => null) : Promise.resolve(null);

    return registration;
}

function keyToBytes(base64) {
    const padded = (base64 + '='.repeat((4 - (base64.length % 4)) % 4)).replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(padded), (c) => c.charCodeAt(0));
}

/** Inscrição deste aparelho no serviço de notificações (cria se ainda não houver). */
export async function subscribeDevice() {
    if (!await worker()) throw new Error('sem service worker');
    const reg = await navigator.serviceWorker.ready;

    return (await reg.pushManager.getSubscription())
        || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyToBytes(meta('push-key')) });
}

export async function currentSubscription() {
    return (await worker())?.pushManager.getSubscription() ?? null;
}

export function send(url, method, body) {
    return fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': meta('csrf-token') },
        body: body ? JSON.stringify(body) : undefined,
    });
}
