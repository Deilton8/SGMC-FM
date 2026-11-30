<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Dashboard\Controllers\DashboardController;

return static function (Router $r): void {
    $r->get('/', [DashboardController::class, 'inicio'], ['auth']);
    $r->get('/painel', [DashboardController::class, 'painel'], ['auth']);
};
