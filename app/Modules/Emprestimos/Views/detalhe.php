<?php
/** @var array<string, mixed> $emprestimo @var list<array<string, mixed>> $parcelas @var array<string, mixed>|null $original @var array<string, mixed>|null $novo
 *  @var list<array<string, mixed>> $pagamentos @var list<array<string, mixed>> $notificacoes */
$e = $emprestimo;
$n = (int) $e['numero_contrato'];
$estado = (string) $e['estado'];
$hoje = strtotime(date('Y-m-d'));
$emCurso = in_array($estado, ['Ativo', 'Em atraso'], true);
$admin = is_admin();
$postForm = static function (string $acao, string $texto, string $classe, string $confirmar, string $ok, string $iconeNome = '') use ($n): string {
    return '<form class="inline-form" method="post" action="' . e(url('/emprestimos/' . $n . '/' . $acao)) . '" data-confirm="' . e($confirmar) . '" data-confirm-ok="' . e($ok) . '">'
        . csrf_field() . '<button class="btn ' . $classe . '" type="submit">' . ($iconeNome !== '' ? icon($iconeNome) . ' ' : '') . e($texto) . '</button></form>';
};
$primeiraAtrasada = null;
foreach ($parcelas as $p) {
    if ($p['estado'] === 'Atrasada') { $primeiraAtrasada = $p; break; }
}
$wa = $primeiraAtrasada && $emCurso ? whatsapp_link($e['cliente_telefone'], sprintf(
    'Olá %s, a prestação nº %d do contrato #%d (%s), com vencimento em %s, está em atraso. Pode regularizar? Obrigado — %s',
    $e['cliente_nome'], $primeiraAtrasada['numero'], $n, money((float) $primeiraAtrasada['total'] - (float) $primeiraAtrasada['valor_pago']),
    date_br($primeiraAtrasada['vencimento']), setting('nome_empresa', ''),
)) : null;
?>
<div class="pagina-topo">
    <div>
        <p class="migalhas"><a href="<?= e(url('/emprestimos')) ?>">Empréstimos</a> / #<?= $n ?></p>
        <h1>Contrato #<?= $n ?> <?= badge($estado) ?></h1>
        <p>Cliente: <a href="<?= e(url('/clientes/' . $e['cliente_id'])) ?>"><?= e($e['cliente_nome']) ?></a> (<?= e($e['cliente_codigo']) ?>)</p>
    </div>
    <div class="acoes">
        <?php if ($emCurso): ?>
            <a class="btn btn--primario" href="<?= e(url('/emprestimos/' . $n . '/pagamento')) ?>"><?= icon('pagamentos') ?> Registar pagamento</a>
            <?php if ($admin): ?>
                <a class="btn" href="<?= e(url('/emprestimos/' . $n . '/renegociar')) ?>">Renegociar</a>
                <a class="btn" href="<?= e(url('/emprestimos/' . $n . '/editar')) ?>"><?= icon('editar') ?> Editar</a>
            <?php endif; ?>
            <?php if ($wa): ?><a class="btn" href="<?= e($wa) ?>" target="_blank" rel="noopener noreferrer"><?= icon('whatsapp') ?> Contactar por WhatsApp<span class="so-leitor"> (abre noutra janela)</span></a><?php endif; ?>
        <?php elseif ($estado === 'Pendente'): ?>
            <?= $postForm('aprovar', 'Aprovar e desembolsar', 'btn--primario', 'Aprovar e desembolsar ' . money($e['valor_aprovado']) . '? Será registada uma saída de caixa.', 'Aprovar', 'ok') ?>
            <a class="btn" href="<?= e(url('/emprestimos/' . $n . '/editar')) ?>"><?= icon('editar') ?> Editar</a>
            <?= $postForm('cancelar', 'Cancelar contrato', '', 'Cancelar este contrato?', 'Cancelar contrato') ?>
        <?php endif; ?>
        <?php if (in_array($estado, ['Pendente', 'Cancelado'], true)): ?>
            <?= $postForm('excluir', 'Excluir', 'btn--perigo', 'Excluir definitivamente este contrato? Esta ação não pode ser desfeita.', 'Excluir', 'excluir') ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($original): ?><div class="aviso aviso--info" role="note"><?= icon('info') ?><p>Este contrato resulta da renegociação do <a href="<?= e(url('/emprestimos/' . $original['numero_contrato'])) ?>">contrato #<?= (int) $original['numero_contrato'] ?></a>.</p></div><?php endif; ?>
<?php if ($novo): ?><div class="aviso aviso--info" role="note"><?= icon('info') ?><p>Este contrato foi renegociado. A dívida passou para o <a href="<?= e(url('/emprestimos/' . $novo['numero_contrato'])) ?>">contrato #<?= (int) $novo['numero_contrato'] ?></a>.</p></div><?php endif; ?>

