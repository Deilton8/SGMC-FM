<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;

/** Utilizadores já autenticados não vêem o ecrã de login. */
final class GuestMiddleware implements Middleware
{
    public function __construct(private readonly Auth $auth)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        return $this->auth->check() ? Response::redirect(url('/painel')) : $next($request);
    }
}
