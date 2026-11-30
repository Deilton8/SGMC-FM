<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Notificacoes\Services\Canais\CanalInterface;
use App\Modules\Notificacoes\Services\Canais\EmailCanal;
use App\Support\Money;
use Throwable;

/**
 * Lembretes de vencimento (N dias antes) e avisos de atraso. Cada tipo é enviado NO MÁXIMO
 * uma vez por parcela e todas as tentativas (sucesso ou falha) ficam registadas em "notificacoes".
 * Só é chamado pelo cron diário ou pelo botão "Testar agora" — nunca em pedidos normais.
 */
final class NotificacaoService
{
    /** Canais disponíveis. Acrescente aqui novos canais (SMS, WhatsApp API...). */
    private const CANAIS = [EmailCanal::class];

    public function __construct(
        private readonly Database $db,
        private readonly Configuracoes $configuracoes,
        private readonly AtrasosService $atrasos,
        private readonly Logger $logger,
        private readonly EmailCanal $email,
    ) {
    }

    /** @return list<string> */
    public function canaisDisponiveis(): array
    {
        return array_map(fn (CanalInterface $c): string => $c->nome(), $this->canais());
    }

    /** @return array<string, string> nome => rótulo */
    public function rotulosCanais(): array
    {
        $r = [];
        foreach ($this->canais() as $canal) {
            $r[$canal->nome()] = $canal->rotulo();
        }

        return $r;
    }

    /** @return array{ativo: bool, motivo?: string, enviadas_vencimento: int, enviadas_atraso: int, falhas: int} */
    public function processarDiarias(): array
    {
        if (!$this->configuracoes->bool('notificacoes_ativas')) {
            return ['ativo' => false, 'motivo' => 'As notificações estão desligadas em Configurações.', 'enviadas_vencimento' => 0, 'enviadas_atraso' => 0, 'falhas' => 0];
        }

        $this->atrasos->sincronizar();
        $canal = $this->canalPorNome((string) $this->configuracoes->get('notificacoes_canal', 'email'));
        $diasAntes = (int) $this->configuracoes->get('notificacoes_dias_antes', 2);
        $hoje = date('Y-m-d');
        $limite = date('Y-m-d', strtotime("+{$diasAntes} days"));

        $linhas = $this->db->select(
            "SELECT p.id AS parcela_id, p.numero, p.vencimento, p.total, p.valor_pago, p.estado,
                    e.id AS emprestimo_id, e.numero_contrato,
                    c.id AS cliente_id, c.nome_completo, c.email, c.telefone
               FROM parcelas p
               JOIN emprestimos e ON e.id = p.emprestimo_id
               JOIN clientes c ON c.id = e.cliente_id
              WHERE e.estado IN ('Ativo','Em atraso') AND p.estado IN ('Pendente','Parcial','Atrasada')
                AND ((p.notificado_vencimento_em IS NULL AND p.estado <> 'Atrasada' AND p.vencimento BETWEEN ? AND ?)
                  OR (p.notificado_atraso_em IS NULL AND p.estado = 'Atrasada'))
              ORDER BY p.vencimento",
            [$hoje, $limite],
        );

        $resumo = ['ativo' => true, 'enviadas_vencimento' => 0, 'enviadas_atraso' => 0, 'falhas' => 0];
        $empresa = (string) $this->configuracoes->get('nome_empresa', 'a nossa empresa');
        $moeda = (string) $this->configuracoes->get('moeda', 'MZN');

        foreach ($linhas as $l) {
            $atraso = $l['estado'] === 'Atrasada';
            $modelo = (string) $this->configuracoes->get($atraso ? 'notificacoes_mensagem_atraso' : 'notificacoes_mensagem_antes', '');
            $mensagem = $this->preencher($modelo, [
                'nomeCliente'    => $l['nome_completo'],
                'numeroContrato' => $l['numero_contrato'],
                'numeroParcela'  => $l['numero'],
                'valorParcela'   => Money::format(Money::cents($l['total']) / 100 - Money::cents($l['valor_pago']) / 100, $moeda),
                'dataVencimento' => date('d/m/Y', strtotime((string) $l['vencimento'])),
                'nomeEmpresa'    => $empresa,
            ]);

            $destino = $canal->destinatario($l);
            $erro = null;
            if ($destino === null) {
                // Regista a falta de contacto UMA vez por parcela/tipo (não repete todos os dias);
                // quando o contacto for preenchido, o próximo cron envia normalmente.
                $jaRegistado = (int) $this->db->value(
                    "SELECT COUNT(*) FROM notificacoes WHERE emprestimo_id = ? AND parcela_numero = ? AND tipo = ? AND destinatario = '(sem contacto)'",
                    [$l['emprestimo_id'], $l['numero'], $atraso ? 'Atraso' : 'Vencimento'],
                );
                if ($jaRegistado > 0) {
                    continue;
                }
                $erro = 'Cliente sem contacto cadastrado para o canal "' . $canal->nome() . '".';
            } else {
                try {
                    $canal->enviar($destino, $empresa . ' — Aviso de prestação', $mensagem);
                } catch (Throwable $e) {
                    $erro = mb_substr($e->getMessage(), 0, 255);
                    $this->logger->exception($e, 'Notificação contrato ' . $l['numero_contrato']);
                }
            }

            $this->db->insert('notificacoes', [
                'emprestimo_id' => $l['emprestimo_id'], 'cliente_id' => $l['cliente_id'], 'parcela_numero' => $l['numero'],
                'tipo' => $atraso ? 'Atraso' : 'Vencimento', 'canal' => $canal->nome(), 'destinatario' => $destino ?? '(sem contacto)',
                'mensagem' => $mensagem, 'enviado_em' => date('Y-m-d H:i:s'), 'sucesso' => $erro === null ? 1 : 0, 'erro' => $erro,
            ]);

            if ($erro === null) {
                $this->db->update('parcelas', [$atraso ? 'notificado_atraso_em' : 'notificado_vencimento_em' => date('Y-m-d H:i:s')], ['id' => $l['parcela_id']]);
                $resumo[$atraso ? 'enviadas_atraso' : 'enviadas_vencimento']++;
            } else {
                $resumo['falhas']++;
            }
        }

        return $resumo;
    }

    /** @return list<array<string, mixed>> */
    public function historico(int $emprestimoId, int $limite = 50): array
    {
        return $this->db->select('SELECT * FROM notificacoes WHERE emprestimo_id = ? ORDER BY enviado_em DESC, id DESC LIMIT ' . (int) $limite, [$emprestimoId]);
    }

    /** @return list<CanalInterface> */
    private function canais(): array
    {
        return array_map(fn (string $classe): CanalInterface => \App\Core\Container::instance()->get($classe), self::CANAIS);
    }

    private function canalPorNome(string $nome): CanalInterface
    {
        foreach ($this->canais() as $canal) {
            if ($canal->nome() === $nome) {
                return $canal;
            }
        }

        return $this->email;
    }

    /** @param array<string, scalar> $dados */
    private function preencher(string $modelo, array $dados): string
    {
        foreach ($dados as $chave => $valor) {
            $modelo = str_replace('{' . $chave . '}', (string) $valor, $modelo);
        }

        return $modelo;
    }
}
