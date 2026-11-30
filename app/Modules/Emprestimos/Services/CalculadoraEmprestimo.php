<?php

declare(strict_types=1);

namespace App\Modules\Emprestimos\Services;

use App\Support\Money;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Motor de cálculo (juros simples por unidade de prazo): juro total = capital × taxa% × prazo.
 * Toda a aritmética é feita em cêntimos (inteiros). A última prestação absorve a diferença
 * de arredondamento, de modo que a soma das parcelas é SEMPRE igual ao valor total.
 * Classe pura (sem BD): fácil de testar.
 */
final class CalculadoraEmprestimo
{
    public const UNIDADES = ['dias', 'semanas', 'meses'];

    /**
     * @return array{
     *   valor_aprovado: string, taxa_juros: string, prazo: int, unidade_prazo: string, numero_parcelas: int,
     *   juro_total: string, valor_total: string, valor_prestacao: string,
     *   parcelas: list<array{numero: int, vencimento: string, capital: string, juros: string, total: string, saldo: string}>
     * }
     */
    public function calcular(string|float $valor, string|float $taxa, int $prazo, string $unidade, ?int $parcelas, DateTimeImmutable $base): array
    {
        $capital = Money::cents($valor);
        $taxa = (float) str_replace(',', '.', (string) $taxa);
        $parcelas ??= $prazo;

        if ($capital <= 0 || $prazo <= 0 || $parcelas <= 0 || $taxa < 0 || !in_array($unidade, self::UNIDADES, true)) {
            throw new InvalidArgumentException('Parâmetros de empréstimo inválidos.');
        }

        $juroTotal = (int) round($capital * $taxa * $prazo / 100);
        $valorTotal = $capital + $juroTotal;

        $lista = [];
        $somaCapital = 0;
        $somaJuros = 0;
        $saldo = $valorTotal;

        for ($i = 1; $i <= $parcelas; $i++) {
            $ultima = $i === $parcelas;
            $cap = $ultima ? $capital - $somaCapital : (int) round($capital / $parcelas);
            $jur = $ultima ? $juroTotal - $somaJuros : (int) round($juroTotal / $parcelas);
            $somaCapital += $cap;
            $somaJuros += $jur;
            $total = $cap + $jur;
            $saldo -= $total;

            $lista[] = [
                'numero'     => $i,
                'vencimento' => $this->vencimento($base, $unidade, $prazo, $parcelas, $i)->format('Y-m-d'),
                'capital'    => Money::decimal($cap),
                'juros'      => Money::decimal($jur),
                'total'      => Money::decimal($total),
                'saldo'      => Money::decimal($saldo),
            ];
        }

        return [
            'valor_aprovado'  => Money::decimal($capital),
            'taxa_juros'      => rtrim(rtrim(number_format($taxa, 3, '.', ''), '0'), '.') ?: '0',
            'prazo'           => $prazo,
            'unidade_prazo'   => $unidade,
            'numero_parcelas' => $parcelas,
            'juro_total'      => Money::decimal($juroTotal),
            'valor_total'     => Money::decimal($valorTotal),
            'valor_prestacao' => Money::decimal((int) round($valorTotal / $parcelas)),
            'parcelas'        => $lista,
        ];
    }

    /** Data da parcela $i, distribuída uniformemente pelo prazo (mínimo: 1 dia/mês após a base). */
    private function vencimento(DateTimeImmutable $base, string $unidade, int $prazo, int $parcelas, int $i): DateTimeImmutable
    {
        return match ($unidade) {
            'dias'    => $base->modify('+' . max(1, (int) round($prazo / $parcelas * $i)) . ' days'),
            'semanas' => $base->modify('+' . max(1, (int) round($prazo * 7 / $parcelas * $i)) . ' days'),
            default   => $this->somarMeses($base, max(1, (int) round($prazo / $parcelas * $i))),
        };
    }

    /** Soma meses sem "transbordar": 31/jan + 1 mês = 28/fev (e não 3/mar). */
    private function somarMeses(DateTimeImmutable $data, int $meses): DateTimeImmutable
    {
        $dia = (int) $data->format('j');
        $primeiro = $data->modify('first day of this month')->modify("+{$meses} months");
        $ultimoDia = (int) $primeiro->format('t');

        return $primeiro->setDate((int) $primeiro->format('Y'), (int) $primeiro->format('n'), min($dia, $ultimoDia));
    }
}
