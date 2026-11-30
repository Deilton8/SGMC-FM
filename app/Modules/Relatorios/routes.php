<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Relatorios\Controllers\RelatorioController;

return static function (Router $r): void {
    $r->get('/relatorios', [RelatorioController::class, 'index'], ['auth']);
    $r->get('/relatorios/{tipo:[a-z]+}', [RelatorioController::class, 'ver'], ['auth']);
    $r->get('/relatorios/{tipo:[a-z]+}/csv', [RelatorioController::class, 'csv'], ['auth']);
};
