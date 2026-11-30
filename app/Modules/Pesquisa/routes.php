<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Pesquisa\Controllers\PesquisaController;

return static function (Router $r): void {
    $r->get('/pesquisa', [PesquisaController::class, 'pesquisar'], ['auth']);
};
