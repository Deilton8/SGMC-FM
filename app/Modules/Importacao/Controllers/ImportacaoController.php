<?php

declare(strict_types=1);

namespace App\Modules\Importacao\Controllers;

use App\Core\BusinessException;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Modules\Importacao\Services\ImportacaoService;
use Throwable;
use ZipArchive;

/** Importar a exportação do sistema antigo: 1) enviar e SIMULAR  2) rever o relatório  3) confirmar. Só Administrador. */
final class ImportacaoController extends Controller
{
    private const MAX_BYTES = 10_485_760; // 10 MB

    public function __construct(
        private readonly ImportacaoService $servico,
        private readonly Database $db,
        private readonly Session $session,
    ) {
    }

    /** @param array<string, string> $params */
    public function index(Request $request, array $params): Response
    {
        $contagens = [];
        foreach (['clientes' => 'clientes', 'emprestimos' => 'empréstimos', 'pagamentos' => 'pagamentos', 'caixa' => 'movimentos de caixa'] as $tabela => $rotulo) {
            $n = (int) $this->db->value("SELECT COUNT(*) FROM {$tabela}");
            if ($n > 0) {
                $contagens[] = "{$n} {$rotulo}";
            }
        }

        return $this->render('importacao::index', [
            'titulo'    => 'Importar dados do sistema anterior',
            'menu'      => 'configuracoes',
            'contagens' => $contagens,
            'zip'       => class_exists(ZipArchive::class),
        ]);
    }

    /** @param array<string, string> $params */
    public function simular(Request $request, array $params): Response
    {
        $ficheiro = $request->file('arquivo');
        if ($ficheiro === null) {
            throw new ValidationException(['arquivo' => 'Escolha o arquivo .xlsx exportado do sistema antigo.']);
        }
        $tmp = (string) ($ficheiro['tmp_name'] ?? '');
        if (($ficheiro['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
            throw new ValidationException(['arquivo' => 'Não foi possível receber o arquivo. Tente novamente (limite de envio do servidor?).']);
        }
        if ((int) $ficheiro['size'] > self::MAX_BYTES) {
            throw new ValidationException(['arquivo' => 'O arquivo é maior que 10 MB.']);
        }
        $assinatura = (string) file_get_contents($tmp, false, null, 0, 4);
        if (!str_ends_with(strtolower((string) $ficheiro['name']), '.xlsx') || $assinatura !== "PK\x03\x04") {
            throw new ValidationException(['arquivo' => 'O arquivo tem de ser uma pasta de trabalho do Excel (.xlsx). No Google Sheets: Arquivo → Fazer download → Microsoft Excel (.xlsx).']);
        }

        $token = bin2hex(random_bytes(16));
        $destino = $this->caminho($token);
        if (!move_uploaded_file($tmp, $destino)) {
            throw new BusinessException('Não foi possível guardar o arquivo temporário (permissões de storage/cache).');
        }

        $comUsuarios = (bool) $request->input('com_usuarios');
        try {
            $relatorio = $this->servico->importar($destino, true, $comUsuarios, $this->user());
        } catch (Throwable $e) {
            @unlink($destino);
            throw $e;
        }
        $this->session->put('importacao_token', $token);

        return $this->render('importacao::resultado', [
            'titulo' => 'Importação — simulação', 'menu' => 'configuracoes', 'r' => $relatorio, 'token' => $token, 'com_usuarios' => $comUsuarios,
        ]);
    }

    /** @param array<string, string> $params */
    public function executar(Request $request, array $params): Response
    {
        $token = (string) $request->input('token', '');
        $esperado = (string) $this->session->get('importacao_token', '');
        if ($esperado === '' || !hash_equals($esperado, $token) || preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            throw new BusinessException('A simulação expirou ou é inválida. Envie o arquivo novamente.');
        }
        $caminho = $this->caminho($token);
        if (!is_file($caminho)) {
            throw new BusinessException('O arquivo da simulação já não existe. Envie-o novamente.');
        }

        try {
            $relatorio = $this->servico->importar($caminho, false, (bool) $request->input('com_usuarios'), $this->user());
        } finally {
            @unlink($caminho);
            $this->session->forget('importacao_token');
        }

        return $this->render('importacao::resultado', [
            'titulo' => 'Importação concluída', 'menu' => 'configuracoes', 'r' => $relatorio, 'token' => '', 'com_usuarios' => false,
        ]);
    }

    private function caminho(string $token): string
    {
        return BASE_PATH . '/storage/cache/importacao-' . $token . '.xlsx';
    }
}
