<?php /** @var int $codigo @var string $mensagem @var string $titulo */ ?>
<section class="erro-pagina">
    <p class="erro-pagina__codigo" aria-hidden="true"><?= (int) $codigo ?></p>
    <h1><?= e($titulo) ?></h1>
    <p><?= e($mensagem) ?></p>
    <p><a class="btn btn--primario" href="<?= e(url('/painel')) ?>">Voltar ao painel</a></p>
</section>
