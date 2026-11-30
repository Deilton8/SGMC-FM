/* SGMC — pesquisa global (barra superior) e seletor de cliente (formulário de empréstimo).
   Combobox acessível: setas, Enter, Escape; resultados anunciados por leitores de ecrã.
   Todo o texto vindo do servidor é inserido com textContent (nunca innerHTML). */
(() => {
    'use strict';

    const debounce = (fn, ms) => {
        let t;
        return (...args) => { clearTimeout(t); t = setTimeout(() => fn(...args), ms); };
    };

    const el = (tag, classe, texto) => {
        const n = document.createElement(tag);
        if (classe) { n.className = classe; }
        if (texto !== undefined) { n.textContent = texto; }
        return n;
    };

    /**
     * @param {{input: HTMLInputElement, lista: HTMLElement, url: string, tipo: 'global'|'cliente', aoEscolher?: (item: object) => void}} cfg
     */
    function ligar({ input, lista, url, tipo, aoEscolher }) {
        let opcoes = [];
        let ativa = -1;
        let controlador = null;

        const fechar = () => {
            lista.hidden = true;
            lista.replaceChildren();
            opcoes = [];
            ativa = -1;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        };

        const marcar = (i) => {
            opcoes.forEach((o, idx) => o.setAttribute('aria-selected', String(idx === i)));
            ativa = i;
            if (i >= 0) {
                input.setAttribute('aria-activedescendant', opcoes[i].id);
                opcoes[i].scrollIntoView({ block: 'nearest' });
            } else {
                input.removeAttribute('aria-activedescendant');
            }
        };

        const criarOpcao = (item, indice) => {
            const principal = el('span', '', item.texto);
            const detalhe = el('small', '', item.detalhe || '');
            let o;
            if (tipo === 'global') {
                o = el('a', 'pesquisa__opcao');
                o.href = item.url;
            } else {
                o = el('button', 'combo__opcao');
                o.type = 'button';
                o.addEventListener('click', () => escolher(item));
            }
            o.id = `${lista.id}-op-${indice}`;
            o.setAttribute('role', 'option');
            o.setAttribute('aria-selected', 'false');
            o.append(principal, detalhe);
            o.tabIndex = -1;

            return o;
        };

        const escolher = (item) => {
            if (aoEscolher) { aoEscolher(item); }
            fechar();
        };

        const mostrar = (grupos) => {
            lista.replaceChildren();
            opcoes = [];
            let indice = 0;
            grupos.forEach(({ titulo, itens }) => {
                if (itens.length === 0) { return; }
                const alvo = titulo ? el('div') : lista;
                if (titulo) {
                    alvo.setAttribute('role', 'group');
                    alvo.setAttribute('aria-label', titulo);
                    alvo.append(el('p', 'pesquisa__grupo', titulo));
                    lista.append(alvo);
                }
                itens.forEach((item) => {
                    const o = criarOpcao(item, indice++);
                    opcoes.push(o);
                    alvo.append(o);
                });
            });
            if (opcoes.length === 0) {
                lista.append(el('p', tipo === 'global' ? 'pesquisa__vazio' : 'combo__vazio', 'Nenhum resultado encontrado.'));
            }
            lista.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            ativa = -1;
        };

        const buscar = debounce(async () => {
            const termo = input.value.trim();
            if (termo.length < 2) { fechar(); return; }
            controlador?.abort();
            controlador = new AbortController();
            try {
                const resposta = await fetch(`${url}?q=${encodeURIComponent(termo)}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controlador.signal,
                });
                if (!resposta.ok) { fechar(); return; }
                const dados = await resposta.json();
                if (tipo === 'global') {
                    mostrar([{ titulo: 'Clientes', itens: dados.clientes || [] }, { titulo: 'Contratos', itens: dados.emprestimos || [] }]);
                } else {
                    mostrar([{ titulo: '', itens: dados.itens || [] }]);
                }
            } catch (erro) {
                if (erro.name !== 'AbortError') { fechar(); }
            }
        }, 250);

        input.addEventListener('input', buscar);
        input.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { fechar(); return; }
            if (lista.hidden || opcoes.length === 0) { return; }
            if (e.key === 'ArrowDown') { e.preventDefault(); marcar((ativa + 1) % opcoes.length); }
            else if (e.key === 'ArrowUp') { e.preventDefault(); marcar((ativa - 1 + opcoes.length) % opcoes.length); }
            else if (e.key === 'Enter' && ativa >= 0) { e.preventDefault(); opcoes[ativa].click(); }
        });
        document.addEventListener('click', (e) => {
            if (!lista.contains(e.target) && e.target !== input) { fechar(); }
        });

        return { fechar };
    }

    // Pesquisa global
    const formGlobal = document.querySelector('[data-pesquisa-global]');
    if (formGlobal) {
        ligar({
            input: formGlobal.querySelector('input'),
            lista: formGlobal.querySelector('.pesquisa__resultados'),
            url: formGlobal.dataset.url,
            tipo: 'global',
        });
    }

    // Seletor de cliente (novo empréstimo)
    const combo = document.querySelector('[data-combo]');
    if (combo) {
        const input = combo.querySelector('input[type="search"]');
        const oculto = combo.querySelector('input[type="hidden"]');
        ligar({
            input,
            lista: combo.querySelector('.combo__lista'),
            url: combo.dataset.url,
            tipo: 'cliente',
            aoEscolher: (item) => {
                oculto.value = item.id;
                input.value = item.texto;
                input.removeAttribute('aria-invalid');
            },
        });
        // Se o utilizador volta a escrever, a escolha anterior deixa de valer.
        input.addEventListener('input', () => { oculto.value = ''; });
    }
})();
