<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Auth\Controllers\AuthController;
use App\Modules\Auth\Controllers\ContaController;

return static function (Router $r): void {
    $r->get('/login', [AuthController::class, 'formulario'], ['guest']);
    $r->post('/login', [AuthController::class, 'entrar'], ['guest']);
    $r->post('/logout', [AuthController::class, 'sair'], ['auth']);

    $r->get('/conta', [ContaController::class, 'index'], ['auth']);
    $r->post('/conta/senha', [ContaController::class, 'alterarSenha'], ['auth']);
};
