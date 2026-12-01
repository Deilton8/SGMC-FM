<?php
/** @var array<string, mixed>|null $cliente @var list<string> $provincias */
$c = $cliente ?? [];
$acao = $cliente === null ? url('/clientes') : url('/clientes/' . $c['id']);
$v = static fn (string $k, mixed $d = ''): mixed => $c[$k] ?? $d;
$campo = fn (array $a) => $this->partial('partials/campo', $a);
?>
<div class="pagina-topo"><div><h1><?= e($titulo) ?></h1><p>Apenas o nome é obrigatório; BI e telefone são recomendados.</p></div></div>

<form class="formulario" method="post" action="<?= e($acao) ?>" novalidate>
    <?= csrf_field() ?>
    <section class="painel" aria-labelledby="g-pessoal">
        <div class="painel__corpo"><fieldset><legend id="g-pessoal">Dados pessoais</legend>
            <div class="grelha-form">
                <?= $campo(['nome' => 'nome_completo', 'rotulo' => 'Nome completo', 'obrigatorio' => true, 'valor' => $v('nome_completo'), 'classe' => 'largo', 'atributos' => ['autocomplete' => 'name', 'maxlength' => 150]]) ?>
                <?= $campo(['nome' => 'bi', 'rotulo' => 'Nº do BI / documento', 'ajuda' => 'Recomendado: ajuda a evitar clientes duplicados.', 'valor' => $v('bi'), 'atributos' => ['maxlength' => 30]]) ?>
                <?= $campo(['nome' => 'nuit', 'rotulo' => 'NUIT', 'valor' => $v('nuit'), 'atributos' => ['maxlength' => 20, 'inputmode' => 'numeric']]) ?>
                <?= $campo(['nome' => 'sexo', 'rotulo' => 'Sexo', 'tipo' => 'select', 'valor' => $v('sexo'), 'opcoes' => ['' => '—', 'Feminino' => 'Feminino', 'Masculino' => 'Masculino']]) ?>
                <?= $campo(['nome' => 'data_nascimento', 'rotulo' => 'Data de nascimento', 'tipo' => 'date', 'valor' => $v('data_nascimento'), 'atributos' => ['max' => date('Y-m-d')]]) ?>
                <?= $campo(['nome' => 'profissao', 'rotulo' => 'Profissão', 'valor' => $v('profissao'), 'atributos' => ['maxlength' => 100]]) ?>
            </div></fieldset></div>
    </section>

    <section class="painel" aria-labelledby="g-contacto">
        <div class="painel__corpo"><fieldset><legend id="g-contacto">Contacto e morada</legend>
            <div class="grelha-form">
                <?= $campo(['nome' => 'telefone', 'rotulo' => 'Telefone', 'tipo' => 'tel', 'valor' => $v('telefone'), 'ajuda' => 'Ex.: 84 123 4567. Recomendado para cobrança.', 'atributos' => ['autocomplete' => 'tel', 'maxlength' => 30]]) ?>
                <?= $campo(['nome' => 'telefone_alternativo', 'rotulo' => 'Telefone alternativo', 'tipo' => 'tel', 'valor' => $v('telefone_alternativo'), 'atributos' => ['maxlength' => 30]]) ?>
                <?= $campo(['nome' => 'email', 'rotulo' => 'E-mail', 'tipo' => 'email', 'valor' => $v('email'), 'ajuda' => 'Necessário para receber lembretes por e-mail.', 'atributos' => ['autocomplete' => 'email', 'maxlength' => 150]]) ?>
                <?= $campo(['nome' => 'endereco', 'rotulo' => 'Endereço', 'valor' => $v('endereco'), 'classe' => 'largo', 'atributos' => ['maxlength' => 200]]) ?>
                <?= $campo(['nome' => 'bairro', 'rotulo' => 'Bairro', 'valor' => $v('bairro'), 'atributos' => ['maxlength' => 100]]) ?>
                <?= $campo(['nome' => 'distrito', 'rotulo' => 'Distrito', 'valor' => $v('distrito'), 'atributos' => ['maxlength' => 100]]) ?>
                <?= $campo(['nome' => 'provincia', 'rotulo' => 'Província', 'tipo' => 'select', 'valor' => $v('provincia'), 'opcoes' => ['' => '—'] + array_combine($provincias, $provincias)]) ?>
            </div></fieldset></div>
    </section>

    <section class="painel" aria-labelledby="g-fiador">
        <div class="painel__corpo"><fieldset><legend id="g-fiador">Fiador, estado e notas</legend>
            <div class="grelha-form">
                <?= $campo(['nome' => 'nome_fiador', 'rotulo' => 'Nome do fiador', 'valor' => $v('nome_fiador'), 'atributos' => ['maxlength' => 150]]) ?>
                <?= $campo(['nome' => 'telefone_fiador', 'rotulo' => 'Telefone do fiador', 'tipo' => 'tel', 'valor' => $v('telefone_fiador'), 'atributos' => ['maxlength' => 30]]) ?>
                <?= $campo(['nome' => 'estado', 'rotulo' => 'Estado', 'tipo' => 'select', 'valor' => $v('estado', 'Ativo'), 'opcoes' => ['Ativo' => 'Ativo', 'Bloqueado' => 'Bloqueado'], 'ajuda' => 'Clientes bloqueados não podem receber novos empréstimos.']) ?>
                <?= $campo(['nome' => 'observacoes', 'rotulo' => 'Observações', 'tipo' => 'textarea', 'valor' => $v('observacoes'), 'classe' => 'largo', 'atributos' => ['maxlength' => 2000]]) ?>
            </div></fieldset></div>
    </section>

    <div class="barra-form">
        <button class="btn btn--primario" type="submit" data-carregando="A guardar…">Guardar cliente</button>
        <a class="btn" href="<?= e(url($cliente === null ? '/clientes' : '/clientes/' . $c['id'])) ?>">Cancelar</a>
    </div>
</form>
