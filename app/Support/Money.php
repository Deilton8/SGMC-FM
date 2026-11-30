<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Aritmética monetária em CÊNTIMOS (inteiros), para nunca acumular erros de vírgula flutuante.
 * Os valores na BD são DECIMAL(14,2); aqui convertem-se de/para cêntimos.
 */
final class Money
{
    /** @param string|int|float|null $value */
    public static function cents(string|int|float|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        return (int) round(((float) str_replace(',', '.', (string) $value)) * 100);
    }

    /** Devolve "1234.56" (formato aceite pelo MySQL DECIMAL). */
    public static function decimal(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $abs = abs($cents);

        return sprintf('%s%d.%02d', $sign, intdiv($abs, 100), $abs % 100);
    }

    /** Formato de apresentação moçambicano: 1.234,56 MT */
    public static function format(string|int|float|null $value, ?string $currency = null): string
    {
        $currency ??= (string) \App\Core\Config::get('app.moeda_padrao', 'MZN');
        $symbol = $currency === 'MZN' ? 'MT' : $currency;

        return number_format(self::cents($value) / 100, 2, ',', '.') . ' ' . $symbol;
    }
}
