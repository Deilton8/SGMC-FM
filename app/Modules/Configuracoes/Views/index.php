<?php
/** @var list<string> $canais */
$cfg = static fn (string $k, mixed $d = ''): mixed => setting($k, $d);
$campo = fn (array $a) => $this->partial('partials/campo', $a);
$empresa = app(\App\Modules\Configuracoes\Services\Configuracoes::class)->empresa();
?>
<div class="pagina-topo"><div><h1>Configurações</h1><p>Dados da empresa, parâmetros financeiros, numeração e notificações.</p></div></div>

<nav class="acoes espaco-baixo" aria-label="Secções das configurações">
    <a class="btn btn--pequeno" href="#empresa">Empresa</a><a class="btn btn--pequeno" href="#financeiro">Financeiro</a>
    <a class="btn btn--pequeno" href="#numeracao">Numeração</a><a class="btn btn--pequeno" href="#notificacoes">Notificações</a>
    <a class="btn btn--pequeno" href="<?= e(url('/utilizadores')) ?>">Utilizadores</a>
    <a class="btn btn--pequeno" href="<?= e(url('/importacao')) ?>">Importar dados</a>
</nav>

<section class="painel" id="empresa" aria-labelledby="t-emp">
    <div class="painel__topo"><h2 id="t-emp">Dados da empresa</h2></div>
    <form class="painel__corpo formulario" method="post" action="<?= e(url('/configuracoes/empresa')) ?>" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>
        <div class="grelha-form">
            <?= $campo(['nome' => 'nome_empresa', 'rotulo' => 'Nome da empresa', 'obrigatorio' => true, 'valor' => $cfg('nome_empresa'), 'atributos' => ['maxlength' => 120]]) ?>
            <?= $campo(['nome' => 'telefone_empresa', 'rotulo' => 'Telefone', 'tipo' => 'tel', 'valor' => $cfg('telefone_empresa'), 'atributos' => ['maxlength' => 60]]) ?>
            <?= $campo(['nome' => 'email_empresa', 'rotulo' => 'E-mail', 'tipo' => 'email', 'valor' => $cfg('email_empresa'), 'atributos' => ['maxlength' => 150]]) ?>
            <?= $campo(['nome' => 'endereco_empresa', 'rotulo' => 'Endereço', 'valor' => $cfg('endereco_empresa'), 'atributos' => ['maxlength' => 200]]) ?>
            <div class="campo largo">
                <label for="logotipo">Logotipo</label>
                <?php if ($empresa['logotipo'] !== ''): ?><img class="marca__logo" src="<?= e(url('/' . $empresa['logotipo'])) ?>" alt="Logotipo atual"><?php endif; ?>
                <input id="logotipo" name="logotipo" type="file" accept="image/png,image/jpeg,image/webp" aria-describedby="ajuda-logotipo">
                <p class="campo__ajuda" id="ajuda-logotipo">PNG, JPG ou WebP, até 300 KB e 1200×1200 px. Aparece no menu, no login e nos recibos.</p>
                <?php if ($empresa['logotipo'] !== ''): ?>
                    <div class="opcao-linha"><input type="checkbox" id="remover_logotipo" name="remover_logotipo" value="1"><label for="remover_logotipo">Remover o logotipo atual</label></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="barra-form"><button class="btn btn--primario" type="submit">Guardar dados da empresa</button></div>
    </form>
</section>

<section class="painel" id="financeiro" aria-labelledby="t-fin">
    <div class="painel__topo"><h2 id="t-fin">Parâmetros financeiros</h2></div>
    <form class="painel__corpo formulario" method="post" action="<?= e(url('/configuracoes/financeiro')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="grelha-form">
            <?= $campo(['nome' => 'moeda', 'rotulo' => 'Moeda', 'tipo' => 'select', 'valor' => $cfg('moeda', 'MZN'), 'opcoes' => ['MZN' => 'Metical (MT)']]) ?>
            <?= $campo(['nome' => 'taxa_juros_padrao', 'rotulo' => 'Taxa de juros padrão (%)', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $cfg('taxa_juros_padrao', '10'), 'ajuda' => 'Sugerida nos novos empréstimos.', 'atributos' => ['step' => '0.001', 'min' => '0', 'max' => '100']]) ?>
            <?= $campo(['nome' => 'tipo_multa', 'rotulo' => 'Tipo de multa por atraso', 'tipo' => 'select', 'valor' => $cfg('tipo_multa', 'percentual'), 'opcoes' => ['percentual' => 'Percentagem do valor em atraso', 'fixo_diario' => 'Valor fixo por dia de atraso']]) ?>
            <?= $campo(['nome' => 'multa_padrao', 'rotulo' => 'Multa percentual (%)', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $cfg('multa_padrao', '5'), 'atributos' => ['step' => '0.01', 'min' => '0', 'max' => '100']]) ?>
            <?= $campo(['nome' => 'valor_fixo_multa_diaria', 'rotulo' => 'Multa fixa diária', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $cfg('valor_fixo_multa_diaria', '50'), 'ajuda' => 'Por cada dia de atraso de cada prestação vencida.', 'atributos' => ['step' => '0.01', 'min' => '0']]) ?>
        </div>
        <p class="campo__ajuda">A multa é apenas <strong>sugerida</strong> ao registar um pagamento; o operador pode alterá-la.</p>
        <div class="barra-form"><button class="btn btn--primario" type="submit">Guardar parâmetros</button></div>
    </form>
