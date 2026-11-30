<?php

declare(strict_types=1);

namespace App\Modules\Emprestimos\Repositories;

use App\Core\Database;

final class ParcelaRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function doEmprestimo(int $emprestimoId): array
    {
        return $this->db->select('SELECT * FROM parcelas WHERE emprestimo_id = ? ORDER BY numero', [$emprestimoId]);
    }

    /** @param list<array<string, string|int>> $parcelas (saída da CalculadoraEmprestimo) */
    public function inserirVarias(int $emprestimoId, array $parcelas): void
    {
        foreach (array_chunk($parcelas, 100) as $lote) {
            $linhas = [];
            $params = [];
            foreach ($lote as $p) {
                $linhas[] = '(?, ?, ?, ?, ?, ?, 0, ?, \'Pendente\')';
                array_push($params, $emprestimoId, $p['numero'], $p['vencimento'], $p['capital'], $p['juros'], $p['total'], $p['saldo']);
            }
            $this->db->execute(
                'INSERT INTO parcelas (emprestimo_id, numero, vencimento, capital, juros, total, valor_pago, saldo_apos, estado) VALUES ' . implode(', ', $linhas),
                $params,
            );
        }
    }

    public function apagarDoEmprestimo(int $emprestimoId): void
    {
        $this->db->execute('DELETE FROM parcelas WHERE emprestimo_id = ?', [$emprestimoId]);
    }

    /** Parcelas em aberto, da mais antiga para a mais recente, bloqueadas até ao fim da transação. @return list<array<string, mixed>> */
    public function abertasBloqueadas(int $emprestimoId): array
    {
        return $this->db->select(
            "SELECT * FROM parcelas WHERE emprestimo_id = ? AND estado IN ('Pendente','Parcial','Atrasada') ORDER BY numero FOR UPDATE",
            [$emprestimoId],
        );
    }

    /** @return list<array<string, mixed>> */
    public function abertas(int $emprestimoId): array
    {
        return $this->db->select(
            "SELECT * FROM parcelas WHERE emprestimo_id = ? AND estado IN ('Pendente','Parcial','Atrasada') ORDER BY numero",
            [$emprestimoId],
        );
    }

    public function atualizarPagamento(int $id, string $valorPago, string $estado): void
    {
        $this->db->update('parcelas', ['valor_pago' => $valorPago, 'estado' => $estado], ['id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function bloquear(int $id): ?array
    {
        return $this->db->first('SELECT * FROM parcelas WHERE id = ? FOR UPDATE', [$id]);
    }

    public function temPagamento(int $emprestimoId): bool
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM parcelas WHERE emprestimo_id = ? AND valor_pago > 0', [$emprestimoId]) > 0;
    }

    public function marcarAbertasComoSubstituidas(int $emprestimoId): void
    {
        $this->db->execute(
            "UPDATE parcelas SET estado = 'Substituída' WHERE emprestimo_id = ? AND estado IN ('Pendente','Parcial','Atrasada')",
            [$emprestimoId],
        );
    }
}
