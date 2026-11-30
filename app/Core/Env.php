<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Leitor mínimo de ficheiros .env (sem dependências).
 * Suporta comentários (#), valores entre aspas e escape de \" e \\ dentro de aspas duplas.
 */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $file): void
    {
        if (!is_file($file)) {
            return;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            self::$values[trim($key)] = self::parseValue(trim($value));
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        if (!array_key_exists($key, self::$values)) {
            return $default;
        }

        $value = self::$values[$key];

        return match (strtolower($value)) {
            'true', '(true)'   => true,
            'false', '(false)' => false,
            'null', '(null)'   => null,
            default            => $value,
        };
    }

    private static function parseValue(string $raw): string
    {
        $length = strlen($raw);
        if ($length >= 2 && $raw[0] === '"' && $raw[$length - 1] === '"') {
            $inner = substr($raw, 1, -1);

            return (string) preg_replace_callback('/\\\\(["\\\\])/', static fn (array $m): string => $m[1], $inner);
        }
        if ($length >= 2 && $raw[0] === "'" && $raw[$length - 1] === "'") {
            return substr($raw, 1, -1);
        }

        return $raw;
    }
}
