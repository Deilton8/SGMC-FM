<?php

declare(strict_types=1);

namespace App\Modules\Utilizadores\Services;

use App\Core\Auth;
use App\Core\BusinessException;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;
use App\Modules\Utilizadores\Repositories\UtilizadorRepository;

final class UtilizadorService
{
    public const TAMANHO_MINIMO_SENHA = 8;

    private const ROTULOS = [
        'nome' => 'Nome', 'utilizador' => 'Utilizador', 'senha' => 'Senha', 'perfil' => 'Perfil', 'estado' => 'Estado',
        'senha_atual' => 'Senha atual', 'senha_nova' => 'Nova senha', 'senha_confirmacao' => 'Confirmação da nova senha',
    ];

    public function __construct(
        private readonly UtilizadorRepository $repositorio,
        private readonly Auditoria $auditoria,
    ) {
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $ator */
    public function criar(array $input, array $ator): int
    {
        $input['utilizador'] = mb_strtolower(trim((string) ($input['utilizador'] ?? '')));
        $dados = Validator::validate($input, [
            'nome'       => 'required|max:120',
            'utilizador' => 'required|login',
            'senha'      => 'required|min:' . self::TAMANHO_MINIMO_SENHA . '|max:200',
            'perfil'     => 'required|in:Administrador,Operador',
        ], self::ROTULOS);

        if ($this->repositorio->loginExiste((string) $dados['utilizador'])) {
            throw new ValidationException(['utilizador' => 'Já existe um utilizador com este nome de login.']);
        }

        $id = $this->repositorio->criar([
            'nome' => $dados['nome'], 'utilizador' => $dados['utilizador'],
            'senha_hash' => Auth::hash((string) $dados['senha']),
            'perfil' => $dados['perfil'], 'estado' => 'Ativo',
        ]);
        $this->auditoria->registar($ator, 'criou', 'utilizadores', $id, ['utilizador' => $dados['utilizador'], 'perfil' => $dados['perfil']]);

        return $id;
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $ator */
    public function atualizar(int $id, array $input, array $ator): void
    {
        $existente = $this->repositorio->buscar($id) ?? throw new HttpException(404);

        $dados = Validator::validate($input, [
            'nome'   => 'required|max:120',
            'perfil' => 'required|in:Administrador,Operador',
            'estado' => 'required|in:Ativo,Inativo',
            'senha'  => 'min:' . self::TAMANHO_MINIMO_SENHA . '|max:200',
        ], self::ROTULOS);

        $deixaDeSerAdminAtivo = $existente['perfil'] === 'Administrador' && $existente['estado'] === 'Ativo'
            && ($dados['perfil'] !== 'Administrador' || $dados['estado'] !== 'Ativo');
        if ($deixaDeSerAdminAtivo && $this->repositorio->contarAdministradoresAtivos($id) === 0) {
            throw new BusinessException('Tem de existir pelo menos um Administrador ativo no sistema.');
        }
        if ($id === (int) $ator['id'] && ($dados['estado'] !== 'Ativo' || $dados['perfil'] !== $ator['perfil'])) {
            throw new BusinessException('Não pode desativar nem alterar o perfil da sua própria conta.');
        }

        $campos = ['nome' => $dados['nome'], 'perfil' => $dados['perfil'], 'estado' => $dados['estado']];
        if (!empty($dados['senha'])) {
            $campos['senha_hash'] = Auth::hash((string) $dados['senha']);
        }
        $this->repositorio->atualizar($id, $campos);
        $this->auditoria->registar($ator, 'atualizou', 'utilizadores', $id, [
            'perfil' => $dados['perfil'], 'estado' => $dados['estado'], 'senha_alterada' => !empty($dados['senha']),
        ]);
    }

    /** @param array<string, mixed> $ator */
    public function excluir(int $id, array $ator): void
    {
        $existente = $this->repositorio->buscar($id) ?? throw new HttpException(404);
        if ($id === (int) $ator['id']) {
            throw new BusinessException('Não é possível excluir o seu próprio utilizador.');
        }
        if ($existente['perfil'] === 'Administrador' && $existente['estado'] === 'Ativo'
            && $this->repositorio->contarAdministradoresAtivos($id) === 0) {
            throw new BusinessException('Tem de existir pelo menos um Administrador ativo no sistema.');
        }
        $this->repositorio->excluir($id);
        $this->auditoria->registar($ator, 'excluiu', 'utilizadores', $id, ['utilizador' => $existente['utilizador']]);
    }

    /** @param array<string, mixed> $ator @param array<string, mixed> $input */
    public function alterarPropriaSenha(array $ator, array $input): void
    {
        $dados = Validator::validate($input, [
            'senha_atual'       => 'required|max:200',
            'senha_nova'        => 'required|min:' . self::TAMANHO_MINIMO_SENHA . '|max:200',
            'senha_confirmacao' => 'required|igual:senha_nova',
        ], self::ROTULOS);

        $linha = $this->repositorio->buscar((int) $ator['id']) ?? throw new HttpException(404);
        if (!password_verify((string) $dados['senha_atual'], (string) $linha['senha_hash'])) {
            throw new ValidationException(['senha_atual' => 'A senha atual está incorreta.']);
        }

        $this->repositorio->atualizar((int) $ator['id'], ['senha_hash' => Auth::hash((string) $dados['senha_nova'])]);
        $this->auditoria->registar($ator, 'alterou_senha', 'utilizadores', $ator['id']);
    }

    /** @return list<array<string, mixed>> */
    public function todos(): array
    {
        return $this->repositorio->todos();
    }

    /** @return array<string, mixed> */
    public function obter(int $id): array
    {
        return $this->repositorio->buscar($id) ?? throw new HttpException(404);
    }
}
