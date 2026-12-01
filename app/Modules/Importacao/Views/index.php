<?php /** @var list<string> $contagens @var bool $zip */ $vazio = $contagens === []; ?>
<div class="pagina-topo">
    <div><p class="migalhas"><a href="<?= e(url('/configuracoes')) ?>">Configurações</a> / Importar dados</p>
    <h1>Importar dados do sistema anterior</h1>
    <p>Traz clientes, empréstimos, parcelas, pagamentos, caixa e configurações da exportação do sistema antigo (Google Sheets).</p></div>
</div>

<?php if (!$vazio): ?>
    <div class="aviso aviso--erro" role="alert"><?= icon('alerta') ?><p><strong>Este sistema já tem dados</strong> (<?= e(implode(', ', $contagens)) ?>). Para não misturar informação, a importação só é permitida num sistema vazio. Reinstale com um banco de dados vazio (sem «dados de exemplo») e tente de novo.</p></div>
<?php elseif (!$zip): ?>
    <div class="aviso aviso--erro" role="alert"><?= icon('alerta') ?><p>A extensão PHP <strong>zip</strong> não está ativa. Ative-a em cPanel → Selecionar versão do PHP → Extensões.</p></div>
<?php endif; ?>

<div class="duas-colunas espaco-baixo">
    <section class="painel" aria-labelledby="t-como">
        <div class="painel__topo"><h2 id="t-como">Como funciona</h2></div>
        <div class="painel__corpo">
            <ol>
                <li>No sistema antigo, abra a planilha e use <strong>Arquivo → Fazer download → Microsoft Excel (.xlsx)</strong>.</li>
                <li>Envie o arquivo aqui e clique em <strong>Simular</strong>. <em>Nada é gravado</em> nesta etapa.</li>
                <li>Leia o relatório: totais, avisos e a conciliação (caixa, saldos, desembolsos).</li>
                <li>Se estiver tudo certo, clique em <strong>Importar agora</strong>.</li>
            </ol>
            <p class="campo__ajuda">Pode simular as vezes que quiser. Na data de virada, exporte de novo e importe a versão final.</p>
        </div>
    </section>
    <section class="painel" aria-labelledby="t-oque">
        <div class="painel__topo"><h2 id="t-oque">O que é importado</h2></div>
        <div class="painel__corpo">
            <p><strong>Importa:</strong> clientes (mantendo os códigos CLI0001…), contratos (mantendo os números), parcelas, pagamentos (com os recibos), movimentos de caixa, configurações, logotipo e contas de usuário.</p>
            <p><strong>Não importa:</strong> sessões e registos de erro do sistema antigo. As <strong>senhas</strong> não são transferíveis: cada conta é criada com uma <em>senha temporária</em> mostrada uma única vez no fim.</p>
            <p><strong>Não inventa nada:</strong> não cria movimentos de caixa nem corrige valores; assinala o que estiver inconsistente.</p>
        </div>
    </section>
</div>

<section class="painel" aria-labelledby="t-env">
    <div class="painel__topo"><h2 id="t-env">Enviar o arquivo</h2></div>
    <form class="painel__corpo formulario" method="post" action="<?= e(url('/importacao/simular')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="campo">
            <label for="arquivo">Arquivo do sistema antigo (.xlsx, até 10 MB) <span class="campo__obrigatorio">(obrigatório)</span></label>
            <input id="arquivo" name="arquivo" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"<?= $vazio && $zip ? '' : ' disabled' ?><?= field_error('arquivo') ? ' aria-invalid="true" aria-describedby="erro-arquivo"' : '' ?>>
            <?= field_error_html('arquivo') ?>
        </div>
        <div class="opcao-linha"><input type="checkbox" id="com_usuarios" name="com_usuarios" value="1" checked<?= $vazio && $zip ? '' : ' disabled' ?>><label for="com_usuarios">Criar também as contas de usuário (com senha temporária)</label></div>
        <div class="barra-form"><button class="btn btn--primario" type="submit" data-carregando="A analisar…"<?= $vazio && $zip ? '' : ' disabled' ?>>Simular importação</button></div>
    </form>
</section>
