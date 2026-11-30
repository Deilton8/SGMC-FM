<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Auditoria\Controllers\AuditoriaController;

return static function (Router $r): void {
    $r->get('/auditoria', [AuditoriaController::class, 'index'], ['auth', 'admin']);
};
