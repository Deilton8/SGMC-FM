<?php
/** @var array<string, mixed> $r @var string $token @var bool $com_usuarios */
$simulacao = (bool) $r['simulacao'];
$atencao = count(array_filter($r['conciliacao'], static fn (array $c): bool => !$c['ok']));
?>
<div class="pagina-topo">
    <div><p class="migalhas"><a href="<?= e(url('/importacao')) ?>">Importar dados</a> / <?= $simulacao ? 'Simulação' : 'Concluída' ?></p>
    <h1><?= $simulacao ? 'Simulação concluída — nada foi gravado' : 'Importação concluída' ?></h1></div>
</div>

<?php if ($simulacao): ?>
    <div class="aviso aviso--info" role="status"><?= icon('info') ?><p>Reveja o relatório abaixo. Só depois de clicar em <strong>Importar agora</strong> os dados passam a existir no sistema.</p></div>
<?php else: ?>
    <div class="aviso aviso--sucesso" role="status"><?= icon('ok') ?><p>Os dados foram importados com sucesso. <?= $atencao > 0 ? 'Há ' . $atencao . ' ponto(s) de atenção na conciliação.' : '' ?></p></div>
<?php endif; ?>

<section class="painel" aria-labelledby="t-res">
    <div class="painel__topo"><h2 id="t-res"><?= $simulacao ? 'O que seria importado' : 'O que foi importado' ?></h2></div>
    <div class="painel__corpo"><dl class="dados dados--destaque">
        <?php foreach ($r['resumo'] as $rotulo => $valor): ?><div><dt><?= e($rotulo) ?></dt><dd><?= e($valor) ?></dd></div><?php endforeach; ?>
        <?php if ($r['logotipo'] !== ''): ?><div><dt>Logotipo</dt><dd><?= e($r['logotipo']) ?></dd></div><?php endif; ?>
    </dl></div>
</section>

<section class="painel" aria-labelledby="t-conc">
    <div class="painel__topo"><h2 id="t-conc">Conciliação</h2><span class="campo__ajuda"><?= $atencao === 0 ? 'Sem pontos de atenção' : $atencao . ' ponto(s) de atenção' ?></span></div>
    <ul class="lista-verificacao">
        <?php foreach ($r['conciliacao'] as $c): ?>
            <li class="<?= $c['ok'] ? '' : 'lista-verificacao__atencao' ?>">
                <?= icon($c['ok'] ? 'ok' : 'alerta') ?>
                <span><strong><?= $c['ok'] ? 'OK:' : 'Atenção:' ?></strong> <?= e($c['texto']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>

<?php if ($r['avisos'] !== []): ?>
<section class="painel" aria-labelledby="t-avisos">
    <div class="painel__topo"><h2 id="t-avisos">Avisos (<?= count($r['avisos']) ?>)</h2></div>
    <div class="painel__corpo"><ul>
        <?php foreach ($r['avisos'] as $a): ?><li><?= e($a) ?></li><?php endforeach; ?>
    </ul></div>
</section>
<?php endif; ?>

<?php if (!$simulacao && $r['utilizadores'] !== []): ?>
<section class="painel" aria-labelledby="t-senhas">
    <div class="painel__topo"><h2 id="t-senhas">Contas de usuário criadas</h2></div>
    <div class="aviso aviso--aviso painel__corpo" role="alert"><?= icon('alerta') ?><p><strong>Copie estas senhas temporárias agora.</strong> Elas não voltam a ser mostradas. Cada pessoa deve trocá-la em «A minha conta» no primeiro acesso.</p></div>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Senhas temporárias">
        <table class="tabela">
            <thead><tr><th scope="col">Usuário</th><th scope="col">Perfil</th><th scope="col">Senha temporária</th></tr></thead>
            <tbody>
            <?php foreach ($r['utilizadores'] as $u): ?>
                <tr><td><?= e($u['utilizador']) ?></td><td><?= badge($u['perfil']) ?></td><td><code><?= e($u['senha']) ?></code></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($simulacao): ?>
    <form class="barra-form" method="post" action="<?= e(url('/importacao/executar')) ?>" data-confirm="Importar agora todos estes dados? Esta ação grava no sistema e só pode ser desfeita reinstalando com um banco vazio." data-confirm-ok="Importar agora">
        <input type="hidden" name="_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="_voltar" value="<?= e(url('/importacao')) ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <?php if ($com_usuarios): ?><input type="hidden" name="com_usuarios" value="1"><?php endif; ?>
        <button class="btn btn--primario" type="submit" data-carregando="A importar…">Importar agora</button>
        <a class="btn" href="<?= e(url('/importacao')) ?>">Cancelar</a>
    </form>
<?php else: ?>
    <div class="acoes">
        <a class="btn btn--primario" href="<?= e(url('/painel')) ?>">Ir para o painel</a>
        <a class="btn" href="<?= e(url('/emprestimos')) ?>">Ver empréstimos</a>
        <a class="btn" href="<?= e(url('/caixa')) ?>">Ver caixa</a>
    </div>
<?php endif; ?>
