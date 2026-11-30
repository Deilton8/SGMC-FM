<?php /** @var array<string, array<string, mixed>> $tipos */ ?>
<div class="pagina-topo"><div><h1>Relatórios</h1><p>Escolha um relatório. Pode imprimir, guardar como PDF (pela janela de impressão do navegador) ou exportar para Excel (CSV).</p></div></div>
<div class="duas-colunas">
    <?php foreach ($tipos as $chave => $t): ?>
        <section class="painel" aria-labelledby="r-<?= e($chave) ?>">
            <div class="painel__topo"><h2 id="r-<?= e($chave) ?>"><?= e($t['titulo']) ?></h2></div>
            <div class="painel__corpo">
                <p><?= e($t['descricao']) ?></p>
                <a class="btn btn--primario" href="<?= e(url('/relatorios/' . $chave)) ?>"><?= icon('relatorios') ?> Abrir relatório<span class="so-leitor"> de <?= e($t['titulo']) ?></span></a>
            </div>
        </section>
    <?php endforeach; ?>
</div>
