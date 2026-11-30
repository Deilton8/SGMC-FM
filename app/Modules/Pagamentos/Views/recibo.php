<?php
/** @var array<string, mixed> $pagamento @var array<string, mixed>|null $emprestimo @var list<array<string, mixed>> $parcelas @var array<string, string> $empresa */
$p = $pagamento;
$total = (float) $p['valor_pago'] + (float) $p['multa'];
$wa = $emprestimo ? whatsapp_link($emprestimo['cliente_telefone'], sprintf(
    'Recibo #%d — %s. Recebemos %s (contrato #%d) em %s. Saldo devedor: %s. Obrigado!',
    $p['numero_recibo'], $empresa['nome'], money($total), $p['numero_contrato'], date_br($p['data_pagamento']), money($emprestimo['saldo_devedor']),
)) : null;
?>
<div class="pagina-topo no-print">
    <div><p class="migalhas"><a href="<?= e(url('/pagamentos')) ?>">Pagamentos</a> / Recibo #<?= (int) $p['numero_recibo'] ?></p><h1>Recibo #<?= (int) $p['numero_recibo'] ?></h1></div>
    <div class="acoes">
        <button class="btn btn--primario" type="button" data-imprimir><?= icon('imprimir') ?> Imprimir / Guardar PDF</button>
        <?php if ($wa): ?><a class="btn" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer"><?= icon('whatsapp') ?> Enviar por WhatsApp<span class="so-leitor"> (abre noutra janela)</span></a><?php endif; ?>
        <a class="btn" href="<?= e(url('/emprestimos/' . $p['numero_contrato'])) ?>">Ver contrato</a>
    </div>
</div>

<article class="recibo" aria-label="Recibo de pagamento">
    <?php if ($p['estado'] === 'Estornado'): ?>
        <p class="recibo__estornado">ESTORNADO em <?= e(datetime_br($p['estornado_em'])) ?> por <?= e($p['estornado_por']) ?></p>
    <?php endif; ?>
    <header class="recibo__cabecalho">
        <div>
            <h2><?= e($empresa['nome']) ?></h2>
            <?php if ($empresa['endereco'] !== ''): ?><p><?= e($empresa['endereco']) ?></p><?php endif; ?>
            <?php if ($empresa['telefone'] !== '' || $empresa['email'] !== ''): ?><p><?= e(trim($empresa['telefone'] . ' ' . $empresa['email'])) ?></p><?php endif; ?>
        </div>
        <div><p><strong>RECIBO Nº <?= (int) $p['numero_recibo'] ?></strong></p><p><?= e(datetime_br($p['data_pagamento'])) ?></p></div>
    </header>

    <dl class="dados">
        <div><dt>Recebido de</dt><dd><?= e($p['cliente_nome']) ?></dd></div>
        <div><dt>Contrato</dt><dd>#<?= (int) $p['numero_contrato'] ?></dd></div>
        <div><dt>Método</dt><dd><?= e($p['metodo']) ?></dd></div>
        <div><dt>Operador</dt><dd><?= e($p['operador']) ?></dd></div>
    </dl>

    <div class="recibo__valor">
        <span>Valor total recebido</span>
        <strong><?= e(money($total)) ?></strong>
        <small>Prestações: <?= e(money($p['valor_pago'])) ?> · Multa: <?= e(money($p['multa'])) ?></small>
    </div>

    <?php if ($parcelas !== []): ?>
        <p><strong>Prestações atingidas:</strong>
            <?= e(implode('; ', array_map(static fn (array $x): string => 'nº ' . $x['numero'] . ' (' . money($x['aplicado']) . ')', $parcelas))) ?></p>
    <?php endif; ?>
    <?php if ($emprestimo): ?><p><strong>Saldo devedor após este pagamento:</strong> <?= e(money($emprestimo['saldo_devedor'])) ?></p><?php endif; ?>
    <?php if (!empty($p['observacoes'])): ?><p><strong>Observações:</strong> <?= e($p['observacoes']) ?></p><?php endif; ?>

    <div class="recibo__assinaturas"><div><span>Assinatura do cliente</span></div><div><span>Assinatura do operador</span></div></div>
</article>
