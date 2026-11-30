<h1 class="so-leitor">Iniciar sessão</h1>
<form class="formulario" method="post" action="<?= e(url('/login')) ?>" novalidate>
    <?= csrf_field() ?>
    <?= $this->partial('partials/campo', ['nome' => 'utilizador', 'rotulo' => 'Utilizador', 'obrigatorio' => true,
        'atributos' => ['autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'autofocus' => 'autofocus']]) ?>
    <?= $this->partial('partials/campo', ['nome' => 'senha', 'rotulo' => 'Senha', 'tipo' => 'password', 'obrigatorio' => true,
        'atributos' => ['autocomplete' => 'current-password']]) ?>
    <button class="btn btn--primario" type="submit" data-carregando="A entrar…">Entrar</button>
</form>
