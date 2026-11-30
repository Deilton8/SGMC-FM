<?php /** @var list<array<string, mixed>> $utilizadores */ $eu = auth_user(); ?>
<div class="pagina-topo">
    <div><h1>Utilizadores</h1><p>Contas com acesso ao sistema.</p></div>
    <div class="acoes"><a class="btn btn--primario" href="<?= e(url('/utilizadores/novo')) ?>"><?= icon('mais') ?> Novo utilizador</a></div>
</div>
<section class="painel" aria-label="Lista de utilizadores">
    <div class="tabela-wrap" tabindex="0" role="region" aria-label="Tabela de utilizadores">
        <table class="tabela">
            <thead><tr><th scope="col">Nome</th><th scope="col">Utilizador</th><th scope="col">Perfil</th><th scope="col">Estado</th><th scope="col">Último acesso</th><th scope="col"><span class="so-leitor">Ações</span></th></tr></thead>
            <tbody>
            <?php foreach ($utilizadores as $u): ?>
                <tr>
                    <td><?= e($u['nome']) ?><?= (int) $u['id'] === (int) $eu['id'] ? ' <small>(você)</small>' : '' ?></td>
                    <td><?= e($u['utilizador']) ?></td>
                    <td><?= badge($u['perfil']) ?></td>
                    <td><?= badge($u['estado']) ?></td>
                    <td><?= e(datetime_br($u['ultimo_login_em'])) ?></td>
                    <td class="acoes-celula">
                        <a class="btn btn--pequeno" href="<?= e(url('/utilizadores/' . $u['id'] . '/editar')) ?>"><?= icon('editar') ?> Editar<span class="so-leitor"> <?= e($u['nome']) ?></span></a>
                        <?php if ((int) $u['id'] !== (int) $eu['id']): ?>
                            <form class="inline-form" method="post" action="<?= e(url('/utilizadores/' . $u['id'] . '/excluir')) ?>" data-confirm="Excluir o utilizador «<?= e($u['nome']) ?>»?" data-confirm-ok="Excluir">
                                <?= csrf_field() ?><button class="btn btn--pequeno btn--perigo" type="submit"><?= icon('excluir') ?> Excluir<span class="so-leitor"> <?= e($u['nome']) ?></span></button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
