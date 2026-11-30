<?php

declare(strict_types=1);

namespace App\Modules\Pagamentos\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Modules\Emprestimos\Repositories\EmprestimoRepository;
use App\Modules\Emprestimos\Repositories\ParcelaRepository;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Pagamentos\Repositories\PagamentoRepository;
use App\Modules\Pagamentos\Services\PagamentoService;

final class PagamentoController extends Controller
{
    public function __construct(
        private readonly PagamentoService $servico,
        private readonly PagamentoRepository $repositorio,
        private readonly EmprestimoRepository $emprestimos,
        private readonly ParcelaRepository $parcelas,
        private readonly Configuracoes $configuracoes,
        private readonly AtrasosService $atrasos,
    ) {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $filtros = [
            'numero_contrato' => (string) $request->query('numero_contrato', ''),
            'metodo'          => (string) $request->query('metodo', ''),
            'data_inicio'     => (string) $request->query('data_inicio', ''),
            'data_fim'        => (string) $request->query('data_fim', ''),
        ];

        return $this->render('pagamentos::index', $this->repositorio->paginar($filtros, (int) $request->query('pagina', 1)) + [
            'titulo' => 'Pagamentos', 'menu' => 'pagamentos', 'filtros' => $filtros, 'metodos' => PagamentoService::METODOS,
        ]);
    }

    /** Formulário de pagamento de um contrato. @param array<string, string> $params */
    public function novo(Request $request, array $params): Response
    {
        $this->atrasos->sincronizarSeNecessario();
        $emprestimo = $this->emprestimos->buscarPorNumero($this->intParam($params, 'numero')) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
        if (!in_array($emprestimo['estado'], ['Ativo', 'Em atraso'], true)) {
            $this->flash('erro', 'Só é possível registar pagamentos em empréstimos Ativos ou Em atraso.');

            return $this->redirect('/emprestimos/' . $emprestimo['numero_contrato']);
        }

        $abertas = $this->parcelas->abertas((int) $emprestimo['id']);
        $proxima = $abertas[0] ?? null;

        return $this->render('pagamentos::novo', [
            'titulo'          => 'Registar pagamento',
            'menu'            => 'emprestimos',
            'emprestimo'      => $emprestimo,
            'abertas'         => $abertas,
            'proxima_em_falta' => $proxima === null ? '0.00' : number_format((float) $proxima['total'] - (float) $proxima['valor_pago'], 2, '.', ''),
            'multa_sugerida'  => $this->servico->multaSugerida($emprestimo),
            'metodos'         => PagamentoService::METODOS,
        ]);
    }

    /** @param array<string, string> $params */
    public function registar(Request $request, array $params): Response
    {
        $resultado = $this->servico->registar($this->intParam($params, 'numero'), $request->all(), $this->user());
        $mensagem = 'Pagamento registado. Recibo #' . $resultado['numero_recibo'] . '.';
        if ($resultado['estado'] === 'Liquidado') {
            $mensagem .= ' O contrato foi liquidado.';
        }
        $this->flash('sucesso', $mensagem);

        return $this->redirect('/pagamentos/' . $resultado['id'] . '/recibo');
    }

    /** @param array<string, string> $params */
    public function recibo(Request $request, array $params): Response
    {
        $pagamento = $this->repositorio->buscar($this->intParam($params, 'id')) ?? throw new HttpException(404, 'Pagamento não encontrado.');
        $emprestimo = $this->emprestimos->buscarPorNumero((int) $pagamento['numero_contrato']);

        return $this->render('pagamentos::recibo', [
            'titulo'     => 'Recibo #' . $pagamento['numero_recibo'],
            'menu'       => 'pagamentos',
            'pagamento'  => $pagamento,
            'emprestimo' => $emprestimo,
            'parcelas'   => $this->repositorio->parcelasDoPagamento((int) $pagamento['id']),
            'empresa'    => $this->configuracoes->empresa(),
        ]);
    }

    /** @param array<string, string> $params */
    public function estornar(Request $request, array $params): Response
    {
        $this->servico->estornar($this->intParam($params, 'id'), $this->user());
        $this->flash('sucesso', 'Pagamento estornado. As parcelas, o saldo devedor e o caixa foram repostos.');

        return $this->back($request, '/pagamentos');
    }
}
