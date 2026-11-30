<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Utilizadores\Controllers\UtilizadorController;

return static function (Router $r): void {
    $r->group('/utilizadores', ['auth', 'admin'], static function (Router $r): void {
        $r->get('', [UtilizadorController::class, 'index']);
        $r->get('/novo', [UtilizadorController::class, 'criar']);
        $r->post('', [UtilizadorController::class, 'guardar']);
        $r->get('/{id:\d+}/editar', [UtilizadorController::class, 'editar']);
        $r->post('/{id:\d+}', [UtilizadorController::class, 'atualizar']);
        $r->post('/{id:\d+}/excluir', [UtilizadorController::class, 'excluir']);
    });
};
