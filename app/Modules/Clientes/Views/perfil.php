<?php /** @var array<string, mixed> $cliente @var array<string, mixed> $resumo @var list<array<string, mixed>> $emprestimos @var list<array<string, mixed>> $pagamentos */
$c = $cliente; ?>
<div class="pagina-topo">
    <div>
        <p class="migalhas"><a href="<?= e(url('/clientes')) ?>">Clientes</a> / <?= e($c['codigo']) ?></p>
        <h1><?= e($c['nome_completo']) ?> <?= badge($c['estado']) ?></h1>
    </div>
    <div class="acoes">
        <a class="btn" href="<?= e(url('/clientes/' . $c['id'] . '/editar')) ?>"><?= icon('editar') ?> Editar</a>
        <?php if ($c['estado'] === 'Ativo'): ?>
            <a class="btn btn--primario" href="<?= e(url('/emprestimos/novo', ['cliente' => $c['id']])) ?>"><?= icon('mais') ?> Novo empréstimo</a>
        <?php endif; ?>
        <?php if ($resumo['contratos'] === 0): ?>
            <form class="inline-form" method="post" action="<?= e(url('/clientes/' . $c['id'] . '/excluir')) ?>" data-confirm="Excluir este cliente? Esta ação não pode ser desfeita." data-confirm-ok="Excluir">
                <?= csrf_field() ?><button class="btn btn--perigo" type="submit"><?= icon('excluir') ?> Excluir</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<section class="painel" aria-labelledby="t-res">
    <div class="painel__topo"><h2 id="t-res">Situação financeira</h2></div>
    <div class="painel__corpo"><dl class="dados dados--destaque">
        <div><dt>Contratos</dt><dd><?= (int) $resumo['contratos'] ?></dd></div>
        <div><dt>Em curso</dt><dd><?= (int) $resumo['ativos'] ?></dd></div>
        <div><dt>Em atraso</dt><dd><?= (int) $resumo['em_atraso'] ?></dd></div>
        <div><dt>Saldo devedor</dt><dd><?= e(money($resumo['saldo_devedor'])) ?></dd></div>
    </dl></div>
</section>

<div class="duas-colunas espaco-baixo">
    <section class="painel" aria-labelledby="t-pess">
        <div class="painel__topo"><h2 id="t-pess">Dados do cliente</h2></div>
        <div class="painel__corpo"><dl class="dados">
            <div><dt>BI</dt><dd><?= e($c['bi'] ?? '—') ?></dd></div>
            <div><dt>NUIT</dt><dd><?= e($c['nuit'] ?? '—') ?></dd></div>
            <div><dt>Sexo</dt><dd><?= e($c['sexo'] ?? '—') ?></dd></div>
            <div><dt>Data de nascimento</dt><dd><?= e(date_br($c['data_nascimento'])) ?></dd></div>
            <div><dt>Profissão</dt><dd><?= e($c['profissao'] ?? '—') ?></dd></div>
            <div><dt>Registado em</dt><dd><?= e(date_br($c['criado_em'])) ?> por <?= e($c['criado_por']) ?></dd></div>
        </dl></div>
    </section>
    <section class="painel" aria-labelledby="t-cont">
        <div class="painel__topo"><h2 id="t-cont">Contacto e fiador</h2></div>
        <div class="painel__corpo"><dl class="dados">
            <div><dt>Telefone</dt><dd><?= e($c['telefone'] ?? '—') ?></dd></div>
            <div><dt>Telefone alternativo</dt><dd><?= e($c['telefone_alternativo'] ?? '—') ?></dd></div>
            <div><dt>E-mail</dt><dd><?= e($c['email'] ?? '—') ?></dd></div>
            <div><dt>Morada</dt><dd><?= e(implode(', ', array_filter([$c['endereco'], $c['bairro'], $c['distrito'], $c['provincia']])) ?: '—') ?></dd></div>
            <div><dt>Fiador</dt><dd><?= e($c['nome_fiador'] ?? '—') ?><?= $c['telefone_fiador'] ? ' · ' . e($c['telefone_fiador']) : '' ?></dd></div>
            <?php if (!empty($c['observacoes'])): ?><div><dt>Observações</dt><dd><?= nl2br(e($c['observacoes'])) ?></dd></div><?php endif; ?>
        </dl></div>
    </section>
</div>

<section class="painel" aria-labelledby="t-emp">
    <div class="painel__topo"><h2 id="t-emp">Empréstimos</h2></div>
    <?php if ($emprestimos === []): ?><p class="tabela-vazia">Este cliente ainda não tem empréstimos.</p>
    <?php else: ?>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de empréstimos do cliente">
        <table class="tabela">
            <thead><tr><th scope="col">Contrato</th><th scope="col" class="num">Capital</th><th scope="col" class="num">Total</th><th scope="col" class="num">Saldo devedor</th><th scope="col">Estado</th><th scope="col">Desembolso</th></tr></thead>
            <tbody>
            <?php foreach ($emprestimos as $e): ?>
                <tr>
                    <td><a href="<?= e(url('/emprestimos/' . $e['numero_contrato'])) ?>">#<?= (int) $e['numero_contrato'] ?></a></td>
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
    <?php endif; ?>
</section>

<?php if ($pagamentos !== []): ?>
<section class="painel" aria-labelledby="t-pgs">
    <div class="painel__topo"><h2 id="t-pgs">Últimos pagamentos</h2></div>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de pagamentos do cliente">
        <table class="tabela">
            <thead><tr><th scope="col">Data</th><th scope="col">Recibo</th><th scope="col">Contrato</th><th scope="col" class="num">Valor</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            <?php foreach ($pagamentos as $p): ?>
                <tr>
                    <td><?= e(datetime_br($p['data_pagamento'])) ?></td>
                    <td><a href="<?= e(url('/pagamentos/' . $p['id'] . '/recibo')) ?>">#<?= (int) $p['numero_recibo'] ?></a></td>
                    <td>#<?= (int) $p['numero_contrato'] ?></td>
                    <td class="num"><?= e(money($p['valor_pago'])) ?></td>
                    <td><?= badge($p['estado']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
