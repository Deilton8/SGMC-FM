<?php

declare(strict_types=1);

/**
 * Arranque comum (web, cron e testes): verifica a versão do PHP, regista o autoloader PSR-4
 * (namespace App\ => pasta app/) e carrega as funções auxiliares.
 * Quem inclui este ficheiro deve definir BASE_PATH (raiz do projeto) antes.
 */
if (PHP_VERSION_ID < 80100) {
    http_response_code(500);
    exit('Este sistema requer PHP 8.1 ou superior. Altere a versão do PHP no cPanel (Selecionar versão do PHP).');
}

/* Pasta exposta na web (onde está o index.php). Em cron/testes assume BASE_PATH/public. */
if (!defined('PUBLIC_PATH')) {
    define('PUBLIC_PATH', BASE_PATH . '/public');
}

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require __DIR__ . '/Support/helpers.php';
