<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services\Canais;

use App\Core\Mailer;

final class EmailCanal implements CanalInterface
{
    public function __construct(private readonly Mailer $mailer)
    {
    }

    public function nome(): string
    {
        return 'email';
    }

    public function rotulo(): string
    {
        return 'E-mail';
    }

    public function destinatario(array $cliente): ?string
    {
        $email = trim((string) ($cliente['email'] ?? ''));

        return $email === '' ? null : $email;
    }

    public function enviar(string $destinatario, string $assunto, string $mensagem): void
    {
        $this->mailer->send($destinatario, $assunto, $mensagem);
    }
}
