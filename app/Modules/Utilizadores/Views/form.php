<?php /** @var array<string, mixed>|null $utilizador */
$u = $utilizador ?? []; $novo = $utilizador === null;
$campo = fn (array $a) => $this->partial('partials/campo', $a); ?>
<div class="pagina-topo"><div><h1><?= e($titulo) ?></h1></div></div>
<form class="formulario" method="post" action="<?= e(url($novo ? '/utilizadores' : '/utilizadores/' . $u['id'])) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="painel"><div class="painel__corpo"><div class="grelha-form">
        <?= $campo(['nome' => 'nome', 'rotulo' => 'Nome completo', 'obrigatorio' => true, 'valor' => $u['nome'] ?? '', 'atributos' => ['maxlength' => 120]]) ?>
        <?php if ($novo): ?>
            <?= $campo(['nome' => 'utilizador', 'rotulo' => 'Nome de utilizador (login)', 'obrigatorio' => true, 'ajuda' => 'Letras minúsculas, números, ponto, hífen ou sublinhado (3 a 40).', 'atributos' => ['autocomplete' => 'off', 'autocapitalize' => 'none', 'maxlength' => 40]]) ?>
        <?php else: ?>
            <div class="campo"><span class="campo__obrigatorio">Utilizador</span><strong><?= e($u['utilizador']) ?></strong></div>
        <?php endif; ?>
        <?= $campo(['nome' => 'perfil', 'rotulo' => 'Perfil', 'tipo' => 'select', 'obrigatorio' => true, 'valor' => $u['perfil'] ?? 'Operador', 'opcoes' => ['Operador' => 'Operador', 'Administrador' => 'Administrador'],
            'ajuda' => 'Administrador: tudo, incluindo estornos, renegociações, configurações e utilizadores.']) ?>
        <?php if (!$novo): ?>
            <?= $campo(['nome' => 'estado', 'rotulo' => 'Estado', 'tipo' => 'select', 'valor' => $u['estado'], 'opcoes' => ['Ativo' => 'Ativo', 'Inativo' => 'Inativo']]) ?>
        <?php endif; ?>
        <?= $campo(['nome' => 'senha', 'rotulo' => $novo ? 'Senha' : 'Nova senha (deixe vazio para manter)', 'tipo' => 'password', 'obrigatorio' => $novo,
            'ajuda' => 'Mínimo de 8 caracteres.', 'atributos' => ['autocomplete' => 'new-password', 'minlength' => '8']]) ?>
    </div></div></section>
    <div class="barra-form">
        <button class="btn btn--primario" type="submit" data-carregando="A guardar…">Guardar</button>
        <a class="btn" href="<?= e(url('/utilizadores')) ?>">Cancelar</a>
    </div>
</form>
