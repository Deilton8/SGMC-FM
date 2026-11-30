<?php foreach (flash()->messages() as $mensagem): ?>
    <div class="aviso aviso--<?= e($mensagem['tipo']) ?>" role="<?= $mensagem['tipo'] === 'erro' ? 'alert' : 'status' ?>">
        <?= icon($mensagem['tipo'] === 'erro' ? 'alerta' : ($mensagem['tipo'] === 'sucesso' ? 'ok' : 'info')) ?>
        <p><?= e($mensagem['texto']) ?></p>
    </div>
<?php endforeach; ?>
