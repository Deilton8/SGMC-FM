<?php

declare(strict_types=1);

namespace App\Modules\Clientes\Repositories;

use App\Core\Database;
use App\Core\Paginator;

final class ClienteRepository
{
    public const CAMPOS = [
        'nome_completo', 'bi', 'nuit', 'telefone', 'telefone_alternativo', 'email', 'sexo', 'data_nascimento',
        'profissao', 'endereco', 'bairro', 'distrito', 'provincia', 'nome_fiador', 'telefone_fiador', 'observacoes', 'estado',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $filtros @return array{itens: list<array<string, mixed>>, paginador: Paginator} */
    public function paginar(array $filtros, int $pagina, int $porPagina = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filtros['estado'])) {
            $where[] = 'estado = ?';
            $params[] = $filtros['estado'];
        }
        if (!empty($filtros['q'])) {
            $like = Database::like((string) $filtros['q']);
            $where[] = '(nome_completo LIKE ? OR bi LIKE ? OR telefone LIKE ? OR codigo LIKE ?)';
            array_push($params, $like, $like, $like, $like);
        }
        $condition = implode(' AND ', $where);

        $total = (int) $this->db->value("SELECT COUNT(*) FROM clientes WHERE {$condition}", $params);
        $paginador = new Paginator($total, $pagina, $porPagina);
        $itens = $this->db->select(
            "SELECT id, codigo, nome_completo, bi, telefone, estado, criado_em FROM clientes WHERE {$condition}
             ORDER BY id DESC LIMIT {$paginador->perPage} OFFSET {$paginador->offset()}",
            $params,
        );

        return ['itens' => $itens, 'paginador' => $paginador];
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->db->first('SELECT * FROM clientes WHERE id = ?', [$id]);
    }

    public function biExiste(string $bi, ?int $exceto = null): bool
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM clientes WHERE bi = ? AND id <> ?', [$bi, $exceto ?? 0]) > 0;
    }

    /** @param array<string, mixed> $dados */
    public function criar(array $dados): int
    {
        return $this->db->insert('clientes', $dados);
    }

    /** @param array<string, mixed> $dados */
    public function atualizar(int $id, array $dados): void
    {
        $this->db->update('clientes', $dados, ['id' => $id]);
    }

    public function excluir(int $id): void
    {
        $this->db->execute('DELETE FROM clientes WHERE id = ?', [$id]);
    }

    public function temEmprestimos(int $id): bool
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM emprestimos WHERE cliente_id = ?', [$id]) > 0;
    }

    /** @return list<array<string, mixed>> */
    public function pesquisar(string $termo, int $limite = 8, bool $apenasAtivos = false): array
    {
        $like = Database::like($termo);

        return $this->db->select(
            'SELECT id, codigo, nome_completo, bi, telefone, estado FROM clientes
              WHERE (nome_completo LIKE ? OR bi LIKE ? OR telefone LIKE ? OR codigo LIKE ?)'
            . ($apenasAtivos ? " AND estado = 'Ativo'" : '') . ' ORDER BY nome_completo LIMIT ' . (int) $limite,
            [$like, $like, $like, $like],
        );
    }

    /** @return array{contratos: int, ativos: int, saldo_devedor: string, em_atraso: int} */
    public function resumo(int $id): array
    {
        $r = $this->db->first(
            "SELECT COUNT(*) AS contratos,
                    COALESCE(SUM(estado IN ('Ativo','Em atraso')), 0) AS ativos,
                    COALESCE(SUM(CASE WHEN estado IN ('Ativo','Em atraso') THEN saldo_devedor END), 0) AS saldo_devedor,
                    COALESCE(SUM(estado = 'Em atraso'), 0) AS em_atraso
               FROM emprestimos WHERE cliente_id = ?",
            [$id],
        ) ?? [];

        return [
            'contratos' => (int) ($r['contratos'] ?? 0), 'ativos' => (int) ($r['ativos'] ?? 0),
            'saldo_devedor' => (string) ($r['saldo_devedor'] ?? '0'), 'em_atraso' => (int) ($r['em_atraso'] ?? 0),
        ];
    }

    public function contar(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM clientes');
    }
}