</section>

<section class="painel" id="numeracao" aria-labelledby="t-num">
    <div class="painel__topo"><h2 id="t-num">Numeração</h2></div>
    <form class="painel__corpo formulario" method="post" action="<?= e(url('/configuracoes/numeracao')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="grelha-form">
            <?= $campo(['nome' => 'numero_inicial_contratos', 'rotulo' => 'Número inicial dos contratos', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $cfg('numero_inicial_contratos', '1'), 'atributos' => ['min' => '1', 'step' => '1']]) ?>
            <?= $campo(['nome' => 'numero_inicial_recibos', 'rotulo' => 'Número inicial dos recibos', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $cfg('numero_inicial_recibos', '1'), 'atributos' => ['min' => '1', 'step' => '1']]) ?>
        </div>
        <p class="campo__ajuda">A numeração só avança: nunca repete nem recua para números já usados.</p>
        <div class="barra-form"><button class="btn btn--primario" type="submit">Guardar numeração</button></div>
    </form>
</section>

<section class="painel" id="notificacoes" aria-labelledby="t-not">
    <div class="painel__topo"><h2 id="t-not">Notificações automáticas</h2></div>
    <form class="painel__corpo formulario" method="post" action="<?= e(url('/configuracoes/notificacoes')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="opcao-linha"><input type="checkbox" id="notificacoes_ativas" name="notificacoes_ativas" value="1"<?= checked((bool) old('notificacoes_ativas', $cfg('notificacoes_ativas', '0') === '1')) ?>><label for="notificacoes_ativas">Enviar lembretes e avisos de atraso automaticamente (requer o cron diário)</label></div>
        <div class="grelha-form">
            <?= $campo(['nome' => 'notificacoes_dias_antes', 'rotulo' => 'Lembrar quantos dias antes do vencimento', 'tipo' => 'number', 'obrigatorio' => true, 'valor' => $cfg('notificacoes_dias_antes', '2'), 'atributos' => ['min' => '0', 'max' => '30']]) ?>
            <?= $campo(['nome' => 'notificacoes_canal', 'rotulo' => 'Canal', 'tipo' => 'select', 'valor' => $cfg('notificacoes_canal', 'email'), 'opcoes' => array_combine($canais, array_map('ucfirst', $canais)),
                'ajuda' => 'O cliente precisa de ter e-mail registado. Para SMS/WhatsApp, use o botão de WhatsApp no contrato ou integre um gateway.']) ?>
            <?= $campo(['nome' => 'notificacoes_mensagem_antes', 'rotulo' => 'Mensagem de lembrete (antes do vencimento)', 'tipo' => 'textarea', 'obrigatorio' => true, 'valor' => $cfg('notificacoes_mensagem_antes'), 'classe' => 'largo', 'linhas' => 4,
                'ajuda' => 'Variáveis: {nomeCliente} {numeroContrato} {numeroParcela} {valorParcela} {dataVencimento} {nomeEmpresa}', 'atributos' => ['maxlength' => 600]]) ?>
            <?= $campo(['nome' => 'notificacoes_mensagem_atraso', 'rotulo' => 'Mensagem de atraso', 'tipo' => 'textarea', 'obrigatorio' => true, 'valor' => $cfg('notificacoes_mensagem_atraso'), 'classe' => 'largo', 'linhas' => 4, 'atributos' => ['maxlength' => 600]]) ?>
        </div>
        <div class="barra-form"><button class="btn btn--primario" type="submit">Guardar notificações</button></div>
    </form>
    <form class="painel__rodape" method="post" action="<?= e(url('/configuracoes/notificacoes/testar')) ?>" data-confirm="Processar agora os lembretes e avisos pendentes? Serão enviadas mensagens reais aos clientes." data-confirm-ok="Processar">
        <?= csrf_field() ?>
        <button class="btn" type="submit">Processar notificações agora</button>
        <span class="campo__ajuda">Executa a mesma rotina do cron diário. Cada parcela só é notificada uma vez.</span>
    </form>
</section>
