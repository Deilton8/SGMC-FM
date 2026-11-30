<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Clientes\Controllers\ClienteController;

return static function (Router $r): void {
    $r->group('/clientes', ['auth'], static function (Router $r): void {
        $r->get('', [ClienteController::class, 'index']);
        $r->get('/novo', [ClienteController::class, 'criar']);
        $r->get('/buscar', [ClienteController::class, 'buscar']);
        $r->post('', [ClienteController::class, 'guardar']);
        $r->get('/{id:\d+}', [ClienteController::class, 'mostrar']);
        $r->get('/{id:\d+}/editar', [ClienteController::class, 'editar']);
        $r->post('/{id:\d+}', [ClienteController::class, 'atualizar']);
        $r->post('/{id:\d+}/excluir', [ClienteController::class, 'excluir']);
    });
};
