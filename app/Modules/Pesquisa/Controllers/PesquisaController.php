<?php

declare(strict_types=1);

namespace App\Modules\Pesquisa\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Clientes\Repositories\ClienteRepository;
use App\Modules\Emprestimos\Repositories\EmprestimoRepository;

/** Pesquisa global (barra superior): clientes e contratos. Devolve JSON com os endereços já prontos. */
final class PesquisaController extends Controller
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly EmprestimoRepository $emprestimos,
    ) {
    }

    /** @param array<string, string> $params */
    public function pesquisar(Request $request, array $params): Response
    {
        $termo = trim((string) $request->query('q', ''));
        if (mb_strlen($termo) < 2) {
            return $this->json(['clientes' => [], 'emprestimos' => []]);
        }

        return $this->json([
            'clientes' => array_map(static fn (array $c): array => [
                'texto'   => $c['nome_completo'],
                'detalhe' => trim($c['codigo'] . ' · ' . ($c['telefone'] ?? ''), ' ·'),
                'url'     => url('/clientes/' . $c['id']),
            ], $this->clientes->pesquisar($termo, 6)),
            'emprestimos' => array_map(static fn (array $e): array => [
                'texto'   => 'Contrato #' . $e['numero_contrato'],
                'detalhe' => $e['cliente_nome'] . ' · ' . $e['estado'],
                'url'     => url('/emprestimos/' . $e['numero_contrato']),
            ], $this->emprestimos->pesquisarPorNumero($termo, 6)),
        ]);
    }
}
