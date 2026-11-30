<?php

declare(strict_types=1);

namespace App\Modules\Caixa\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Caixa\Services\CaixaService;

final class CaixaController extends Controller
{
    public function __construct(private readonly CaixaService $servico)
    {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $filtros = [
            'tipo'        => (string) $request->query('tipo', ''),
            'data_inicio' => (string) $request->query('data_inicio', ''),
            'data_fim'    => (string) $request->query('data_fim', ''),
        ];
        $lista = $this->servico->listar($filtros, (int) $request->query('pagina', 1));

        return $this->render('caixa::index', $lista + [
            'titulo'     => 'Caixa',
            'menu'       => 'caixa',
            'filtros'    => $filtros,
            'totais'     => $this->servico->totais(),
            'categorias' => CaixaService::CATEGORIAS,
        ]);
    }

    /** @param array<string, string> $params */
    public function registar(Request $request, array $params): Response
    {
        $this->servico->registarManual($request->all(), $this->user());
        $this->flash('sucesso', 'Movimento de caixa registado.');

        return $this->redirect('/caixa');
    }
}
