<?php

declare(strict_types=1);

namespace App\Modules\Clientes\Services;

use App\Core\BusinessException;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\ValidationException;
use App\Core\Validator;
use App\Modules\Auditoria\Services\Auditoria;
use App\Modules\Clientes\Repositories\ClienteRepository;
use App\Support\Sequencias;

final class ClienteService
{
    public const PROVINCIAS = [
        'Maputo Cidade', 'Maputo Província', 'Gaza', 'Inhambane', 'Sofala', 'Manica',
        'Tete', 'Zambézia', 'Nampula', 'Cabo Delgado', 'Niassa',
    ];

    private const REGRAS = [
        'nome_completo'        => 'required|max:150',
        'bi'                   => 'required|max:30',
        'nuit'                 => 'max:20',
        'telefone'             => 'required|telefone|max:30',
        'telefone_alternativo' => 'telefone|max:30',
        'email'                => 'email|max:150',
        'sexo'                 => 'in:Feminino,Masculino',
        'data_nascimento'      => 'data',
        'profissao'            => 'max:100',
        'endereco'             => 'max:200',
        'bairro'               => 'max:100',
        'distrito'             => 'max:100',
        'provincia'            => 'in:' . 'Maputo Cidade,Maputo Província,Gaza,Inhambane,Sofala,Manica,Tete,Zambézia,Nampula,Cabo Delgado,Niassa',
        'nome_fiador'          => 'max:150',
        'telefone_fiador'      => 'telefone|max:30',
        'observacoes'          => 'max:2000',
        'estado'               => 'in:Ativo,Bloqueado',
    ];

    private const ROTULOS = [
        'nome_completo' => 'Nome completo', 'bi' => 'BI', 'nuit' => 'NUIT', 'telefone' => 'Telefone',
        'telefone_alternativo' => 'Telefone alternativo', 'email' => 'E-mail', 'sexo' => 'Sexo',
        'data_nascimento' => 'Data de nascimento', 'profissao' => 'Profissão', 'endereco' => 'Endereço',
        'bairro' => 'Bairro', 'distrito' => 'Distrito', 'provincia' => 'Província', 'nome_fiador' => 'Nome do fiador',
        'telefone_fiador' => 'Telefone do fiador', 'observacoes' => 'Observações', 'estado' => 'Estado',
    ];

    public function __construct(
        private readonly ClienteRepository $repositorio,
        private readonly Sequencias $sequencias,
        private readonly Database $db,
        private readonly Auditoria $auditoria,
    ) {
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador */
    public function criar(array $input, array $utilizador): int
    {
        $dados = $this->validar($input, null);

        return $this->db->transaction(function () use ($dados, $utilizador): int {
            $dados['codigo'] = 'CLI' . str_pad((string) $this->sequencias->proximo('clientes'), 4, '0', STR_PAD_LEFT);
            $dados['estado'] ??= 'Ativo';
            $dados['criado_por'] = $utilizador['nome'];
            $id = $this->repositorio->criar($dados);
            $this->auditoria->registar($utilizador, 'criou', 'clientes', $id, ['codigo' => $dados['codigo']]);

            return $id;
        });
    }

    /** @param array<string, mixed> $input @param array<string, mixed> $utilizador */
    public function atualizar(int $id, array $input, array $utilizador): void
    {
        $this->obter($id);
        $dados = $this->validar($input, $id);
        $dados['estado'] ??= 'Ativo';
        $this->repositorio->atualizar($id, $dados);
        $this->auditoria->registar($utilizador, 'atualizou', 'clientes', $id);
    }

    /** @param array<string, mixed> $utilizador */
    public function excluir(int $id, array $utilizador): void
    {
        $cliente = $this->obter($id);
        if ($this->repositorio->temEmprestimos($id)) {
            throw new BusinessException('Não é possível excluir: este cliente possui empréstimos registados. Bloqueie-o em vez de excluir.', 'CLIENTE_COM_EMPRESTIMOS');
        }
        $this->repositorio->excluir($id);
        $this->auditoria->registar($utilizador, 'excluiu', 'clientes', $id, ['codigo' => $cliente['codigo']]);
    }

    /** @return array<string, mixed> */
    public function obter(int $id): array
    {
        return $this->repositorio->buscar($id) ?? throw new HttpException(404, 'Cliente não encontrado.');
    }

    /** @param array<string, mixed> $input @return array<string, mixed> */
    private function validar(array $input, ?int $idAtual): array
    {
        $dados = Validator::validate($input, self::REGRAS, self::ROTULOS);
        if ($dados['bi'] !== null && $this->repositorio->biExiste((string) $dados['bi'], $idAtual)) {
            throw new ValidationException(['bi' => 'Já existe um cliente registado com este número de BI.']);
        }

        return $dados;
    }
}
