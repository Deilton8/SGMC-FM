<?php /** @var list<array<string, mixed>> $itens @var \App\Core\Paginator $paginador @var array<string, string> $filtros @var list<string> $metodos @var string $total_recebido */ ?>
<div class="pagina-topo"><div><h1>Pagamentos</h1><p>Total recebido neste filtro (confirmados): <strong><?= e(money($total_recebido)) ?></strong></p></div></div>

<section class="painel" aria-label="Lista de pagamentos">
    <form class="painel__corpo filtros" method="get" action="<?= e(url('/pagamentos')) ?>">
        <div class="campo"><label for="numero_contrato">Contrato nº</label><input id="numero_contrato" name="numero_contrato" type="number" min="1" value="<?= e($filtros['numero_contrato']) ?>"></div>
        <div class="campo"><label for="metodo">Método</label>
            <select id="metodo" name="metodo"><option value="">Todos</option>
                <?php foreach ($metodos as $m): ?><option<?= selected($filtros['metodo'], $m) ?>><?= e($m) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="data_inicio">De</label><input id="data_inicio" name="data_inicio" type="date" value="<?= e($filtros['data_inicio']) ?>"></div>
        <div class="campo"><label for="data_fim">Até</label><input id="data_fim" name="data_fim" type="date" value="<?= e($filtros['data_fim']) ?>"></div>
        <button class="btn" type="submit">Filtrar</button>
    </form>

    <?php if ($itens === []): ?><p class="tabela-vazia">Nenhum pagamento encontrado.</p>
    <?php else: ?>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de pagamentos">
        <table class="tabela">
            <thead><tr><th scope="col">Data</th><th scope="col">Recibo</th><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="num">Valor</th><th scope="col" class="num">Multa</th><th scope="col">Método</th><th scope="col">Estado</th><th scope="col"><span class="so-leitor">Ações</span></th></tr></thead>
            <tbody>
            <?php foreach ($itens as $p): ?>
                <tr>
                    <td><?= e(datetime_br($p['data_pagamento'])) ?></td>
                    <td>#<?= (int) $p['numero_recibo'] ?></td>
                    <td><a href="<?= e(url('/emprestimos/' . $p['numero_contrato'])) ?>">#<?= (int) $p['numero_contrato'] ?></a></td>
                    <td><?= e($p['cliente_nome']) ?></td>
                    <td class="num"><?= e(money($p['valor_pago'])) ?></td>
                    <td class="num"><?= e(money($p['multa'])) ?></td>
                    <td><?= e($p['metodo']) ?></td>
                    <td><?= badge($p['estado']) ?></td>
                    <td class="acoes-celula">
                        <a class="btn btn--pequeno" href="<?= e(url('/pagamentos/' . $p['id'] . '/recibo')) ?>"><?= icon('recibo') ?> Recibo<span class="so-leitor"> nº <?= (int) $p['numero_recibo'] ?></span></a>
                        <?php if (is_admin() && $p['estado'] === 'Confirmado'): ?>
                            <form class="inline-form" method="post" action="<?= e(url('/pagamentos/' . $p['id'] . '/estornar')) ?>" data-confirm="Estornar o recibo #<?= (int) $p['numero_recibo'] ?>? As parcelas e o saldo serão repostos e será lançada uma saída de caixa." data-confirm-ok="Estornar">
                                <?= csrf_field() ?><button class="btn btn--pequeno btn--perigo" type="submit"><?= icon('estornar') ?> Estornar<span class="so-leitor"> recibo <?= (int) $p['numero_recibo'] ?></span></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->partial('partials/paginacao', ['paginador' => $paginador]) ?>
    <?php endif; ?>
</section>
