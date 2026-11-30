<?php

declare(strict_types=1);

namespace App\Modules\Emprestimos\Repositories;

use App\Core\Database;
use App\Core\Paginator;

final class EmprestimoRepository
{
    private const SELECT_COM_CLIENTE = 'SELECT e.*, c.codigo AS cliente_codigo, c.nome_completo AS cliente_nome, c.telefone AS cliente_telefone,
            c.bi AS cliente_bi, c.estado AS cliente_estado, c.nome_fiador, c.telefone_fiador, c.email AS cliente_email
        FROM emprestimos e JOIN clientes c ON c.id = e.cliente_id';

    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $filtros @return array{itens: list<array<string, mixed>>, paginador: Paginator} */
    public function paginar(array $filtros, int $pagina, int $porPagina = 20): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filtros['estado'])) {
            $where[] = 'e.estado = ?';
            $params[] = $filtros['estado'];
        }
        if (!empty($filtros['cliente_id'])) {
            $where[] = 'e.cliente_id = ?';
            $params[] = (int) $filtros['cliente_id'];
        }
        if (!empty($filtros['q'])) {
            $where[] = '(e.numero_contrato = ? OR c.nome_completo LIKE ? OR c.codigo LIKE ?)';
            $params[] = ctype_digit((string) $filtros['q']) ? (int) $filtros['q'] : 0;
            $params[] = Database::like((string) $filtros['q']);
            $params[] = Database::like((string) $filtros['q']);
        }
        $condition = implode(' AND ', $where);

        $total = (int) $this->db->value("SELECT COUNT(*) FROM emprestimos e JOIN clientes c ON c.id = e.cliente_id WHERE {$condition}", $params);
        $paginador = new Paginator($total, $pagina, $porPagina);
        $itens = $this->db->select(
            self::SELECT_COM_CLIENTE . " WHERE {$condition} ORDER BY e.numero_contrato DESC LIMIT {$paginador->perPage} OFFSET {$paginador->offset()}",
            $params,
        );

        return ['itens' => $itens, 'paginador' => $paginador];
    }

    /** @return array<string, mixed>|null */
    public function buscarPorNumero(int $numero): ?array
    {
        return $this->db->first(self::SELECT_COM_CLIENTE . ' WHERE e.numero_contrato = ?', [$numero]);
    }

    /** Lê e bloqueia a linha até ao fim da transação (evita pagamentos/alterações simultâneos). @return array<string, mixed>|null */
    public function bloquearPorNumero(int $numero): ?array
    {
        return $this->db->first('SELECT * FROM emprestimos WHERE numero_contrato = ? FOR UPDATE', [$numero]);
    }

    /** @return list<array<string, mixed>> */
    public function doCliente(int $clienteId): array
    {
        return $this->db->select('SELECT * FROM emprestimos WHERE cliente_id = ? ORDER BY numero_contrato DESC', [$clienteId]);
    }

    /** @param array<string, mixed> $dados */
    public function inserir(array $dados): int
    {
        return $this->db->insert('emprestimos', $dados);
    }

    /** @param array<string, mixed> $dados */
    public function atualizar(int $id, array $dados): void
    {
        $this->db->update('emprestimos', $dados, ['id' => $id]);
    }

    public function excluir(int $id): void
    {
        $this->db->execute('DELETE FROM emprestimos WHERE id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function buscarSimples(int $numero): ?array
    {
        return $this->db->first('SELECT * FROM emprestimos WHERE numero_contrato = ?', [$numero]);
    }

    /** @return list<array<string, mixed>> */
    public function pesquisarPorNumero(string $termo, int $limite = 8): array
    {
        return $this->db->select(
            self::SELECT_COM_CLIENTE . ' WHERE CAST(e.numero_contrato AS CHAR) LIKE ? ORDER BY e.numero_contrato DESC LIMIT ' . (int) $limite,
            [Database::like($termo)],
        );
    }
}
