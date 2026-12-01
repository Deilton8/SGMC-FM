<?php

declare(strict_types=1);

/**
 * Instalador web do SGMC (não precisa de SSH).
 * 1) verifica requisitos  2) conecta ao banco de dados  3) cria as tabelas  4) cria o administrador
 * 5) grava o .env  6) bloqueia-se a si próprio e tenta apagar-se.
 * Depois de instalar, APAGUE este arquivo (public/install.php) se o sistema não o fizer sozinho.
 */
foreach ([dirname(__DIR__), dirname(__DIR__) . '/sgmc'] as $candidate) {
    if (is_file($candidate . '/app/bootstrap.php')) {
        define('BASE_PATH', $candidate);
        break;
    }
}
if (!defined('BASE_PATH')) {
    http_response_code(500);
    exit('Pasta "app" do SGMC não encontrada. Confirme o envio de todos os arquivos.');
}
define('PUBLIC_PATH', __DIR__);
if (PHP_VERSION_ID < 80100) {
    exit('Este sistema requer PHP 8.1 ou superior (atual: ' . PHP_VERSION . '). No cPanel use "Selecionar versão do PHP".');
}

header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

function h(mixed $v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function envq(string $v): string
{
    return '"' . str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $v) . '"';
}

/** @return list<array{0: string, 1: bool, 2: string}> descrição, passou?, dica */
function requisitos(): array
{
    $r = [
        ['PHP 8.1 ou superior (atual ' . PHP_VERSION . ')', PHP_VERSION_ID >= 80100, 'cPanel > Selecionar versão do PHP'],
        ['Extensão pdo_mysql', extension_loaded('pdo_mysql'), 'Ative em "Selecionar versão do PHP > Extensões"'],
        ['Extensão mbstring', extension_loaded('mbstring'), 'Ative em "Selecionar versão do PHP > Extensões"'],
        ['Extensão fileinfo (logotipo)', extension_loaded('fileinfo'), 'Ative em "Selecionar versão do PHP > Extensões"'],
    ];
    foreach (['storage/logs' => BASE_PATH . '/storage/logs', 'storage/sessions' => BASE_PATH . '/storage/sessions', 'storage/cache' => BASE_PATH . '/storage/cache', 'uploads (pasta pública)' => PUBLIC_PATH . '/uploads'] as $nome => $dir) {
        $r[] = ["Pasta {$nome} com permissão de escrita", is_dir($dir) && is_writable($dir), 'Permissões 755 (ou 775) na pasta'];
    }
    $r[] = ['Pasta do projeto com permissão para criar o .env', is_writable(BASE_PATH), 'Permissões 755 na pasta do projeto'];

    return $r;
}

function detectarUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $base = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? ''))), '/');
    $base = preg_replace('#/public$#', '', $base) ?? $base;

    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base;
}

function executarSchema(PDO $pdo): void
{
    $sql = (string) file_get_contents(BASE_PATH . '/database/schema.sql');
    $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
    foreach (preg_split('/;\s*\n/', $sql) ?: [] as $comando) {
        if (trim($comando) !== '') {
            $pdo->exec($comando);
        }
    }
}

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
if (is_dir(BASE_PATH . '/storage/sessions') && is_writable(BASE_PATH . '/storage/sessions')) {
    session_save_path(BASE_PATH . '/storage/sessions');
}
session_name('SGMCINSTALL');
session_start();
$_SESSION['t'] ??= bin2hex(random_bytes(24));

$jaInstalado = is_file(BASE_PATH . '/.env') || is_file(BASE_PATH . '/storage/installed.lock');
$requisitos = requisitos();
$requisitosOk = !in_array(false, array_column($requisitos, 1), true);
$erros = [];
$sucesso = false;
$apagado = false;
$v = [
    'db_host' => 'localhost', 'db_name' => '', 'db_user' => '', 'app_url' => detectarUrl(),
    'empresa' => '', 'admin_nome' => '', 'admin_user' => 'admin', 'demo' => '',
];

