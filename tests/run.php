<?php

declare(strict_types=1);

/**
 * Testes unitários (sem base de dados, sem dependências):  php tests/run.php
 * Cobrem o motor de cálculo, aritmética monetária, validação, .env, roteamento e URLs.
 */
define('BASE_PATH', dirname(__DIR__));
define('SGMC_TESTING', true);
require BASE_PATH . '/app/bootstrap.php';

use App\Core\{Config, Env, HttpException, Request, Router, ValidationException, Validator};
use App\Modules\Emprestimos\Services\CalculadoraEmprestimo;
use App\Support\Money;

$passou = 0;
$falhou = 0;
function teste(string $nome, callable $fn): void
{
    global $passou, $falhou;
    try {
        $fn();
        $passou++;
        echo "  ok   {$nome}\n";
    } catch (Throwable $e) {
        $falhou++;
        echo "  FAIL {$nome}: {$e->getMessage()}\n";
    }
}
function igual(mixed $esperado, mixed $obtido, string $msg = ''): void
{
    if ($esperado !== $obtido) {
        throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . 'esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true));
    }
}
function lanca(string $classe, callable $fn): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $classe) {
            return;
        }
        throw new RuntimeException("esperada {$classe}, lançada " . $e::class);
    }
    throw new RuntimeException("esperada {$classe}, nada lançado");
}

echo "Money\n";
teste('cents/decimal fazem ida e volta', function (): void {
    igual(123456, Money::cents('1234.56'));
    igual(123456, Money::cents('1234,56'));
    igual('1234.56', Money::decimal(123456));
    igual('0.05', Money::decimal(5));
    igual('-0.05', Money::decimal(-5));
    igual(1999, Money::cents(19.99), 'float 19.99 não pode virar 1998');
    igual(0, Money::cents(null));
});
teste('formato moçambicano', function (): void {
    igual('1.234.567,80 MT', Money::format('1234567.8', 'MZN'));
    igual('0,00 MT', Money::format(0, 'MZN'));
});

echo "Calculadora de empréstimos\n";
$calc = new CalculadoraEmprestimo();
$base = new DateTimeImmutable('2026-01-31');
teste('juro simples: 10000 a 10% x 3 meses', function () use ($calc, $base): void {
    $r = $calc->calcular('10000', '10', 3, 'meses', null, $base);
    igual('3000.00', $r['juro_total']);
    igual('13000.00', $r['valor_total']);
    igual('4333.33', $r['valor_prestacao']);
    igual(3, count($r['parcelas']));
    igual('0.00', $r['parcelas'][2]['saldo'], 'saldo final deve ser zero');
});
teste('última parcela absorve o arredondamento', function () use ($calc, $base): void {
    $r = $calc->calcular('1000', '10', 3, 'meses', 7, $base);
    $soma = array_sum(array_map(static fn ($p) => Money::cents($p['total']), $r['parcelas']));
    igual(130000, $soma);
});
teste('31 de janeiro + 1 mês = 28 de fevereiro (não 3 de março)', function () use ($calc, $base): void {
    igual('2026-02-28', $calc->calcular('100', '10', 1, 'meses', null, $base)['parcelas'][0]['vencimento']);
});
teste('semanas e dias', function () use ($calc): void {
    $b = new DateTimeImmutable('2026-03-01');
    igual('2026-03-08', $calc->calcular('100', '5', 2, 'semanas', 2, $b)['parcelas'][0]['vencimento']);
    igual('2026-03-02', $calc->calcular('100', '5', 5, 'dias', 5, $b)['parcelas'][0]['vencimento']);
});
teste('taxa zero não gera juros', function () use ($calc, $base): void {
    $r = $calc->calcular('900', '0', 3, 'meses', null, $base);
    igual('0.00', $r['juro_total']);
    igual('300.00', $r['parcelas'][0]['total']);
});
teste('propriedade: soma das parcelas == total, para 2000 combinações aleatórias', function () use ($calc): void {
    mt_srand(2026);
    $unidades = ['dias', 'semanas', 'meses'];
    for ($i = 0; $i < 2000; $i++) {
        $valor = mt_rand(1, 5_000_000) / 100;
        $taxa = mt_rand(0, 3000) / 100;
        $prazo = mt_rand(1, 60);
        $n = mt_rand(1, 40);
        $u = $unidades[mt_rand(0, 2)];
        $b = new DateTimeImmutable('2026-01-01 +' . mt_rand(0, 900) . ' days');
        $r = $calc->calcular((string) $valor, (string) $taxa, $prazo, $u, $n, $b);
        $soma = $capital = $juros = 0;
        $anterior = $b->format('Y-m-d');
        foreach ($r['parcelas'] as $p) {
            $soma += Money::cents($p['total']);
            $capital += Money::cents($p['capital']);
            $juros += Money::cents($p['juros']);
            if ($p['vencimento'] <= $b->format('Y-m-d') || $p['vencimento'] < $anterior) {
                throw new RuntimeException("datas inválidas ({$valor}/{$taxa}/{$prazo}/{$u}/{$n})");
            }
            $anterior = $p['vencimento'];
        }
        igual(Money::cents($r['valor_total']), $soma, "total ({$valor}/{$taxa}/{$prazo}/{$u}/{$n})");
        igual(Money::cents($r['valor_aprovado']), $capital, 'capital');
        igual(Money::cents($r['juro_total']), $juros, 'juros');
        igual('0.00', end($r['parcelas'])['saldo'], 'saldo final');
    }
});
teste('parâmetros inválidos lançam exceção', function () use ($calc, $base): void {
    lanca(InvalidArgumentException::class, fn () => $calc->calcular('0', '10', 3, 'meses', null, $base));
    lanca(InvalidArgumentException::class, fn () => $calc->calcular('100', '-1', 3, 'meses', null, $base));
    lanca(InvalidArgumentException::class, fn () => $calc->calcular('100', '10', 3, 'anos', null, $base));
    lanca(InvalidArgumentException::class, fn () => $calc->calcular('100', '10', 0, 'meses', null, $base));
});

