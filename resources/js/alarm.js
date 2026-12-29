/*
 * Avisos com som: tocam a cada poucos segundos enquanto houver algo esperando alguém. São um
 * só por aba e continuam tocando ao trocar de tela (wire:navigate). O som fica ligado ou
 * desligado por aparelho, e "Silenciar" vale só para o que já estava esperando (localStorage).
 *
 * Cada tipo tem o seu toque, para reconhecer sem olhar a tela. O servidor manda, no evento
 * "order-alarm", a lista do que está esperando em cada um:
 * - painel (OrderAlarm): online, table (lançado na mesa), bill (conta pedida);
 * - app do garçom e do entregador (FieldAlarm): serve, deliver. Esses também vibram.
 */
const SOUND_KEY = 'order-alarm-sound';
const SILENCED_KEY = 'order-alarm-silenced';

// notes: [frequência, começo, duração] em segundos.
const CHANNELS = {
    online: { every: 8000, volume: 0.35, notes: [[660, 0, 0.18], [880, 0.2, 0.18], [1320, 0.4, 0.35]] },
    table: { every: 15000, volume: 0.35, notes: [[988, 0, 0.22], [740, 0.24, 0.4]] },
    bill: { every: 15000, volume: 0.3, notes: [[1047, 0, 0.1], [1319, 0.11, 0.1], [1568, 0.22, 0.1], [2093, 0.33, 0.4]] },
    serve: { every: 15000, volume: 0.4, notes: [[880, 0, 0.12], [880, 0.16, 0.12], [1175, 0.34, 0.4]], vibrate: [120, 60, 120] },
    deliver: { every: 15000, volume: 0.4, notes: [[587, 0, 0.16], [784, 0.18, 0.16], [988, 0.36, 0.16], [1175, 0.54, 0.4]], vibrate: [200, 80, 200] },
};
const GAP_MS = 1300; // dois avisos ao mesmo tempo tocam um depois do outro

let ctx = null;
let timer = null;
const keys = {}; // tipo → o que está esperando
const nextAt = {}; // tipo → quando toca de novo
let silenced = read(SILENCED_KEY, {});

function read(key, fallback) {
    try {
        return JSON.parse(localStorage.getItem(key)) ?? fallback;
    } catch (e) {
        return fallback;
    }
}

function write(key, value) {
    try {
        localStorage.setItem(key, JSON.stringify(value));
    } catch (e) { /* sem armazenamento: vale só nesta aba */ }
}

const soundEnabled = () => read(SOUND_KEY, 1) !== 0;

// O navegador só libera som depois de um clique ou tecla na página.
// Ao liberar, o que já estava esperando toca na hora (o toque anterior foi mudo).
function unlock() {
    const AudioCtx = window.AudioContext || window.webkitAudioContext;
    if (!AudioCtx || (ctx && ctx.state === 'running')) return Promise.resolve();
    ctx = ctx || new AudioCtx();

    // No iPhone o som volta "interrupted" (não "suspended") depois de uma ligação ou da tela apagada.
    return (ctx.state === 'running' ? Promise.resolve() : ctx.resume())
        .then(() => {
            document.dispatchEvent(new CustomEvent('order-alarm-changed'));
            ringNow();
        })
        .catch(() => {});
}
['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, unlock, { capture: true, passive: true }));

const isBlocked = () => !ctx || ctx.state !== 'running';

function tones(notes, volume) {
    if (!soundEnabled() || isBlocked()) return;
    notes.forEach(([frequency, at, length]) => {
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'triangle';
        osc.frequency.value = frequency;
        osc.connect(gain);
        gain.connect(ctx.destination);
        const start = ctx.currentTime + at;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(volume, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + length);
        osc.start(start);
        osc.stop(start + length + 0.05);
    });
}

const pending = (type) => (keys[type] ?? []).filter((key) => !(silenced[type] ?? []).includes(key));
const active = () => Object.keys(CHANNELS).filter((type) => pending(type).length > 0);
const total = () => Object.values(keys).reduce((sum, list) => sum + list.length, 0);
const allSilenced = () => total() > 0 && active().length === 0;

function ring(type) {
    const { notes, volume, vibrate } = CHANNELS[type];
    tones(notes, volume);
    if (vibrate) navigator.vibrate?.(vibrate);
}

function tick() {
    const now = Date.now();
    active()
        .filter((type) => (nextAt[type] ?? 0) <= now)
        .forEach((type, i) => {
            nextAt[type] = now + CHANNELS[type].every;
            setTimeout(() => pending(type).length && ring(type), i * GAP_MS);
        });
}

function ringNow() {
    active().forEach((type) => { nextAt[type] = 0; });
    tick();
}

function update(detail) {
    Object.keys(CHANNELS).filter((type) => Array.isArray(detail?.[type])).forEach((type) => {
        const list = detail[type].map(String);
        const arrived = list.some((key) => !(keys[type] ?? []).includes(key));
        keys[type] = list;
        if (arrived) nextAt[type] = 0;

        // O que já foi resolvido sai da lista de silenciados.
        const kept = (silenced[type] ?? []).filter((key) => list.includes(key));
        if (kept.length !== (silenced[type] ?? []).length) {
            silenced = { ...silenced, [type]: kept };
            write(SILENCED_KEY, silenced);
        }
    });

    if (active().length && !timer) timer = setInterval(tick, 1000);
    if (!active().length && timer) {
        clearInterval(timer);
        timer = null;
    }
    tick();

    // "(2) Painel de pedidos": dá para ver na aba mesmo com outra janela na frente.
    const title = document.title.replace(/^\(\d+\) /, '');
    document.title = total() > 0 ? `(${total()}) ${title}` : title;
}

window.orderAlarm = {
    // Venda nova no balcão: bipe curto, uma vez (painel de pedidos).
    beep: () => tones([[880, 0, 0.15], [880, 0.25, 0.15]], 0.25),
    isBlocked,
    soundEnabled,
    unlock,
    toggleSound() {
        write(SOUND_KEY, soundEnabled() ? 0 : 1);
        unlock();
        document.dispatchEvent(new CustomEvent('order-alarm-changed'));
        return soundEnabled();
    },
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('orderAlarm', () => ({
        sound: soundEnabled(),
        blocked: isBlocked(),
        silenced: allSilenced(),

        init() {
            this.sync = () => this.refresh();
            document.addEventListener('order-alarm-changed', this.sync);
        },
        destroy() {
            document.removeEventListener('order-alarm-changed', this.sync);
        },
        refresh() {
            this.sound = soundEnabled();
            this.blocked = isBlocked();
            this.silenced = allSilenced();
        },
        update(detail) {
            update(detail);
            this.refresh();
        },
        toggleSound() {
            // Ligou com o som já liberado: toca uma vez para confirmar (se ainda estava
            // bloqueado, o desbloqueio já toca o aviso).
            if (window.orderAlarm.toggleSound() && !isBlocked()) {
                const [first = 'online'] = Object.keys(CHANNELS).filter((type) => keys[type]?.length);
                ring(first);
            }
            this.refresh();
        },
        unlockSound() {
            unlock().then(() => this.refresh());
        },
        /** Já foi atender (tocou em "Receber"): este para de tocar aqui, sem calar os outros. */
        seen(type, key) {
            silenced = { ...silenced, [type]: [...(silenced[type] ?? []), String(key)] };
            write(SILENCED_KEY, silenced);
            this.refresh();
        },
        silence() {
            silenced = { ...silenced, ...Object.fromEntries(Object.entries(keys).map(([type, list]) => [type, [...list]])) };
            write(SILENCED_KEY, silenced);
            this.refresh();
        },
    }));
});
