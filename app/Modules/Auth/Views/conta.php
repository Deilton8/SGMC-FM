<?php $u = auth_user(); ?>
<div class="pagina-topo"><div><h1>A minha conta</h1><p>Dados da sua conta e alteração de senha.</p></div></div>

<div class="duas-colunas">
    <section class="painel" aria-labelledby="t-dados">
        <div class="painel__topo"><h2 id="t-dados">Dados</h2></div>
        <div class="painel__corpo">
            <dl class="dados">
                <div><dt>Nome</dt><dd><?= e($u['nome']) ?></dd></div>
                <div><dt>Utilizador</dt><dd><?= e($u['utilizador']) ?></dd></div>
                <div><dt>Perfil</dt><dd><?= badge($u['perfil']) ?></dd></div>
            </dl>
        </div>
    </section>

    <section class="painel" aria-labelledby="t-senha">
        <div class="painel__topo"><h2 id="t-senha">Alterar senha</h2></div>
        <form class="painel__corpo formulario" method="post" action="<?= e(url('/conta/senha')) ?>" novalidate>
            <?= csrf_field() ?>
            <?= $this->partial('partials/campo', ['nome' => 'senha_atual', 'rotulo' => 'Senha atual', 'tipo' => 'password', 'obrigatorio' => true, 'atributos' => ['autocomplete' => 'current-password']]) ?>
            <?= $this->partial('partials/campo', ['nome' => 'senha_nova', 'rotulo' => 'Nova senha', 'tipo' => 'password', 'obrigatorio' => true,
                'ajuda' => 'Mínimo de 8 caracteres. Use letras, números e símbolos.', 'atributos' => ['autocomplete' => 'new-password', 'minlength' => '8']]) ?>
            <?= $this->partial('partials/campo', ['nome' => 'senha_confirmacao', 'rotulo' => 'Repetir nova senha', 'tipo' => 'password', 'obrigatorio' => true, 'atributos' => ['autocomplete' => 'new-password']]) ?>
            <div class="barra-form"><button class="btn btn--primario" type="submit">Guardar nova senha</button></div>
        </form>
    </section>
</div>
