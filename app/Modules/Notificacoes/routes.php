<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Notificacoes\Controllers\CronController;

return static function (Router $r): void {
    $r->get('/cron/diario', [CronController::class, 'diario']);
};
