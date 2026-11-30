<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Emprestimos\Controllers\EmprestimoController;

return static function (Router $r): void {
    $r->group('/emprestimos', ['auth'], static function (Router $r): void {
        $r->get('', [EmprestimoController::class, 'index']);
        $r->get('/novo', [EmprestimoController::class, 'criar']);
        $r->post('/simular', [EmprestimoController::class, 'simular']);
        $r->post('', [EmprestimoController::class, 'guardar']);
        $r->get('/{numero:\d+}', [EmprestimoController::class, 'mostrar']);
        $r->get('/{numero:\d+}/editar', [EmprestimoController::class, 'editar']);
        $r->post('/{numero:\d+}', [EmprestimoController::class, 'atualizar']);
        $r->post('/{numero:\d+}/aprovar', [EmprestimoController::class, 'aprovar']);
        $r->post('/{numero:\d+}/cancelar', [EmprestimoController::class, 'cancelar']);
        $r->post('/{numero:\d+}/excluir', [EmprestimoController::class, 'excluir']);
        $r->get('/{numero:\d+}/renegociar', [EmprestimoController::class, 'renegociarForm'], ['admin']);
        $r->post('/{numero:\d+}/renegociar', [EmprestimoController::class, 'renegociar'], ['admin']);
    });
};
