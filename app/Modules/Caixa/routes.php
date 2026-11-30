<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Caixa\Controllers\CaixaController;

return static function (Router $r): void {
    $r->get('/caixa', [CaixaController::class, 'index'], ['auth']);
    $r->post('/caixa', [CaixaController::class, 'registar'], ['auth']);
};
