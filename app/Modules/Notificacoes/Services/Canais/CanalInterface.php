<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services\Canais;

/**
 * Canal de envio de avisos. Para acrescentar SMS/WhatsApp com um gateway externo:
 * crie uma classe que implemente esta interface e registe-a em NotificacaoService::CANAIS.
 */
interface CanalInterface
{
    /** Identificador gravado nas configurações (ex.: "email"). */
    public function nome(): string;

    /** Texto mostrado ao administrador. */
    public function rotulo(): string;

    /** Contacto do cliente para este canal (null = cliente sem contacto). @param array<string, mixed> $cliente */
    public function destinatario(array $cliente): ?string;

    /** @throws \RuntimeException quando o envio falha */
    public function enviar(string $destinatario, string $assunto, string $mensagem): void;
}
