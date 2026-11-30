<?php

declare(strict_types=1);

namespace App\Core;

/** Base dos controladores: renderização, redirecionamentos e mensagens flash. */
abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function render(string $view, array $data = [], int $status = 200, string $layout = 'main'): Response
    {
        return Response::html(Container::instance()->get(View::class)->render($view, $data, $layout), $status);
    }

    protected function redirect(string $path): Response
    {
        return Response::redirect(url($path));
    }

    protected function back(Request $request, string $fallback = '/'): Response
    {
        return Response::redirect($request->sameOriginReferer() ?? url($fallback));
    }

    /** @param array<string, mixed> $data */
    protected function json(array $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    protected function flash(string $type, string $message): void
    {
        Container::instance()->get(Flash::class)->add($type, $message);
    }

    /** @return array<string, mixed> utilizador autenticado (as rotas 'auth' garantem que existe) */
    protected function user(): array
    {
        return Container::instance()->get(Auth::class)->user() ?? throw new HttpException(401);
    }

    protected function intParam(array $params, string $key): int
    {
        return (int) ($params[$key] ?? 0);
    }
}
