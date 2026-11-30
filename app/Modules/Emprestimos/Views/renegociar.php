<?php
/** @var array<string, mixed> $emprestimo @var list<array<string, mixed>> $parcelas @var list<string> $unidades */
$e = $emprestimo;
$campo = fn (array $a) => $this->partial('partials/campo', $a);
$abertas = array_filter($parcelas, static fn (array $p): bool => in_array($p['estado'], ['Pendente', 'Parcial', 'Atrasada'], true));
?>
<div class="pagina-topo"><div>
    <p class="migalhas"><a href="<?= e(url('/emprestimos/' . $e['numero_contrato'])) ?>">Contrato #<?= (int) $e['numero_contrato'] ?></a> / Renegociar</p>
    <h1><?= e($titulo) ?></h1>
    <p>Cliente: <?= e($e['cliente_nome']) ?> · Saldo devedor atual: <strong><?= e(money($e['saldo_devedor'])) ?></strong></p>
</div></div>

<div class="aviso aviso--aviso" role="note"><?= icon('alerta') ?><p>A renegociação cria um <strong>novo contrato</strong> (sem novo desembolso de caixa), encerra este como «Renegociado», zera o seu saldo e substitui as <?= count($abertas) ?> parcela(s) em aberto. O que já foi pago é preservado.</p></div>

<form class="formulario" id="form-emprestimo" method="post" action="<?= e(url('/emprestimos/' . $e['numero_contrato'] . '/renegociar')) ?>" novalidate
      data-simular-url="<?= e(url('/emprestimos/simular')) ?>" data-moeda="MT" data-capital-campo="novo_capital">
    <?= csrf_field() ?>
    <section class="painel" aria-labelledby="g-nova">
        <div class="painel__corpo"><fieldset><legend id="g-nova">Novas condições</legend>
            <div class="grelha-form">
                <?= $campo(['nome' => 'novo_capital', 'rotulo' => 'Novo capital', 'tipo' => 'number', 'valor' => number_format((float) $e['saldo_devedor'], 2, '.', ''),
                    'ajuda' => 'Por omissão, o saldo devedor atual.', 'atributos' => ['step' => '0.01', 'min' => '0.01']]) ?>
                <?= $campo(['nome' => 'taxa_juros', 'rotulo' => 'Taxa de juros (% por unidade de prazo)', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $e['taxa_juros'] + 0, 'atributos' => ['step' => '0.001', 'min' => '0', 'max' => '100']]) ?>
                <?= $campo(['nome' => 'prazo', 'rotulo' => 'Prazo', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => 3, 'atributos' => ['step' => '1', 'min' => '1', 'max' => '3650']]) ?>
                <?= $campo(['nome' => 'unidade_prazo', 'rotulo' => 'Unidade do prazo', 'tipo' => 'select', 'valor' => $e['unidade_prazo'], 'opcoes' => ['dias' => 'Dias', 'semanas' => 'Semanas', 'meses' => 'Meses']]) ?>
                <?= $campo(['nome' => 'numero_parcelas', 'rotulo' => 'Número de parcelas', 'tipo' => 'number', 'ajuda' => 'Se vazio, uma por unidade de prazo.', 'atributos' => ['step' => '1', 'min' => '1', 'max' => '366']]) ?>
                <?= $campo(['nome' => 'motivo', 'rotulo' => 'Motivo da renegociação', 'classe' => 'largo', 'atributos' => ['maxlength' => 300]]) ?>
            </div></fieldset></div>
    </section>
    <section class="painel" aria-labelledby="g-sim">
        <div class="painel__topo"><h2 id="g-sim">Simulação</h2><button class="btn btn--pequeno" type="button" id="botao-simular">Atualizar simulação</button></div>
        <div class="painel__corpo" id="simulador" aria-live="polite"><p class="campo__ajuda" id="simulador-vazio">A simulação aparece aqui.</p></div>
    </section>
    <div class="barra-form">
        <button class="btn btn--primario" type="submit" data-confirm="Renegociar o contrato #<?= (int) $e['numero_contrato'] ?>? O contrato atual será encerrado." data-confirm-ok="Renegociar" data-carregando="A renegociar…">Renegociar contrato</button>
        <a class="btn" href="<?= e(url('/emprestimos/' . $e['numero_contrato'])) ?>">Cancelar</a>
    </div>
</form>
