<?php

declare(strict_types=1);

/**
 * Front controller: todos os pedidos passam por aqui.
 *
 * Localiza a raiz do projeto (pasta que contém app/):
 *   1) uma pasta acima de public/        -> subdomínio apontado para sgmc/public  (recomendado)
 *   2) pasta "sgmc" ao lado de public_html -> conteúdo de public/ copiado para public_html
 */
foreach ([dirname(__DIR__), dirname(__DIR__) . '/sgmc'] as $candidate) {
    if (is_file($candidate . '/app/bootstrap.php')) {
        define('BASE_PATH', $candidate);
        break;
    }
}
if (!defined('BASE_PATH')) {
    http_response_code(500);
    exit('Instalação incompleta: não foi encontrada a pasta "app" do SGMC.');
}

define('PUBLIC_PATH', __DIR__);

require BASE_PATH . '/app/bootstrap.php';

(new App\Core\Application(BASE_PATH))->run();
