<?php
/** @var array<string, mixed>|null $emprestimo @var array<string, mixed>|null $cliente @var list<string> $unidades */
$edit = $emprestimo !== null;
$x = $emprestimo ?? [];
$v = static fn (string $k, mixed $d = ''): mixed => $x[$k] ?? $d;
$estado = (string) ($x['estado'] ?? 'Pendente');
$acao = $edit ? url('/emprestimos/' . $x['numero_contrato']) : url('/emprestimos');
$campo = fn (array $a) => $this->partial('partials/campo', $a);
$clienteId = old('cliente_id', $cliente['id'] ?? '');
$clienteNome = $cliente['nome_completo'] ?? '';
?>
<div class="pagina-topo"><div><h1><?= e($titulo) ?></h1>
    <?php if ($edit): ?><p>Estado atual: <?= badge($estado) ?></p><?php endif; ?></div></div>

<?php if ($edit && $estado !== 'Pendente'): ?>
    <div class="aviso aviso--aviso" role="note"><?= icon('alerta') ?><p>Este contrato já foi aprovado. Alterar valores recria o plano de prestações e só é permitido a Administradores, enquanto não existirem pagamentos. Caso contrário, use «Renegociar».</p></div>
<?php endif; ?>

<form class="formulario" id="form-emprestimo" method="post" action="<?= e($acao) ?>" novalidate
      data-simular-url="<?= e(url('/emprestimos/simular')) ?>" data-moeda="<?= e(setting('moeda', 'MZN') === 'MZN' ? 'MT' : setting('moeda', 'MZN')) ?>">
    <?= csrf_field() ?>
    <section class="painel" aria-labelledby="g-cond">
        <div class="painel__corpo"><fieldset><legend id="g-cond">Condições do empréstimo</legend>
            <div class="grelha-form">
                <?php if ($edit): ?>
                    <div class="campo largo"><span class="campo__obrigatorio">Cliente</span><strong><?= e($x['cliente_nome']) ?></strong></div>
                <?php else: ?>
                    <div class="campo largo combo" data-combo data-url="<?= e(url('/clientes/buscar')) ?>">
                        <label for="cliente_busca">Cliente <span class="campo__obrigatorio">(obrigatório)</span></label>
                        <input id="cliente_busca" type="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="cliente_lista" aria-autocomplete="list"
                               value="<?= e($clienteNome) ?>" placeholder="Escreva o nome, BI ou telefone (mín. 2 letras)"
                               <?= field_error('cliente_id') ? 'aria-invalid="true" aria-describedby="erro-cliente_id"' : '' ?>>
                        <input type="hidden" name="cliente_id" id="cliente_id" value="<?= e($clienteId) ?>">
                        <div class="combo__lista" id="cliente_lista" role="listbox" aria-label="Clientes encontrados" hidden></div>
                        <?= field_error_html('cliente_id') ?>
                    </div>
                <?php endif; ?>

                <?php if (!$edit): ?>
                    <?= $campo(['nome' => 'valor_solicitado', 'rotulo' => 'Valor solicitado', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $v('valor_solicitado'), 'atributos' => ['step' => '0.01', 'min' => '0.01', 'inputmode' => 'decimal']]) ?>
                <?php endif; ?>
                <?= $campo(['nome' => 'valor_aprovado', 'rotulo' => $edit ? 'Valor aprovado (capital)' : 'Valor aprovado', 'tipo' => 'number', 'obrigatorio' => $edit, 'valor' => $v('valor_aprovado'),
                    'ajuda' => $edit ? null : 'Se vazio, assume o valor solicitado.', 'atributos' => ['step' => '0.01', 'min' => '0.01', 'inputmode' => 'decimal']]) ?>
                <?= $campo(['nome' => 'taxa_juros', 'rotulo' => 'Taxa de juros (% por unidade de prazo)', 'tipo' => 'number', 'obrigatorio' => true,
                    'valor' => $v('taxa_juros', setting('taxa_juros_padrao', '10')) + 0, 'ajuda' => 'Juro simples: capital × taxa × prazo.', 'atributos' => ['step' => '0.001', 'min' => '0', 'max' => '100']]) ?>
                <?= $campo(['nome' => 'prazo', 'rotulo' => 'Prazo', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $v('prazo', 3), 'atributos' => ['step' => '1', 'min' => '1', 'max' => '3650']]) ?>
                <?= $campo(['nome' => 'unidade_prazo', 'rotulo' => 'Unidade do prazo', 'tipo' => 'select', 'valor' => $v('unidade_prazo', 'meses'),
                    'opcoes' => ['dias' => 'Dias', 'semanas' => 'Semanas', 'meses' => 'Meses']]) ?>
                <?= $campo(['nome' => 'numero_parcelas', 'rotulo' => 'Número de parcelas', 'tipo' => 'number', 'valor' => $v('numero_parcelas'),
                    'ajuda' => 'Se vazio, uma parcela por unidade de prazo.', 'atributos' => ['step' => '1', 'min' => '1', 'max' => '366']]) ?>
                <?= $campo(['nome' => 'data_desembolso', 'rotulo' => 'Data de desembolso (base dos vencimentos)', 'tipo' => 'date', 'valor' => $v('data_desembolso', date('Y-m-d')),
                    'atributos' => $edit && $estado !== 'Pendente' ? ['disabled' => 'disabled'] : []]) ?>
                <?= $campo(['nome' => 'observacoes', 'rotulo' => 'Observações', 'tipo' => 'textarea', 'valor' => $v('observacoes'), 'classe' => 'largo', 'atributos' => ['maxlength' => 2000]]) ?>
            </div></fieldset></div>
    </section>

    <section class="painel" aria-labelledby="g-sim">
        <div class="painel__topo"><h2 id="g-sim">Simulação</h2><button class="btn btn--pequeno" type="button" id="botao-simular">Atualizar simulação</button></div>
        <div class="painel__corpo" id="simulador" aria-live="polite">
            <p class="campo__ajuda" id="simulador-vazio">Preencha o valor, a taxa e o prazo para ver o plano de prestações.</p>
        </div>
    </section>

    <div class="barra-form">
        <button class="btn btn--primario" type="submit" data-carregando="A guardar…"><?= $edit ? 'Guardar alterações' : 'Criar empréstimo' ?></button>
        <a class="btn" href="<?= e(url($edit ? '/emprestimos/' . $x['numero_contrato'] : '/emprestimos')) ?>">Cancelar</a>
    </div>
</form>
