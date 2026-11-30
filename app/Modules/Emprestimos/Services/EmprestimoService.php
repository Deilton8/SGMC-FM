<?php

declare(strict_types=1);

namespace App\Modules\Emprestimos\Services;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;
use App\Modules\Caixa\Services\CaixaService;
use App\Modules\Clientes\Repositories\ClienteRepository;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Modules\Emprestimos\Repositories\EmprestimoRepository;
use App\Modules\Emprestimos\Repositories\ParcelaRepository;
use App\Support\Money;
use App\Support\Sequencias;
use DateTimeImmutable;

/**
 * Ciclo de vida do empréstimo:
 *   Pendente -> Ativo -> Liquidado | Em atraso | Renegociado ;  Pendente -> Cancelado
 */
final class EmprestimoService
{
    private const ROTULOS = [
        'cliente_id' => 'Cliente', 'valor_solicitado' => 'Valor solicitado', 'valor_aprovado' => 'Valor aprovado',
        'taxa_juros' => 'Taxa de juros', 'prazo' => 'Prazo', 'unidade_prazo' => 'Unidade do prazo',
        'numero_parcelas' => 'Número de parcelas', 'data_desembolso' => 'Data de desembolso', 'observacoes' => 'Observações',
        'novo_capital' => 'Novo capital', 'motivo' => 'Motivo',
    ];

    private const REGRAS_CONDICOES = [
        'taxa_juros'      => 'required|numerico|minimo:0|maximo:100',
        'prazo'           => 'required|inteiro|minimo:1|maximo:3650',
        'unidade_prazo'   => 'required|in:dias,semanas,meses',
        'numero_parcelas' => 'inteiro|minimo:1|maximo:366',
    ];

    public function __construct(
        private readonly EmprestimoRepository $emprestimos,
        private readonly ParcelaRepository $parcelas,
        private readonly ClienteRepository $clientes,
        private readonly CalculadoraEmprestimo $calculadora,
        private readonly Configuracoes $configuracoes,
        private readonly Sequencias $sequencias,
        private readonly CaixaService $caixa,
        private readonly AtrasosService $atrasos,
        private readonly Auditoria $auditoria,
        private readonly Database $db,
    ) {
    }

