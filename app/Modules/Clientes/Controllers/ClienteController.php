<?php

declare(strict_types=1);

namespace App\Modules\Clientes\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Clientes\Repositories\ClienteRepository;
use App\Modules\Clientes\Services\ClienteService;
use App\Modules\Emprestimos\Repositories\EmprestimoRepository;
use App\Modules\Pagamentos\Repositories\PagamentoRepository;

final class ClienteController extends Controller
{
    public function __construct(
        private readonly ClienteService $servico,
        private readonly ClienteRepository $repositorio,
        private readonly EmprestimoRepository $emprestimos,
        private readonly PagamentoRepository $pagamentos,
    ) {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $filtros = ['q' => trim((string) $request->query('q', '')), 'estado' => (string) $request->query('estado', '')];

        return $this->render('clientes::index', $this->repositorio->paginar($filtros, (int) $request->query('pagina', 1)) + [
            'titulo' => 'Clientes', 'menu' => 'clientes', 'filtros' => $filtros,
        ]);
    }

    /** @param array<string, string> $params */
    public function criar(Request $request, array $params): Response
    {
        return $this->render('clientes::form', [
            'titulo' => 'Novo cliente', 'menu' => 'clientes', 'cliente' => null, 'provincias' => ClienteService::PROVINCIAS,
        ]);
    }

    /** @param array<string, string> $params */
    public function guardar(Request $request, array $params): Response
    {
        $id = $this->servico->criar($request->all(), $this->user());
        $this->flash('sucesso', 'Cliente registado com sucesso.');

        return $this->redirect('/clientes/' . $id);
    }

    /** @param array<string, string> $params */
    public function mostrar(Request $request, array $params): Response
    {
        $id = $this->intParam($params, 'id');

        return $this->render('clientes::perfil', [
            'titulo'      => 'Perfil do cliente',
            'menu'        => 'clientes',
            'cliente'     => $this->servico->obter($id),
            'resumo'      => $this->repositorio->resumo($id),
            'emprestimos' => $this->emprestimos->doCliente($id),
            'pagamentos'  => $this->pagamentos->doCliente($id, 10),
        ]);
    }

    /** @param array<string, string> $params */
    public function editar(Request $request, array $params): Response
    {
        return $this->render('clientes::form', [
            'titulo' => 'Editar cliente', 'menu' => 'clientes',
            'cliente' => $this->servico->obter($this->intParam($params, 'id')), 'provincias' => ClienteService::PROVINCIAS,
        ]);
    }

    /** @param array<string, string> $params */
    public function atualizar(Request $request, array $params): Response
    {
        $id = $this->intParam($params, 'id');
        $this->servico->atualizar($id, $request->all(), $this->user());
        $this->flash('sucesso', 'Cliente atualizado com sucesso.');

        return $this->redirect('/clientes/' . $id);
    }

    /** @param array<string, string> $params */
    public function excluir(Request $request, array $params): Response
    {
        $this->servico->excluir($this->intParam($params, 'id'), $this->user());
        $this->flash('sucesso', 'Cliente excluído.');

        return $this->redirect('/clientes');
    }

    /** Autocompletar (seleção de cliente no formulário de empréstimo). @param array<string, string> $params */
    public function buscar(Request $request, array $params): Response
    {
        $termo = trim((string) $request->query('q', ''));
        $itens = mb_strlen($termo) < 2 ? [] : $this->repositorio->pesquisar($termo, 10, true);

        return $this->json(['itens' => array_map(static fn (array $c): array => [
            'id' => (int) $c['id'], 'texto' => $c['nome_completo'], 'detalhe' => trim($c['codigo'] . ' · ' . ($c['telefone'] ?? ''), ' ·'),
        ], $itens)]);
    }
}
