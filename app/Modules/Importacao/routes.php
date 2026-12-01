<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Importacao\Controllers\ImportacaoController;

return static function (Router $r): void {
    $r->group('/importacao', ['auth', 'admin'], static function (Router $r): void {
        $r->get('', [ImportacaoController::class, 'index']);
        $r->post('/simular', [ImportacaoController::class, 'simular']);
        $r->post('/executar', [ImportacaoController::class, 'executar']);
    });
};
