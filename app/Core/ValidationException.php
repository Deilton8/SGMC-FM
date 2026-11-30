<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Erros de validação de formulário: campo => mensagem. */
final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('Dados inválidos.');
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
