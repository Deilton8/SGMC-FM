<?php

declare(strict_types=1);

namespace App\Modules\Relatorios\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Modules\Caixa\Repositories\CaixaRepository;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Pagamentos\Repositories\PagamentoRepository;
use App\Support\Money;

/**
 * Gera relatórios num formato único: colunas + linhas + totais.
 * A mesma estrutura alimenta a página (HTML), a impressão/PDF e a exportação CSV.
 *
 * Tipos de coluna: texto | dinheiro | data | datahora | inteiro
 */
final class RelatorioService
{
    public const TIPOS = [
        'clientes'      => ['titulo' => 'Clientes', 'descricao' => 'Lista de clientes com filtro por estado e data de registo.', 'filtros' => ['estado', 'periodo']],
        'emprestimos'   => ['titulo' => 'Empréstimos', 'descricao' => 'Todos os contratos, com totais da carteira.', 'filtros' => ['estado_emprestimo', 'periodo']],
        'caixa'         => ['titulo' => 'Caixa', 'descricao' => 'Livro de caixa detalhado por período.', 'filtros' => ['tipo_caixa', 'periodo']],
        'pagamentos'    => ['titulo' => 'Pagamentos', 'descricao' => 'Histórico de recebimentos por período e método.', 'filtros' => ['metodo', 'periodo']],
        'inadimplentes' => ['titulo' => 'Inadimplentes', 'descricao' => 'Contratos em atraso, do mais antigo para o mais recente, com contacto do cliente e do fiador.', 'filtros' => []],
        'financeiro'    => ['titulo' => 'Financeiro', 'descricao' => 'Resumo consolidado: carteira, recebimentos e caixa.', 'filtros' => ['periodo']],
    ];

    public function __construct(
        private readonly Database $db,
        private readonly CaixaRepository $caixa,
        private readonly PagamentoRepository $pagamentos,
        private readonly AtrasosService $atrasos,
        private readonly Configuracoes $configuracoes,
    ) {
    }

    /**
     * @param array<string, mixed> $f filtros (estado, data_inicio, data_fim, metodo, tipo)
     * @return array{titulo: string, colunas: list<array{chave: string, rotulo: string, tipo: string}>, linhas: list<array<string, mixed>>, totais: array<string, string>}
     */
    public function gerar(string $tipo, array $f, int $limite = 50000): array
    {
        if (!isset(self::TIPOS[$tipo])) {
            throw new HttpException(404, 'Relatório não encontrado.');
        }
        if (in_array($tipo, ['inadimplentes', 'financeiro', 'emprestimos'], true)) {
            $this->atrasos->sincronizarSeNecessario();
        }

        $relatorio = match ($tipo) {
            'clientes'      => $this->clientes($f, $limite),
            'emprestimos'   => $this->emprestimos($f, $limite),
            'caixa'         => $this->caixa($f, $limite),
            'pagamentos'    => $this->pagamentos($f, $limite),
            'inadimplentes' => $this->inadimplentes($limite),
            'financeiro'    => $this->financeiro($f),
        };

        return ['titulo' => self::TIPOS[$tipo]['titulo']] + $relatorio;
    }

