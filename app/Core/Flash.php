<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Mensagens e dados de formulário que sobrevivem a UM redirecionamento (padrão Post/Redirect/Get):
 * mensagens de sucesso/erro, erros por campo e valores antigos dos campos.
 *
 * A leitura é preguiçosa: só quando uma página é realmente desenhada é que os dados
 * pendentes são consumidos. Assim, um redirecionamento nunca "gasta" mensagens por engano.
 */
final class Flash
{
    private bool $loaded = false;

    /** @var list<array{tipo: string, texto: string}> */
    private array $messages = [];

    /** @var array<string, string> */
    private array $errors = [];

    /** @var array<string, mixed> */
    private array $old = [];

    public function __construct(private readonly Session $session)
    {
    }

    /** Agenda uma mensagem para o próximo pedido. $type: sucesso|erro|aviso|info */
    public function add(string $type, string $text): void
    {
        $queue = (array) $this->session->get('_flash_msgs', []);
        $queue[] = ['tipo' => $type, 'texto' => $text];
        $this->session->put('_flash_msgs', $queue);
    }

    /** @param array<string, string> $errors @param array<string, mixed> $old */
    public function withInput(array $errors, array $old): void
    {
        unset($old['_token'], $old['senha'], $old['senha_atual'], $old['senha_nova'], $old['senha_confirmacao']);
        $this->session->put('_flash_erros', $errors);
        $this->session->put('_flash_antigos', $old);
    }

    /** @return list<array{tipo: string, texto: string}> */
    public function messages(): array
    {
        $this->load();

        return $this->messages;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        $this->load();

        return $this->errors;
    }

    public function error(string $field): ?string
    {
        $this->load();

        return $this->errors[$field] ?? null;
    }

    public function old(string $field, mixed $default = ''): mixed
    {
        $this->load();

        return $this->old[$field] ?? $default;
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;
        $this->messages = (array) $this->session->get('_flash_msgs', []);
        $this->errors = (array) $this->session->get('_flash_erros', []);
        $this->old = (array) $this->session->get('_flash_antigos', []);
        $this->session->forget('_flash_msgs');
        $this->session->forget('_flash_erros');
        $this->session->forget('_flash_antigos');
    }
}
