<?php

declare(strict_types=1);

namespace App\Core\Middleware;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

/** Restringe a rota ao perfil Administrador. */
final class AdminMiddleware implements Middleware
{
    public function __construct(private readonly Auth $auth)
    {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!$this->auth->isAdmin()) {
            throw new HttpException(403, 'Esta ação requer o perfil Administrador.');
        }

        return $next($request);
    }
}