echo "Validator\n";
teste('regras básicas e normalização', function (): void {
    $d = Validator::validate(['nome' => '  Ana  ', 'valor' => '10,5', 'x' => ''], ['nome' => 'required|max:10', 'valor' => 'required|numerico|positivo', 'x' => 'max:5']);
    igual('Ana', $d['nome']);
    igual('10.5', $d['valor'], 'vírgula decimal vira ponto');
    igual(null, $d['x'], 'vazio vira null');
});
teste('erros por campo', function (): void {
    try {
        Validator::validate(['email' => 'x', 'tel' => '123', 'd' => '2026-02-30', 'n' => 'abc', 'p' => '0'], [
            'email' => 'email', 'tel' => 'telefone', 'd' => 'data', 'n' => 'inteiro', 'p' => 'positivo', 'obrig' => 'required',
        ]);
        throw new RuntimeException('devia falhar');
    } catch (ValidationException $e) {
        igual(['email', 'tel', 'd', 'n', 'p', 'obrig'], array_keys($e->errors()));
    }
});
teste('login e confirmação de senha', function (): void {
    lanca(ValidationException::class, fn () => Validator::validate(['u' => 'Admin!'], ['u' => 'login']));
    Validator::validate(['u' => 'ana.silva-2'], ['u' => 'login']);
    lanca(ValidationException::class, fn () => Validator::validate(['a' => 'x', 'b' => 'y'], ['a' => 'required', 'b' => 'igual:a']));
});

echo "Env\n";
teste('aspas, escapes e comentários', function (): void {
    $f = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($f, "# c\nA=simples\nB=\"com espaço e \\\"aspas\\\" e \\\\ barra\"\nC='literal \$x'\nD=true\nE=\n");
    Env::load($f);
    igual('simples', Env::get('A'));
    igual('com espaço e "aspas" e \\ barra', Env::get('B'));
    igual('literal $x', Env::get('C'));
    igual(true, Env::get('D'));
    igual('', Env::get('E'));
    igual('padrão', Env::get('NAO_EXISTE', 'padrão'));
    unlink($f);
});

echo "Router / Request\n";
teste('rotas, parâmetros e 404/405', function (): void {
    $r = new Router();
    $r->get('/emprestimos/{numero:\d+}', ['X', 'ver'], ['auth']);
    $r->post('/emprestimos/{numero:\d+}', ['X', 'gravar']);
    $r->group('/adm', ['admin'], function (Router $r): void { $r->get('', ['X', 'raiz']); });
    $m = $r->match('GET', '/emprestimos/42');
    igual('42', $m['params']['numero']);
    igual(['auth'], $m['middleware']);
    igual(['admin'], $r->match('GET', '/adm')['middleware']);
    lanca(HttpException::class, fn () => $r->match('GET', '/emprestimos/abc'));
    try {
        $r->match('DELETE', '/emprestimos/42');
    } catch (HttpException $e) {
        igual(405, $e->status());
    }
});
teste('caminho com prefixo de subpasta (APP_URL)', function (): void {
    $cfg = new ReflectionProperty(Config::class, 'items');
    $cfg->setAccessible(true);
    $cfg->setValue(null, ['app' => ['url' => 'https://exemplo.com.br/sgmc']]);
    $req = new Request([], [], ['REQUEST_URI' => '/sgmc/clientes/5?x=1'], [], '');
    igual('/clientes/5', $req->path());
    igual('/sgmc/clientes?q=a', url('/clientes', ['q' => 'a', 'vazio' => '']));
    $cfg->setValue(null, ['app' => ['url' => '']]);
    igual('/', (new Request([], [], ['REQUEST_URI' => '/'], [], ''))->path());
});
teste('escape de HTML', function (): void {
    igual('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;', e('<script>alert("x")</script>'));
});


