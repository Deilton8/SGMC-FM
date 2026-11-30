<?php /** @var list<array<string, mixed>> $itens @var \App\Core\Paginator $paginador @var array<string, string> $filtros @var array<string, string> $totais @var array<string, list<string>> $categorias */
$campo = fn (array $a) => $this->partial('partials/campo', $a); ?>
<div class="pagina-topo"><div><h1>Caixa</h1><p>Livro de movimentos. O saldo é sempre calculado a partir dos lançamentos.</p></div></div>

<div class="resumo">
    <section class="resumo__caixa" aria-labelledby="t-saldo">
        <div><p id="t-saldo">Saldo atual</p><p class="resumo__valor"><?= e(money($totais['saldo'])) ?></p></div>
    </section>
    <dl class="indicadores">
        <div><dt>Entradas hoje</dt><dd><?= e(money($totais['hoje_entradas'])) ?></dd></div>
        <div><dt>Saídas hoje</dt><dd><?= e(money($totais['hoje_saidas'])) ?></dd></div>
        <div><dt>Entradas no mês</dt><dd><?= e(money($totais['mes_entradas'])) ?></dd></div>
        <div><dt>Saídas no mês</dt><dd><?= e(money($totais['mes_saidas'])) ?></dd></div>
    </dl>
</div>

<div class="duas-colunas espaco-baixo">
    <?php foreach (['Entrada' => 'Registar entrada', 'Saída' => 'Registar saída'] as $tipo => $titulo): $slug = $tipo === 'Entrada' ? 'entrada' : 'saida'; $mesmo = old('tipo') === $tipo; ?>
    <section class="painel" aria-labelledby="t-<?= $slug ?>">
        <div class="painel__topo"><h2 id="t-<?= $slug ?>"><?= e($titulo) ?></h2></div>
        <form class="painel__corpo formulario" method="post" action="<?= e(url('/caixa')) ?>" novalidate>
            <?= csrf_field() ?><input type="hidden" name="tipo" value="<?= e($tipo) ?>">
            <?php $pref = $slug . '_'; ?>
            <div class="grelha-form">
                <div class="campo"><label for="<?= $pref ?>categoria">Categoria <span class="campo__obrigatorio">(obrigatório)</span></label>
                    <select id="<?= $pref ?>categoria" name="categoria" required>
                        <?php foreach ($categorias[$tipo] as $cat): ?><option<?= $mesmo ? selected(old('categoria'), $cat) : '' ?>><?= e($cat) ?></option><?php endforeach; ?>
                    </select><?= $mesmo ? field_error_html('categoria') : '' ?></div>
                <div class="campo"><label for="<?= $pref ?>valor">Valor <span class="campo__obrigatorio">(obrigatório)</span></label>
                    <input id="<?= $pref ?>valor" name="valor" type="number" step="0.01" min="0.01" inputmode="decimal" required value="<?= $mesmo ? e(old('valor')) : '' ?>"<?= $mesmo && field_error('valor') ? ' aria-invalid="true" aria-describedby="erro-valor"' : '' ?>>
                    <?= $mesmo ? field_error_html('valor') : '' ?></div>
                <div class="campo largo"><label for="<?= $pref ?>descricao">Descrição <span class="campo__obrigatorio">(obrigatório)</span></label>
                    <input id="<?= $pref ?>descricao" name="descricao" maxlength="255" required value="<?= $mesmo ? e(old('descricao')) : '' ?>"<?= $mesmo && field_error('descricao') ? ' aria-invalid="true" aria-describedby="erro-descricao"' : '' ?>>
                    <?= $mesmo ? field_error_html('descricao') : '' ?></div>
            </div>
            <div class="barra-form"><button class="btn btn--primario" type="submit" data-carregando="A registar…"><?= e($titulo) ?></button></div>
        </form>
    </section>
    <?php endforeach; ?>
</div>

<section class="painel" aria-label="Movimentos de caixa">
    <form class="painel__corpo filtros" method="get" action="<?= e(url('/caixa')) ?>">
        <div class="campo"><label for="tipo">Tipo</label>
            <select id="tipo" name="tipo"><option value="">Todos</option><?php foreach (['Entrada', 'Saída'] as $t): ?><option<?= selected($filtros['tipo'], $t) ?>><?= e($t) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="data_inicio">De</label><input id="data_inicio" name="data_inicio" type="date" value="<?= e($filtros['data_inicio']) ?>"></div>
        <div class="campo"><label for="data_fim">Até</label><input id="data_fim" name="data_fim" type="date" value="<?= e($filtros['data_fim']) ?>"></div>
        <button class="btn" type="submit">Filtrar</button>
    </form>
    <?php if ($itens === []): ?><p class="tabela-vazia">Sem movimentos neste filtro.</p>
    <?php else: ?>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de movimentos de caixa">
        <table class="tabela">
            <thead><tr><th scope="col">Data</th><th scope="col">Tipo</th><th scope="col">Categoria</th><th scope="col">Descrição</th><th scope="col" class="num">Valor</th><th scope="col">Operador</th></tr></thead>
            <tbody>
            <?php foreach ($itens as $m): ?>
                <tr>
                    <td><?= e(datetime_br($m['data_movimento'])) ?></td>
                    <td><?= badge($m['tipo']) ?></td>
                    <td><?= e($m['categoria']) ?></td>
                    <td><?= e($m['descricao'] ?? '') ?></td>
                    <td class="num"><?= $m['tipo'] === 'Saída' ? '−' : '' ?><?= e(money($m['valor'])) ?></td>
                    <td><?= e($m['operador']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->partial('partials/paginacao', ['paginador' => $paginador]) ?>
    <?php endif; ?>
</section>
