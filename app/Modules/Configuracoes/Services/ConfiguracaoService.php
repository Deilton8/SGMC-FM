<?php

declare(strict_types=1);

namespace App\Modules\Configuracoes\Services;

use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;
use App\Support\Sequencias;

/** Regras de validação e gravação por secção das Configurações. */
final class ConfiguracaoService
{
    public function __construct(
        private readonly Configuracoes $configuracoes,
        private readonly LogotipoService $logotipo,
        private readonly Sequencias $sequencias,
        private readonly Auditoria $auditoria,
    ) {
    }

    /** @param array<string, mixed> $input @param array<string, mixed>|null $ficheiro @param array<string, mixed> $utilizador */
    public function guardarEmpresa(array $input, ?array $ficheiro, bool $removerLogotipo, array $utilizador): void
    {
        $dados = Validator::validate($input, [
            'nome_empresa'     => 'required|max:120',
            'telefone_empresa' => 'max:60',
            'email_empresa'    => 'email|max:150',
            'endereco_empresa' => 'max:200',
        ], [
            'nome_empresa' => 'Nome da empresa', 'telefone_empresa' => 'Telefone',
            'email_empresa' => 'E-mail', 'endereco_empresa' => 'Endereço',
        ]);

        $logotipoAtual = (string) $this->configuracoes->get('logotipo', '');
        if ($ficheiro !== null) {
            $dados['logotipo'] = $this->logotipo->guardar($ficheiro, $logotipoAtual);
        } elseif ($removerLogotipo) {
            $this->logotipo->remover($logotipoAtual);
            $dados['logotipo'] = '';
        }

        $this->configuracoes->gravar(array_map(static fn ($v) => $v ?? '', $dados));
        $this->auditoria->registar($utilizador, 'atualizou', 'configuracoes', 'empresa');
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador */
    public function guardarFinanceiro(array $input, array $utilizador): void
    {
        $dados = Validator::validate($input, [
            'taxa_juros_padrao'       => 'required|numerico|minimo:0|maximo:100',
            'multa_padrao'            => 'required|numerico|minimo:0|maximo:100',
            'tipo_multa'              => 'required|in:percentual,fixo_diario',
            'valor_fixo_multa_diaria' => 'required|numerico|minimo:0',
            'moeda'                   => 'required|in:MZN',
        ], [
            'taxa_juros_padrao' => 'Taxa de juros padrão', 'multa_padrao' => 'Multa padrão (%)',
            'tipo_multa' => 'Tipo de multa', 'valor_fixo_multa_diaria' => 'Multa fixa diária', 'moeda' => 'Moeda',
        ]);

        $this->configuracoes->gravar($dados);
        $this->auditoria->registar($utilizador, 'atualizou', 'configuracoes', 'financeiro', $dados);
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador */
    public function guardarNumeracao(array $input, array $utilizador): void
    {
        $dados = Validator::validate($input, [
            'numero_inicial_contratos' => 'required|inteiro|minimo:1',
            'numero_inicial_recibos'   => 'required|inteiro|minimo:1',
        ], ['numero_inicial_contratos' => 'Número inicial dos contratos', 'numero_inicial_recibos' => 'Número inicial dos recibos']);

        $this->configuracoes->gravar($dados);
        // A numeração nunca recua: só avança se o novo início for superior ao último número usado.
        $this->sequencias->garantirMinimo('contratos', (int) $dados['numero_inicial_contratos'] - 1);
        $this->sequencias->garantirMinimo('recibos', (int) $dados['numero_inicial_recibos'] - 1);
        $this->auditoria->registar($utilizador, 'atualizou', 'configuracoes', 'numeracao', $dados);
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador @param list<string> $canaisDisponiveis */
    public function guardarNotificacoes(array $input, array $utilizador, array $canaisDisponiveis): void
    {
        $dados = Validator::validate($input, [
            'notificacoes_dias_antes'      => 'required|inteiro|minimo:0|maximo:30',
            'notificacoes_canal'           => 'required|in:' . implode(',', $canaisDisponiveis),
            'notificacoes_mensagem_antes'  => 'required|max:600',
            'notificacoes_mensagem_atraso' => 'required|max:600',
        ], [
            'notificacoes_dias_antes' => 'Dias de antecedência', 'notificacoes_canal' => 'Canal',
            'notificacoes_mensagem_antes' => 'Mensagem de lembrete', 'notificacoes_mensagem_atraso' => 'Mensagem de atraso',
        ]);
        $dados['notificacoes_ativas'] = !empty($input['notificacoes_ativas']) ? '1' : '0';

        $this->configuracoes->gravar($dados);
        $this->auditoria->registar($utilizador, 'atualizou', 'configuracoes', 'notificacoes');
    }
}
