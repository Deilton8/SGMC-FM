<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Auditoria\Services\Auditoria;

final class AuditoriaController extends Controller
{
    public function __construct(private readonly Auditoria $auditoria)
    {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $filtros = ['entidade' => (string) $request->query('entidade', ''), 'q' => trim((string) $request->query('q', ''))];
        $resultado = $this->auditoria->listar($filtros, (int) $request->query('pagina', 1));

        return $this->render('auditoria::index', $resultado + [
            'titulo'  => 'Registo de auditoria',
            'menu'    => 'auditoria',
            'filtros' => $filtros,
        ]);
    }
}
