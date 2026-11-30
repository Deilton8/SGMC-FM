<?php

declare(strict_types=1);

namespace App\Modules\Emprestimos\Services;

use App\Core\Database;

/**
 * Mantém coerentes as parcelas "Atrasada" e o estado "Em atraso" dos empréstimos com a data de hoje.
 * Três UPDATEs em massa (rápidos, com índice) em vez de percorrer linha a linha.
 * Só contratos Ativo/Em atraso têm parcelas exigíveis.
 */
final class AtrasosService
{
    private const INTERVALO_SEGUNDOS = 300;

    public function __construct(private readonly Database $db)
    {
    }

    /** Sincroniza no máximo de 5 em 5 minutos por servidor (o cron diário e as ações de escrita forçam). */
    public function sincronizarSeNecessario(): void
    {
        $ficheiro = BASE_PATH . '/storage/cache/atrasos.ts';
        $ultima = is_file($ficheiro) ? (int) @file_get_contents($ficheiro) : 0;
        if (time() - $ultima < self::INTERVALO_SEGUNDOS && date('Y-m-d', $ultima) === date('Y-m-d')) {
            return;
        }
        $this->sincronizar();
        @file_put_contents($ficheiro, (string) time(), LOCK_EX);
    }

    /** @return array{parcelas_atrasadas: int, contratos_em_atraso: int, contratos_regularizados: int} */
    public function sincronizar(): array
    {
        $hoje = date('Y-m-d');

        return $this->db->transaction(function () use ($hoje): array {
            $parcelas = $this->db->execute(
                "UPDATE parcelas p JOIN emprestimos e ON e.id = p.emprestimo_id
                    SET p.estado = 'Atrasada'
                  WHERE e.estado IN ('Ativo','Em atraso') AND p.estado IN ('Pendente','Parcial') AND p.vencimento < ?",
                [$hoje],
            );
            $emAtraso = $this->db->execute(
                "UPDATE emprestimos e SET e.estado = 'Em atraso'
                  WHERE e.estado = 'Ativo'
                    AND EXISTS (SELECT 1 FROM parcelas p WHERE p.emprestimo_id = e.id AND p.estado = 'Atrasada')",
            );
            $regularizados = $this->db->execute(
                "UPDATE emprestimos e SET e.estado = 'Ativo'
                  WHERE e.estado = 'Em atraso'
                    AND NOT EXISTS (SELECT 1 FROM parcelas p WHERE p.emprestimo_id = e.id AND p.estado = 'Atrasada')",
            );

            return ['parcelas_atrasadas' => $parcelas, 'contratos_em_atraso' => $emAtraso, 'contratos_regularizados' => $regularizados];
        });
    }

    /** Invalida o intervalo para que a próxima leitura volte a sincronizar. */
    public function forcar(): void
    {
        @unlink(BASE_PATH . '/storage/cache/atrasos.ts');
    }
}
