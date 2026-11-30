<?php
// Roteador para o servidor embutido do PHP (apenas desenvolvimento/testes): php -S 127.0.0.1:8080 tests/router.php
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = dirname(__DIR__) . '/public' . $path;
if ($path !== '/' && is_file($file)) {
    if (str_ends_with($file, '.php')) { chdir(dirname($file)); require $file; return true; }
    return false; // estático
}
chdir(dirname(__DIR__) . '/public');
require dirname(__DIR__) . '/public/index.php';
