<?php

declare(strict_types=1);

namespace App\Modules\Caixa\Services;

use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;
use App\Modules\Caixa\Repositories\CaixaRepository;
use App\Support\Money;

/** Livro de caixa. O saldo é sempre calculado por soma — nunca guardado — para não haver divergências. */
final class CaixaService
{
    public const CATEGORIAS = [
        'Entrada' => ['Aporte de Capital', 'Outras Entradas'],
        'Saída'   => ['Despesa Administrativa', 'Retirada de Capital', 'Outras Saídas'],
    ];

    public function __construct(
        private readonly CaixaRepository $repositorio,
        private readonly Auditoria $auditoria,
    ) {
    }

    /**
     * Lançamento interno (desembolsos, pagamentos, estornos). O valor vem em cêntimos já validado.
     *
     * @param array<string, mixed> $utilizador
     */
    public function registar(string $tipo, string $categoria, int $valorCents, string $descricao, ?string $referencia, array $utilizador): int
    {
        if ($valorCents <= 0) {
            throw new \InvalidArgumentException('O valor do movimento de caixa deve ser positivo.');
        }

        return $this->repositorio->inserir([
            'tipo'           => $tipo,
            'categoria'      => $categoria,
            'valor'          => Money::decimal($valorCents),
            'descricao'      => mb_substr($descricao, 0, 255),
            'referencia'     => $referencia,
            'data_movimento' => date('Y-m-d H:i:s'),
            'operador'       => (string) ($utilizador['nome'] ?? 'Sistema'),
        ]);
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador */
    public function registarManual(array $input, array $utilizador): int
    {
        $dados = Validator::validate($input, [
            'tipo'      => 'required|in:Entrada,Saída',
            'categoria' => 'required|max:60',
            'valor'     => 'required|numerico|positivo',
            'descricao' => 'required|max:255',
        ], ['tipo' => 'Tipo', 'categoria' => 'Categoria', 'valor' => 'Valor', 'descricao' => 'Descrição']);

        $categorias = self::CATEGORIAS[$dados['tipo']];
        if (!in_array($dados['categoria'], $categorias, true)) {
            throw new \App\Core\ValidationException(['categoria' => 'Escolha uma categoria da lista.']);
        }

        $id = $this->registar((string) $dados['tipo'], (string) $dados['categoria'], Money::cents($dados['valor']), (string) $dados['descricao'], null, $utilizador);
        $this->auditoria->registar($utilizador, 'registou', 'caixa', $id, ['tipo' => $dados['tipo'], 'valor' => $dados['valor']]);

        return $id;
    }

    /** @param array<string, mixed> $filtros */
    public function listar(array $filtros, int $pagina): array
    {
        return $this->repositorio->paginar($filtros, $pagina);
    }

    /** @return array<string, string> */
    public function totais(): array
    {
        return $this->repositorio->totais(date('Y-m-d 00:00:00'), date('Y-m-01 00:00:00'));
    }

    public function saldo(): string
    {
        return $this->totais()['saldo'];
    }
}
