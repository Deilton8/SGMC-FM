<?php

declare(strict_types=1);

/**
 * Tarefa diária (executar pelo cPanel > Tarefas Cron, uma vez por dia, ex.: 06:00):
 *   /usr/local/bin/php /home/USUARIO/sgmc/cron/diario.php
 * Atualiza parcelas/contratos em atraso, envia notificações e limpa dados temporários.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';

use App\Core\Application;
use App\Core\Container;
use App\Modules\Notificacoes\Services\TarefaDiariaService;

Application::boot(BASE_PATH);

try {
    $resultado = Container::instance()->get(TarefaDiariaService::class)->executar();
    echo '[' . date('Y-m-d H:i:s') . '] ' . json_encode($resultado, JSON_UNESCAPED_UNICODE) . PHP_EOL;
} catch (Throwable $e) {
    Container::instance()->get(App\Core\Logger::class)->exception($e, 'cron diário');
    fwrite(STDERR, 'Erro: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
