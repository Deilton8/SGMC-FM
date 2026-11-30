/* SGMC — pré-visualização em tempo real do plano de prestações (usa /emprestimos/simular).
   O cálculo é SEMPRE feito no servidor (mesmo motor que grava o contrato), por isso nunca diverge. */
(() => {
    'use strict';

    const form = document.getElementById('form-emprestimo');
    const alvo = document.getElementById('simulador');
    if (!form || !alvo) { return; }

    const moeda = form.dataset.moeda || 'MT';
    const campoCapital = form.dataset.capitalCampo || '';
    const token = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let temporizador;
    let controlador;

    // 1.234,56 MT — igual ao formato do servidor
    const dinheiro = (v) => {
        const [inteiro, dec] = Number(v).toFixed(2).split('.');
        return `${inteiro.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${dec} ${moeda}`;
    };
    const data = (iso) => iso.split('-').reverse().join('/');
    const el = (tag, texto, classe) => {
        const n = document.createElement(tag);
        if (texto !== undefined) { n.textContent = texto; }
        if (classe) { n.className = classe; }
        return n;
    };
    const valorDe = (nome) => (form.elements[nome] ? form.elements[nome].value : '');

    const entrada = () => {
        const dataCampo = form.elements.data_desembolso;
        return {
            valor_aprovado: campoCapital ? valorDe(campoCapital) : (valorDe('valor_aprovado') || valorDe('valor_solicitado')),
            taxa_juros: valorDe('taxa_juros'),
            prazo: valorDe('prazo'),
            unidade_prazo: valorDe('unidade_prazo'),
            numero_parcelas: valorDe('numero_parcelas'),
            data_desembolso: dataCampo && !dataCampo.disabled ? dataCampo.value : '',
        };
    };

    const mensagem = (texto) => alvo.replaceChildren(el('p', texto, 'campo__ajuda'));

    const desenhar = (c) => {
        const totais = el('dl', undefined, 'simulador__totais');
        [
            ['Capital', dinheiro(c.valor_aprovado)],
            ['Juros', dinheiro(c.juro_total)],
            ['Total a pagar', dinheiro(c.valor_total)],
            [`${c.numero_parcelas} prestações de`, dinheiro(c.valor_prestacao)],
        ].forEach(([rotulo, valor]) => {
            const bloco = document.createElement('div');
            bloco.append(el('dt', rotulo), el('dd', valor));
            totais.append(bloco);
        });

        const tabela = el('table', undefined, 'tabela');
        tabela.append(el('caption', 'Plano de prestações'));
        const cab = document.createElement('thead');
        const linhaCab = document.createElement('tr');
        ['Nº', 'Vencimento', 'Capital', 'Juros', 'Total', 'Saldo após'].forEach((t, i) => {
            const th = el('th', t, i > 1 ? 'num' : '');
            th.scope = 'col';
            linhaCab.append(th);
        });
        cab.append(linhaCab);
        const corpo = document.createElement('tbody');
        c.parcelas.forEach((p) => {
            const tr = document.createElement('tr');
            tr.append(el('td', String(p.numero)), el('td', data(p.vencimento)),
                el('td', dinheiro(p.capital), 'num'), el('td', dinheiro(p.juros), 'num'),
                el('td', dinheiro(p.total), 'num'), el('td', dinheiro(p.saldo), 'num'));
            corpo.append(tr);
        });
        tabela.append(cab, corpo);

        const envolucro = el('div', undefined, 'tabela-wrap');
        envolucro.tabIndex = 0;
        envolucro.setAttribute('role', 'region');
        envolucro.setAttribute('aria-label', 'Plano de prestações simulado');
        envolucro.append(tabela);
        alvo.replaceChildren(totais, envolucro);
    };

    const simular = async () => {
        const d = entrada();
        if (!d.valor_aprovado || !d.taxa_juros || !d.prazo) {
            mensagem('Preencha o valor, a taxa e o prazo para ver o plano de prestações.');
            return;
        }
        controlador?.abort();
        controlador = new AbortController();
        try {
            const resposta = await fetch(form.dataset.simularUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': token },
                credentials: 'same-origin',
                body: JSON.stringify(d),
                signal: controlador.signal,
            });
            const json = await resposta.json();
            if (!resposta.ok || !json.sucesso) {
                mensagem(json.erro || 'Não foi possível simular com estes valores.');
                return;
            }
            desenhar(json.calculo);
        } catch (erro) {
            if (erro.name !== 'AbortError') { mensagem('Não foi possível calcular a simulação agora.'); }
        }
    };

    form.addEventListener('input', () => { clearTimeout(temporizador); temporizador = setTimeout(simular, 450); });
    form.addEventListener('change', () => { clearTimeout(temporizador); temporizador = setTimeout(simular, 150); });
    document.getElementById('botao-simular')?.addEventListener('click', simular);
    simular();
})();
