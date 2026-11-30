<?php

declare(strict_types=1);

namespace App\Modules\Pagamentos\Services;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;
use App\Modules\Caixa\Services\CaixaService;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Modules\Emprestimos\Repositories\EmprestimoRepository;
use App\Modules\Emprestimos\Repositories\ParcelaRepository;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Pagamentos\Repositories\PagamentoRepository;
use App\Support\Money;
use App\Support\Sequencias;
use DateTimeImmutable;

/**
 * Registo de pagamentos (parciais ou totais) e estornos.
 * O valor é aplicado às parcelas em aberto da mais antiga para a mais recente; o excedente
 * adianta as parcelas seguintes (amortização antecipada). Tudo numa transação com bloqueio
 * de linhas: dois operadores a pagar o mesmo contrato em simultâneo nunca se sobrepõem.
 */
final class PagamentoService
{
    public const METODOS = ['Dinheiro', 'M-Pesa', 'e-Mola', 'Transferência Bancária'];

    public function __construct(
        private readonly PagamentoRepository $pagamentos,
        private readonly EmprestimoRepository $emprestimos,
        private readonly ParcelaRepository $parcelas,
        private readonly CaixaService $caixa,
        private readonly Configuracoes $configuracoes,
        private readonly Sequencias $sequencias,
        private readonly AtrasosService $atrasos,
        private readonly Auditoria $auditoria,
        private readonly Database $db,
    ) {
    }

    /**
     * @param array<string, mixed> $input @param array<string, mixed> $utilizador
     * @return array{id: int, numero_recibo: int, aplicado: string, saldo: string, estado: string}
     */
    public function registar(int $numeroContrato, array $input, array $utilizador): array
    {
        $dados = Validator::validate($input, [
            'valor_pago'      => 'required|numerico|positivo',
            'multa'           => 'numerico|minimo:0',
            'metodo'          => 'required|in:' . implode(',', self::METODOS),
            'data_pagamento'  => 'data',
            'observacoes'     => 'max:500',
        ], ['valor_pago' => 'Valor pago', 'multa' => 'Multa', 'metodo' => 'Método', 'data_pagamento' => 'Data do pagamento', 'observacoes' => 'Observações']);

        $data = $dados['data_pagamento'] ?? date('Y-m-d');
        if ($data > date('Y-m-d')) {
            throw new BusinessException('A data do pagamento não pode ser futura.');
        }

        $resultado = $this->db->transaction(function () use ($numeroContrato, $dados, $data, $utilizador): array {
            $emprestimo = $this->emprestimos->bloquearPorNumero($numeroContrato) ?? throw new HttpException(404, 'Empréstimo não encontrado.');
            if (!in_array($emprestimo['estado'], ['Ativo', 'Em atraso'], true)) {
                throw new BusinessException('Só é possível registar pagamentos em empréstimos Ativos ou Em atraso.', 'ESTADO_INVALIDO');
            }

            $abertas = $this->parcelas->abertasBloqueadas((int) $emprestimo['id']);
            $emAberto = 0;
            foreach ($abertas as $p) {
                $emAberto += Money::cents($p['total']) - Money::cents($p['valor_pago']);
            }
            $valor = Money::cents($dados['valor_pago']);
            if ($emAberto <= 0) {
                throw new BusinessException('Este contrato não tem parcelas em aberto com valor por pagar.', 'SEM_PARCELAS_EM_ABERTO');
            }
            if ($valor > $emAberto) {
                throw new BusinessException('O valor excede o total em aberto deste contrato (' . Money::format($emAberto / 100, $this->moeda()) . ').', 'VALOR_EXCEDE_SALDO');
            }

            $hoje = date('Y-m-d');
            $restante = $valor;
            $aplicacoes = [];
            $aindaAtrasada = false;

            foreach ($abertas as $p) {
                $total = Money::cents($p['total']);
                $pago = Money::cents($p['valor_pago']);
                $aplicar = min($restante, $total - $pago);
                $novoPago = $pago + $aplicar;
                $quitada = $novoPago >= $total;

                if ($aplicar > 0) {
                    $estado = $quitada ? 'Paga' : ($p['vencimento'] < $hoje ? 'Atrasada' : 'Parcial');
                    $this->parcelas->atualizarPagamento((int) $p['id'], Money::decimal($novoPago), $estado);
                    $aplicacoes[] = ['parcela_id' => (int) $p['id'], 'aplicado' => Money::decimal($aplicar)];
                    $restante -= $aplicar;
                }
                if (!$quitada && $p['vencimento'] < $hoje) {
                    $aindaAtrasada = true;
                }
            }

            $novoSaldo = max(0, Money::cents($emprestimo['saldo_devedor']) - $valor);
            $novoEstado = (string) $emprestimo['estado'];
            if ($novoSaldo === 0 && $valor === $emAberto) {
                $novoEstado = 'Liquidado';
            } elseif ($novoEstado === 'Em atraso' && !$aindaAtrasada) {
                $novoEstado = 'Ativo';
            }
            $this->emprestimos->atualizar((int) $emprestimo['id'], ['saldo_devedor' => Money::decimal($novoSaldo), 'estado' => $novoEstado]);

            $multa = Money::cents($dados['multa']);
            $recibo = $this->sequencias->proximo('recibos', (int) $this->configuracoes->get('numero_inicial_recibos', 1));
            $id = $this->pagamentos->inserir([
                'numero_recibo'  => $recibo,
                'emprestimo_id'  => $emprestimo['id'],
                'valor_pago'     => Money::decimal($valor),
                'multa'          => Money::decimal($multa),
                'metodo'         => $dados['metodo'],
                'data_pagamento' => $data . ' ' . date('H:i:s'),
                'observacoes'    => $dados['observacoes'],
                'operador'       => $utilizador['nome'],
                'estado'         => 'Confirmado',
            ]);
            $this->pagamentos->inserirParcelas($id, $aplicacoes);

            $this->caixa->registar('Entrada', 'Pagamento de Prestação', $valor + $multa, 'Recibo #' . $recibo . ' — Contrato ' . $numeroContrato, (string) $numeroContrato, $utilizador);
            $this->auditoria->registar($utilizador, 'registou_pagamento', 'pagamentos', $id, [
                'contrato' => $numeroContrato, 'valor' => Money::decimal($valor), 'multa' => Money::decimal($multa), 'recibo' => $recibo,
            ]);

            return ['id' => $id, 'numero_recibo' => $recibo, 'aplicado' => Money::decimal($valor), 'saldo' => Money::decimal($novoSaldo), 'estado' => $novoEstado];
        });
        $this->atrasos->forcar();

        return $resultado;
    }

