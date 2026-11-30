<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/** Envio de e-mail de texto simples via mail() ou SMTP (SSL 465 / STARTTLS 587 / sem encriptação). */
final class Mailer
{
    /** @throws RuntimeException quando o envio falha */
    public function send(string $to, string $subject, string $body): void
    {
        $to = $this->clean($to);
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Endereço de e-mail do destinatário inválido.');
        }

        $from = $this->fromAddress();
        $fromName = $this->clean((string) Config::get('app.mail.from_name', 'SGMC'));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($this->clean($subject)) . '?=';
        $headers = [
            'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <{$from}>",
            'Date: ' . date('r'),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $encodedBody = chunk_split(base64_encode($body));

        if (Config::get('app.mail.driver') === 'smtp') {
            $this->viaSmtp($from, $to, $encodedSubject, $headers, $encodedBody);

            return;
        }

        if (!@mail($to, $encodedSubject, $encodedBody, implode("\r\n", $headers), '-f' . $from)) {
            throw new RuntimeException('A função mail() do servidor recusou o envio.');
        }
    }

    /** @param list<string> $headers */
    private function viaSmtp(string $from, string $to, string $subject, array $headers, string $body): void
    {
        $c = (array) Config::get('app.mail');
        $encryption = (string) ($c['encryption'] ?? '');
        $target = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . (int) $c['port'];

        $socket = @stream_socket_client($target, $errno, $errstr, 15);
        if (!$socket) {
            throw new RuntimeException("SMTP: ligação falhou ({$errstr}).");
        }
        stream_set_timeout($socket, 15);

        try {
            $this->expect($socket, [220]);
            $domain = (string) (parse_url((string) Config::get('app.url'), PHP_URL_HOST) ?: 'localhost');
            $this->command($socket, 'EHLO ' . $domain, [250]);

            if ($encryption === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('SMTP: falha ao iniciar TLS.');
                }
                $this->command($socket, 'EHLO ' . $domain, [250]);
            }
            if (($c['user'] ?? '') !== '') {
                $this->command($socket, 'AUTH LOGIN', [334]);
                $this->command($socket, base64_encode((string) $c['user']), [334]);
                $this->command($socket, base64_encode((string) $c['pass']), [235]);
            }

            $this->command($socket, "MAIL FROM:<{$from}>", [250]);
            $this->command($socket, "RCPT TO:<{$to}>", [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $message = implode("\r\n", $headers) . "\r\nTo: <{$to}>\r\nSubject: {$subject}\r\n\r\n" . $body;
            fwrite($socket, $message . "\r\n.\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket @param list<int> $expected */
    private function command($socket, string $line, array $expected): void
    {
        fwrite($socket, $line . "\r\n");
        $this->expect($socket, $expected);
    }

    /** @param resource $socket @param list<int> $expected */
    private function expect($socket, array $expected): void
    {
        $reply = '';
        while (($line = fgets($socket, 515)) !== false) {
            $reply = $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $code = (int) substr($reply, 0, 3);
        if (!in_array($code, $expected, true)) {
            throw new RuntimeException('SMTP: resposta inesperada do servidor (' . trim($reply) . ').');
        }
    }

    private function fromAddress(): string
    {
        $from = $this->clean((string) Config::get('app.mail.from_address', ''));
        if ($from !== '') {
            return $from;
        }
        $host = (string) (parse_url((string) Config::get('app.url'), PHP_URL_HOST) ?: 'localhost');

        return 'no-reply@' . $host;
    }

    /** Remove quebras de linha (previne injeção de cabeçalhos). */
    private function clean(string $value): string
    {
        return trim(str_replace(["\r", "\n", '%0a', '%0d'], '', $value));
    }
}
