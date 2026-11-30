<?php

declare(strict_types=1);

namespace App\Core;

use App\Core\Middleware\AdminMiddleware;
use App\Core\Middleware\AuthMiddleware;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\Middleware\GuestMiddleware;
use App\Core\Middleware\Middleware;
use Throwable;

/** Ponto de entrada web: arranque, roteamento, pipeline de middleware e tratamento de erros. */
final class Application
{
    private const MIDDLEWARE = [
        'auth'  => AuthMiddleware::class,
        'admin' => AdminMiddleware::class,
        'guest' => GuestMiddleware::class,
    ];

    /** Prepara configuração, fuso horário, log e erros. Também usado pelo cron e pelos testes. */
    public static function boot(string $basePath): void
    {
        Env::load($basePath . '/.env');
        Config::load($basePath . '/config');
        date_default_timezone_set((string) Config::get('app.timezone', 'Africa/Maputo'));

        error_reporting(E_ALL);
        ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
        ini_set('log_errors', '1');
        ini_set('error_log', $basePath . '/storage/logs/php-error.log');

        $container = Container::instance();
        $container->set(Logger::class, new Logger($basePath . '/storage/logs'));
        $container->set(View::class, new View($basePath . '/app'));
    }

    public function __construct(private readonly string $basePath)
    {
    }

    public function run(): void
    {
        self::boot($this->basePath);

        if (!is_file($this->basePath . '/.env')) {
            $this->redirectToInstaller();

            return;
        }

        $request = Request::capture();
        Container::instance()->set(Request::class, $request);
        Container::instance()->get(Session::class)->start($request->isSecure());

        $response = $this->handle($request);
        $this->withSecurityHeaders($response, $request)->send();
    }

    private function handle(Request $request): Response
    {
        $container = Container::instance();

        try {
            $router = $this->router();
            $route = $router->match($request->method(), $request->path());

            $core = function (Request $req) use ($container, $route): Response {
                [$class, $method] = $route['handler'];
                $response = $container->get($class)->{$method}($req, $route['params']);
                if (!$response instanceof Response) {
                    throw new \LogicException("{$class}::{$method} deve devolver um Response.");
                }

                return $response;
            };

            $stack = array_merge([CsrfMiddleware::class], array_map(
                static fn (string $alias): string => self::MIDDLEWARE[$alias],
                $route['middleware'],
            ));

            return $this->pipeline($stack, $core)($request);
        } catch (ValidationException $e) {
            if ($request->wantsJson()) {
                return Response::json(['sucesso' => false, 'erros' => $e->errors(), 'erro' => implode(' ', $e->errors())], 422);
            }
            $container->get(Flash::class)->withInput($e->errors(), $request->all());
            $container->get(Flash::class)->add('erro', 'Corrija os campos assinalados e tente novamente.');

            return $this->redirectBack($request);
        } catch (BusinessException $e) {
            if ($request->wantsJson()) {
                return Response::json(['sucesso' => false, 'erro' => $e->getMessage(), 'codigo' => $e->errorCode()], 422);
            }
            if ($request->isPost()) {
                $container->get(Flash::class)->withInput([], $request->all());
            }
            $container->get(Flash::class)->add('erro', $e->getMessage());

            return $this->redirectBack($request);
        } catch (HttpException $e) {
            return $this->errorPage($request, $e->status(), $e->getMessage());
        } catch (Throwable $e) {
            $container->get(Logger::class)->exception($e, $request->method() . ' ' . $request->path());
            if (Config::get('app.debug')) {
                return Response::html('<pre>' . e((string) $e) . '</pre>', 500);
            }

            return $this->errorPage($request, 500, '');
        }
    }

    private function router(): Router
    {
        $router = new Router();
        foreach ((array) Config::get('modules', []) as $module) {
            $file = $this->basePath . '/app/Modules/' . $module . '/routes.php';
            if (is_file($file)) {
                (require $file)($router);
            }
        }

        return $router;
    }

    /** @param list<class-string<Middleware>> $stack @param callable(Request): Response $core @return callable(Request): Response */
    private function pipeline(array $stack, callable $core): callable
    {
        $next = $core;
        foreach (array_reverse($stack) as $class) {
            $middleware = Container::instance()->get($class);
            $next = static fn (Request $req): Response => $middleware->handle($req, $next);
        }

        return $next;
    }

    /** Volta ao formulário de origem: _voltar (caminho interno validado) > Referer do mesmo anfitrião > painel. */
    private function redirectBack(Request $request): Response
    {
        $current = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $voltar = (string) $request->input('_voltar', '');
        $seguro = $voltar !== '' && preg_match('#^/(?![/\\\\])[^\r\n\\\\]*$#', $voltar) === 1;

        $target = $seguro ? $voltar : $request->sameOriginReferer();
        // Num GET, voltar para o próprio endereço causaria um ciclo.
        if ($target === null || ($request->method() === 'GET' && str_ends_with($target, $current))) {
            $target = url('/painel');
        }

        return Response::redirect($target);
    }

    private function errorPage(Request $request, int $status, string $message): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['sucesso' => false, 'erro' => $message !== '' ? $message : 'Erro do servidor.'], $status);
        }

        $titles = [
            403 => 'Acesso negado',
            404 => 'Página não encontrada',
            405 => 'Método não permitido',
            419 => 'Sessão expirada',
            500 => 'Ocorreu um erro inesperado',
        ];
        $defaults = [
            403 => 'Não tem permissão para aceder a esta página.',
            404 => 'O endereço que procura não existe ou foi movido.',
            405 => 'Este pedido não é permitido para este endereço.',
            419 => 'A sua sessão expirou. Recarregue a página e tente novamente.',
            500 => 'Registámos o problema. Tente novamente dentro de instantes.',
        ];
        $loggedIn = false;
        try {
            $loggedIn = Container::instance()->get(Auth::class)->check();
        } catch (Throwable) {
            // BD indisponível: mostra a página de erro simples.
        }

        $html = Container::instance()->get(View::class)->render('errors/erro', [
            'titulo'   => $titles[$status] ?? 'Erro',
            'codigo'   => $status,
            'mensagem' => $message !== '' ? $message : ($defaults[$status] ?? ''),
            'menu'     => '',
        ], $loggedIn ? 'main' : 'publico');

        return Response::html($html, $status);
    }

    private function withSecurityHeaders(Response $response, Request $request): Response
    {
        $response
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('X-Frame-Options', 'DENY')
            ->withHeader('Referrer-Policy', 'same-origin')
            ->withHeader('Permissions-Policy', 'geolocation=(), camera=(), microphone=(), payment=()')
            ->withHeader(
                'Content-Security-Policy',
                "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
            );
        if ($request->isSecure()) {
            $response->withHeader('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }

    private function redirectToInstaller(): void
    {
        if (is_file(PUBLIC_PATH . '/install.php')) {
            header('Location: ' . rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/') . '/install.php');
            exit;
        }
        http_response_code(503);
        echo 'Sistema não instalado: falta o ficheiro .env.';
    }
}
