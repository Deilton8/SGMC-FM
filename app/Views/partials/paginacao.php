<?php
/** @var \App\Core\Paginator $paginador */
if ($paginador->pages <= 1) {
    return;
}
$base = (string) strtok((string) ($_SERVER['REQUEST_URI'] ?? ''), '?');
$consulta = $_GET;
unset($consulta['pagina']);
$link = static fn (int $p): string => e($base . '?' . http_build_query($consulta + ['pagina' => $p]));
$de = max(1, $paginador->page - 2);
$ate = min($paginador->pages, $paginador->page + 2);
?>
<nav class="paginacao" aria-label="Paginação">
    <p class="paginacao__info">A mostrar <?= $paginador->from() ?>–<?= $paginador->to() ?> de <?= $paginador->total ?></p>
    <ul>
        <?php if ($paginador->page > 1): ?>
            <li><a href="<?= $link($paginador->page - 1) ?>" rel="prev">Anterior</a></li>
        <?php endif; ?>
        <?php for ($p = $de; $p <= $ate; $p++): ?>
            <li><a href="<?= $link($p) ?>"<?= $p === $paginador->page ? ' aria-current="page" class="ativa"' : '' ?>><span class="so-leitor">Página </span><?= $p ?></a></li>
        <?php endfor; ?>
        <?php if ($paginador->page < $paginador->pages): ?>
            <li><a href="<?= $link($paginador->page + 1) ?>" rel="next">Seguinte</a></li>
        <?php endif; ?>
    </ul>
</nav>
