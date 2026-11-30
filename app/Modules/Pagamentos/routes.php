<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\Pagamentos\Controllers\PagamentoController;

return static function (Router $r): void {
    $r->get('/pagamentos', [PagamentoController::class, 'index'], ['auth']);
    $r->get('/pagamentos/{id:\d+}/recibo', [PagamentoController::class, 'recibo'], ['auth']);
    $r->post('/pagamentos/{id:\d+}/estornar', [PagamentoController::class, 'estornar'], ['auth', 'admin']);

    $r->get('/emprestimos/{numero:\d+}/pagamento', [PagamentoController::class, 'novo'], ['auth']);
    $r->post('/emprestimos/{numero:\d+}/pagamento', [PagamentoController::class, 'registar'], ['auth']);
};