    /** Formata uma célula para apresentação (HTML) ou exportação (CSV: números simples, sem símbolo). */
    public function formatar(mixed $valor, string $tipo, bool $csv = false): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return match ($tipo) {
            'dinheiro' => $csv ? number_format(Money::cents($valor) / 100, 2, ',', '') : Money::format($valor, (string) $this->configuracoes->get('moeda', 'MZN')),
            'data'     => date_br((string) $valor),
            'datahora' => datetime_br((string) $valor),
            default    => (string) $valor,
        };
    }

    /** @param array<string, mixed> $f */
    private function clientes(array $f, int $limite): array
    {
        [$where, $params] = $this->periodo($f, 'criado_em', ['1 = 1'], []);
        if (!empty($f['estado'])) {
            $where[] = 'estado = ?';
            $params[] = $f['estado'];
        }
        $linhas = $this->db->select('SELECT codigo, nome_completo, bi, telefone, estado, criado_em FROM clientes WHERE ' . implode(' AND ', $where) . ' ORDER BY nome_completo LIMIT ' . $limite, $params);

        return [
            'colunas' => [
                $this->col('codigo', 'Código'), $this->col('nome_completo', 'Nome'), $this->col('bi', 'BI'),
                $this->col('telefone', 'Telefone'), $this->col('estado', 'Estado'), $this->col('criado_em', 'Registado em', 'data'),
            ],
            'linhas' => $linhas,
            'totais' => ['Total de clientes' => (string) count($linhas)],
        ];
    }

    /** @param array<string, mixed> $f */
    private function emprestimos(array $f, int $limite): array
    {
        [$where, $params] = $this->periodo($f, 'e.criado_em', ['1 = 1'], []);
        if (!empty($f['estado'])) {
            $where[] = 'e.estado = ?';
            $params[] = $f['estado'];
        }
        $condicao = implode(' AND ', $where);
        $linhas = $this->db->select(
            "SELECT e.numero_contrato, c.nome_completo AS cliente_nome, e.valor_aprovado, e.taxa_juros, e.juro_total, e.valor_total,
                    e.saldo_devedor, e.estado, e.data_desembolso
               FROM emprestimos e JOIN clientes c ON c.id = e.cliente_id WHERE {$condicao} ORDER BY e.numero_contrato DESC LIMIT {$limite}",
            $params,
        );
        $soma = $this->db->first(
            "SELECT COUNT(*) AS n, COALESCE(SUM(valor_aprovado), 0) AS capital, COALESCE(SUM(saldo_devedor), 0) AS saldo
               FROM emprestimos e WHERE {$condicao}",
            $params,
        ) ?? ['n' => 0, 'capital' => 0, 'saldo' => 0];

        return [
            'colunas' => [
                $this->col('numero_contrato', 'Contrato'), $this->col('cliente_nome', 'Cliente'),
                $this->col('valor_aprovado', 'Capital', 'dinheiro'), $this->col('taxa_juros', 'Taxa (%)'),
                $this->col('juro_total', 'Juros', 'dinheiro'), $this->col('valor_total', 'Total', 'dinheiro'),
                $this->col('saldo_devedor', 'Saldo devedor', 'dinheiro'), $this->col('estado', 'Estado'),
                $this->col('data_desembolso', 'Desembolso', 'data'),
            ],
            'linhas' => $linhas,
            'totais' => [
                'Total de contratos'  => (string) $soma['n'],
                'Total emprestado'    => $this->formatar($soma['capital'], 'dinheiro'),
                'Saldo devedor total' => $this->formatar($soma['saldo'], 'dinheiro'),
            ],
        ];
    }

    /** @param array<string, mixed> $f */
    private function caixa(array $f, int $limite): array
    {
        $filtros = ['tipo' => $f['tipo'] ?? '', 'data_inicio' => $f['data_inicio'] ?? '', 'data_fim' => $f['data_fim'] ?? ''];
        $somas = $this->caixa->somas($filtros);

        return [
            'colunas' => [
                $this->col('data_movimento', 'Data', 'datahora'), $this->col('tipo', 'Tipo'), $this->col('categoria', 'Categoria'),
                $this->col('descricao', 'Descrição'), $this->col('valor', 'Valor', 'dinheiro'), $this->col('operador', 'Operador'),
            ],
            'linhas' => $this->caixa->todos($filtros, $limite),
            'totais' => [
                'Total de entradas' => $this->formatar($somas['entradas'], 'dinheiro'),
                'Total de saídas'   => $this->formatar($somas['saidas'], 'dinheiro'),
                'Saldo do período'  => $this->formatar(Money::decimal(Money::cents($somas['entradas']) - Money::cents($somas['saidas'])), 'dinheiro'),
            ],
        ];
    }

    /** @param array<string, mixed> $f */
    private function pagamentos(array $f, int $limite): array
    {
        $linhas = $this->pagamentos->todos(['metodo' => $f['metodo'] ?? '', 'data_inicio' => $f['data_inicio'] ?? '', 'data_fim' => $f['data_fim'] ?? ''], $limite);
        $total = 0;
        foreach ($linhas as $p) {
            if ($p['estado'] === 'Confirmado') {
                $total += Money::cents($p['valor_pago']);
            }
        }

        return [
            'colunas' => [
                $this->col('data_pagamento', 'Data', 'datahora'), $this->col('numero_recibo', 'Recibo'), $this->col('numero_contrato', 'Contrato'),
                $this->col('cliente_nome', 'Cliente'), $this->col('valor_pago', 'Valor', 'dinheiro'), $this->col('multa', 'Multa', 'dinheiro'),
                $this->col('metodo', 'Método'), $this->col('estado', 'Estado'),
            ],
            'linhas' => $linhas,
            'totais' => ['Total de pagamentos' => (string) count($linhas), 'Total recebido (confirmados)' => $this->formatar(Money::decimal($total), 'dinheiro')],
        ];
    }

    private function inadimplentes(int $limite): array
    {
        $linhas = $this->db->select(
            "SELECT e.numero_contrato, c.nome_completo AS cliente_nome, c.telefone, c.nome_fiador, c.telefone_fiador, e.saldo_devedor,
                    COUNT(p.id) AS parcelas_em_atraso, SUM(p.total - p.valor_pago) AS valor_vencido,
                    MAX(DATEDIFF(?, p.vencimento)) AS dias_atraso
               FROM emprestimos e
               JOIN clientes c ON c.id = e.cliente_id
               JOIN parcelas p ON p.emprestimo_id = e.id AND p.estado = 'Atrasada'
              WHERE e.estado = 'Em atraso'
              GROUP BY e.id, e.numero_contrato, c.nome_completo, c.telefone, c.nome_fiador, c.telefone_fiador, e.saldo_devedor
              ORDER BY dias_atraso DESC, e.numero_contrato LIMIT {$limite}",
            [date('Y-m-d')],
        );
        $devido = 0;
        $vencido = 0;
        foreach ($linhas as $l) {
            $devido += Money::cents($l['saldo_devedor']);
            $vencido += Money::cents($l['valor_vencido']);
        }

        return [
            'colunas' => [
                $this->col('numero_contrato', 'Contrato'), $this->col('cliente_nome', 'Cliente'), $this->col('telefone', 'Telefone'),
                $this->col('nome_fiador', 'Fiador'), $this->col('telefone_fiador', 'Tel. fiador'),
                $this->col('parcelas_em_atraso', 'Parcelas em atraso', 'inteiro'), $this->col('dias_atraso', 'Dias de atraso', 'inteiro'),
                $this->col('valor_vencido', 'Valor vencido', 'dinheiro'), $this->col('saldo_devedor', 'Saldo devedor', 'dinheiro'),
            ],
            'linhas' => $linhas,
            'totais' => [
                'Contratos em atraso' => (string) count($linhas),
                'Valor vencido'       => $this->formatar(Money::decimal($vencido), 'dinheiro'),
                'Saldo devedor total' => $this->formatar(Money::decimal($devido), 'dinheiro'),
            ],
        ];
    }

    /** @param array<string, mixed> $f */
    private function financeiro(array $f): array
    {
        $c = $this->db->first(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(estado IN ('Ativo','Em atraso')), 0) AS ativos,
                    COALESCE(SUM(estado = 'Em atraso'), 0) AS em_atraso,
                    COALESCE(SUM(estado = 'Liquidado'), 0) AS liquidados,
                    COALESCE(SUM(CASE WHEN estado IN ('Ativo','Em atraso') THEN saldo_devedor END), 0) AS saldo,
                    COALESCE(SUM(CASE WHEN estado IN ('Ativo','Em atraso','Liquidado') THEN valor_aprovado END), 0) AS capital,
                    COALESCE(SUM(CASE WHEN estado IN ('Ativo','Em atraso','Liquidado') THEN juro_total END), 0) AS juros
               FROM emprestimos",
        ) ?? [];
        $filtros = ['data_inicio' => $f['data_inicio'] ?? '', 'data_fim' => $f['data_fim'] ?? ''];
        $pagamentos = $this->pagamentos($f, 100000)['totais'];
        $somas = $this->caixa->somas($filtros);
        $inadimplencia = (int) $c['ativos'] > 0 ? round((int) $c['em_atraso'] / (int) $c['ativos'] * 100, 2) : 0;
        $m = fn (mixed $v): string => $this->formatar($v, 'dinheiro');

        $linhas = [];
        $add = static function (string $grupo, string $indicador, string $valor) use (&$linhas): void {
            $linhas[] = ['grupo' => $grupo, 'indicador' => $indicador, 'valor' => $valor];
        };
        $add('Carteira', 'Total de contratos', (string) $c['total']);
        $add('Carteira', 'Contratos em curso (ativos + em atraso)', (string) $c['ativos']);
        $add('Carteira', 'Contratos liquidados', (string) $c['liquidados']);
        $add('Carteira', 'Saldo devedor da carteira ativa', $m($c['saldo']));
        $add('Carteira', 'Capital emprestado (desembolsado)', $m($c['capital']));
        $add('Carteira', 'Juros contratados', $m($c['juros']));
        $add('Carteira', 'Taxa de inadimplência (em atraso ÷ em curso)', number_format((float) $inadimplencia, 2, ',', '.') . ' %');
        $add('Recebimentos no período', 'Número de pagamentos', $pagamentos['Total de pagamentos']);
        $add('Recebimentos no período', 'Total recebido', $pagamentos['Total recebido (confirmados)']);
        $add('Caixa no período', 'Entradas', $m($somas['entradas']));
        $add('Caixa no período', 'Saídas', $m($somas['saidas']));
        $add('Caixa no período', 'Saldo do período', $m(Money::decimal(Money::cents($somas['entradas']) - Money::cents($somas['saidas']))));

        return [
            'colunas' => [$this->col('grupo', 'Grupo'), $this->col('indicador', 'Indicador'), $this->col('valor', 'Valor')],
            'linhas'  => $linhas,
            'totais'  => [],
        ];
    }

    /**
     * @param array<string, mixed> $f @param list<string> $where @param list<mixed> $params
     * @return array{0: list<string>, 1: list<mixed>}
     */
    private function periodo(array $f, string $coluna, array $where, array $params): array
    {
        if (!empty($f['data_inicio'])) {
            $where[] = "{$coluna} >= ?";
            $params[] = $f['data_inicio'] . ' 00:00:00';
        }
        if (!empty($f['data_fim'])) {
            $where[] = "{$coluna} <= ?";
            $params[] = $f['data_fim'] . ' 23:59:59';
        }

        return [$where, $params];
    }

    /** @return array{chave: string, rotulo: string, tipo: string} */
    private function col(string $chave, string $rotulo, string $tipo = 'texto'): array
    {
        return ['chave' => $chave, 'rotulo' => $rotulo, 'tipo' => $tipo];
    }
}
