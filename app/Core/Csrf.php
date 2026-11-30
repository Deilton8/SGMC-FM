<?php

declare(strict_types=1);

namespace App\Core;

/** Proteção CSRF por token de sessão (campo _token ou cabeçalho X-CSRF-Token). */
final class Csrf
{
    private const KEY = '_csrf';

    public function __construct(private readonly Session $session)
    {
    }

    public function token(): string
    {
        $token = $this->session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->put(self::KEY, $token);
        }

        return $token;
    }

    public function isValid(Request $request): bool
    {
        $sent = $request->header('X-CSRF-Token') ?? (string) $request->input('_token', '');
        $expected = $this->session->get(self::KEY);

        return is_string($expected) && $expected !== '' && $sent !== '' && hash_equals($expected, $sent);
    }
}
