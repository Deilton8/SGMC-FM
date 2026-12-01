<?php

declare(strict_types=1);

namespace App\Modules\Importacao\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\Config;
use App\Core\Database;
use App\Modules\Auditoria\Services\Auditoria;
use App\Modules\Clientes\Services\ClienteService;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Modules\Configuracoes\Services\LogotipoService;
use App\Modules\Emprestimos\Services\AtrasosService;
use App\Modules\Emprestimos\Services\CalculadoraEmprestimo;
use App\Modules\Pagamentos\Services\PagamentoService;
use App\Support\Money;
use App\Support\Sequencias;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Importa a exportação (.xlsx) do sistema antigo (Google Sheets + Apps Script).
 *
 * Princípios:
 *  - SIMULAÇÃO primeiro: tudo corre numa transação que é revertida no fim (nada fica gravado);
 *  - só importa para um sistema VAZIO (nunca mistura nem sobrescreve dados);
 *  - fiel aos dados: não inventa movimentos de caixa nem "corrige" valores — avisa o que está inconsistente;
 *  - tolerante com as manias do Google Sheets: datas como número de série ou texto ISO em UTC, IDs de parcelas
 *    transformados em datas ("1-1" => 1 de janeiro), números como "46295.0", planos de parcelas duplicados.
 */
final class ImportacaoService
{
    /** Colunas indispensáveis por folha. */
    private const OBRIGATORIAS = [
        'Clientes'    => ['codigo', 'nomeCompleto'],
        'Emprestimos' => ['numeroContrato', 'clienteCodigo', 'valorAprovado', 'taxaJuros', 'prazo', 'unidadePrazo', 'numeroParcelas', 'juroTotal', 'valorTotal', 'saldoDevedor', 'estado'],
        'Parcelas'    => ['numeroContrato', 'numero', 'vencimento', 'total', 'estado'],
    ];

    private const CONFIGURACOES = [
        'nomeEmpresa' => 'nome_empresa', 'telefoneEmpresa' => 'telefone_empresa', 'emailEmpresa' => 'email_empresa',
        'enderecoEmpresa' => 'endereco_empresa', 'moeda' => 'moeda', 'taxaJurosPadrao' => 'taxa_juros_padrao',
        'multaPadrao' => 'multa_padrao', 'tipoMulta' => 'tipo_multa', 'valorFixoMultaDiaria' => 'valor_fixo_multa_diaria',
        'numeroInicialContratos' => 'numero_inicial_contratos', 'numeroInicialRecibos' => 'numero_inicial_recibos',
        'notificacoesAtivas' => 'notificacoes_ativas', 'notificacoesDiasAntesVencimento' => 'notificacoes_dias_antes',
        'notificacoesCanal' => 'notificacoes_canal', 'notificacoesMensagemAntes' => 'notificacoes_mensagem_antes',
        'notificacoesMensagemAtraso' => 'notificacoes_mensagem_atraso',
    ];

    private const ESTADOS_EMPRESTIMO = ['Pendente', 'Ativo', 'Liquidado', 'Em atraso', 'Cancelado', 'Renegociado'];
    private const ESTADOS_PARCELA = ['Pendente', 'Parcial', 'Paga', 'Atrasada', 'Substituída'];

    /** @var list<string> */
    private array $avisos = [];

    public function __construct(
        private readonly XlsxReader $leitor,
        private readonly Database $db,
        private readonly Sequencias $sequencias,
        private readonly Configuracoes $configuracoes,
        private readonly LogotipoService $logotipo,
        private readonly AtrasosService $atrasos,
        private readonly CalculadoraEmprestimo $calculadora,
        private readonly Auditoria $auditoria,
    ) {
    }

    /**
     * @param array<string, mixed> $utilizador quem executa (para a auditoria)
     * @return array{simulacao: bool, resumo: array<string, int|string>, avisos: list<string>, conciliacao: list<array{ok: bool, texto: string}>, utilizadores: list<array{utilizador: string, senha: string, perfil: string}>, logotipo: string}
     * @throws BusinessException estrutura inválida ou sistema não vazio
     */
    public function importar(string $arquivo, bool $simular, bool $comUtilizadores, array $utilizador): array
    {
        $dados = $this->leitor->ler($arquivo);
        $this->validarEstrutura($dados);
        $this->exigirSistemaVazio();
        $this->avisos = [];

        try {
            return $this->db->transaction(function () use ($dados, $simular, $comUtilizadores, $utilizador): array {
                $relatorio = $this->executar($dados, $simular, $comUtilizadores);
                if ($simular) {
                    throw new SimulacaoConcluida($relatorio);
                }
                $this->auditoria->registar($utilizador, 'importou', 'importacao', null, $relatorio['resumo']);

                return $relatorio;
            });
        } catch (SimulacaoConcluida $s) {
            return $s->relatorio;
        }
    }

