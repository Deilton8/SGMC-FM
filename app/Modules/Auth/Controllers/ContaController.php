<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Utilizadores\Services\UtilizadorService;

/** "A minha conta": qualquer utilizador altera a própria senha. */
final class ContaController extends Controller
{
    public function __construct(private readonly UtilizadorService $servico)
    {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        return $this->render('auth::conta', ['titulo' => 'A minha conta', 'menu' => 'conta']);
    }

    /** @param array<string, string> $params */
    public function alterarSenha(Request $request, array $params): Response
    {
        $this->servico->alterarPropriaSenha($this->user(), $request->all());
        $this->flash('sucesso', 'Senha alterada com sucesso.');

        return $this->redirect('/conta');
    }
}
