<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Recusa de regra de negócio (ex.: estado inválido). Mostrada ao utilizador sem ser tratada como falha do servidor. */
class BusinessException extends RuntimeException
{
    public function __construct(string $message, private readonly string $errorCode = 'REGRA_DE_NEGOCIO')
    {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
