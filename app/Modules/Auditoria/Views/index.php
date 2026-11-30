<?php /** @var list<array<string, mixed>> $itens @var \App\Core\Paginator $paginador @var list<string> $entidades @var array<string, string> $filtros */ ?>
<div class="pagina-topo"><div><h1>Registo de auditoria</h1><p>Quem fez o quê e quando. Os registos não podem ser alterados pela aplicação.</p></div></div>
<section class="painel" aria-label="Registo de auditoria">
    <form class="painel__corpo filtros" method="get" action="<?= e(url('/auditoria')) ?>">
        <div class="campo"><label for="entidade">Área</label><select id="entidade" name="entidade"><option value="">Todas</option>
            <?php foreach ($entidades as $en): ?><option<?= selected($filtros['entidade'], $en) ?>><?= e($en) ?></option><?php endforeach; ?></select></div>
        <div class="campo"><label for="q">Pesquisar</label><input id="q" name="q" type="search" value="<?= e($filtros['q']) ?>" placeholder="Utilizador, ação ou nº"></div>
        <button class="btn" type="submit">Filtrar</button>
    </form>
    <?php if ($itens === []): ?><p class="tabela-vazia">Sem registos.</p>
    <?php else: ?>
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de auditoria">
        <table class="tabela">
            <thead><tr><th scope="col">Data</th><th scope="col">Utilizador</th><th scope="col">Ação</th><th scope="col">Área</th><th scope="col">Ref.</th><th scope="col">Detalhes</th><th scope="col">IP</th></tr></thead>
            <tbody>
            <?php foreach ($itens as $a): ?>
                <tr>
                    <td><?= e(datetime_br($a['criado_em'])) ?></td><td><?= e($a['utilizador_nome']) ?></td><td><?= e($a['acao']) ?></td>
                    <td><?= e($a['entidade']) ?></td><td><?= e($a['entidade_id'] ?? '') ?></td><td><small><?= e($a['detalhes'] ?? '') ?></small></td><td><?= e($a['ip'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->partial('partials/paginacao', ['paginador' => $paginador]) ?>
    <?php endif; ?>
</section>
