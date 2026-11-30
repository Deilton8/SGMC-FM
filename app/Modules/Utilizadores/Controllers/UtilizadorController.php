<?php

declare(strict_types=1);

namespace App\Modules\Utilizadores\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Utilizadores\Services\UtilizadorService;

final class UtilizadorController extends Controller
{
    public function __construct(private readonly UtilizadorService $servico)
    {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        return $this->render('utilizadores::index', [
            'titulo' => 'Utilizadores', 'menu' => 'utilizadores', 'utilizadores' => $this->servico->todos(),
        ]);
    }

    /** @param array<string, string> $params */
    public function criar(Request $request, array $params): Response
    {
        return $this->render('utilizadores::form', ['titulo' => 'Novo utilizador', 'menu' => 'utilizadores', 'utilizador' => null]);
    }

    /** @param array<string, string> $params */
    public function guardar(Request $request, array $params): Response
    {
        $this->servico->criar($request->all(), $this->user());
        $this->flash('sucesso', 'Utilizador criado com sucesso.');

        return $this->redirect('/utilizadores');
    }

    /** @param array<string, string> $params */
    public function editar(Request $request, array $params): Response
    {
        return $this->render('utilizadores::form', [
            'titulo' => 'Editar utilizador', 'menu' => 'utilizadores',
            'utilizador' => $this->servico->obter($this->intParam($params, 'id')),
        ]);
    }

    /** @param array<string, string> $params */
    public function atualizar(Request $request, array $params): Response
    {
        $this->servico->atualizar($this->intParam($params, 'id'), $request->all(), $this->user());
        $this->flash('sucesso', 'Utilizador atualizado com sucesso.');

        return $this->redirect('/utilizadores');
    }

    /** @param array<string, string> $params */
    public function excluir(Request $request, array $params): Response
    {
        $this->servico->excluir($this->intParam($params, 'id'), $this->user());
        $this->flash('sucesso', 'Utilizador excluído.');

        return $this->redirect('/utilizadores');
    }
}
