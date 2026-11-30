<?php
/** @var string $conteudo @var string $titulo @var string $menu @var list<string>|null $scripts */
$empresa = app(\App\Modules\Configuracoes\Services\Configuracoes::class)->empresa();
$usuario = auth_user();
$admin = is_admin();
$itens = [
    ['painel', '/painel', 'painel', 'Painel', false],
    ['clientes', '/clientes', 'clientes', 'Clientes', false],
    ['emprestimos', '/emprestimos', 'emprestimos', 'Empréstimos', false],
    ['pagamentos', '/pagamentos', 'pagamentos', 'Pagamentos', false],
    ['caixa', '/caixa', 'caixa', 'Caixa', false],
    ['relatorios', '/relatorios', 'relatorios', 'Relatórios', false],
    ['configuracoes', '/configuracoes', 'configuracoes', 'Configurações', true],
    ['utilizadores', '/utilizadores', 'utilizadores', 'Utilizadores', true],
    ['auditoria', '/auditoria', 'auditoria', 'Auditoria', true],
];
$iniciais = mb_strtoupper(mb_substr((string) ($usuario['nome'] ?? '?'), 0, 1));
?>
<!DOCTYPE html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#0A1929">
    <title><?= e($titulo ?? 'Painel') ?> — <?= e($empresa['nome']) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='7' fill='%230E7A5F'/%3E%3Ctext x='16' y='22' font-size='18' font-family='sans-serif' font-weight='700' text-anchor='middle' fill='white'%3EM%3C/text%3E%3C/svg%3E">
</head>
<body>
<a class="saltar" href="#principal">Saltar para o conteúdo</a>
<?= $this->partial('partials/icones') ?>

<div class="casca" id="casca">
    <aside class="lateral" id="lateral" aria-label="Menu principal">
        <a class="marca" href="<?= e(url('/painel')) ?>">
            <?php if ($empresa['logotipo'] !== ''): ?>
                <img class="marca__logo" src="<?= e(url('/' . $empresa['logotipo'])) ?>" alt="">
            <?php else: ?>
                <span class="marca__inicial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($empresa['nome'], 0, 1))) ?></span>
            <?php endif; ?>
            <span class="marca__nome"><?= e($empresa['nome']) ?></span>
        </a>

        <nav class="menu">
            <ul>
                <?php foreach ($itens as [$chave, $caminho, $icone, $rotulo, $soAdmin]): ?>
                    <?php if ($soAdmin && !$admin) { continue; } ?>
                    <li>
                        <a class="menu__item" href="<?= e(url($caminho)) ?>"<?= ($menu ?? '') === $chave ? ' aria-current="page"' : '' ?>>
                            <?= icon($icone) ?><span><?= e($rotulo) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <div class="lateral__rodape">
            <a class="utilizador" href="<?= e(url('/conta')) ?>"<?= ($menu ?? '') === 'conta' ? ' aria-current="page"' : '' ?>>
                <span class="utilizador__avatar" aria-hidden="true"><?= e($iniciais) ?></span>
                <span class="utilizador__texto">
                    <strong><?= e($usuario['nome'] ?? '') ?></strong>
                    <small><?= e($usuario['perfil'] ?? '') ?> · A minha conta</small>
                </span>
            </a>
            <form method="post" action="<?= e(url('/logout')) ?>" data-confirm="Tem a certeza de que quer terminar a sessão?" data-confirm-ok="Sair">
                <?= csrf_field() ?>
                <button class="menu__item menu__item--sair" type="submit"><?= icon('sair') ?><span>Terminar sessão</span></button>
            </form>
        </div>
    </aside>

    <div class="coluna">
        <header class="topo">
            <button class="topo__menu" type="button" id="botao-menu" aria-controls="lateral" aria-expanded="false">
                <?= icon('menu') ?><span class="so-leitor">Abrir menu</span>
            </button>
            <form class="pesquisa" role="search" action="<?= e(url('/clientes')) ?>" method="get" autocomplete="off"
                  data-pesquisa-global data-url="<?= e(url('/pesquisa')) ?>">
                <label class="so-leitor" for="pesquisa-global">Pesquisar clientes e contratos</label>
                <?= icon('pesquisar') ?>
                <input id="pesquisa-global" name="q" type="search" placeholder="Pesquisar cliente, BI, telefone ou contrato" role="combobox"
                       aria-expanded="false" aria-controls="pesquisa-resultados" aria-autocomplete="list">
                <div class="pesquisa__resultados" id="pesquisa-resultados" role="listbox" aria-label="Resultados da pesquisa" hidden></div>
            </form>
        </header>

        <main id="principal" tabindex="-1">
            <?= $this->partial('partials/mensagens') ?>
            <?= $conteudo ?>
        </main>
        <footer class="rodape">
            <?= e($empresa['nome']) ?><?= $empresa['telefone'] !== '' ? ' · ' . e($empresa['telefone']) : '' ?>
        </footer>
    </div>
</div>

<dialog class="dialogo" id="dialogo-confirmar" aria-labelledby="dialogo-titulo">
    <form method="dialog">
        <h2 id="dialogo-titulo">Confirmar ação</h2>
        <p id="dialogo-texto"></p>
        <div class="dialogo__acoes">
            <button class="btn btn--secundario" value="cancelar">Cancelar</button>
            <button class="btn btn--primario" value="ok" id="dialogo-ok">Confirmar</button>
        </div>
    </form>
</dialog>

<script src="<?= e(asset('js/app.js')) ?>" defer></script>
<?php foreach (($scripts ?? []) as $script): ?>
    <script src="<?= e(asset('js/' . $script)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
