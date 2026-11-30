<?php

declare(strict_types=1);

namespace App\Modules\Dashboard\Services;

use App\Core\Database;
use App\Modules\Caixa\Services\CaixaService;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Pagamentos\Repositories\PagamentoRepository;

/** Indicadores do painel: agregações SQL (SUM/COUNT) — nunca carrega tabelas inteiras para memória. */
final class DashboardService
{
    public function __construct(
        private readonly Database $db,
        private readonly CaixaService $caixa,
        private readonly PagamentoRepository $pagamentos,
        private readonly AtrasosService $atrasos,
    ) {
    }

    /** @return array<string, mixed> */
    public function indicadores(): array
    {
        $this->atrasos->sincronizarSeNecessario();

        $carteira = $this->db->first(
            "SELECT COUNT(*) AS ativos, COALESCE(SUM(valor_aprovado), 0) AS emprestado,
                    COALESCE(SUM(estado = 'Em atraso'), 0) AS em_atraso,
                    COALESCE(SUM(CASE WHEN estado = 'Em atraso' THEN saldo_devedor END), 0) AS valor_em_atraso,
                    COALESCE(SUM(saldo_devedor), 0) AS saldo_carteira
               FROM emprestimos WHERE estado IN ('Ativo','Em atraso')",
        ) ?? [];

        $proximos = $this->db->select(
            "SELECT p.numero, p.vencimento, p.total, p.valor_pago, p.estado, e.numero_contrato, c.nome_completo AS cliente_nome
               FROM parcelas p
               JOIN emprestimos e ON e.id = p.emprestimo_id AND e.estado IN ('Ativo','Em atraso')
               JOIN clientes c ON c.id = e.cliente_id
              WHERE p.estado IN ('Pendente','Parcial') AND p.vencimento BETWEEN ? AND ?
              ORDER BY p.vencimento, e.numero_contrato LIMIT 8",
            [date('Y-m-d'), date('Y-m-d', strtotime('+30 days'))],
        );

        return [
            'total_clientes'      => (int) $this->db->value('SELECT COUNT(*) FROM clientes'),
            'emprestimos_ativos'  => (int) ($carteira['ativos'] ?? 0),
            'valor_emprestado'    => (string) ($carteira['emprestado'] ?? '0'),
            'saldo_carteira'      => (string) ($carteira['saldo_carteira'] ?? '0'),
            'em_atraso'           => (int) ($carteira['em_atraso'] ?? 0),
            'valor_em_atraso'     => (string) ($carteira['valor_em_atraso'] ?? '0'),
            'recebido_hoje'       => $this->pagamentos->recebidoDesde(date('Y-m-d 00:00:00')),
            'saldo_caixa'         => $this->caixa->saldo(),
            'ultimos_pagamentos'  => $this->pagamentos->recentes(8),
            'proximos_vencimentos' => $proximos,
        ];
    }
}
