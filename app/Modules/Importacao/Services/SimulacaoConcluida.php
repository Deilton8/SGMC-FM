<?php

declare(strict_types=1);

namespace App\Modules\Importacao\Services;

use RuntimeException;

/** Sinal interno: a simulação terminou e a transação deve ser revertida (nada é gravado). */
final class SimulacaoConcluida extends RuntimeException
{
    /** @param array<string, mixed> $relatorio */
    public function __construct(public readonly array $relatorio)
    {
        parent::__construct('Simulação concluída.');
    }
}
