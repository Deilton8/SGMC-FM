<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Autenticação por sessão: senha com password_hash, limite de tentativas,
 * expiração por inatividade e absoluta, e utilizador relido da BD em cada
 * pedido (desativar ou despromover uma conta tem efeito imediato).
 */
final class Auth
{
    /** Hash bcrypt de uma senha aleatória: usado para igualar o tempo de resposta quando o utilizador não existe. */
    private const DUMMY_HASH = '$2y$10$uHJFldL3mBdJ6g0hepKa3.CJtDRPE4v56LnAC8uUe8j43younfFS2';

    /** @var array<string, mixed>|null */
    private ?array $user = null;
    private bool $resolved = false;

    public function __construct(private readonly Database $db, private readonly Session $session)
    {
    }

    /**
     * @return array<string, mixed> utilizador autenticado
     * @throws BusinessException credenciais inválidas, conta inativa ou excesso de tentativas
     */
    public function attempt(string $username, string $password, string $ip): array
    {
        $username = mb_strtolower(trim($username));
        $this->assertNotThrottled($username, $ip);

        $row = $this->db->first('SELECT * FROM utilizadores WHERE utilizador = ?', [$username]);
        $valid = password_verify($password, $row['senha_hash'] ?? self::DUMMY_HASH) && $row !== null;

        if (!$valid) {
            $this->recordAttempt($username, $ip, false);
            throw new BusinessException('Utilizador ou senha incorretos.', 'CREDENCIAIS_INVALIDAS');
        }
        if ($row['estado'] !== 'Ativo') {
            $this->recordAttempt($username, $ip, false);
            throw new BusinessException('Esta conta está desativada. Contacte o administrador.', 'CONTA_INATIVA');
        }

        $this->recordAttempt($username, $ip, true);
        if (password_needs_rehash($row['senha_hash'], PASSWORD_DEFAULT)) {
            $this->db->update('utilizadores', ['senha_hash' => self::hash($password)], ['id' => $row['id']]);
        }
        $this->db->update('utilizadores', ['ultimo_login_em' => date('Y-m-d H:i:s')], ['id' => $row['id']]);

        $this->session->regenerate(); // evita fixação de sessão
        $this->session->put('uid', (int) $row['id']);
        $this->session->put('login_at', time());
        $this->session->put('last_activity', time());
        $this->user = null;
        $this->resolved = false;

        return $this->publicUser($row);
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->resolved) {
            return $this->user;
        }
        $this->resolved = true;

        $uid = $this->session->get('uid');
        if (!is_int($uid)) {
            return null;
        }

        $idleLimit = (int) Config::get('app.session.idle_minutes', 120) * 60;
        $absoluteLimit = (int) Config::get('app.session.absolute_hours', 12) * 3600;
        $now = time();
        if ($now - (int) $this->session->get('last_activity', 0) > $idleLimit
            || $now - (int) $this->session->get('login_at', 0) > $absoluteLimit) {
            $this->logout();

            return null;
        }

        $row = $this->db->first('SELECT * FROM utilizadores WHERE id = ?', [$uid]);
        if ($row === null || $row['estado'] !== 'Ativo') {
            $this->logout();

            return null;
        }

        $this->session->put('last_activity', $now);

        return $this->user = $this->publicUser($row);
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function isAdmin(): bool
    {
        return ($this->user()['perfil'] ?? null) === 'Administrador';
    }

    public function logout(): void
    {
        $this->user = null;
        $this->resolved = true;
        $this->session->destroy();
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function publicUser(array $row): array
    {
        return [
            'id'         => (int) $row['id'],
            'nome'       => (string) $row['nome'],
            'utilizador' => (string) $row['utilizador'],
            'perfil'     => (string) $row['perfil'],
        ];
    }

    private function assertNotThrottled(string $username, string $ip): void
    {
        $max = (int) Config::get('app.login.max_tentativas', 5);
        $window = (int) Config::get('app.login.janela_minutos', 15);
        $since = date('Y-m-d H:i:s', time() - $window * 60);

        $byUser = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_tentativas WHERE utilizador = ? AND ip = ? AND sucesso = 0 AND criado_em >= ?',
            [$username, $ip, $since],
        );
        $byIp = (int) $this->db->value(
            'SELECT COUNT(*) FROM login_tentativas WHERE ip = ? AND sucesso = 0 AND criado_em >= ?',
            [$ip, $since],
        );

        if ($byUser >= $max || $byIp >= $max * 4) {
            throw new BusinessException("Demasiadas tentativas falhadas. Aguarde {$window} minutos e tente novamente.", 'LOGIN_BLOQUEADO');
        }
    }

    private function recordAttempt(string $username, string $ip, bool $success): void
    {
        $this->db->insert('login_tentativas', [
            'utilizador' => mb_substr($username, 0, 40),
            'ip'         => $ip,
            'sucesso'    => $success ? 1 : 0,
            'criado_em'  => date('Y-m-d H:i:s'),
        ]);
    }
}