if (!$jaInstalado && $_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = trim((string) ($_POST[$k] ?? ''));
    }
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $senha = (string) ($_POST['admin_senha'] ?? '');

    if (!hash_equals($_SESSION['t'], (string) ($_POST['t'] ?? ''))) {
        $erros[] = 'Sessão inválida. Recarregue a página e tente de novo.';
    }
    if (!$requisitosOk) {
        $erros[] = 'Os requisitos do servidor não estão todos cumpridos.';
    }
    foreach (['db_host' => 'Servidor do banco de dados', 'db_name' => 'Nome do banco de dados', 'db_user' => 'Usuário do banco de dados',
              'app_url' => 'Endereço (URL) do sistema', 'empresa' => 'Nome da empresa', 'admin_nome' => 'Nome do administrador'] as $k => $rotulo) {
        if ($v[$k] === '') {
            $erros[] = "Preencha: {$rotulo}.";
        }
    }
    if (preg_match('/^[a-z0-9._-]{3,40}$/', $v['admin_user']) !== 1) {
        $erros[] = 'O usuário do administrador deve ter 3 a 40 caracteres: letras minúsculas, números, ponto, hífen ou sublinhado.';
    }
    if (strlen($senha) < 8) {
        $erros[] = 'A senha do administrador deve ter pelo menos 8 caracteres.';
    }
    if ($senha !== (string) ($_POST['admin_senha2'] ?? '')) {
        $erros[] = 'As senhas não coincidem.';
    }
    if (!preg_match('#^https?://#i', $v['app_url'])) {
        $erros[] = 'O endereço do sistema deve começar por http:// ou https://.';
    }

    if ($erros === []) {
        try {
            $pdo = new PDO(
                'mysql:host=' . $v['db_host'] . ';dbname=' . $v['db_name'] . ';charset=utf8mb4',
                $v['db_user'],
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false],
            );
        } catch (PDOException $e) {
            $erros[] = 'Não foi possível conectar ao banco de dados. Confira servidor, nome, usuário e senha (no cPanel o nome e o usuário levam o prefixo da conta). Detalhe: ' . $e->getMessage();
        }
    }

    if ($erros === []) {
        try {
            executarSchema($pdo);
            $existentes = (int) $pdo->query('SELECT COUNT(*) FROM utilizadores')->fetchColumn();
            if ($existentes > 0) {
                throw new RuntimeException('O banco de dados já tem usuários. Use um banco de dados vazio para uma instalação nova.');
            }

            $pdo->prepare('INSERT INTO utilizadores (nome, utilizador, senha_hash, perfil, estado) VALUES (?, ?, ?, ?, ?)')
                ->execute([$v['admin_nome'], $v['admin_user'], password_hash($senha, PASSWORD_DEFAULT), 'Administrador', 'Ativo']);
            $adminId = (int) $pdo->lastInsertId();
            $pdo->prepare("UPDATE configuracoes SET valor = ? WHERE chave = 'nome_empresa'")->execute([$v['empresa']]);

            $env = implode("\n", [
                'APP_ENV=production', 'APP_DEBUG=false', 'APP_URL=' . envq(rtrim($v['app_url'], '/')), 'APP_TIMEZONE=Africa/Maputo', '',
                'DB_HOST=' . envq($v['db_host']), 'DB_PORT=3306', 'DB_NAME=' . envq($v['db_name']), 'DB_USER=' . envq($v['db_user']), 'DB_PASS=' . envq($dbPass), '',
                'SESSION_IDLE_MINUTES=120', 'CRON_TOKEN=' . bin2hex(random_bytes(16)), '',
                'MAIL_DRIVER=mail', 'MAIL_FROM=', 'MAIL_FROM_NAME=' . envq($v['empresa']), '',
            ]);
            if (file_put_contents(BASE_PATH . '/.env', $env, LOCK_EX) === false) {
                throw new RuntimeException('Não foi possível gravar o arquivo .env na pasta do projeto.');
            }
            @chmod(BASE_PATH . '/.env', 0644);

            if ($v['demo'] === '1') {
                require BASE_PATH . '/app/bootstrap.php';
                App\Core\Application::boot(BASE_PATH);
                $c = App\Core\Container::instance();
                $admin = ['id' => $adminId, 'nome' => $v['admin_nome'], 'perfil' => 'Administrador'];
                $clientes = $c->get(App\Modules\Clientes\Services\ClienteService::class);
                $ids = [];
                foreach ([
                    ['Maria Fernanda Cossa', '110100123456A', '841234567', 'Maputo Cidade'],
                    ['João Pedro Macamo', '110200234567B', '823456789', 'Maputo Província'],
                    ['Aida Samuel Nhaca', '110300345678C', '865678901', 'Gaza'],
                ] as [$nome, $bi, $tel, $prov]) {
                    $ids[] = $clientes->criar(['nome_completo' => $nome, 'bi' => $bi, 'telefone' => $tel, 'provincia' => $prov], $admin);
                }
                $c->get(App\Modules\Caixa\Services\CaixaService::class)->registar('Entrada', 'Aporte de Capital', 10000000, 'Capital inicial (dados de exemplo)', null, $admin);
                $emprestimos = $c->get(App\Modules\Emprestimos\Services\EmprestimoService::class);
                $numero = $emprestimos->criar(['cliente_id' => $ids[0], 'valor_solicitado' => '15000', 'taxa_juros' => '10', 'prazo' => '3', 'unidade_prazo' => 'meses', 'observacoes' => 'Contrato de exemplo'], $admin);
                $emprestimos->aprovar($numero, $admin);
                $c->get(App\Modules\Pagamentos\Services\PagamentoService::class)->registar($numero, ['valor_pago' => '6500', 'metodo' => 'M-Pesa'], $admin);
            }

            @file_put_contents(BASE_PATH . '/storage/installed.lock', date('c'));
            $sucesso = true;
            $apagado = @unlink(__FILE__);
        } catch (Throwable $e) {
            @unlink(BASE_PATH . '/.env');
            $erros[] = 'A instalação falhou: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="pt-MZ">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Instalação — SGMC</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body class="publico">
<main class="publico__caixa instalador" id="principal" tabindex="-1">
    <div class="publico__marca"><span class="marca__inicial marca__inicial--grande" aria-hidden="true">S</span><p class="publico__empresa">Instalação do SGMC</p></div>

<?php if ($sucesso): ?>
    <div class="aviso aviso--sucesso" role="status"><p><strong>Instalação concluída!</strong> O sistema está pronto.</p></div>
    <p><a class="btn btn--primario" href="<?= h(rtrim($v['app_url'], '/')) ?>/login">Ir para o login</a></p>
    <?php if (!$apagado): ?>
        <div class="aviso aviso--erro" role="alert"><p><strong>Apague agora o arquivo <code>install.php</code></strong> (na pasta public) pelo Gerenciador de Arquivos do cPanel. Ele já está bloqueado, mas não deve ficar no servidor.</p></div>
    <?php else: ?>
        <p class="campo__ajuda">O instalador apagou-se a si próprio.</p>
    <?php endif; ?>
    <p><strong>Vem de um sistema antigo?</strong> Importe os dados agora, antes de usar: <em>Configurações → Importar dados</em> (guia, passo 9). Depois configure o <strong>cron diário</strong> (guia, passo 10).</p>

<?php elseif ($jaInstalado): ?>
    <div class="aviso aviso--aviso" role="status"><p>O sistema já está instalado. Por segurança, <strong>apague o arquivo <code>install.php</code></strong>. Para reinstalar, apague também <code>.env</code> e <code>storage/installed.lock</code> e use um banco de dados vazio.</p></div>

<?php else: ?>
    <h1>Assistente de instalação</h1>
    <h2>1. Requisitos do servidor</h2>
    <ul>
        <?php foreach ($requisitos as [$texto, $ok, $dica]): ?>
            <li><?= $ok ? '✔' : '✖' ?> <?= h($texto) ?><?= $ok ? '' : ' — <strong>' . h($dica) . '</strong>' ?></li>
        <?php endforeach; ?>
    </ul>

    <?php foreach ($erros as $erro): ?><div class="aviso aviso--erro" role="alert"><p><?= h($erro) ?></p></div><?php endforeach; ?>

    <form class="formulario" method="post" autocomplete="off">
        <input type="hidden" name="t" value="<?= h($_SESSION['t']) ?>">
        <fieldset class="formulario">
            <legend>2. Banco de dados (criado no cPanel)</legend>
            <div class="campo"><label for="db_host">Servidor</label><input id="db_host" name="db_host" value="<?= h($v['db_host']) ?>" required></div>
            <div class="campo"><label for="db_name">Nome do banco de dados</label><input id="db_name" name="db_name" value="<?= h($v['db_name']) ?>" required><p class="campo__ajuda">Ex.: cpanelusuario_sgmc</p></div>
            <div class="campo"><label for="db_user">Usuário do banco de dados</label><input id="db_user" name="db_user" value="<?= h($v['db_user']) ?>" required></div>
            <div class="campo"><label for="db_pass">Senha do banco de dados</label><input id="db_pass" name="db_pass" type="password" autocomplete="new-password"></div>
        </fieldset>
        <fieldset class="formulario">
            <legend>3. Empresa e endereço</legend>
            <div class="campo"><label for="empresa">Nome da empresa</label><input id="empresa" name="empresa" value="<?= h($v['empresa']) ?>" required></div>
            <div class="campo"><label for="app_url">Endereço do sistema (URL)</label><input id="app_url" name="app_url" value="<?= h($v['app_url']) ?>" required><p class="campo__ajuda">Sem barra no fim. Ex.: https://sgmc.seudominio.com.br</p></div>
        </fieldset>
        <fieldset class="formulario">
            <legend>4. Administrador</legend>
            <div class="campo"><label for="admin_nome">Nome completo</label><input id="admin_nome" name="admin_nome" value="<?= h($v['admin_nome']) ?>" required></div>
            <div class="campo"><label for="admin_user">Usuário (login)</label><input id="admin_user" name="admin_user" value="<?= h($v['admin_user']) ?>" required autocapitalize="none"></div>
            <div class="campo"><label for="admin_senha">Senha (mín. 8 caracteres)</label><input id="admin_senha" name="admin_senha" type="password" minlength="8" required autocomplete="new-password"></div>
            <div class="campo"><label for="admin_senha2">Repetir senha</label><input id="admin_senha2" name="admin_senha2" type="password" minlength="8" required autocomplete="new-password"></div>
            <div class="opcao-linha"><input type="checkbox" id="demo" name="demo" value="1"<?= $v['demo'] === '1' ? ' checked' : '' ?>><label for="demo">Carregar dados de exemplo (3 clientes, 1 contrato e 1 pagamento)</label></div>
        </fieldset>
        <button class="btn btn--primario" type="submit"<?= $requisitosOk ? '' : ' disabled' ?>>Instalar</button>
    </form>
<?php endif; ?>
</main>
</body>
</html>
