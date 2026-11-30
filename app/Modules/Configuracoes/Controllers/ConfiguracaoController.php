<?php

declare(strict_types=1);

namespace App\Modules\Configuracoes\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Configuracoes\Services\ConfiguracaoService;
use App\Modules\Notificacoes\Services\NotificacaoService;

final class ConfiguracaoController extends Controller
{
    public function __construct(
        private readonly ConfiguracaoService $servico,
        private readonly NotificacaoService $notificacoes,
    ) {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        return $this->render('configuracoes::index', [
            'titulo' => 'Configurações',
            'menu'   => 'configuracoes',
            'canais' => $this->notificacoes->canaisDisponiveis(),
        ]);
    }

    /** @param array<string, string> $params */
    public function empresa(Request $request, array $params): Response
    {
        $this->servico->guardarEmpresa($request->all(), $request->file('logotipo'), (bool) $request->input('remover_logotipo'), $this->user());
        $this->flash('sucesso', 'Dados da empresa atualizados.');

        return $this->redirect('/configuracoes#empresa');
    }

    /** @param array<string, string> $params */
    public function financeiro(Request $request, array $params): Response
    {
        $this->servico->guardarFinanceiro($request->all(), $this->user());
        $this->flash('sucesso', 'Parâmetros financeiros atualizados.');

        return $this->redirect('/configuracoes#financeiro');
    }

    /** @param array<string, string> $params */
    public function numeracao(Request $request, array $params): Response
    {
        $this->servico->guardarNumeracao($request->all(), $this->user());
        $this->flash('sucesso', 'Numeração atualizada.');

        return $this->redirect('/configuracoes#numeracao');
    }

    /** @param array<string, string> $params */
    public function notificacoes(Request $request, array $params): Response
    {
        $this->servico->guardarNotificacoes($request->all(), $this->user(), $this->notificacoes->canaisDisponiveis());
        $this->flash('sucesso', 'Configuração de notificações atualizada.');

        return $this->redirect('/configuracoes#notificacoes');
    }

    /** @param array<string, string> $params */
    public function testarNotificacoes(Request $request, array $params): Response
    {
        $r = $this->notificacoes->processarDiarias();
        if (!$r['ativo']) {
            $this->flash('aviso', $r['motivo']);
        } else {
            $this->flash('sucesso', sprintf(
                'Processamento concluído: %d lembrete(s) de vencimento, %d aviso(s) de atraso, %d falha(s).',
                $r['enviadas_vencimento'], $r['enviadas_atraso'], $r['falhas'],
            ));
        }

        return $this->redirect('/configuracoes#notificacoes');
    }
}