    /** Simulação sem gravar nada (pré-visualização em tempo real). @param array<string, mixed> $input @return array<string, mixed> */
    public function simular(array $input): array
    {
        $input['valor_aprovado'] = ($input['valor_aprovado'] ?? '') !== '' ? $input['valor_aprovado'] : ($input['valor_solicitado'] ?? null);
        $dados = Validator::validate($input, [
            'valor_aprovado'  => 'required|numerico|positivo',
            'data_desembolso' => 'data',
        ] + self::REGRAS_CONDICOES, self::ROTULOS);

        return $this->calcular($dados);
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador @return int número do contrato */
    public function criar(array $input, array $utilizador): int
    {
        $dados = Validator::validate($input, [
            'cliente_id'       => 'required|inteiro',
            'valor_solicitado' => 'required|numerico|positivo',
            'valor_aprovado'   => 'numerico|positivo',
            'data_desembolso'  => 'data',
            'observacoes'      => 'max:2000',
        ] + self::REGRAS_CONDICOES, self::ROTULOS);

        $cliente = $this->clientes->buscar((int) $dados['cliente_id'])
            ?? throw new ValidationException(['cliente_id' => 'Selecione um cliente da lista.']);
        if ($cliente['estado'] === 'Bloqueado') {
            throw new BusinessException('Este cliente está bloqueado e não pode receber novos empréstimos.', 'CLIENTE_BLOQUEADO');
        }

        $dados['valor_aprovado'] ??= $dados['valor_solicitado'];
        $calculo = $this->calcular($dados);

        return $this->db->transaction(function () use ($dados, $calculo, $cliente, $utilizador): int {
            $numero = $this->sequencias->proximo('contratos', (int) $this->configuracoes->get('numero_inicial_contratos', 1));
            $id = $this->emprestimos->inserir($this->linhaEmprestimo($calculo) + [
                'numero_contrato'  => $numero,
                'cliente_id'       => $cliente['id'],
                'valor_solicitado' => Money::decimal(Money::cents($dados['valor_solicitado'])),
                'estado'           => 'Pendente',
                'data_desembolso'  => $dados['data_desembolso'] ?? date('Y-m-d'),
                'observacoes'      => $dados['observacoes'],
                'criado_por'       => $utilizador['nome'],
            ]);
            $this->parcelas->inserirVarias($id, $calculo['parcelas']);
            $this->auditoria->registar($utilizador, 'criou', 'emprestimos', $numero, ['valor' => $calculo['valor_aprovado'], 'cliente' => $cliente['codigo']]);

            return $numero;
        });
    }

    /**
     * Observações podem mudar sempre. Condições financeiras (valor, taxa, prazo, parcelas) substituem o plano:
     *  - livremente em contratos Pendentes;
     *  - em Ativo/Em atraso: só Administrador e só se ainda não houver pagamentos (senão: renegociar);
     *  - Cancelado/Liquidado/Renegociado: nunca.
     *
     * @param array<string, mixed> $input @param array<string, mixed> $utilizador
     */
    public function atualizar(int $numero, array $input, array $utilizador): void
    {
        $dados = Validator::validate($input, [
            'valor_aprovado'  => 'required|numerico|positivo',
            'data_desembolso' => 'data',
            'observacoes'     => 'max:2000',
        ] + self::REGRAS_CONDICOES, self::ROTULOS);

        $this->db->transaction(function () use ($numero, $dados, $utilizador): void {
            $atual = $this->emprestimos->bloquearPorNumero($numero) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
            $estado = (string) $atual['estado'];

            $mudouFinanceiro = Money::cents($dados['valor_aprovado']) !== Money::cents($atual['valor_aprovado'])
                || (float) $dados['taxa_juros'] !== (float) $atual['taxa_juros']
                || (int) $dados['prazo'] !== (int) $atual['prazo']
                || $dados['unidade_prazo'] !== $atual['unidade_prazo']
                || (int) ($dados['numero_parcelas'] ?? $dados['prazo']) !== (int) $atual['numero_parcelas']
                || ($estado === 'Pendente' && ($dados['data_desembolso'] ?? $atual['data_desembolso']) !== $atual['data_desembolso']);

            $campos = ['observacoes' => $dados['observacoes']];

            if ($mudouFinanceiro) {
                if (in_array($estado, ['Cancelado', 'Liquidado', 'Renegociado'], true)) {
                    throw new BusinessException('Não é possível alterar valores financeiros de um empréstimo ' . mb_strtolower($estado) . '.', 'ESTADO_INVALIDO');
                }
                if ($estado !== 'Pendente') {
                    if (($utilizador['perfil'] ?? '') !== 'Administrador') {
                        throw new HttpException(403, 'Só um Administrador pode alterar as condições de um contrato já ativo.');
                    }
                    if ($this->parcelas->temPagamento((int) $atual['id'])) {
                        throw new BusinessException('Este contrato já tem pagamentos registados. Use "Renegociar" para reestruturar o saldo preservando o que já foi pago.', 'JA_TEM_PAGAMENTO');
                    }
                }

                $dados['data_desembolso'] = $estado === 'Pendente' ? ($dados['data_desembolso'] ?? $atual['data_desembolso']) : $atual['data_desembolso'];
                $calculo = $this->calcular($dados);
                $campos += $this->linhaEmprestimo($calculo) + ['data_desembolso' => $dados['data_desembolso']];

                $this->parcelas->apagarDoEmprestimo((int) $atual['id']);
                $this->parcelas->inserirVarias((int) $atual['id'], $calculo['parcelas']);
            }

            $this->emprestimos->atualizar((int) $atual['id'], $campos);
            $this->auditoria->registar($utilizador, 'atualizou', 'emprestimos', $numero, ['financeiro' => $mudouFinanceiro]);
        });
        $this->atrasos->forcar();
    }

    /** Pendente -> Ativo. O desembolso é imediato e gera a saída de caixa correspondente. @param array<string, mixed> $utilizador */
    public function aprovar(int $numero, array $utilizador): void
    {
        $this->db->transaction(function () use ($numero, $utilizador): void {
            $e = $this->emprestimos->bloquearPorNumero($numero) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
            if ($e['estado'] !== 'Pendente') {
                throw new BusinessException('Apenas empréstimos Pendentes podem ser aprovados.', 'ESTADO_INVALIDO');
            }

            $this->emprestimos->atualizar((int) $e['id'], ['estado' => 'Ativo']);
            $this->caixa->registar('Saída', 'Desembolso de Empréstimo', Money::cents($e['valor_aprovado']), 'Desembolso do contrato ' . $numero, (string) $numero, $utilizador);
            $this->auditoria->registar($utilizador, 'aprovou', 'emprestimos', $numero, ['valor' => $e['valor_aprovado']]);
        });
        $this->atrasos->forcar();
    }

    /** @param array<string, mixed> $utilizador */
    public function cancelar(int $numero, array $utilizador): void
    {
        $this->db->transaction(function () use ($numero, $utilizador): void {
            $e = $this->emprestimos->bloquearPorNumero($numero) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
            if ($e['estado'] !== 'Pendente') {
                throw new BusinessException('Apenas empréstimos Pendentes podem ser cancelados. Os ativos devem ser liquidados ou renegociados.', 'ESTADO_INVALIDO');
            }
            $this->emprestimos->atualizar((int) $e['id'], ['estado' => 'Cancelado']);
            $this->auditoria->registar($utilizador, 'cancelou', 'emprestimos', $numero);
        });
    }

    /** Só contratos Pendentes ou Cancelados (sem movimento financeiro) podem ser apagados. @param array<string, mixed> $utilizador */
    public function excluir(int $numero, array $utilizador): void
    {
        $this->db->transaction(function () use ($numero, $utilizador): void {
            $e = $this->emprestimos->bloquearPorNumero($numero) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
            if (!in_array($e['estado'], ['Pendente', 'Cancelado'], true)) {
                throw new BusinessException('Só é possível excluir contratos Pendentes ou Cancelados. Contratos com movimento financeiro são preservados.', 'ESTADO_INVALIDO');
            }
            $this->emprestimos->excluir((int) $e['id']);
            $this->auditoria->registar($utilizador, 'excluiu', 'emprestimos', $numero);
        });
    }

    /**
     * Reestrutura um contrato Ativo/Em atraso: cria um NOVO contrato (já Ativo, sem novo desembolso
     * nem movimento de caixa), fecha o original como "Renegociado" (saldo zerado, parcelas em aberto
     * "Substituídas") e liga os dois. O capital sugerido é o saldo devedor atual.
     *
     * @param array<string, mixed> $input @param array<string, mixed> $utilizador @return int número do novo contrato
     */
    public function renegociar(int $numero, array $input, array $utilizador): int
    {
        if (($utilizador['perfil'] ?? '') !== 'Administrador') {
            throw new HttpException(403, 'Apenas um Administrador pode renegociar contratos.');
        }
        $dados = Validator::validate($input, [
            'novo_capital' => 'numerico|positivo',
            'motivo'       => 'max:300',
        ] + self::REGRAS_CONDICOES, self::ROTULOS);

        $novoNumero = $this->db->transaction(function () use ($numero, $dados, $utilizador): int {
            $original = $this->emprestimos->bloquearPorNumero($numero) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
            if (!in_array($original['estado'], ['Ativo', 'Em atraso'], true)) {
                throw new BusinessException('Só é possível renegociar empréstimos Ativos ou Em atraso.', 'ESTADO_INVALIDO');
            }

            $capital = $dados['novo_capital'] ?? $original['saldo_devedor'];
            if (Money::cents($capital) <= 0) {
                throw new BusinessException('O saldo devedor deste contrato já é zero; não há nada a renegociar.');
            }
            $calculo = $this->calcular(['valor_aprovado' => $capital, 'data_desembolso' => date('Y-m-d')] + $dados);

            $novoNumero = $this->sequencias->proximo('contratos', (int) $this->configuracoes->get('numero_inicial_contratos', 1));
            $novoId = $this->emprestimos->inserir($this->linhaEmprestimo($calculo) + [
                'numero_contrato'   => $novoNumero,
                'cliente_id'        => $original['cliente_id'],
                'valor_solicitado'  => $calculo['valor_aprovado'],
                'estado'            => 'Ativo',
                'data_desembolso'   => date('Y-m-d'),
                'observacoes'       => 'Renegociação do contrato ' . $numero . ($dados['motivo'] ? ' — ' . $dados['motivo'] : ''),
                'contrato_original' => $numero,
                'criado_por'        => $utilizador['nome'],
            ]);
            $this->parcelas->inserirVarias($novoId, $calculo['parcelas']);

            $this->parcelas->marcarAbertasComoSubstituidas((int) $original['id']);
            $this->emprestimos->atualizar((int) $original['id'], [
                'estado' => 'Renegociado', 'saldo_devedor' => '0.00', 'contrato_renegociado_para' => $novoNumero,
            ]);
            $this->auditoria->registar($utilizador, 'renegociou', 'emprestimos', $numero, ['novo_contrato' => $novoNumero, 'capital' => $calculo['valor_aprovado']]);

            return $novoNumero;
        });
        $this->atrasos->forcar();

        return $novoNumero;
    }

    /** @return array<string, mixed> empréstimo + parcelas + ligações de renegociação */
    public function detalhe(int $numero): array
    {
        $this->atrasos->sincronizarSeNecessario();
        $emprestimo = $this->emprestimos->buscarPorNumero($numero) ?? throw new HttpException(404, 'Empréstimo não encontrado.');

        return [
            'emprestimo' => $emprestimo,
            'parcelas'   => $this->parcelas->doEmprestimo((int) $emprestimo['id']),
            'original'   => $emprestimo['contrato_original'] ? $this->emprestimos->buscarSimples((int) $emprestimo['contrato_original']) : null,
            'novo'       => $emprestimo['contrato_renegociado_para'] ? $this->emprestimos->buscarSimples((int) $emprestimo['contrato_renegociado_para']) : null,
        ];
    }

    /** @param array<string, mixed> $dados @return array<string, mixed> */
    private function calcular(array $dados): array
    {
        $parcelas = isset($dados['numero_parcelas']) && $dados['numero_parcelas'] !== null ? (int) $dados['numero_parcelas'] : null;
        if ($parcelas === null && (int) $dados['prazo'] > 366) {
            throw new ValidationException(['numero_parcelas' => 'Indique o número de parcelas (o prazo é demasiado longo para uma parcela por unidade).']);
        }
        $base = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($dados['data_desembolso'] ?? date('Y-m-d'))) ?: new DateTimeImmutable('today');

        return $this->calculadora->calcular($dados['valor_aprovado'], $dados['taxa_juros'], (int) $dados['prazo'], (string) $dados['unidade_prazo'], $parcelas, $base);
    }

    /** Colunas de condições financeiras comuns a criar/atualizar/renegociar. @param array<string, mixed> $c @return array<string, mixed> */
    private function linhaEmprestimo(array $c): array
    {
        return [
            'valor_aprovado'  => $c['valor_aprovado'],
            'taxa_juros'      => $c['taxa_juros'],
            'prazo'           => $c['prazo'],
            'unidade_prazo'   => $c['unidade_prazo'],
            'numero_parcelas' => $c['numero_parcelas'],
            'juro_total'      => $c['juro_total'],
            'valor_total'     => $c['valor_total'],
            'valor_prestacao' => $c['valor_prestacao'],
            'saldo_devedor'   => $c['valor_total'],
        ];
    }
}
