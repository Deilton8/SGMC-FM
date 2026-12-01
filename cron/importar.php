<?php

declare(strict_types=1);

/**
 * Importa a exportação (.xlsx) do sistema antigo pela linha de comandos (requer SSH).
 * A forma recomendada em hospedagem compartilhada é a página Configurações → Importar dados (administrador).
 *
 *   php cron/importar.php arquivo.xlsx --simular        # mostra o relatório e NÃO grava nada
 *   php cron/importar.php arquivo.xlsx                  # importa de verdade (só em sistema vazio)
 *   php cron/importar.php arquivo.xlsx --sem-usuarios   # não cria as contas de usuário
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/app/bootstrap.php';

use App\Core\Application;
use App\Core\BusinessException;
use App\Core\Container;
use App\Modules\Importacao\Services\ImportacaoService;

Application::boot(BASE_PATH);

$args = array_slice($argv, 1);
$arquivo = null;
foreach ($args as $a) {
    if (!str_starts_with($a, '--')) {
        $arquivo = $a;
    }
}
if ($arquivo === null || !is_file($arquivo)) {
    fwrite(STDERR, "Uso: php cron/importar.php arquivo.xlsx [--simular] [--sem-usuarios]\n");
    exit(2);
}
$simular = in_array('--simular', $args, true);

try {
    $r = Container::instance()->get(ImportacaoService::class)->importar(
        $arquivo,
        $simular,
        !in_array('--sem-usuarios', $args, true),
        ['id' => null, 'nome' => 'Importação (linha de comandos)', 'perfil' => 'Administrador'],
    );
} catch (BusinessException $e) {
    fwrite(STDERR, 'ERRO: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo ($r['simulacao'] ? "== SIMULAÇÃO (nada foi gravado) ==\n" : "== IMPORTAÇÃO CONCLUÍDA ==\n");
foreach ($r['resumo'] as $k => $v) {
    printf("  %-22s %s\n", $k . ':', $v);
}
if ($r['logotipo'] !== '') {
    echo "  Logotipo:              {$r['logotipo']}\n";
}
echo "\nConciliação:\n";
foreach ($r['conciliacao'] as $c) {
    echo '  [' . ($c['ok'] ? 'ok' : '!!') . '] ' . $c['texto'] . "\n";
}
echo "\nAvisos (" . count($r['avisos']) . "):\n";
foreach ($r['avisos'] as $a) {
    echo '  - ' . $a . "\n";
}
if ($r['utilizadores'] !== []) {
    echo "\nSENHAS TEMPORÁRIAS (anote agora; não serão mostradas de novo):\n";
    foreach ($r['utilizadores'] as $u) {
        printf("  %-14s %-14s %s\n", $u['utilizador'], $u['senha'], $u['perfil']);
    }
}
