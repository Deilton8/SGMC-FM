<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Csrf;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Valida o token CSRF em todos os pedidos que alteram estado (qualquer método != GET/HEAD). */
final class CsrfMiddleware implements Middleware
{
    public function __construct(private readonly Csrf $csrf)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true) || $this->csrf->isValid($request)) {
            return $next($request);
        }

        if ($request->wantsJson()) {
            return Response::json(['sucesso' => false, 'erro' => 'Token de segurança inválido. Recarregue a página.'], 419);
        }
        throw new HttpException(419, 'A sua sessão expirou ou o formulário é inválido. Recarregue a página e tente novamente.');
    }
}
