<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services;

use App\Core\Database;
use App\Modules\Emprestimos\Services\AtrasosService;

/** Rotina diária (cron): atrasos, notificações e limpeza de dados temporários. */
final class TarefaDiariaService
{
    public function __construct(
        private readonly AtrasosService $atrasos,
        private readonly NotificacaoService $notificacoes,
        private readonly Database $db,
    ) {
    }

    /** @return array<string, mixed> */
    public function executar(): array
    {
        $resultado = ['atrasos' => $this->atrasos->sincronizar(), 'notificacoes' => $this->notificacoes->processarDiarias()];

        $this->db->execute('DELETE FROM login_tentativas WHERE criado_em < ?', [date('Y-m-d H:i:s', strtotime('-30 days'))]);
        foreach (glob(BASE_PATH . '/storage/logs/app-*.log') ?: [] as $ficheiro) {
            if (filemtime($ficheiro) < strtotime('-60 days')) {
                @unlink($ficheiro);
            }
        }
        foreach (glob(BASE_PATH . '/storage/sessions/sess_*') ?: [] as $sessao) {
            if (filemtime($sessao) < time() - 13 * 3600) { // além do limite absoluto de 12 h
                @unlink($sessao);
            }
        }
        foreach (glob(BASE_PATH . '/storage/cache/importacao-*.xlsx') ?: [] as $temporario) {
            if (filemtime($temporario) < time() - 86400) { // simulações de importação abandonadas
                @unlink($temporario);
            }
        }
        $resultado['limpeza'] = 'ok';

        return $resultado;
    }
}