<section class="painel" aria-labelledby="t-cond">
    <div class="painel__topo"><h2 id="t-cond">Condições</h2></div>
    <div class="painel__corpo">
        <dl class="dados dados--destaque">
            <div><dt>Capital aprovado</dt><dd><?= e(money($e['valor_aprovado'])) ?></dd></div>
            <div><dt>Juros (<?= e(rtrim(rtrim(number_format((float) $e['taxa_juros'], 3, ',', ''), '0'), ',')) ?>% × <?= (int) $e['prazo'] ?> <?= e($e['unidade_prazo']) ?>)</dt><dd><?= e(money($e['juro_total'])) ?></dd></div>
            <div><dt>Total a pagar</dt><dd><?= e(money($e['valor_total'])) ?></dd></div>
            <div><dt><?= (int) $e['numero_parcelas'] ?> prestações de</dt><dd><?= e(money($e['valor_prestacao'])) ?></dd></div>
            <div><dt>Saldo devedor</dt><dd><?= e(money($e['saldo_devedor'])) ?></dd></div>
        </dl>
        <hr class="espaco-baixo">
        <dl class="dados">
            <div><dt>Data de desembolso</dt><dd><?= e(date_br($e['data_desembolso'])) ?></dd></div>
            <div><dt>Criado em</dt><dd><?= e(datetime_br($e['criado_em'])) ?> por <?= e($e['criado_por']) ?></dd></div>
            <div><dt>Telefone do cliente</dt><dd><?= e($e['cliente_telefone'] ?? '—') ?></dd></div>
            <?php if (!empty($e['nome_fiador'])): ?><div><dt>Fiador</dt><dd><?= e($e['nome_fiador']) ?><?= $e['telefone_fiador'] ? ' · ' . e($e['telefone_fiador']) : '' ?></dd></div><?php endif; ?>
            <?php if (!empty($e['observacoes'])): ?><div><dt>Observações</dt><dd><?= nl2br(e($e['observacoes'])) ?></dd></div><?php endif; ?>
        </dl>
    </div>
</section>

<section class="painel" aria-labelledby="t-parc">
    <div class="painel__topo"><h2 id="t-parc">Plano de prestações</h2></div>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de prestações">
        <table class="tabela">
            <thead><tr><th scope="col">Nº</th><th scope="col">Vencimento</th><th scope="col" class="num">Capital</th><th scope="col" class="num">Juros</th><th scope="col" class="num">Total</th><th scope="col" class="num">Pago</th><th scope="col" class="num">Em falta</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            <?php foreach ($parcelas as $p):
                $falta = max(0, (float) $p['total'] - (float) $p['valor_pago']);
                $dias = in_array($p['estado'], ['Atrasada'], true) ? (int) floor(($hoje - strtotime($p['vencimento'])) / 86400) : 0; ?>
                <tr class="<?= $p['estado'] === 'Atrasada' ? 'destacada' : '' ?>">
                    <td><?= (int) $p['numero'] ?></td>
                    <td><?= e(date_br($p['vencimento'])) ?></td>
                    <td class="num"><?= e(money($p['capital'])) ?></td>
                    <td class="num"><?= e(money($p['juros'])) ?></td>
                    <td class="num"><?= e(money($p['total'])) ?></td>
                    <td class="num"><?= e(money($p['valor_pago'])) ?></td>
                    <td class="num"><?= in_array($p['estado'], ['Paga', 'Substituída'], true) ? '—' : e(money($falta)) ?></td>
                    <td><?= badge($p['estado']) ?><?= $dias > 0 ? ' <small>' . $dias . ' dia(s)</small>' : '' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="painel" aria-labelledby="t-pg">
    <div class="painel__topo"><h2 id="t-pg">Pagamentos</h2></div>
    <?php if ($pagamentos === []): ?><p class="tabela-vazia">Ainda não há pagamentos neste contrato.</p>
    <?php else: ?>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de pagamentos do contrato">
        <table class="tabela">
            <thead><tr><th scope="col">Data</th><th scope="col">Recibo</th><th scope="col" class="num">Valor</th><th scope="col" class="num">Multa</th><th scope="col">Método</th><th scope="col">Operador</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            <?php foreach ($pagamentos as $p): ?>
                <tr>
                    <td><?= e(datetime_br($p['data_pagamento'])) ?></td>
                    <td><a href="<?= e(url('/pagamentos/' . $p['id'] . '/recibo')) ?>">#<?= (int) $p['numero_recibo'] ?></a></td>
                    <td class="num"><?= e(money($p['valor_pago'])) ?></td>
                    <td class="num"><?= e(money($p['multa'])) ?></td>
                    <td><?= e($p['metodo']) ?></td>
                    <td><?= e($p['operador']) ?></td>
                    <td><?= badge($p['estado']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</section>

<?php if ($notificacoes !== []): ?>
<section class="painel" aria-labelledby="t-not">
    <div class="painel__topo"><h2 id="t-not">Notificações enviadas</h2></div>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Histórico de notificações">
        <table class="tabela">
            <thead><tr><th scope="col">Data</th><th scope="col">Parcela</th><th scope="col">Tipo</th><th scope="col">Canal</th><th scope="col">Destinatário</th><th scope="col">Resultado</th></tr></thead>
            <tbody>
            <?php foreach ($notificacoes as $nt): ?>
                <tr>
                    <td><?= e(datetime_br($nt['enviado_em'])) ?></td>
                    <td><?= (int) $nt['parcela_numero'] ?></td>
                    <td><?= e($nt['tipo']) ?></td>
                    <td><?= e($nt['canal']) ?></td>
                    <td><?= e($nt['destinatario']) ?></td>
                    <td><?= $nt['sucesso'] ? '<span class="selo selo--confirmado">Enviada</span>' : '<span class="selo selo--estornado">Falhou</span> <small>' . e($nt['erro']) . '</small>' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>
