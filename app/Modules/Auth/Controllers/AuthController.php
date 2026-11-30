<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;

final class AuthController extends Controller
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Session $session,
        private readonly Auditoria $auditoria,
    ) {
    }

    /** @param array<string, string> $params */
    public function formulario(Request $request, array $params): Response
    {
        return $this->render('auth::login', ['titulo' => 'Iniciar sessão'], 200, 'publico');
    }

    /** @param array<string, string> $params */
    public function entrar(Request $request, array $params): Response
    {
        $dados = Validator::validate($request->all(), ['utilizador' => 'required|max:40', 'senha' => 'required|max:200'], [
            'utilizador' => 'Utilizador', 'senha' => 'Senha',
        ]);

        try {
            $utilizador = $this->auth->attempt((string) $dados['utilizador'], (string) $dados['senha'], $request->ip());
        } catch (BusinessException $e) {
            $this->auditoria->registar(null, 'login_falhado', 'utilizadores', (string) $dados['utilizador'], ['ip' => $request->ip()]);
            throw $e;
        }

        $this->auditoria->registar($utilizador, 'login', 'utilizadores', $utilizador['id']);
        $destino = (string) $this->session->get('destino', '/painel');
        $this->session->forget('destino');
        // Só aceita caminhos internos (evita open redirect).
        if (!str_starts_with($destino, '/') || str_starts_with($destino, '//') || str_contains($destino, '\\')) {
            $destino = '/painel';
        }

        return $this->redirect($destino);
    }

    /** @param array<string, string> $params */
    public function sair(Request $request, array $params): Response
    {
        $this->auth->logout();

        return $this->redirect('/login');
    }
}
