<?php

declare(strict_types=1);

namespace App\Modules\Utilizadores\Repositories;

use App\Core\Database;

final class UtilizadorRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function todos(): array
    {
        return $this->db->select('SELECT id, nome, utilizador, perfil, estado, ultimo_login_em, criado_em FROM utilizadores ORDER BY nome');
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->db->first('SELECT * FROM utilizadores WHERE id = ?', [$id]);
    }

    public function loginExiste(string $login, ?int $exceto = null): bool
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM utilizadores WHERE utilizador = ? AND id <> ?', [$login, $exceto ?? 0]) > 0;
    }

    public function contarAdministradoresAtivos(?int $exceto = null): int
    {
        return (int) $this->db->value(
            "SELECT COUNT(*) FROM utilizadores WHERE perfil = 'Administrador' AND estado = 'Ativo' AND id <> ?",
            [$exceto ?? 0],
        );
    }

    /** @param array<string, mixed> $dados */
    public function criar(array $dados): int
    {
        return $this->db->insert('utilizadores', $dados);
    }

    /** @param array<string, mixed> $dados */
    public function atualizar(int $id, array $dados): void
    {
        $this->db->update('utilizadores', $dados, ['id' => $id]);
    }

    public function excluir(int $id): void
    {
        $this->db->execute('DELETE FROM utilizadores WHERE id = ?', [$id]);
    }
}