    /**
     * Estorno (só Administrador, garantido na rota): repõe as parcelas exatamente como estavam,
     * devolve o valor ao saldo devedor e lança a saída de caixa pelo total (aplicado + multa).
     *
     * @param array<string, mixed> $utilizador
     */
    public function estornar(int $pagamentoId, array $utilizador): void
    {
        if (($utilizador['perfil'] ?? '') !== 'Administrador') {
            throw new HttpException(403, 'Apenas um Administrador pode estornar pagamentos.');
        }

        $this->db->transaction(function () use ($pagamentoId, $utilizador): void {
            $pagamento = $this->pagamentos->bloquear($pagamentoId) ?? throw new HttpException(404, 'Pagamento não encontrado.');
            if ($pagamento['estado'] === 'Estornado') {
                throw new BusinessException('Este pagamento já foi estornado.', 'JA_ESTORNADO');
            }

            $emprestimo = $this->emprestimos->bloquearPorNumero((int) $this->db->value('SELECT numero_contrato FROM emprestimos WHERE id = ?', [$pagamento['emprestimo_id']]));
            $aplicado = Money::cents($pagamento['valor_pago']);
            $hoje = date('Y-m-d');

            foreach ($this->pagamentos->parcelasDoPagamento($pagamentoId) as $item) {
                $parcela = $this->parcelas->bloquear((int) $item['parcela_id']);
                if ($parcela === null || $parcela['estado'] === 'Substituída') {
                    continue; // a dívida já migrou para um contrato renegociado
                }
                $total = Money::cents($parcela['total']);
                $novoPago = max(0, Money::cents($parcela['valor_pago']) - Money::cents($item['aplicado']));
                $estado = match (true) {
                    $novoPago >= $total => 'Paga',
                    $parcela['vencimento'] < $hoje => 'Atrasada',
                    $novoPago > 0 => 'Parcial',
                    default => 'Pendente',
                };
                $this->parcelas->atualizarPagamento((int) $parcela['id'], Money::decimal($novoPago), $estado);
            }

            // Num contrato já renegociado o saldo foi deliberadamente zerado: não se ressuscita dívida fantasma.
            if ($emprestimo !== null && $emprestimo['estado'] !== 'Renegociado') {
                $campos = ['saldo_devedor' => Money::decimal(min(Money::cents($emprestimo['valor_total']), Money::cents($emprestimo['saldo_devedor']) + $aplicado))];
                if ($emprestimo['estado'] === 'Liquidado') {
                    $campos['estado'] = 'Ativo';
                }
                $this->emprestimos->atualizar((int) $emprestimo['id'], $campos);
            }

            $this->pagamentos->marcarEstornado($pagamentoId, (string) $utilizador['nome']);
            $total = $aplicado + Money::cents($pagamento['multa']);
            $this->caixa->registar('Saída', 'Estorno de Pagamento', $total, 'Estorno do recibo #' . $pagamento['numero_recibo'], $emprestimo !== null ? (string) $emprestimo['numero_contrato'] : null, $utilizador);
            $this->auditoria->registar($utilizador, 'estornou_pagamento', 'pagamentos', $pagamentoId, ['recibo' => $pagamento['numero_recibo'], 'valor' => Money::decimal($total)]);
        });
        $this->atrasos->sincronizar();
    }

    /**
     * Multa sugerida (a decisão final é do operador): percentual sobre o valor em atraso,
     * ou valor fixo por dia de atraso de cada parcela vencida — conforme as Configurações.
     *
     * @param array<string, mixed> $emprestimo
     */
    public function multaSugerida(array $emprestimo): string
    {
        $hoje = new DateTimeImmutable('today');
        $tipo = (string) $this->configuracoes->get('tipo_multa', 'percentual');
        $percentagem = (float) $this->configuracoes->get('multa_padrao', 0);
        $fixa = Money::cents($this->configuracoes->get('valor_fixo_multa_diaria', 0));

        $multa = 0;
        foreach ($this->parcelas->abertas((int) $emprestimo['id']) as $p) {
            $vencimento = new DateTimeImmutable($p['vencimento']);
            if ($vencimento >= $hoje) {
                continue;
            }
            $emFalta = Money::cents($p['total']) - Money::cents($p['valor_pago']);
            $dias = (int) $vencimento->diff($hoje)->days;
            $multa += $tipo === 'fixo_diario' ? $fixa * $dias : (int) round($emFalta * $percentagem / 100);
        }

        return Money::decimal($multa);
    }

    private function moeda(): string
    {
        return (string) $this->configuracoes->get('moeda', 'MZN');
    }
}
