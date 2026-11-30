<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Configuracoes\Controllers\ConfiguracaoController;

return static function (Router $r): void {
    $r->group('/configuracoes', ['auth', 'admin'], static function (Router $r): void {
        $r->get('', [ConfiguracaoController::class, 'index']);
        $r->post('/empresa', [ConfiguracaoController::class, 'empresa']);
        $r->post('/financeiro', [ConfiguracaoController::class, 'financeiro']);
        $r->post('/numeracao', [ConfiguracaoController::class, 'numeracao']);
        $r->post('/notificacoes', [ConfiguracaoController::class, 'notificacoes']);
        $r->post('/notificacoes/testar', [ConfiguracaoController::class, 'testarNotificacoes']);
    });
};
