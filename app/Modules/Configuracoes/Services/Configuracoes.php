<?php

declare(strict_types=1);

namespace App\Modules\Configuracoes\Services;

use App\Core\Database;
use Throwable;

/** Leitura/escrita das configurações da empresa (tabela chave/valor) com cache por pedido. */
final class Configuracoes
{
    /** @var array<string, string>|null */
    private ?array $cache = null;

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, string> */
    public function todas(): array
    {
        if ($this->cache === null) {
            try {
                $this->cache = array_column($this->db->select('SELECT chave, valor FROM configuracoes'), 'valor', 'chave');
            } catch (Throwable) {
                return []; // BD indisponível: as páginas de erro continuam a abrir com valores por omissão
            }
        }

        return $this->cache;
    }

    public function get(string $chave, mixed $default = null): mixed
    {
        $valor = $this->todas()[$chave] ?? null;

        return $valor === null || $valor === '' ? $default : $valor;
    }

    public function bool(string $chave): bool
    {
        return in_array((string) ($this->todas()[$chave] ?? '0'), ['1', 'true', 'on'], true);
    }

    /** @param array<string, scalar|null> $valores */
    public function gravar(array $valores): void
    {
        foreach ($valores as $chave => $valor) {
            $this->db->execute(
                'INSERT INTO configuracoes (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = ?',
                [$chave, (string) $valor, (string) $valor],
            );
        }
        $this->cache = null;
    }

    /** @return array{nome: string, logotipo: string, telefone: string, email: string, endereco: string, moeda: string} */
    public function empresa(): array
    {
        return [
            'nome'     => (string) $this->get('nome_empresa', 'Microcrédito'),
            'logotipo' => (string) $this->get('logotipo', ''),
            'telefone' => (string) $this->get('telefone_empresa', ''),
            'email'    => (string) $this->get('email_empresa', ''),
            'endereco' => (string) $this->get('endereco_empresa', ''),
            'moeda'    => (string) $this->get('moeda', 'MZN'),
        ];
    }
}
