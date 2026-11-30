<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Notificacoes\Services\TarefaDiariaService;

/** Endpoint opcional para cron por HTTP (wget/curl). Exige CRON_TOKEN no .env; sem token está desativado. */
final class CronController extends Controller
{
    public function __construct(private readonly TarefaDiariaService $tarefa)
    {
    }

    /** @param array<string, string> $params */
    public function diario(Request $request, array $params): Response
    {
        $esperado = (string) Config::get('app.cron_token', '');
        $enviado = (string) $request->query('token', '');
        if ($esperado === '' || !hash_equals($esperado, $enviado)) {
            throw new HttpException(404);
        }

        return Response::json(['sucesso' => true] + $this->tarefa->executar());
    }
}
