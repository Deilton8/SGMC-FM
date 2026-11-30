<?php

declare(strict_types=1);

namespace App\Modules\Emprestimos\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Clientes\Repositories\ClienteRepository;
use App\Modules\Emprestimos\Repositories\EmprestimoRepository;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Emprestimos\Services\CalculadoraEmprestimo;
use App\Modules\Emprestimos\Services\EmprestimoService;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Modules\Pagamentos\Repositories\PagamentoRepository;

final class EmprestimoController extends Controller
{
    public const ESTADOS = ['Pendente', 'Ativo', 'Em atraso', 'Liquidado', 'Cancelado', 'Renegociado'];

    public function __construct(
        private readonly EmprestimoService $servico,
        private readonly EmprestimoRepository $repositorio,
        private readonly ClienteRepository $clientes,
        private readonly PagamentoRepository $pagamentos,
        private readonly NotificacaoService $notificacoes,
        private readonly AtrasosService $atrasos,
    ) {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $this->atrasos->sincronizarSeNecessario();
        $filtros = ['q' => trim((string) $request->query('q', '')), 'estado' => (string) $request->query('estado', '')];

        return $this->render('emprestimos::index', $this->repositorio->paginar($filtros, (int) $request->query('pagina', 1)) + [
            'titulo' => 'Empréstimos', 'menu' => 'emprestimos', 'filtros' => $filtros, 'estados' => self::ESTADOS,
        ]);
    }

    /** @param array<string, string> $params */
    public function criar(Request $request, array $params): Response
    {
        $cliente = (int) $request->query('cliente', 0) > 0 ? $this->clientes->buscar((int) $request->query('cliente')) : null;

        return $this->render('emprestimos::form', [
            'titulo'     => 'Novo empréstimo',
            'menu'       => 'emprestimos',
            'emprestimo' => null,
            'cliente'    => $cliente,
            'unidades'   => CalculadoraEmprestimo::UNIDADES,
            'scripts'    => ['autocompletar.js', 'simulador.js'],
        ]);
    }

    /** Pré-visualização do plano (JSON). @param array<string, string> $params */
    public function simular(Request $request, array $params): Response
    {
        return $this->json(['sucesso' => true, 'calculo' => $this->servico->simular($request->all())]);
    }

    /** @param array<string, string> $params */
    public function guardar(Request $request, array $params): Response
    {
        $numero = $this->servico->criar($request->all(), $this->user());
        $this->flash('sucesso', 'Empréstimo criado. Aguarda aprovação para ser desembolsado.');

        return $this->redirect('/emprestimos/' . $numero);
    }

    /** @param array<string, string> $params */
    public function mostrar(Request $request, array $params): Response
    {
        $numero = $this->intParam($params, 'numero');
        $detalhe = $this->servico->detalhe($numero);

        return $this->render('emprestimos::detalhe', $detalhe + [
            'titulo'        => 'Contrato #' . $numero,
            'menu'          => 'emprestimos',
            'pagamentos'    => $this->pagamentos->doEmprestimo((int) $detalhe['emprestimo']['id']),
            'notificacoes'  => $this->notificacoes->historico((int) $detalhe['emprestimo']['id']),
        ]);
    }

    /** @param array<string, string> $params */
    public function editar(Request $request, array $params): Response
    {
        $detalhe = $this->servico->detalhe($this->intParam($params, 'numero'));

        return $this->render('emprestimos::form', [
            'titulo'     => 'Editar contrato #' . $detalhe['emprestimo']['numero_contrato'],
            'menu'       => 'emprestimos',
            'emprestimo' => $detalhe['emprestimo'],
            'cliente'    => null,
            'unidades'   => CalculadoraEmprestimo::UNIDADES,
            'scripts'    => ['simulador.js'],
        ]);
    }

    /** @param array<string, string> $params */
    public function atualizar(Request $request, array $params): Response
    {
        $numero = $this->intParam($params, 'numero');
        $this->servico->atualizar($numero, $request->all(), $this->user());
        $this->flash('sucesso', 'Empréstimo atualizado com sucesso.');

        return $this->redirect('/emprestimos/' . $numero);
    }

    /** @param array<string, string> $params */
    public function aprovar(Request $request, array $params): Response
    {
        $numero = $this->intParam($params, 'numero');
        $this->servico->aprovar($numero, $this->user());
        $this->flash('sucesso', 'Empréstimo aprovado e ativado. A saída de caixa foi registada.');

        return $this->redirect('/emprestimos/' . $numero);
    }

    /** @param array<string, string> $params */
    public function cancelar(Request $request, array $params): Response
    {
        $numero = $this->intParam($params, 'numero');
        $this->servico->cancelar($numero, $this->user());
        $this->flash('sucesso', 'Empréstimo cancelado.');

        return $this->redirect('/emprestimos/' . $numero);
    }

    /** @param array<string, string> $params */
    public function excluir(Request $request, array $params): Response
    {
        $this->servico->excluir($this->intParam($params, 'numero'), $this->user());
        $this->flash('sucesso', 'Empréstimo excluído.');

        return $this->redirect('/emprestimos');
    }

    /** @param array<string, string> $params */
    public function renegociarForm(Request $request, array $params): Response
    {
        $detalhe = $this->servico->detalhe($this->intParam($params, 'numero'));
        if (!in_array($detalhe['emprestimo']['estado'], ['Ativo', 'Em atraso'], true)) {
            $this->flash('erro', 'Só é possível renegociar empréstimos Ativos ou Em atraso.');

            return $this->redirect('/emprestimos/' . $detalhe['emprestimo']['numero_contrato']);
        }

        return $this->render('emprestimos::renegociar', [
            'titulo'   => 'Renegociar contrato #' . $detalhe['emprestimo']['numero_contrato'],
            'menu'     => 'emprestimos',
            'unidades' => CalculadoraEmprestimo::UNIDADES,
            'scripts'  => ['simulador.js'],
        ] + $detalhe);
    }

    /** @param array<string, string> $params */
    public function renegociar(Request $request, array $params): Response
    {
        $novo = $this->servico->renegociar($this->intParam($params, 'numero'), $request->all(), $this->user());
        $this->flash('sucesso', 'Empréstimo renegociado. Novo contrato #' . $novo . ' criado.');

        return $this->redirect('/emprestimos/' . $novo);
    }
}
