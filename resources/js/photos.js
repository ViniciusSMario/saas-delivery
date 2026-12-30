/**
 * Fotos escolhidas no painel (input de arquivo com data-photo="lado maior em pixels").
 *
 * - A foto grande do celular é reduzida no próprio aparelho antes de subir: vai rápido no 4G e
 *   cabe no limite. Se o navegador não conseguir abrir, segue a original e o servidor reduz.
 * - Salvar antes de a foto terminar de subir perderia a foto sem aviso: o botão espera.
 */

import { toast } from './toasts';

const LIGHT = 500 * 1024; // até aqui sobe como está
const ours = new WeakSet(); // evento que nós mesmos repetimos
const pending = new Map(); // input → quantos passos faltam (preparar, subir)

function wait(input) {
    pending.set(input, (pending.get(input) ?? 0) + 1);
}

function done(input) {
    const left = (pending.get(input) ?? 1) - 1;
    left > 0 ? pending.set(input, left) : pending.delete(input);
}

function canvasBlob(canvas, type, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, type, quality));
}

async function reduce(file, size) {
    if (file.size <= LIGHT || ! file.type.startsWith('image/')) return file;

    try {
        const image = await createImageBitmap(file, { imageOrientation: 'from-image' });
        const ratio = Math.min(1, size / Math.max(image.width, image.height));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(image.width * ratio));
        canvas.height = Math.max(1, Math.round(image.height * ratio));

        const paint = canvas.getContext('2d');
        paint.imageSmoothingQuality = 'high';
        paint.drawImage(image, 0, 0, canvas.width, canvas.height);
        image.close();

        // PNG e WebP podem ter fundo transparente, que o JPG não guarda.
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp';
        const blob = await canvasBlob(canvas, type, 0.9);

        // Navegador que não grava WebP devolve PNG: só vale se ficou menor.
        if (! blob || blob.size >= file.size) return file;

        return new File([blob], file.name.replace(/\.\w+$/, '') + '.' + blob.type.split('/')[1].replace('jpeg', 'jpg'), { type: blob.type });
    } catch {
        return file;
    }
}

function note(input) {
    const text = document.createElement('p');
    text.className = 'hint';
    text.setAttribute('role', 'status');
    text.textContent = input.files.length > 1 ? 'Preparando as fotos…' : 'Preparando a foto…';
    (input.closest('label') ?? input).after(text);

    return text;
}

// Fase de captura: roda antes do Livewire, que só começa a enviar no evento repetido.
document.addEventListener('change', async (event) => {
    const input = event.target;

    if (ours.has(event) || ! input.matches?.('input[type="file"][data-photo]')) return;
    if (! [...input.files].some((file) => file.size > LIGHT)) return;

    event.stopImmediatePropagation();
    wait(input);
    const status = note(input);

    try {
        const ready = new DataTransfer();
        // Uma por vez: várias fotos abertas juntas derrubariam a aba num celular simples.
        for (const file of [...input.files]) ready.items.add(await reduce(file, Number(input.dataset.photo)));
        input.files = ready.files;
    } catch {
        // Fica a escolha original.
    } finally {
        status.remove();
        done(input);
    }

    const again = new Event('change', { bubbles: true });
    ours.add(again);
    input.dispatchEvent(again);
}, true);

document.addEventListener('livewire-upload-start', (event) => wait(event.target));
['finish', 'error', 'cancel'].forEach((step) => document.addEventListener(`livewire-upload-${step}`, (event) => done(event.target)));

// Botão que salva a mesma tela enquanto a foto ainda sobe.
document.addEventListener('click', (event) => {
    if (! pending.size) return;

    const button = event.target.closest?.('button[type="submit"], button[wire\\:click^="save"]');
    const screen = button?.closest('[wire\\:id]');

    if (! screen || ! [...pending.keys()].some((input) => input.isConnected && screen.contains(input))) return;

    event.preventDefault();
    event.stopImmediatePropagation();
    toast('Espere a foto terminar de subir e salve de novo.', { tone: 'info' });
}, true);
