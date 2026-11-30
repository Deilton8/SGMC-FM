<?php

declare(strict_types=1);

namespace App\Modules\Relatorios\Controllers;

use App\Core\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Emprestimos\Controllers\EmprestimoController;
use App\Modules\Pagamentos\Services\PagamentoService;
use App\Modules\Relatorios\Services\RelatorioService;

final class RelatorioController extends Controller
{
    private const LIMITE_HTML = 500;

    public function __construct(private readonly RelatorioService $servico)
    {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        return $this->render('relatorios::index', ['titulo' => 'Relatórios', 'menu' => 'relatorios', 'tipos' => RelatorioService::TIPOS]);
    }

    /** @param array<string, string> $params */
    public function ver(Request $request, array $params): Response
    {
        $tipo = (string) ($params['tipo'] ?? '');
        $filtros = $this->filtros($request);
        $relatorio = $this->servico->gerar($tipo, $filtros, self::LIMITE_HTML + 1);
        $truncado = count($relatorio['linhas']) > self::LIMITE_HTML;
        $relatorio['linhas'] = array_slice($relatorio['linhas'], 0, self::LIMITE_HTML);

        return $this->render('relatorios::ver', [
            'titulo'    => 'Relatório: ' . $relatorio['titulo'],
            'menu'      => 'relatorios',
            'tipo'      => $tipo,
            'config'    => RelatorioService::TIPOS[$tipo],
            'filtros'   => $filtros,
            'relatorio' => $relatorio,
            'truncado'  => $truncado,
            'limite'    => self::LIMITE_HTML,
            'servico'   => $this->servico,
            'estados_emprestimo' => EmprestimoController::ESTADOS,
            'metodos'   => PagamentoService::METODOS,
        ]);
    }

    /** @param array<string, string> $params */
    public function csv(Request $request, array $params): Response
    {
        $tipo = (string) ($params['tipo'] ?? '');
        $relatorio = $this->servico->gerar($tipo, $this->filtros($request));

        $saida = fopen('php://temp', 'w+') ?: throw new HttpException(500);
        fwrite($saida, "\xEF\xBB\xBF"); // BOM: o Excel reconhece UTF-8 (acentos)
        fputcsv($saida, array_column($relatorio['colunas'], 'rotulo'), ';');
        foreach ($relatorio['linhas'] as $linha) {
            $celulas = [];
            foreach ($relatorio['colunas'] as $coluna) {
                $celulas[] = $this->protegerFormula($this->servico->formatar($linha[$coluna['chave']] ?? '', $coluna['tipo'], true), $coluna['tipo']);
            }
            fputcsv($saida, $celulas, ';');
        }
        foreach ($relatorio['totais'] as $rotulo => $valor) {
            fputcsv($saida, [$rotulo, $valor], ';');
        }
        rewind($saida);
        $conteudo = (string) stream_get_contents($saida);
        fclose($saida);

        return Response::download($conteudo, 'relatorio-' . $tipo . '-' . date('Y-m-d') . '.csv', 'text/csv; charset=UTF-8');
    }

    /** Evita "injeção de fórmulas" no Excel: texto que começa por = + - @ é neutralizado com apóstrofo. */
    private function protegerFormula(string $valor, string $tipo): string
    {
        return $tipo === 'texto' && $valor !== '' && str_contains("=+-@\t\r", $valor[0]) ? "'" . $valor : $valor;
    }

    /** @return array<string, string> */
    private function filtros(Request $request): array
    {
        $dataValida = static fn (string $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : '';

        return [
            'estado'      => (string) $request->query('estado', ''),
            'tipo'        => in_array($request->query('tipo'), ['Entrada', 'Saída'], true) ? (string) $request->query('tipo') : '',
            'metodo'      => (string) $request->query('metodo', ''),
            'data_inicio' => $dataValida((string) $request->query('data_inicio', '')),
            'data_fim'    => $dataValida((string) $request->query('data_fim', '')),
        ];
    }
}
