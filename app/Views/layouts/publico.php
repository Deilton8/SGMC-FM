<?php
/** @var string $conteudo @var string $titulo */
$empresa = app(\App\Modules\Configuracoes\Services\Configuracoes::class)->empresa();
?>
<!DOCTYPE html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($titulo ?? 'Entrar') ?> — <?= e($empresa['nome']) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="publico">
<a class="saltar" href="#principal">Saltar para o conteúdo</a>
<main id="principal" class="publico__caixa" tabindex="-1">
    <div class="publico__marca">
        <?php if ($empresa['logotipo'] !== ''): ?>
            <img class="marca__logo marca__logo--grande" src="<?= e(url('/' . $empresa['logotipo'])) ?>" alt="">
        <?php else: ?>
            <span class="marca__inicial marca__inicial--grande" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($empresa['nome'], 0, 1))) ?></span>
        <?php endif; ?>
        <p class="publico__empresa"><?= e($empresa['nome']) ?></p>
    </div>
    <?= $this->partial('partials/mensagens') ?>
    <?= $conteudo ?>
</main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
