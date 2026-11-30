<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;

/** Exige sessão iniciada; guarda o destino pretendido para voltar depois do login. */
final class AuthMiddleware implements Middleware
{
    public function __construct(private readonly Auth $auth, private readonly Session $session)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->auth->check()) {
            return $next($request);
        }
        if ($request->wantsJson()) {
            return Response::json(['sucesso' => false, 'erro' => 'Sessão expirada. Inicie sessão novamente.'], 401);
        }
        if ($request->method() === 'GET') {
            $this->session->put('destino', $request->path() . (($q = $_SERVER['QUERY_STRING'] ?? '') !== '' ? '?' . $q : ''));
        }

        return Response::redirect(url('/login'));
    }
}
