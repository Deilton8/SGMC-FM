/* SGMC — comportamento global: menu móvel, confirmações, impressão e atalhos de preenchimento.
   Melhoria progressiva: sem JavaScript, todas as páginas continuam utilizáveis. */
(() => {
    'use strict';

    // ---------- Menu lateral (móvel) ----------
    const lateral = document.getElementById('lateral');
    const botaoMenu = document.getElementById('botao-menu');
    if (lateral && botaoMenu) {
        const fechar = () => {
            lateral.classList.remove('lateral--aberta');
            botaoMenu.setAttribute('aria-expanded', 'false');
        };
        botaoMenu.addEventListener('click', () => {
            const aberto = lateral.classList.toggle('lateral--aberta');
            botaoMenu.setAttribute('aria-expanded', String(aberto));
            if (aberto) {
                lateral.querySelector('a')?.focus();
            }
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && lateral.classList.contains('lateral--aberta')) {
                fechar();
                botaoMenu.focus();
            }
        });
        document.addEventListener('click', (e) => {
            if (lateral.classList.contains('lateral--aberta') && !lateral.contains(e.target) && !botaoMenu.contains(e.target)) {
                fechar();
            }
        });
    }

    // ---------- Confirmação acessível (<dialog>) ----------
    const dialogo = document.getElementById('dialogo-confirmar');

    const perguntar = (texto, rotuloOk) => new Promise((resolve) => {
        if (!dialogo || typeof dialogo.showModal !== 'function') {
            resolve(window.confirm(texto));
            return;
        }
        document.getElementById('dialogo-texto').textContent = texto;
        document.getElementById('dialogo-ok').textContent = rotuloOk || 'Confirmar';
        dialogo.returnValue = '';
        dialogo.addEventListener('close', () => resolve(dialogo.returnValue === 'ok'), { once: true });
        dialogo.showModal();
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || form.method === 'dialog') {
            return;
        }
        const origem = e.submitter;
        const texto = (origem && origem.dataset.confirm) || form.dataset.confirm;
        if (!texto || form.dataset.confirmado === '1') {
            return;
        }
        e.preventDefault();
        const rotulo = (origem && origem.dataset.confirmOk) || form.dataset.confirmOk;
        perguntar(texto, rotulo).then((ok) => {
            if (ok) {
                form.dataset.confirmado = '1';
                form.requestSubmit(origem || undefined);
            }
        });
    }, true);

    // ---------- Evita duplo envio: desativa o botão e mostra "A guardar…" ----------
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (e.defaultPrevented || !(form instanceof HTMLFormElement)) {
            return;
        }
        const botao = e.submitter || form.querySelector('[data-carregando]');
        if (!botao || !botao.dataset.carregando) {
            return;
        }
        const original = botao.textContent;
        setTimeout(() => {
            botao.disabled = true;
            botao.textContent = botao.dataset.carregando;
        }, 0);
        window.addEventListener('pageshow', () => {
            botao.disabled = false;
            botao.textContent = original;
            delete form.dataset.confirmado;
        }, { once: true });
    });

    // ---------- Imprimir / Guardar como PDF ----------
    document.addEventListener('click', (e) => {
        const alvo = e.target instanceof Element ? e.target.closest('[data-imprimir]') : null;
        if (alvo) {
            window.print();
        }
    });

    // ---------- Preencher um campo com um valor sugerido ----------
    document.addEventListener('click', (e) => {
        const alvo = e.target instanceof Element ? e.target.closest('[data-preencher]') : null;
        if (!alvo) {
            return;
        }
        const campo = document.querySelector(alvo.dataset.preencher);
        if (campo) {
            campo.value = alvo.dataset.valor;
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.focus();
        }
    });

    // ---------- Realça no ecrã o primeiro erro de formulário ----------
    const primeiroErro = document.querySelector('[aria-invalid="true"]');
    if (primeiroErro) {
        primeiroErro.focus({ preventScroll: false });
    }
})();