    /** @param array<string, list<array<string, string|null>>> $dados */
    private function executar(array $dados, bool $simular, bool $comUtilizadores): array
    {
        $clientes = $this->importarClientes($dados['Clientes']);
        $contratos = $this->importarEmprestimos($dados['Emprestimos'], $clientes);
        $parcelas = $this->importarParcelas($dados['Parcelas'], $contratos);
        $pagamentos = $this->importarPagamentos($dados['Pagamentos'] ?? [], $contratos);
        $caixa = $this->importarCaixa($dados['Caixa'] ?? []);
        $utilizadores = $comUtilizadores ? $this->importarUtilizadores($dados['Utilizadores'] ?? [], $simular) : [];
        $logotipo = $this->importarConfiguracoes($dados['Configuracoes'] ?? [], $simular);

        $this->ajustarSequencias($clientes, $contratos, $dados['Pagamentos'] ?? []);
        $this->atrasos->sincronizar();

        $porEstado = [];
        foreach ($this->db->select('SELECT estado, COUNT(*) AS n FROM emprestimos GROUP BY estado ORDER BY n DESC') as $l) {
            $porEstado[] = $l['n'] . ' ' . mb_strtolower((string) $l['estado']);
        }

        return [
            'simulacao'    => $simular,
            'resumo'       => [
                'Clientes'    => count($clientes),
                'Empréstimos' => count($contratos) . ' (' . implode(', ', $porEstado) . ')',
                'Parcelas'    => $parcelas,
                'Pagamentos'  => $pagamentos,
                'Movimentos de caixa' => $caixa,
                'Usuários'    => count($utilizadores),
            ],
            'avisos'       => $this->avisos,
            'conciliacao'  => $this->conciliar(),
            'utilizadores' => $simular ? [] : $utilizadores,
            'logotipo'     => $logotipo,
        ];
    }

    // ------------------------------------------------------------------ validações

    /** @param array<string, list<array<string, string|null>>> $dados */
    private function validarEstrutura(array $dados): void
    {
        $problemas = [];
        foreach (self::OBRIGATORIAS as $folha => $colunas) {
            if (!isset($dados[$folha])) {
                $problemas[] = "falta a folha «{$folha}»";
                continue;
            }
            $existentes = array_keys($dados[$folha][0] ?? []);
            $falta = $existentes === [] ? [] : array_diff($colunas, $existentes);
            if ($falta !== []) {
                $problemas[] = "na folha «{$folha}» faltam as colunas: " . implode(', ', $falta);
            }
        }
        if ($problemas !== []) {
            throw new BusinessException('Este arquivo não tem o formato da exportação do sistema antigo: ' . implode('; ', $problemas) . '.');
        }
    }

    private function exigirSistemaVazio(): void
    {
        $contagens = [];
        foreach (['clientes' => 'clientes', 'emprestimos' => 'empréstimos', 'pagamentos' => 'pagamentos', 'caixa' => 'movimentos de caixa'] as $tabela => $rotulo) {
            $n = (int) $this->db->value("SELECT COUNT(*) FROM {$tabela}");
            if ($n > 0) {
                $contagens[] = "{$n} {$rotulo}";
            }
        }
        if ($contagens !== []) {
            throw new BusinessException('O sistema já tem dados (' . implode(', ', $contagens) . '). Para evitar misturar informação, a importação só é permitida num sistema vazio — reinstale com um banco de dados vazio (sem «dados de exemplo»).');
        }
    }

    // ------------------------------------------------------------------ entidades

    /**
     * @param list<array<string, string|null>> $linhas
     * @return array<string, int> código do cliente => id
     */
    private function importarClientes(array $linhas): array
    {
        $mapa = [];
        $ids = [];
        $bis = [];

        foreach ($linhas as $i => $l) {
            $ref = 'Clientes, linha ' . ($i + 2);
            $codigo = $this->texto($l['codigo'] ?? null);
            $nome = $this->texto($l['nomeCompleto'] ?? null);
            if ($codigo === null || $nome === null) {
                $this->avisar("{$ref}: sem código ou sem nome — ignorada.");
                continue;
            }
            if (isset($mapa[$codigo])) {
                $this->avisar("{$ref}: o código {$codigo} está repetido — ignorada.");
                continue;
            }

            $bi = $this->identificador($l['bi'] ?? null);
            if ($bi !== null) {
                if (isset($bis[mb_strtolower($bi)])) {
                    $this->avisar("{$codigo} ({$nome}): o BI {$bi} já pertence a {$bis[mb_strtolower($bi)]} — importado sem BI.");
                    $bi = null;
                } else {
                    $bis[mb_strtolower($bi)] = $codigo;
                }
            }

            $sexo = $this->texto($l['sexo'] ?? null);
            $sexo = in_array($sexo, ['Feminino', 'Masculino'], true) ? $sexo : null;

            $provincia = $this->texto($l['provincia'] ?? null);
            if ($provincia !== null) {
                $canonica = null;
                foreach (ClienteService::PROVINCIAS as $p) {
                    if (mb_strtolower($p) === mb_strtolower($provincia)) {
                        $canonica = $p;
                    }
                }
                if ($canonica === null) {
                    $this->avisar("{$codigo} ({$nome}): província «{$provincia}» não reconhecida — deixada em branco.");
                }
                $provincia = $canonica;
            }

            $email = $this->texto($l['email'] ?? null);
            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $this->avisar("{$codigo} ({$nome}): e-mail inválido «{$email}» — ignorado.");
                $email = null;
            }

            $nascimento = $this->data($l['dataNascimento'] ?? null);
            if ($nascimento !== null && ($nascimento > date('Y-m-d') || $nascimento < '1900-01-01')) {
                $this->avisar("{$codigo} ({$nome}): data de nascimento {$nascimento} implausível — ignorada.");
                $nascimento = null;
            }

            $id = $this->numeroDoCodigo($codigo);
            $linha = [
                'codigo'               => $this->limitar($codigo, 12),
                'nome_completo'        => $this->limitar($nome, 150),
                'bi'                   => $this->limitar($bi, 30),
                'nuit'                 => $this->limitar($this->identificador($l['nuit'] ?? null), 20),
                'telefone'             => $this->limitar($this->identificador($l['telefone'] ?? null), 30),
                'telefone_alternativo' => $this->limitar($this->identificador($l['telefoneAlternativo'] ?? null), 30),
                'email'                => $this->limitar($email, 150),
                'sexo'                 => $sexo,
                'data_nascimento'      => $nascimento,
                'profissao'            => $this->limitar($this->texto($l['profissao'] ?? null), 100),
                'endereco'             => $this->limitar($this->texto($l['endereco'] ?? null), 200),
                'bairro'               => $this->limitar($this->texto($l['bairro'] ?? null), 100),
                'distrito'             => $this->limitar($this->texto($l['distrito'] ?? null), 100),
                'provincia'            => $provincia,
                'nome_fiador'          => $this->limitar($this->texto($l['nomeFiador'] ?? null), 150),
                'telefone_fiador'      => $this->limitar($this->identificador($l['telefoneFiador'] ?? null), 30),
                'observacoes'          => $this->texto($l['observacoes'] ?? null),
                'estado'               => in_array($l['estado'] ?? null, ['Ativo', 'Bloqueado'], true) ? $l['estado'] : 'Ativo',
                'criado_em'            => $this->data($l['criadoEm'] ?? null, true) ?? date('Y-m-d H:i:s'),
                'criado_por'           => $this->limitar($this->texto($l['criadoPor'] ?? null) ?? 'Importação', 120),
            ];
            if ($id !== null && !isset($ids[$id])) {
                $linha = ['id' => $id] + $linha;
            }
            $novoId = $this->db->insert('clientes', $linha);
            $ids[$novoId] = true;
            $mapa[$codigo] = $novoId;
        }

