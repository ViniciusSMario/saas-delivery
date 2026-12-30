{{--
    Painel, garçom, entregador e admin: se algum arquivo JavaScript não carregar (internet que oscila),
    a página se recarrega sozinha, uma vez, assim que os arquivos voltarem a responder. Quem já mexeu na
    tela não é interrompido: vê uma faixa com o botão Recarregar. A faixa também é o que resta quando
    recarregar não resolve, para nunca ficar recarregando sem parar.
    Fica antes dos @vite: precisa estar ouvindo quando o arquivo falha, e não pode depender dele.
--}}
<script data-navigate-once>
    (() => {
        const KEY = 'recarga-automatica';
        const PAUSE = 5 * 60 * 1000; // no máximo uma recarga sozinha a cada 5 minutos
        const failed = new Set();
        let inUse = false;
        let recovering = false;

        const markUse = (event) => { if (event.isTrusted) inUse = true; };
        ['pointerdown', 'keydown'].forEach((type) => document.addEventListener(type, markUse, { capture: true, passive: true }));

        const answers = () => Promise.all([...failed].map((src) => fetch(src, { cache: 'reload' }).then((r) => { if (! r.ok) throw r; })))
            .then(() => true, () => false);

        // Sem onde anotar a recarga (armazenamento bloqueado), não recarrega sozinho.
        const mayReload = () => {
            try {
                if (Date.now() - Number(sessionStorage.getItem(KEY) || 0) < PAUSE) return false;
                sessionStorage.setItem(KEY, String(Date.now()));
                return true;
            } catch (e) {
                return false;
            }
        };

        function warn() {
            if (document.getElementById('js-guard')) return;
            const bar = document.createElement('div');
            bar.id = 'js-guard';
            bar.setAttribute('role', 'alert');
            bar.className = 'relative z-[90] flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-ink px-4 py-2 text-center text-sm font-bold text-white print:hidden';
            bar.style.paddingTop = 'max(env(safe-area-inset-top), 0.5rem)';
            bar.innerHTML = '<span>Esta tela não carregou por completo: alguns avisos e botões podem falhar.</span><button type="button" class="btn-primary btn-sm">Recarregar</button>';
            bar.querySelector('button').addEventListener('click', () => location.reload());
            document.body.prepend(bar); // no fluxo da página: não cobre o menu do celular
        }

        async function recover() {
            if (recovering) return;
            recovering = true;

            for (const wait of [0, 2000, 4000]) {
                await new Promise((done) => setTimeout(done, wait));
                if (inUse) break;
                if (! await answers()) continue;
                if (! inUse && mayReload()) return location.reload();
                break;
            }

            warn();
        }

        // Só os arquivos do sistema (módulos do Vite e o Livewire), nunca o que uma extensão do navegador injeta.
        document.addEventListener('error', (event) => {
            const script = event.target;
            if (! script.matches?.('script[type="module"][src], script[src*="/livewire"]')) return;
            failed.add(script.src);
            if (document.readyState === 'complete') recover();
        }, true);

        window.addEventListener('load', () => {
            if (failed.size) return recover();
            try { sessionStorage.removeItem(KEY); } catch (e) { /* sem armazenamento */ }
        });

        // Trocar de tela pelo menu não carrega os arquivos de novo: o aviso continua valendo.
        document.addEventListener('livewire:navigated', () => { if (failed.size && document.readyState === 'complete') recovering ? warn() : recover(); });
    })();
</script>
