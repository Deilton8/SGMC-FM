<?php /** @var list<array<string, mixed>> $itens @var \App\Core\Paginator $paginador @var array<string, string> $filtros */ ?>
<div class="pagina-topo">
    <div><h1>Clientes</h1><p><?= (int) $paginador->total ?> cliente(s) encontrado(s).</p></div>
    <div class="acoes"><a class="btn btn--primario" href="<?= e(url('/clientes/novo')) ?>"><?= icon('mais') ?> Novo cliente</a></div>
</div>

<section class="painel" aria-label="Lista de clientes">
    <form class="painel__corpo filtros" method="get" action="<?= e(url('/clientes')) ?>">
        <div class="campo"><label for="q">Pesquisar</label><input id="q" name="q" type="search" value="<?= e($filtros['q']) ?>" placeholder="Nome, BI, telefone ou código"></div>
        <div class="campo"><label for="estado">Estado</label>
            <select id="estado" name="estado">
                <option value="">Todos</option>
                <?php foreach (['Ativo', 'Bloqueado'] as $s): ?><option<?= selected($filtros['estado'], $s) ?>><?= e($s) ?></option><?php endforeach; ?>
            </select></div>
        <button class="btn" type="submit">Filtrar</button>
    </form>

    <?php if ($itens === []): ?>
        <p class="tabela-vazia">Nenhum cliente encontrado.</p>
    <?php else: ?>
        <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de clientes">
            <table class="tabela">
                <thead><tr><th scope="col">Código</th><th scope="col">Nome</th><th scope="col">BI</th><th scope="col">Telefone</th><th scope="col">Estado</th><th scope="col"><span class="so-leitor">Ações</span></th></tr></thead>
                <tbody>
                <?php foreach ($itens as $c): ?>
                    <tr>
                        <td><?= e($c['codigo']) ?></td>
                        <td><a href="<?= e(url('/clientes/' . $c['id'])) ?>"><?= e($c['nome_completo']) ?></a></td>
                        <td><?= e($c['bi'] ?? '—') ?></td>
                        <td><?= e($c['telefone'] ?? '—') ?></td>
                        <td><?= badge($c['estado']) ?></td>
                        <td class="acoes-celula">
                            <a class="btn btn--pequeno" href="<?= e(url('/clientes/' . $c['id'] . '/editar')) ?>"><?= icon('editar') ?> Editar<span class="so-leitor"> <?= e($c['nome_completo']) ?></span></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->partial('partials/paginacao', ['paginador' => $paginador]) ?>
    <?php endif; ?>
</section>
