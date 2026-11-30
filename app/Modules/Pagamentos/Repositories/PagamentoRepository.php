<?php

declare(strict_types=1);

namespace App\Modules\Pagamentos\Repositories;

use App\Core\Database;
use App\Core\Paginator;

final class PagamentoRepository
{
    private const SELECT = 'SELECT p.*, e.numero_contrato, c.nome_completo AS cliente_nome
        FROM pagamentos p
        JOIN emprestimos e ON e.id = p.emprestimo_id
        JOIN clientes c ON c.id = e.cliente_id';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{where: string, params: list<mixed>}
     */
    private function filtro(array $filtros): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filtros['numero_contrato'])) {
            $where[] = 'e.numero_contrato = ?';
            $params[] = (int) $filtros['numero_contrato'];
        }
        if (!empty($filtros['metodo'])) {
            $where[] = 'p.metodo = ?';
            $params[] = $filtros['metodo'];
        }
        if (!empty($filtros['data_inicio'])) {
            $where[] = 'p.data_pagamento >= ?';
            $params[] = $filtros['data_inicio'] . ' 00:00:00';
        }
        if (!empty($filtros['data_fim'])) {
            $where[] = 'p.data_pagamento <= ?';
            $params[] = $filtros['data_fim'] . ' 23:59:59';
        }

        return ['where' => implode(' AND ', $where), 'params' => $params];
    }

    /** @param array<string, mixed> $filtros @return array{itens: list<array<string, mixed>>, paginador: Paginator, total_recebido: string} */
    public function paginar(array $filtros, int $pagina, int $porPagina = 25): array
    {
        ['where' => $where, 'params' => $params] = $this->filtro($filtros);
        $from = 'FROM pagamentos p JOIN emprestimos e ON e.id = p.emprestimo_id';

        $total = (int) $this->db->value("SELECT COUNT(*) {$from} WHERE {$where}", $params);
        $soma = (string) $this->db->value("SELECT COALESCE(SUM(p.valor_pago), 0) {$from} WHERE {$where} AND p.estado = 'Confirmado'", $params);
        $paginador = new Paginator($total, $pagina, $porPagina);
        $itens = $this->db->select(
            self::SELECT . " WHERE {$where} ORDER BY p.data_pagamento DESC, p.id DESC LIMIT {$paginador->perPage} OFFSET {$paginador->offset()}",
            $params,
        );

        return ['itens' => $itens, 'paginador' => $paginador, 'total_recebido' => $soma];
    }

    /** @param array<string, mixed> $filtros @return list<array<string, mixed>> */
    public function todos(array $filtros, int $limite = 10000): array
    {
        ['where' => $where, 'params' => $params] = $this->filtro($filtros);

        return $this->db->select(self::SELECT . " WHERE {$where} ORDER BY p.data_pagamento DESC, p.id DESC LIMIT {$limite}", $params);
    }

    /** @return array<string, mixed>|null */
    public function buscar(int $id): ?array
    {
        return $this->db->first(self::SELECT . ' WHERE p.id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function bloquear(int $id): ?array
    {
        return $this->db->first('SELECT * FROM pagamentos WHERE id = ? FOR UPDATE', [$id]);
    }

    /** @param array<string, mixed> $dados */
    public function inserir(array $dados): int
    {
        return $this->db->insert('pagamentos', $dados);
    }

    /** @param list<array{parcela_id: int, aplicado: string}> $itens */
    public function inserirParcelas(int $pagamentoId, array $itens): void
    {
        foreach ($itens as $item) {
            $this->db->insert('pagamento_parcelas', ['pagamento_id' => $pagamentoId, 'parcela_id' => $item['parcela_id'], 'aplicado' => $item['aplicado']]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function parcelasDoPagamento(int $pagamentoId): array
    {
        return $this->db->select(
            'SELECT pp.parcela_id, pp.aplicado, pa.numero, pa.estado, pa.total FROM pagamento_parcelas pp
               JOIN parcelas pa ON pa.id = pp.parcela_id WHERE pp.pagamento_id = ? ORDER BY pa.numero',
            [$pagamentoId],
        );
    }

    public function marcarEstornado(int $id, string $operador): void
    {
        $this->db->update('pagamentos', ['estado' => 'Estornado', 'estornado_por' => $operador, 'estornado_em' => date('Y-m-d H:i:s')], ['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function doEmprestimo(int $emprestimoId): array
    {
        return $this->db->select('SELECT * FROM pagamentos WHERE emprestimo_id = ? ORDER BY data_pagamento DESC, id DESC', [$emprestimoId]);
    }

    /** @return list<array<string, mixed>> */
    public function doCliente(int $clienteId, int $limite = 10): array
    {
        return $this->db->select(
            self::SELECT . ' WHERE e.cliente_id = ? ORDER BY p.data_pagamento DESC, p.id DESC LIMIT ' . (int) $limite,
            [$clienteId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function recentes(int $limite = 8): array
    {
        return $this->db->select(self::SELECT . " WHERE p.estado = 'Confirmado' ORDER BY p.data_pagamento DESC, p.id DESC LIMIT " . (int) $limite);
    }

    public function recebidoDesde(string $inicio): string
    {
        return (string) $this->db->value("SELECT COALESCE(SUM(valor_pago), 0) FROM pagamentos WHERE estado = 'Confirmado' AND data_pagamento >= ?", [$inicio]);
    }
}
