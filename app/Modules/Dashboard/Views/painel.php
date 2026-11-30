<?php /** @var array<string, mixed> $i */ ?>
<div class="pagina-topo">
    <div><h1>Painel</h1><p>Situação da carteira em <?= e(date('d/m/Y')) ?>.</p></div>
    <div class="acoes">
        <a class="btn" href="<?= e(url('/clientes/novo')) ?>"><?= icon('mais') ?> Novo cliente</a>
        <a class="btn btn--primario" href="<?= e(url('/emprestimos/novo')) ?>"><?= icon('mais') ?> Novo empréstimo</a>
    </div>
</div>

<div class="resumo">
    <section class="resumo__caixa" aria-labelledby="t-saldo">
        <div>
            <p id="t-saldo">Saldo de caixa</p>
            <p class="resumo__valor"><?= e(money($i['saldo_caixa'])) ?></p>
        </div>
        <p>Recebido hoje: <strong><?= e(money($i['recebido_hoje'])) ?></strong> · <a href="<?= e(url('/caixa')) ?>">Ver caixa</a></p>
    </section>

    <dl class="indicadores">
        <div><dt>Clientes registados</dt><dd><?= (int) $i['total_clientes'] ?></dd></div>
        <div><dt>Contratos em curso</dt><dd><?= (int) $i['emprestimos_ativos'] ?></dd></div>
        <div><dt>Capital emprestado (em curso)</dt><dd><?= e(money($i['valor_emprestado'])) ?></dd></div>
        <div><dt>Saldo a receber</dt><dd><?= e(money($i['saldo_carteira'])) ?></dd></div>
        <div class="<?= (int) $i['em_atraso'] > 0 ? 'alerta' : '' ?>"><dt>Contratos em atraso</dt><dd><?= (int) $i['em_atraso'] ?> · <?= e(money($i['valor_em_atraso'])) ?></dd></div>
    </dl>
</div>

<div class="duas-colunas">
    <section class="painel" aria-labelledby="t-venc">
        <div class="painel__topo"><h2 id="t-venc">Vencimentos nos próximos 30 dias</h2></div>
        <?php if ($i['proximos_vencimentos'] === []): ?>
            <p class="tabela-vazia">Sem vencimentos previstos.</p>
        <?php else: ?>
            <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de próximos vencimentos">
                <table class="tabela">
                    <thead><tr><th scope="col">Vencimento</th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="num">Em falta</th></tr></thead>
                    <tbody>
                    <?php foreach ($i['proximos_vencimentos'] as $v): ?>
                        <tr>
                            <td><?= e(date_br($v['vencimento'])) ?></td>
                            <td><a href="<?= e(url('/emprestimos/' . $v['numero_contrato'])) ?>">#<?= (int) $v['numero_contrato'] ?></a></td>
                            <td><?= e($v['cliente_nome']) ?></td>
                            <td class="num"><?= e(money((float) $v['total'] - (float) $v['valor_pago'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="painel" aria-labelledby="t-pag">
        <div class="painel__topo"><h2 id="t-pag">Últimos pagamentos</h2><a href="<?= e(url('/pagamentos')) ?>">Ver todos</a></div>
        <?php if ($i['ultimos_pagamentos'] === []): ?>
            <p class="tabela-vazia">Ainda não há pagamentos registados.</p>
        <?php else: ?>
            <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de últimos pagamentos">
                <table class="tabela">
                    <thead><tr><th scope="col">Data</th><th scope="col">Cliente</th><th scope="col" class="num">Valor</th></tr></thead>
                    <tbody>
                    <?php foreach ($i['ultimos_pagamentos'] as $p): ?>
                        <tr>
                            <td><?= e(datetime_br($p['data_pagamento'])) ?></td>
                            <td><a href="<?= e(url('/pagamentos/' . $p['id'] . '/recibo')) ?>"><?= e($p['cliente_nome']) ?></a></td>
                            <td class="num"><?= e(money($p['valor_pago'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
