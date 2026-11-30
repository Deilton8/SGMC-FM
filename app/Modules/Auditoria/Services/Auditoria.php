<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Services;

use App\Core\Database;
use App\Core\Paginator;

/** Registo imutável de ações relevantes: quem, o quê, quando e de onde. */
final class Auditoria
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed>|null $utilizador
     * @param array<string, mixed> $detalhes
     */
    public function registar(?array $utilizador, string $acao, string $entidade, string|int|null $entidadeId = null, array $detalhes = []): void
    {
        $this->db->insert('auditoria', [
            'utilizador_id'   => $utilizador['id'] ?? null,
            'utilizador_nome' => $utilizador['nome'] ?? 'Sistema',
            'acao'            => $acao,
            'entidade'        => $entidade,
            'entidade_id'     => $entidadeId === null ? null : (string) $entidadeId,
            'detalhes'        => $detalhes === [] ? null : json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'ip'              => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : null,
            'criado_em'       => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * @param array<string, mixed> $filtros
     * @return array{itens: list<array<string, mixed>>, paginador: Paginator, entidades: list<string>}
     */
    public function listar(array $filtros, int $pagina, int $porPagina = 30): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (!empty($filtros['entidade'])) {
            $where[] = 'entidade = ?';
            $params[] = $filtros['entidade'];
        }
        if (!empty($filtros['q'])) {
            $where[] = '(utilizador_nome LIKE ? OR acao LIKE ? OR entidade_id = ?)';
            $params[] = Database::like((string) $filtros['q']);
            $params[] = Database::like((string) $filtros['q']);
            $params[] = (string) $filtros['q'];
        }
        $condition = implode(' AND ', $where);

        $total = (int) $this->db->value("SELECT COUNT(*) FROM auditoria WHERE {$condition}", $params);
        $paginador = new Paginator($total, $pagina, $porPagina);
        $itens = $this->db->select(
            "SELECT * FROM auditoria WHERE {$condition} ORDER BY id DESC LIMIT {$paginador->perPage} OFFSET {$paginador->offset()}",
            $params,
        );
        $entidades = array_column($this->db->select('SELECT DISTINCT entidade FROM auditoria ORDER BY entidade'), 'entidade');

        return ['itens' => $itens, 'paginador' => $paginador, 'entidades' => $entidades];
    }
}
