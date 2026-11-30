<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Validação declarativa. Regras separadas por "|":
 * required, max:n, min:n, email, telefone, data, numerico, positivo, minimo:n, maximo:n, inteiro, in:a,b, login, igual:campo
 * Devolve os dados limpos (texto aparado; vazio => null; números com ponto decimal).
 */
final class Validator
{
    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $rules
     * @param array<string, string> $labels
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public static function validate(array $data, array $rules, array $labels = []): array
    {
        $errors = [];
        $clean = [];

        foreach ($rules as $field => $ruleString) {
            $rulesList = explode('|', $ruleString);
            $label = $labels[$field] ?? $field;
            $value = $data[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $isEmpty = $value === null || $value === '' || $value === [];

            if ($isEmpty) {
                if (in_array('required', $rulesList, true)) {
                    $errors[$field] = "O campo {$label} é obrigatório.";
                }
                $clean[$field] = null;
                continue;
            }

            $value = (string) $value;
            foreach ($rulesList as $rule) {
                [$name, $arg] = array_pad(explode(':', $rule, 2), 2, null);
                $message = self::check($name, $arg, $value, $data, $label, $labels);
                if ($message !== null) {
                    $errors[$field] = $message;
                    break;
                }
                if ($name === 'numerico') {
                    $value = str_replace(',', '.', $value);
                }
            }
            $clean[$field] = $value;
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $clean;
    }

    /** @param array<string, mixed> $data @param array<string, string> $labels */
    private static function check(string $rule, ?string $arg, string $value, array $data, string $label, array $labels): ?string
    {
        $number = str_replace(',', '.', $value);

        return match ($rule) {
            'max'      => mb_strlen($value) > (int) $arg ? "O campo {$label} não pode ter mais de {$arg} caracteres." : null,
            'min'      => mb_strlen($value) < (int) $arg ? "O campo {$label} deve ter pelo menos {$arg} caracteres." : null,
            'email'    => filter_var($value, FILTER_VALIDATE_EMAIL) === false ? "O campo {$label} deve ser um e-mail válido." : null,
            'telefone' => self::validPhone($value) ? null : "O campo {$label} deve ter um número de telefone válido (mínimo 9 dígitos).",
            'data'     => self::validDate($value) ? null : "O campo {$label} deve ser uma data válida.",
            'numerico' => is_numeric($number) ? null : "O campo {$label} deve ser numérico.",
            'positivo' => (!is_numeric($number) || (float) $number <= 0) ? "O campo {$label} deve ser maior que zero." : null,
            'minimo'   => (!is_numeric($number) || (float) $number < (float) $arg) ? "O campo {$label} deve ser igual ou superior a {$arg}." : null,
            'maximo'   => (!is_numeric($number) || (float) $number > (float) $arg) ? "O campo {$label} não pode ser superior a {$arg}." : null,
            'inteiro'  => ctype_digit($value) ? null : "O campo {$label} deve ser um número inteiro.",
            'in'       => in_array($value, explode(',', (string) $arg), true) ? null : "O valor do campo {$label} não é válido.",
            'login'    => preg_match('/^[a-z0-9._-]{3,40}$/', $value) === 1 ? null : "O campo {$label} deve ter 3 a 40 caracteres: letras minúsculas, números, ponto, hífen ou sublinhado.",
            'igual'    => $value === (string) ($data[$arg] ?? '') ? null : "O campo {$label} não coincide com " . ($labels[$arg] ?? $arg) . '.',
            default    => null,
        };
    }

    private static function validPhone(string $value): bool
    {
        $digits = preg_replace('/\D/', '', $value) ?? '';

        return strlen($digits) >= 9 && strlen($digits) <= 15;
    }

    private static function validDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
