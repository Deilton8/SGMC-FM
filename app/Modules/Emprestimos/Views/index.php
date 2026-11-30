<?php /** @var list<array<string, mixed>> $itens @var \App\Core\Paginator $paginador @var array<string, string> $filtros @var list<string> $estados */ ?>
<div class="pagina-topo">
    <div><h1>Empréstimos</h1><p><?= (int) $paginador->total ?> contrato(s) encontrado(s).</p></div>
    <div class="acoes"><a class="btn btn--primario" href="<?= e(url('/emprestimos/novo')) ?>"><?= icon('mais') ?> Novo empréstimo</a></div>
</div>

<section class="painel" aria-label="Lista de empréstimos">
    <form class="painel__corpo filtros" method="get" action="<?= e(url('/emprestimos')) ?>">
        <div class="campo"><label for="q">Pesquisar</label><input id="q" name="q" type="search" value="<?= e($filtros['q']) ?>" placeholder="Nº do contrato ou nome do cliente"></div>
        <div class="campo"><label for="estado">Estado</label>
            <select id="estado" name="estado"><option value="">Todos</option>
                <?php foreach ($estados as $s): ?><option<?= selected($filtros['estado'], $s) ?>><?= e($s) ?></option><?php endforeach; ?>
            </select></div>
        <button class="btn" type="submit">Filtrar</button>
    </form>

    <?php if ($itens === []): ?>
        <p class="tabela-vazia">Nenhum empréstimo encontrado.</p>
    <?php else: ?>
        <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de empréstimos">
            <table class="tabela">
                <thead><tr><th scope="col">Contrato</th><th scope="col">Cliente</th><th scope="col" class="num">Capital</th><th scope="col" class="num">Total</th><th scope="col" class="num">Saldo devedor</th><th scope="col">Estado</th><th scope="col">Desembolso</th></tr></thead>
                <tbody>
                <?php foreach ($itens as $e): ?>
                    <tr>
                        <td><a href="<?= e(url('/emprestimos/' . $e['numero_contrato'])) ?>">#<?= (int) $e['numero_contrato'] ?></a></td>
                        <td><a href="<?= e(url('/clientes/' . $e['cliente_id'])) ?>"><?= e($e['cliente_nome']) ?></a></td>
                        <td class="num"><?= e(money($e['valor_aprovado'])) ?></td>
                        <td class="num"><?= e(money($e['valor_total'])) ?></td>
                        <td class="num"><?= e(money($e['saldo_devedor'])) ?></td>
                        <td><?= badge($e['estado']) ?></td>
                        <td><?= e(date_br($e['data_desembolso'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/paginacao', ['paginador' => $paginador]) ?>
    <?php endif; ?>
</section>
