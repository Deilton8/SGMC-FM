<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Database;

/**
 * Contadores sequenciais atómicos (contratos, recibos, clientes).
 * O UPDATE bloqueia a linha até ao fim da transação, por isso dois utilizadores
 * em simultâneo nunca recebem o mesmo número — e, se a transação falhar, o número não se perde.
 */
final class Sequencias
{
    public function __construct(private readonly Database $db)
    {
    }

    public function proximo(string $nome, int $primeiro = 1): int
    {
        $this->db->execute('INSERT IGNORE INTO sequencias (nome, valor) VALUES (?, ?)', [$nome, max(0, $primeiro - 1)]);
        $this->db->execute('UPDATE sequencias SET valor = LAST_INSERT_ID(valor + 1) WHERE nome = ?', [$nome]);

        return (int) $this->db->value('SELECT LAST_INSERT_ID()');
    }

    /** Garante que o próximo número gerado será pelo menos $ultimoUsado + 1 (nunca recua). */
    public function garantirMinimo(string $nome, int $ultimoUsado): void
    {
        $this->db->execute(
            'INSERT INTO sequencias (nome, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = GREATEST(valor, ?)',
            [$nome, $ultimoUsado, $ultimoUsado],
        );
    }
}