        $this->avisarDuplicados($linhas);

        return $mapa;
    }

    /**
     * @param list<array<string, string|null>> $linhas
     * @param array<string, int> $clientes
     * @return array<int, array<string, mixed>> número do contrato => dados necessários às parcelas
     */
    private function importarEmprestimos(array $linhas, array $clientes): array
    {
        $contratos = [];
        $ignorados = [];

        foreach ($linhas as $i => $l) {
            $ref = 'Empréstimos, linha ' . ($i + 2);
            $numero = $this->inteiro($l['numeroContrato'] ?? null);
            if ($numero <= 0) {
                $this->avisar("{$ref}: número de contrato inválido — ignorada.");
                continue;
            }
            if (isset($contratos[$numero])) {
                $this->avisar("Contrato #{$numero}: repetido na folha — a segunda ocorrência foi ignorada.");
                continue;
            }
            $codigoCliente = $this->texto($l['clienteCodigo'] ?? null);
            $clienteId = $codigoCliente !== null ? ($clientes[$codigoCliente] ?? null) : null;
            if ($clienteId === null) {
                $this->avisar("Contrato #{$numero}: o cliente «{$codigoCliente}» não existe — contrato (e as suas parcelas/pagamentos) ignorado.");
                $ignorados[$numero] = true;
                continue;
            }

            $aprovado = Money::cents($l['valorAprovado'] ?? null);
            $solicitado = Money::cents($l['valorSolicitado'] ?? null);
            $aprovado = $aprovado > 0 ? $aprovado : $solicitado;
            if ($aprovado <= 0) {
                $this->avisar("Contrato #{$numero}: sem valor — ignorado.");
                $ignorados[$numero] = true;
                continue;
            }
            $solicitado = $solicitado > 0 ? $solicitado : $aprovado;

            $taxa = (float) str_replace(',', '.', (string) ($l['taxaJuros'] ?? 0));
            $prazo = max(1, $this->inteiro($l['prazo'] ?? null));
            $unidade = mb_strtolower((string) $this->texto($l['unidadePrazo'] ?? null));
            if (!in_array($unidade, CalculadoraEmprestimo::UNIDADES, true)) {
                $this->avisar("Contrato #{$numero}: unidade de prazo «{$unidade}» desconhecida — assumido «meses».");
                $unidade = 'meses';
            }
            $parcelas = max(1, $this->inteiro($l['numeroParcelas'] ?? null) ?: $prazo);

            $juro = Money::cents($l['juroTotal'] ?? null);
            $total = Money::cents($l['valorTotal'] ?? null);
            $esperado = (int) round($aprovado * $taxa * $prazo / 100);
            if (abs($juro - $esperado) > 1 || abs($aprovado + $juro - $total) > 1) {
                $this->avisar("Contrato #{$numero}: os juros/total gravados (" . Money::decimal($juro) . ' / ' . Money::decimal($total) . ') não batem com capital × taxa × prazo (' . Money::decimal($esperado) . ') — valores originais mantidos.');
            }

            $estado = $this->texto($l['estado'] ?? null);
            if (!in_array($estado, self::ESTADOS_EMPRESTIMO, true)) {
                $this->avisar("Contrato #{$numero}: estado «{$estado}» desconhecido — importado como Pendente.");
                $estado = 'Pendente';
            }
            $desembolso = $this->data($l['dataDesembolso'] ?? null);
            if ($desembolso === null) {
                $desembolso = $this->data($l['criadoEm'] ?? null) ?? date('Y-m-d');
                $this->avisar("Contrato #{$numero}: sem data de desembolso — usada a data de criação ({$desembolso}).");
            }

            $this->db->insert('emprestimos', [
                'id'                        => $numero,
                'numero_contrato'           => $numero,
                'cliente_id'                => $clienteId,
                'valor_solicitado'          => Money::decimal($solicitado),
                'valor_aprovado'            => Money::decimal($aprovado),
                'taxa_juros'                => number_format($taxa, 3, '.', ''),
                'prazo'                     => $prazo,
                'unidade_prazo'             => $unidade,
                'numero_parcelas'           => $parcelas,
                'juro_total'                => Money::decimal($juro),
                'valor_total'               => Money::decimal($total),
                'valor_prestacao'           => Money::decimal(Money::cents($l['valorPrestacao'] ?? null) ?: (int) round($total / $parcelas)),
                'saldo_devedor'             => Money::decimal(Money::cents($l['saldoDevedor'] ?? null)),
                'estado'                    => $estado,
                'data_desembolso'           => $desembolso,
                'observacoes'               => $this->texto($l['observacoes'] ?? null),
                'contrato_original'         => ($o = $this->inteiro($l['contratoOriginal'] ?? null)) > 0 ? $o : null,
                'contrato_renegociado_para' => ($r = $this->inteiro($l['contratoRenegociadoPara'] ?? null)) > 0 ? $r : null,
                'criado_em'                 => $this->data($l['criadoEm'] ?? null, true) ?? date('Y-m-d H:i:s'),
                'criado_por'                => $this->limitar($this->texto($l['criadoPor'] ?? null) ?? 'Importação', 120),
            ]);

            $contratos[$numero] = [
                'id' => $numero, 'estado' => $estado, 'parcelas' => $parcelas, 'total' => $total, 'aprovado' => $aprovado,
                'taxa' => $taxa, 'prazo' => $prazo, 'unidade' => $unidade, 'desembolso' => $desembolso,
            ];
        }

        return $contratos;
    }

    /**
     * @param list<array<string, string|null>> $linhas
     * @param array<int, array<string, mixed>> $contratos
     * @return int número de parcelas importadas (os ids ficam em $this->parcelaIds)
     */
    private function importarParcelas(array $linhas, array $contratos): int
    {
        $porContrato = [];
        foreach ($linhas as $i => $l) {
            $numero = $this->inteiro($l['numeroContrato'] ?? null);
            if (!isset($contratos[$numero])) {
                if ($numero > 0) {
                    $this->avisar('Parcelas, linha ' . ($i + 2) . ": o contrato #{$numero} não foi importado — parcela ignorada.");
                }
                continue;
            }
            $porContrato[$numero][] = $l;
        }

        $this->parcelaIds = [];
        $total = 0;
        foreach ($contratos as $numero => $c) {
            $linhasContrato = $porContrato[$numero] ?? [];
            if ($linhasContrato === []) {
                $linhasContrato = $this->regenerarParcelas($numero, $c);
            } else {
                $linhasContrato = $this->escolherPlano($numero, $linhasContrato, $c);
            }

            foreach ($linhasContrato as $l) {
                $n = $this->inteiro($l['numero'] ?? null);
                $vencimento = $this->data($l['vencimento'] ?? null) ?? $c['desembolso'];
                $capital = Money::cents($l['capital'] ?? null);
                $juros = Money::cents($l['juros'] ?? null);
                $totalParcela = Money::cents($l['total'] ?? null) ?: $capital + $juros;
                $estado = $this->texto($l['estado'] ?? null);
                if (!in_array($estado, self::ESTADOS_PARCELA, true)) {
                    $this->avisar("Contrato #{$numero}, parcela {$n}: estado «{$estado}» desconhecido — importada como Pendente.");
                    $estado = 'Pendente';
                }
                $this->parcelaIds[$numero][$n] = $this->db->insert('parcelas', [
                    'emprestimo_id' => $numero, 'numero' => $n, 'vencimento' => $vencimento,
                    'capital' => Money::decimal($capital), 'juros' => Money::decimal($juros), 'total' => Money::decimal($totalParcela),
                    'valor_pago' => Money::decimal(Money::cents($l['valorPago'] ?? null)),
                    'saldo_apos' => Money::decimal(Money::cents($l['saldo'] ?? null)), 'estado' => $estado,
                ]);
                $total++;
            }
        }

        return $total;
    }

    /** @var array<int, array<int, int>> contrato => (nº da parcela => id) */
    private array $parcelaIds = [];

    /**
     * O sistema antigo podia deixar parcelas "órfãs" de uma versão anterior do contrato (ex.: contrato 1 com 6 parcelas).
     * Separa as linhas em planos (um nº de parcela por plano) e fica com o que fecha com o valor total do contrato.
     *
     * @param list<array<string, string|null>> $linhas @param array<string, mixed> $c
     * @return list<array<string, string|null>>
     */
    private function escolherPlano(int $numero, array $linhas, array $c): array
    {
        $planos = [];
        foreach ($linhas as $l) {
            $n = $this->inteiro($l['numero'] ?? null);
            $colocado = false;
            foreach ($planos as &$plano) {
                if (!isset($plano[$n])) {
                    $plano[$n] = $l;
                    $colocado = true;
                    break;
                }
            }
            unset($plano);
            if (!$colocado) {
                $planos[] = [$n => $l];
            }
        }

        $soma = static function (array $plano): int {
            return array_sum(array_map(static fn (array $l): int => Money::cents($l['total'] ?? null), $plano));
        };
        $escolhido = 0;
        if (count($planos) > 1) {
            $melhor = PHP_INT_MAX;
            foreach ($planos as $k => $plano) {
                $diferenca = abs($soma($plano) - $c['total']) + (count($plano) === $c['parcelas'] ? 0 : 10_000_000);
                if ($diferenca <= $melhor) { // em empate fica o mais recente (último na folha)
                    $melhor = $diferenca;
                    $escolhido = $k;
                }
            }
            $descartadas = array_sum(array_map('count', $planos)) - count($planos[$escolhido]);
            $this->avisar("Contrato #{$numero}: a folha tinha " . count($planos) . ' planos de parcelas sobrepostos (resto de edições antigas). Mantido o que fecha com o valor total (' . count($planos[$escolhido]) . ' parcelas, ' . Money::format($soma($planos[$escolhido]) / 100, 'MZN') . "); descartadas {$descartadas} parcelas antigas.");
        }

        $plano = $planos[$escolhido];
        ksort($plano);
        if (count($plano) !== $c['parcelas'] || abs($soma($plano) - $c['total']) > 5) {
            $this->avisar("Contrato #{$numero}: as parcelas (" . count($plano) . ' parcelas, soma ' . Money::decimal($soma($plano)) . ") não batem com o contrato ({$c['parcelas']} parcelas, total " . Money::decimal($c['total']) . ') — mantidas como estão.');
        }

        return array_values($plano);
    }

    /** Contrato sem nenhuma parcela: recalcula o plano com o mesmo motor do sistema. @param array<string, mixed> $c @return list<array<string, string|null>> */
    private function regenerarParcelas(int $numero, array $c): array
    {
        $base = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $c['desembolso']) ?: new DateTimeImmutable('today');
        $plano = $this->calculadora->calcular(Money::decimal((int) $c['aprovado']), (string) $c['taxa'], (int) $c['prazo'], (string) $c['unidade'], (int) $c['parcelas'], $base);
        $this->avisar("Contrato #{$numero}: não tinha parcelas na folha — plano recalculado ({$c['parcelas']} parcelas).");

        return array_map(static fn (array $p): array => [
            'numero' => (string) $p['numero'], 'vencimento' => $p['vencimento'], 'capital' => $p['capital'], 'juros' => $p['juros'],
            'total' => $p['total'], 'valorPago' => '0', 'saldo' => $p['saldo'], 'estado' => 'Pendente',
        ], $plano['parcelas']);
    }

    /** @param list<array<string, string|null>> $linhas @param array<int, array<string, mixed>> $contratos */
    private function importarPagamentos(array $linhas, array $contratos): int
    {
        $total = 0;
        $recibos = [];
        foreach ($linhas as $i => $l) {
            $ref = 'Pagamentos, linha ' . ($i + 2);
            $recibo = $this->inteiro($l['numeroRecibo'] ?? null);
            $contrato = $this->inteiro($l['numeroContrato'] ?? null);
            $valor = Money::cents($l['valorPago'] ?? null);
            if ($recibo <= 0 || !isset($contratos[$contrato]) || $valor <= 0) {
                $this->avisar("{$ref}: recibo/contrato/valor inválido (recibo {$recibo}, contrato {$contrato}) — ignorado.");
                continue;
            }
            if (isset($recibos[$recibo])) {
                $this->avisar("{$ref}: o recibo #{$recibo} está repetido — ignorado.");
                continue;
            }
            $recibos[$recibo] = true;

            $metodo = $this->canonico($this->texto($l['metodo'] ?? null), PagamentoService::METODOS);
            if ($metodo === null) {
                $this->avisar("Recibo #{$recibo}: método «" . ($l['metodo'] ?? '') . '» desconhecido — assumido «Dinheiro».');
                $metodo = 'Dinheiro';
            }
            $estado = ($l['estado'] ?? '') === 'Estornado' ? 'Estornado' : 'Confirmado';

            $pagamentoId = $this->db->insert('pagamentos', [
                'numero_recibo'  => $recibo,
                'emprestimo_id'  => $contratos[$contrato]['id'],
                'valor_pago'     => Money::decimal($valor),
                'multa'          => Money::decimal(Money::cents($l['multa'] ?? null)),
                'metodo'         => $metodo,
                'data_pagamento' => $this->dataPagamento($l['dataPagamento'] ?? null) ?? date('Y-m-d H:i:s'),
                'observacoes'    => $this->limitar($this->texto($l['observacoes'] ?? null), 500),
                'operador'       => $this->limitar($this->texto($l['operador'] ?? null) ?? 'Importação', 120),
                'estado'         => $estado,
                'estornado_por'  => $estado === 'Estornado' ? 'Importação' : null,
                'estornado_em'   => $estado === 'Estornado' ? date('Y-m-d H:i:s') : null,
            ]);
            $total++;

            $detalhes = json_decode((string) ($l['detalhesParcelas'] ?? ''), true);
            if (!is_array($detalhes) || $detalhes === []) {
                $this->avisar("Recibo #{$recibo}: sem detalhe das parcelas atingidas — não será possível estornar este pagamento com exatidão.");
                continue;
            }
            foreach ($detalhes as $d) {
                $parcelaId = $this->parcelaIds[$contrato][(int) ($d['numero'] ?? 0)] ?? null;
                if ($parcelaId === null) {
                    $this->avisar("Recibo #{$recibo}: a parcela " . (int) ($d['numero'] ?? 0) . ' não existe — ligação ignorada.');
                    continue;
                }
                $this->db->execute(
                    'INSERT IGNORE INTO pagamento_parcelas (pagamento_id, parcela_id, aplicado) VALUES (?, ?, ?)',
                    [$pagamentoId, $parcelaId, Money::decimal(Money::cents($d['aplicado'] ?? null))],
                );
            }
        }

        return $total;
    }

    /** @param list<array<string, string|null>> $linhas */
    private function importarCaixa(array $linhas): int
    {
        $total = 0;
        foreach ($linhas as $i => $l) {
            $tipo = $this->texto($l['tipo'] ?? null);
            $tipo = $tipo === null ? null : (in_array(mb_strtolower($tipo), ['saída', 'saida'], true) ? 'Saída' : (mb_strtolower($tipo) === 'entrada' ? 'Entrada' : null));
            $valor = Money::cents($l['valor'] ?? null);
            if ($tipo === null || $valor <= 0) {
                $this->avisar('Caixa, linha ' . ($i + 2) . ': tipo ou valor inválido — ignorada.');
                continue;
            }
            $this->db->insert('caixa', [
                'tipo'           => $tipo,
                'categoria'      => $this->limitar($this->texto($l['categoria'] ?? null) ?? 'Outros', 60),
                'valor'          => Money::decimal($valor),
                'descricao'      => $this->limitar($this->texto($l['descricao'] ?? null), 255),
                'referencia'     => $this->limitar($this->identificador($l['referencia'] ?? null), 30),
                'data_movimento' => $this->data($l['data'] ?? null, true) ?? date('Y-m-d H:i:s'),
                'operador'       => $this->limitar($this->texto($l['operador'] ?? null) ?? 'Importação', 120),
            ]);
            $total++;
        }

        return $total;
    }

    /**
     * As palavras-passe do sistema antigo usam outro algoritmo e NÃO são transferíveis: cada conta é criada
     * com uma senha temporária aleatória, mostrada uma única vez no fim da importação.
     *
     * @param list<array<string, string|null>> $linhas
     * @return list<array{utilizador: string, senha: string, perfil: string}>
     */
    private function importarUtilizadores(array $linhas, bool $simular): array
    {
        $criados = [];
        foreach ($linhas as $i => $l) {
            $login = mb_strtolower((string) $this->texto($l['utilizador'] ?? null));
            $nome = $this->texto($l['nome'] ?? null);
            if (preg_match('/^[a-z0-9._-]{3,40}$/', $login) !== 1 || $nome === null) {
                $this->avisar('Utilizadores, linha ' . ($i + 2) . ': login ou nome inválido — ignorado.');
                continue;
            }
            if ((int) $this->db->value('SELECT COUNT(*) FROM utilizadores WHERE utilizador = ?', [$login]) > 0) {
                $this->avisar("Usuário «{$login}»: já existe no sistema novo — não foi criado de novo.");
                continue;
            }
            $senha = $this->senhaTemporaria();
            $perfil = $this->canonico($this->texto($l['perfil'] ?? null), ['Administrador', 'Operador']) ?? 'Operador';
            $this->db->insert('utilizadores', [
                'nome' => $this->limitar($nome, 120), 'utilizador' => $login, 'senha_hash' => Auth::hash($senha), 'perfil' => $perfil,
                'estado' => ($l['estado'] ?? '') === 'Inativo' ? 'Inativo' : 'Ativo',
                'criado_em' => $this->data($l['criadoEm'] ?? null, true) ?? date('Y-m-d H:i:s'),
            ]);
            $criados[] = ['utilizador' => $login, 'senha' => $senha, 'perfil' => $perfil];
        }

        return $criados;
    }

    /** @param list<array<string, string|null>> $linhas @return string descrição do logotipo importado ('' se nenhum) */
    private function importarConfiguracoes(array $linhas, bool $simular): string
    {
        $valores = array_column($linhas, 'valor', 'chave');
        $gravar = [];
        foreach (self::CONFIGURACOES as $origem => $destino) {
            $v = $this->texto($valores[$origem] ?? null);
            if ($v === null) {
                continue;
            }
            if (preg_match('/^-?\d+\.0+$/', $v) === 1) {
                $v = (string) (int) $v;
            }
            if ($destino === 'notificacoes_ativas') {
                $v = in_array(mb_strtolower($v), ['1', 'true', 'verdadeiro', 'sim'], true) ? '1' : '0';
            }
            if (($destino === 'moeda' && $v !== 'MZN') || ($destino === 'tipo_multa' && !in_array($v, ['percentual', 'fixo_diario'], true))) {
                $this->avisar("Configuração «{$origem}» = «{$v}» não é suportada — mantido o valor por omissão.");
                continue;
            }
            if ($destino === 'notificacoes_canal' && $v !== 'email') {
                $this->avisar("Canal de notificação «{$v}» não está disponível nesta versão (só e-mail) — mantido «email».");
                continue;
            }
            $gravar[$destino] = $v;
        }

        $logotipo = '';
        $uri = $this->texto($valores['logotipoUrl'] ?? null);
        if ($uri !== null && preg_match('#^data:image/[a-z+]+;base64,(.+)$#s', $uri, $m) === 1) {
            $bytes = base64_decode($m[1], true);
            if ($bytes === false) {
                $this->avisar('Logotipo: os dados da imagem estão corrompidos — ignorado.');
            } elseif ($simular) {
                $logotipo = 'será importado (' . number_format(strlen($bytes) / 1024, 1, ',', '') . ' KB)';
            } else {
                try {
                    $gravar['logotipo'] = $this->logotipo->guardarConteudo($bytes, null);
                    $logotipo = 'importado';
                } catch (BusinessException $e) {
                    $this->avisar('Logotipo não importado: ' . $e->getMessage());
                }
            }
        }
        $this->configuracoes->gravar($gravar);

        return $logotipo;
    }

    /** Garante que os próximos números (cliente, contrato, recibo) continuam depois do último importado. @param array<string, int> $clientes @param array<int, array<string, mixed>> $contratos @param list<array<string, string|null>> $pagamentos */
    private function ajustarSequencias(array $clientes, array $contratos, array $pagamentos): void
    {
        $this->sequencias->garantirMinimo('clientes', max([0, ...array_values($clientes)]));
        $this->sequencias->garantirMinimo('contratos', max([(int) $this->configuracoes->get('numero_inicial_contratos', 1) - 1, ...array_keys($contratos)]));
        $recibos = array_map(fn (array $p): int => $this->inteiro($p['numeroRecibo'] ?? null), $pagamentos);
        $this->sequencias->garantirMinimo('recibos', max([(int) $this->configuracoes->get('numero_inicial_recibos', 1) - 1, ...$recibos]));
    }

    // ------------------------------------------------------------------ conciliação

    /** Verificações cruzadas sobre os dados já importados (dentro da transação). @return list<array{ok: bool, texto: string}> */
    private function conciliar(): array
    {
        $fmt = static fn (mixed $v): string => Money::format($v, 'MZN');
        $c = [];

        $saldo = (string) $this->db->value("SELECT COALESCE(SUM(CASE WHEN tipo = 'Entrada' THEN valor ELSE -valor END), 0) FROM caixa");
        $c[] = ['ok' => Money::cents($saldo) >= 0, 'texto' => 'Saldo de caixa após a importação: ' . $fmt($saldo)
            . (Money::cents($saldo) < 0 ? ' — NEGATIVO: o sistema antigo nunca registou o capital inicial. Lance-o em Caixa → Aporte de Capital.' : '.')];

        $recebido = (string) $this->db->value("SELECT COALESCE(SUM(valor_pago + multa), 0) FROM pagamentos WHERE estado = 'Confirmado'");
        $noCaixa = (string) $this->db->value("SELECT COALESCE(SUM(CASE WHEN categoria = 'Pagamento de Prestação' THEN valor WHEN categoria = 'Estorno de Pagamento' THEN -valor ELSE 0 END), 0) FROM caixa");
        $c[] = ['ok' => Money::cents($recebido) === Money::cents($noCaixa),
            'texto' => 'Pagamentos confirmados (' . $fmt($recebido) . ') ' . (Money::cents($recebido) === Money::cents($noCaixa) ? 'coincidem com' : 'NÃO coincidem com') . ' as entradas de prestações no caixa (' . $fmt($noCaixa) . ').'];

        $semDesembolso = array_column($this->db->select(
            "SELECT e.numero_contrato FROM emprestimos e
              WHERE e.estado IN ('Ativo','Em atraso','Liquidado','Renegociado')
                AND NOT EXISTS (SELECT 1 FROM caixa x WHERE x.categoria = 'Desembolso de Empréstimo' AND x.referencia = CAST(e.numero_contrato AS CHAR))
              ORDER BY e.numero_contrato"), 'numero_contrato');
        $c[] = ['ok' => $semDesembolso === [],
            'texto' => $semDesembolso === [] ? 'Todos os contratos aprovados têm a saída de caixa do desembolso.'
                : 'Contratos aprovados SEM saída de caixa do desembolso: #' . implode(', #', $semDesembolso) . '. Os dados originais não a têm; o saldo de caixa não os inclui. Confira se o dinheiro foi mesmo entregue e, se sim, lance a saída em Caixa.'];

        $divergentes = $this->db->select(
            "SELECT e.numero_contrato, e.saldo_devedor, COALESCE(SUM(p.total - p.valor_pago), 0) AS em_aberto
               FROM emprestimos e LEFT JOIN parcelas p ON p.emprestimo_id = e.id AND p.estado IN ('Pendente','Parcial','Atrasada')
              WHERE e.estado IN ('Ativo','Em atraso')
              GROUP BY e.id, e.numero_contrato, e.saldo_devedor
             HAVING ABS(e.saldo_devedor - COALESCE(SUM(p.total - p.valor_pago), 0)) > 0.05");
        $c[] = ['ok' => $divergentes === [],
            'texto' => $divergentes === [] ? 'O saldo devedor de cada contrato em curso fecha com as suas parcelas em aberto.'
                : 'Saldo devedor diferente das parcelas em aberto nos contratos: #' . implode(', #', array_column($divergentes, 'numero_contrato')) . '.'];

        $liquidadosComSaldo = array_column($this->db->select("SELECT numero_contrato FROM emprestimos WHERE estado = 'Liquidado' AND saldo_devedor <> 0"), 'numero_contrato');
        $c[] = ['ok' => $liquidadosComSaldo === [], 'texto' => $liquidadosComSaldo === [] ? 'Todos os contratos liquidados têm saldo zero.' : 'Contratos liquidados com saldo ≠ 0: #' . implode(', #', $liquidadosComSaldo) . '.'];

        $pendentes = (int) $this->db->value("SELECT COUNT(*) FROM emprestimos WHERE estado = 'Pendente'");
        if ($pendentes > 0) {
            $c[] = ['ok' => true, 'texto' => "{$pendentes} contrato(s) Pendente(s), nunca aprovado(s): não geram saída de caixa nem entram na carteira até serem aprovados."];
        }
        $emAtraso = (int) $this->db->value("SELECT COUNT(*) FROM emprestimos WHERE estado = 'Em atraso'");
        $c[] = ['ok' => true, 'texto' => "Contratos em atraso hoje, segundo as datas de vencimento: {$emAtraso}."];

        return $c;
    }

    /** @param list<array<string, string|null>> $linhas */
    private function avisarDuplicados(array $linhas): void
    {
        $grupos = [];
        foreach ($linhas as $l) {
            $nome = $this->texto($l['nomeCompleto'] ?? null);
            if ($nome !== null) {
                $grupos[mb_strtolower($nome)][] = (string) ($l['codigo'] ?? '?');
            }
        }
        foreach ($grupos as $nome => $codigos) {
            if (count($codigos) > 1) {
                $this->avisar('Possível cliente duplicado: «' . $nome . '» aparece em ' . implode(', ', $codigos) . ' (importados tal como estão; reveja e bloqueie/exclua o que sobrar).');
            }
        }
    }

    // ------------------------------------------------------------------ conversões

    private function avisar(string $mensagem): void
    {
        $this->avisos[] = $mensagem;
    }

    private function texto(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $t = trim((string) $v);

        return $t === '' ? null : $t;
    }

    /** Texto que pode ter sido guardado como número (BI, telefone, referência): remove o ".0" final. */
    private function identificador(mixed $v): ?string
    {
        $t = $this->texto($v);

        return $t !== null && preg_match('/^\d+\.0+$/', $t) === 1 ? (string) (int) $t : $t;
    }

    private function inteiro(mixed $v): int
    {
        return (int) round((float) str_replace(',', '.', (string) ($v ?? 0)));
    }

    private function limitar(?string $v, int $max): ?string
    {
        if ($v !== null && mb_strlen($v) > $max) {
            $this->avisar('Texto cortado a ' . $max . ' caracteres: «' . mb_substr($v, 0, 40) . '…»');

            return mb_substr($v, 0, $max);
        }

        return $v;
    }

    private function numeroDoCodigo(string $codigo): ?int
    {
        return preg_match('/(\d+)$/', $codigo, $m) === 1 && (int) $m[1] > 0 ? (int) $m[1] : null;
    }

    /** @param list<string> $permitidos */
    private function canonico(?string $v, array $permitidos): ?string
    {
        foreach ($permitidos as $p) {
            if ($v !== null && mb_strtolower($p) === mb_strtolower($v)) {
                return $p;
            }
        }

        return null;
    }

    private function senhaTemporaria(): string
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        $senha = '';
        for ($i = 0; $i < 12; $i++) {
            $senha .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
        }

        return $senha;
    }

    /**
     * Converte para 'Y-m-d' (ou 'Y-m-d H:i:s' com $comHora):
     *  - número de série do Excel/Sheets (46295 => 2026-09-30);
     *  - texto ISO. Com fuso (Z): meia-noite UTC é uma DATA pura (mantém o dia); com hora real converte para o fuso local.
     */
    private function data(mixed $v, bool $comHora = false): ?string
    {
        $t = $this->texto($v);
        if ($t === null) {
            return null;
        }
        $utc = new DateTimeZone('UTC');

        if (is_numeric($t)) {
            $serial = (float) $t;
            if ($serial < 20000 || $serial > 80000) {
                return null;
            }
            $d = (new DateTimeImmutable('1899-12-30 00:00:00', $utc))->modify('+' . (int) floor($serial) . ' days +' . (int) round(($serial - floor($serial)) * 86400) . ' seconds');

            return $d->format($comHora ? 'Y-m-d H:i:s' : 'Y-m-d');
        }

        try {
            $d = preg_match('#^\d{1,2}/\d{1,2}/\d{4}$#', $t) === 1 ? DateTimeImmutable::createFromFormat('!d/m/Y', $t) : new DateTimeImmutable($t);
        } catch (Throwable) {
            return null;
        }
        if ($d === false) {
            return null;
        }
        if (preg_match('/(Z|[+-]\d{2}:?\d{2})$/', $t) === 1) {
            if (!$comHora && $d->setTimezone($utc)->format('H:i:s.u') === '00:00:00.000000') {
                return $d->setTimezone($utc)->format('Y-m-d');
            }
            $d = $d->setTimezone(new DateTimeZone((string) Config::get('app.timezone', 'Africa/Maputo')));
        }
        $ano = (int) $d->format('Y');

        return $ano < 1900 || $ano > 2100 ? null : $d->format($comHora ? 'Y-m-d H:i:s' : 'Y-m-d');
    }

    /** A data de pagamento do sistema antigo não tinha hora: usa 12:00 (evita deslizes de dia por fuso). */
    private function dataPagamento(mixed $v): ?string
    {
        $t = $this->texto($v);
        if ($t !== null && is_numeric($t) && floor((float) $t) === (float) $t) {
            $dia = $this->data($t);

            return $dia === null ? null : $dia . ' 12:00:00';
        }

        return $this->data($v, true);
    }
}