echo "Importação (XLSX do sistema antigo)\n";
use App\Modules\Importacao\Services\{ImportacaoService, XlsxReader};
$fixture = BASE_PATH . '/tests/fixtures/sistema_antigo_exemplo.xlsx';
teste('leitor de XLSX: folhas, linhas, números e booleanos', function () use ($fixture): void {
    $d = (new XlsxReader())->ler($fixture);
    igual(['Utilizadores', 'Clientes', 'Emprestimos', 'Parcelas', 'Pagamentos', 'Caixa', 'Configuracoes'], array_keys($d));
    igual(3, count($d['Clientes']));
    igual(9, count($d['Parcelas']));
    igual('Ana Exemplo', $d['Clientes'][0]['nomeCompleto']);
    igual(null, $d['Clientes'][0]['bi'], 'célula vazia vira null');
    igual('46300', $d['Emprestimos'][0]['dataDesembolso'], 'número de série');
    $cfg = array_column($d['Configuracoes'], 'valor', 'chave');
    igual('827233067', $cfg['telefoneEmpresa']);
    igual('0', $cfg['notificacoesAtivas'], 'booleano FALSE');
});
teste('leitor de XLSX recusa arquivo que não é XLSX', function (): void {
    $f = tempnam(sys_get_temp_dir(), 'x');
    file_put_contents($f, 'isto não é um zip');
    lanca(App\Core\BusinessException::class, fn () => (new XlsxReader())->ler($f));
    unlink($f);
});
$imp = App\Core\Container::instance()->get(ImportacaoService::class);
$chamar = static function (string $metodo, mixed ...$args) use ($imp): mixed {
    $m = new ReflectionMethod($imp, $metodo);
    $m->setAccessible(true);

    return $m->invoke($imp, ...$args);
};
teste('datas: número de série, ISO (UTC → Maputo), meia-noite UTC = data pura, dd/mm/aaaa', function () use ($chamar): void {
    igual('2026-09-30', $chamar('data', '46295.0'));
    igual('2026-09-30 00:00:00', $chamar('data', '46295', true));
    igual('2026-10-30', $chamar('data', '2026-10-30T00:00:00.000Z'), 'meia-noite UTC é uma data, não deve deslizar');
    igual('2026-09-30 12:32:17', $chamar('data', '2026-09-30T10:32:17.000Z', true), 'UTC+2');
    igual('2026-10-01 01:30:00', $chamar('data', '2026-09-30T23:30:00.000Z', true), 'passa para o dia seguinte em Maputo');
    igual('2026-09-30', $chamar('data', '30/09/2026'));
    igual(null, $chamar('data', 'lixo'));
    igual(null, $chamar('data', '1.0'), 'número pequeno não é data');
    igual(null, $chamar('data', null));
    igual('2026-10-30 12:00:00', $chamar('dataPagamento', '46325.0'));
});
teste('identificadores guardados como número perdem o ".0"', function () use ($chamar): void {
    igual('827233067', $chamar('identificador', '827233067.0'));
    igual('84 697 9724', $chamar('identificador', '84 697 9724'));
    igual(null, $chamar('identificador', '  '));
});
teste('plano de parcelas duplicado: fica o que fecha com o total do contrato', function () use ($chamar): void {
    $l = static fn (int $n, string $total): array => ['numero' => (string) $n, 'total' => $total];
    $linhas = [$l(1, '500'), $l(2, '500'), $l(3, '500'), $l(1, '4333.33'), $l(2, '4333.33'), $l(3, '4333.34')];
    $contrato = ['total' => 1300000, 'parcelas' => 3];
    $escolhido = $chamar('escolherPlano', 1, $linhas, $contrato);
    igual(3, count($escolhido));
    igual('4333.33', $escolhido[0]['total']);
});

echo "\nResultado: {$passou} ok, {$falhou} falhas\n";
exit($falhou === 0 ? 0 : 1);
