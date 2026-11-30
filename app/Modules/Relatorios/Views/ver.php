<?php
/** @var string $tipo @var array<string, mixed> $config @var array<string, string> $filtros @var array<string, mixed> $relatorio
 *  @var bool $truncado @var int $limite @var \App\Modules\Relatorios\Services\RelatorioService $servico @var list<string> $estados_emprestimo @var list<string> $metodos */
$usa = $config['filtros'];
$consulta = array_filter($filtros, static fn ($v): bool => $v !== '');
$descricaoFiltros = [];
foreach ($consulta as $k => $v) { $descricaoFiltros[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . ($k === 'data_inicio' || $k === 'data_fim' ? date_br($v) : $v); }
?>
<div class="pagina-topo no-print">
    <div><p class="migalhas"><a href="<?= e(url('/relatorios')) ?>">Relatórios</a> / <?= e($relatorio['titulo']) ?></p><h1><?= e($titulo) ?></h1></div>
    <div class="acoes">
        <button class="btn" type="button" data-imprimir><?= icon('imprimir') ?> Imprimir / Guardar PDF</button>
        <a class="btn btn--primario" href="<?= e(url('/relatorios/' . $tipo . '/csv', $consulta)) ?>"><?= icon('baixar') ?> Exportar Excel (CSV)</a>
    </div>
</div>

<?php if ($usa !== []): ?>
<section class="painel filtros-painel" aria-label="Filtros do relatório">
    <form class="painel__corpo filtros" method="get" action="<?= e(url('/relatorios/' . $tipo)) ?>">
        <?php if (in_array('estado', $usa, true)): ?>
            <div class="campo"><label for="estado">Estado</label><select id="estado" name="estado"><option value="">Todos</option>
                <?php foreach (['Ativo', 'Bloqueado'] as $s): ?><option<?= selected($filtros['estado'], $s) ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if (in_array('estado_emprestimo', $usa, true)): ?>
            <div class="campo"><label for="estado">Estado</label><select id="estado" name="estado"><option value="">Todos</option>
                <?php foreach ($estados_emprestimo as $s): ?><option<?= selected($filtros['estado'], $s) ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if (in_array('tipo_caixa', $usa, true)): ?>
            <div class="campo"><label for="tipo">Tipo</label><select id="tipo" name="tipo"><option value="">Todos</option>
                <?php foreach (['Entrada', 'Saída'] as $s): ?><option<?= selected($filtros['tipo'], $s) ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if (in_array('metodo', $usa, true)): ?>
            <div class="campo"><label for="metodo">Método</label><select id="metodo" name="metodo"><option value="">Todos</option>
                <?php foreach ($metodos as $s): ?><option<?= selected($filtros['metodo'], $s) ?>><?= e($s) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <?php if (in_array('periodo', $usa, true)): ?>
            <div class="campo"><label for="data_inicio">De</label><input id="data_inicio" name="data_inicio" type="date" value="<?= e($filtros['data_inicio']) ?>"></div>
            <div class="campo"><label for="data_fim">Até</label><input id="data_fim" name="data_fim" type="date" value="<?= e($filtros['data_fim']) ?>"></div>
        <?php endif; ?>
        <button class="btn btn--primario" type="submit">Gerar</button>
    </form>
</section>
<?php endif; ?>

<section class="painel" aria-labelledby="t-rel">
    <div class="painel__topo"><h2 id="t-rel"><?= e($relatorio['titulo']) ?></h2>
        <span class="campo__ajuda">Emitido em <?= e(date('d/m/Y H:i')) ?><?= $descricaoFiltros ? ' · ' . e(implode(' · ', $descricaoFiltros)) : '' ?></span></div>

    <?php if ($relatorio['linhas'] === []): ?>
        <p class="tabela-vazia">Sem dados para os filtros escolhidos.</p>
    <?php else: ?>
        <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela do relatório de <?= e($relatorio['titulo']) ?>">
            <table class="tabela">
                <thead><tr>
                    <?php foreach ($relatorio['colunas'] as $c): ?><th scope="col"<?= in_array($c['tipo'], ['dinheiro', 'inteiro'], true) ? ' class="num"' : '' ?>><?= e($c['rotulo']) ?></th><?php endforeach; ?>
                </tr></thead>
                <tbody>
                <?php foreach ($relatorio['linhas'] as $l): ?>
                    <tr>
                        <?php foreach ($relatorio['colunas'] as $c):
                            $cel = $servico->formatar($l[$c['chave']] ?? '', $c['tipo']);
                            $isEstado = in_array($c['chave'], ['estado', 'tipo'], true) && $cel !== ''; ?>
                            <td<?= in_array($c['tipo'], ['dinheiro', 'inteiro'], true) ? ' class="num"' : '' ?>><?= $isEstado ? badge($cel) : e($cel) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($relatorio['totais'] !== []): ?>
        <dl class="dados dados--destaque painel__corpo">
            <?php foreach ($relatorio['totais'] as $rotulo => $valor): ?><div><dt><?= e($rotulo) ?></dt><dd><?= e($valor) ?></dd></div><?php endforeach; ?>
        </dl>
    <?php endif; ?>
    <?php if ($truncado): ?>
        <p class="painel__rodape campo__ajuda">A mostrar as primeiras <?= (int) $limite ?> linhas. Exporte para Excel (CSV) para obter todas.</p>
    <?php endif; ?>
</section>
