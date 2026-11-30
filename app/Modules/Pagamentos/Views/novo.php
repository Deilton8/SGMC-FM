<?php
/** @var array<string, mixed> $emprestimo @var list<array<string, mixed>> $abertas @var string $proxima_em_falta @var string $multa_sugerida @var list<string> $metodos */
$e = $emprestimo;
$campo = fn (array $a) => $this->partial('partials/campo', $a);
$totalAberto = 0.0;
foreach ($abertas as $p) { $totalAberto += (float) $p['total'] - (float) $p['valor_pago']; }
$hoje = date('Y-m-d');
?>
<div class="pagina-topo"><div>
    <p class="migalhas"><a href="<?= e(url('/emprestimos/' . $e['numero_contrato'])) ?>">Contrato #<?= (int) $e['numero_contrato'] ?></a> / Pagamento</p>
    <h1>Registar pagamento</h1>
    <p><?= e($e['cliente_nome']) ?> · <?= badge($e['estado']) ?></p>
</div></div>

<section class="painel" aria-labelledby="t-sit">
    <h2 id="t-sit" class="so-leitor">Situação do contrato</h2>
    <div class="painel__corpo"><dl class="dados dados--destaque">
        <div><dt>Saldo devedor</dt><dd><?= e(money($e['saldo_devedor'])) ?></dd></div>
        <div><dt>Total em aberto</dt><dd><?= e(money($totalAberto)) ?></dd></div>
        <div><dt>Próxima prestação em falta</dt><dd><?= e(money($proxima_em_falta)) ?></dd></div>
    </dl></div>
</section>

<form class="formulario" method="post" action="<?= e(url('/emprestimos/' . $e['numero_contrato'] . '/pagamento')) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="painel" aria-labelledby="t-pag">
        <div class="painel__corpo"><fieldset><legend id="t-pag">Dados do pagamento</legend>
            <div class="grelha-form">
                <div class="campo">
                    <?= $this->partial('partials/campo', ['nome' => 'valor_pago', 'rotulo' => 'Valor recebido', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $proxima_em_falta,
                        'ajuda' => 'Aplicado às prestações mais antigas primeiro; o excedente adianta as seguintes.', 'atributos' => ['step' => '0.01', 'min' => '0.01', 'max' => number_format($totalAberto, 2, '.', ''), 'inputmode' => 'decimal']]) ?>
                    <button class="btn btn--pequeno" type="button" data-preencher="#f-valor_pago" data-valor="<?= e(number_format($totalAberto, 2, '.', '')) ?>">Pagar tudo (<?= e(money($totalAberto)) ?>)</button>
                </div>
                <div class="campo">
                    <?= $this->partial('partials/campo', ['nome' => 'multa', 'rotulo' => 'Multa por atraso (opcional)', 'tipo' => 'number', 'valor' => '0',
                        'ajuda' => (float) $multa_sugerida > 0 ? 'Sugestão com base nas Configurações: ' . money($multa_sugerida) . '. A decisão final é sua.' : 'Sem parcelas vencidas.',
                        'atributos' => ['step' => '0.01', 'min' => '0', 'inputmode' => 'decimal']]) ?>
                    <?php if ((float) $multa_sugerida > 0): ?>
                        <button class="btn btn--pequeno" type="button" data-preencher="#f-multa" data-valor="<?= e($multa_sugerida) ?>">Usar multa sugerida</button>
                    <?php endif; ?>
                </div>
                <?= $campo(['nome' => 'metodo', 'rotulo' => 'Método de pagamento', 'tipo' => 'select', 'obrigatorio' => true, 'valor' => 'Dinheiro', 'opcoes' => array_combine($metodos, $metodos)]) ?>
                <?= $campo(['nome' => 'data_pagamento', 'rotulo' => 'Data do pagamento', 'tipo' => 'date', 'valor' => $hoje, 'atributos' => ['max' => $hoje]]) ?>
                <?= $campo(['nome' => 'observacoes', 'rotulo' => 'Observações', 'tipo' => 'textarea', 'classe' => 'largo', 'atributos' => ['maxlength' => 500]]) ?>
            </div></fieldset></div>
    </section>
    <div class="barra-form">
        <button class="btn btn--primario" type="submit" data-carregando="A registar…">Registar pagamento</button>
        <a class="btn" href="<?= e(url('/emprestimos/' . $e['numero_contrato'])) ?>">Cancelar</a>
    </div>
</form>

<section class="painel" aria-labelledby="t-ab">
    <div class="painel__topo"><h2 id="t-ab">Prestações em aberto</h2></div>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Prestações em aberto">
        <table class="tabela">
            <thead><tr><th scope="col">Nº</th><th scope="col">Vencimento</th><th scope="col" class="num">Total</th><th scope="col" class="num">Em falta</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            <?php foreach ($abertas as $p): ?>
                <tr class="<?= $p['estado'] === 'Atrasada' ? 'destacada' : '' ?>">
                    <td><?= (int) $p['numero'] ?></td><td><?= e(date_br($p['vencimento'])) ?></td>
                    <td class="num"><?= e(money($p['total'])) ?></td>
                    <td class="num"><?= e(money((float) $p['total'] - (float) $p['valor_pago'])) ?></td>
                    <td><?= badge($p['estado']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
