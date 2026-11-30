<?php

declare(strict_types=1);

namespace App\Modules\Caixa\Repositories;

use App\Core\Database;
use App\Core\Paginator;

final class CaixaRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $dados */
    public function inserir(array $dados): int
    {
        return $this->db->insert('caixa', $dados);
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{where: string, params: list<mixed>}
     */
    private function filtro(array $filtros): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filtros['tipo'])) {
            $where[] = 'tipo = ?';
            $params[] = $filtros['tipo'];
        }
        if (!empty($filtros['data_inicio'])) {
            $where[] = 'data_movimento >= ?';
            $params[] = $filtros['data_inicio'] . ' 00:00:00';
        }
        if (!empty($filtros['data_fim'])) {
            $where[] = 'data_movimento <= ?';
            $params[] = $filtros['data_fim'] . ' 23:59:59';
        }

        return ['where' => implode(' AND ', $where), 'params' => $params];
    }

    /** @param array<string, mixed> $filtros @return array{itens: list<array<string, mixed>>, paginador: Paginator} */
    public function paginar(array $filtros, int $pagina, int $porPagina = 25): array
    {
        ['where' => $where, 'params' => $params] = $this->filtro($filtros);
        $total = (int) $this->db->value("SELECT COUNT(*) FROM caixa WHERE {$where}", $params);
        $paginador = new Paginator($total, $pagina, $porPagina);
        $itens = $this->db->select(
            "SELECT * FROM caixa WHERE {$where} ORDER BY data_movimento DESC, id DESC LIMIT {$paginador->perPage} OFFSET {$paginador->offset()}",
            $params,
        );

        return ['itens' => $itens, 'paginador' => $paginador];
    }

    /** @param array<string, mixed> $filtros @return list<array<string, mixed>> */
    public function todos(array $filtros, int $limite = 10000): array
    {
        ['where' => $where, 'params' => $params] = $this->filtro($filtros);

        return $this->db->select("SELECT * FROM caixa WHERE {$where} ORDER BY data_movimento DESC, id DESC LIMIT {$limite}", $params);
    }

    /** @param array<string, mixed> $filtros @return array{entradas: string, saidas: string} */
    public function somas(array $filtros): array
    {
        ['where' => $where, 'params' => $params] = $this->filtro($filtros);
        $linha = $this->db->first(
            "SELECT COALESCE(SUM(CASE WHEN tipo = 'Entrada' THEN valor END), 0) AS entradas,
                    COALESCE(SUM(CASE WHEN tipo = 'Saída' THEN valor END), 0) AS saidas
               FROM caixa WHERE {$where}",
            $params,
        ) ?? ['entradas' => '0', 'saidas' => '0'];

        return ['entradas' => (string) $linha['entradas'], 'saidas' => (string) $linha['saidas']];
    }

    /** @return array<string, string> saldo, hoje e mês (entradas/saídas) numa única consulta */
    public function totais(string $inicioHoje, string $inicioMes): array
    {
        $r = $this->db->first(
            "SELECT
                COALESCE(SUM(CASE WHEN tipo = 'Entrada' THEN valor ELSE -valor END), 0) AS saldo,
                COALESCE(SUM(CASE WHEN tipo = 'Entrada' AND data_movimento >= ? THEN valor END), 0) AS hoje_entradas,
                COALESCE(SUM(CASE WHEN tipo = 'Saída'   AND data_movimento >= ? THEN valor END), 0) AS hoje_saidas,
                COALESCE(SUM(CASE WHEN tipo = 'Entrada' AND data_movimento >= ? THEN valor END), 0) AS mes_entradas,
                COALESCE(SUM(CASE WHEN tipo = 'Saída'   AND data_movimento >= ? THEN valor END), 0) AS mes_saidas
             FROM caixa",
            [$inicioHoje, $inicioHoje, $inicioMes, $inicioMes],
        ) ?? [];

        return array_map('strval', $r);
    }
}
