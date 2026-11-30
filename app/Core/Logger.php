<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/** Log em ficheiro diário (storage/logs). Nunca grava campos sensíveis. */
final class Logger
{
    private const SENSITIVE = ['senha', 'password', 'token', 'secret', 'chave'];

    public function __construct(private readonly string $directory)
    {
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->write('ERROR', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('INFO', $message, $context);
    }

    public function exception(Throwable $e, string $origin = ''): void
    {
        $this->error(($origin !== '' ? $origin . ': ' : '') . $e->getMessage(), [
            'classe'  => $e::class,
            'ficheiro' => basename($e->getFile()) . ':' . $e->getLine(),
            'previous' => $e->getPrevious()?->getMessage(),
        ]);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        if (!is_dir($this->directory) || !is_writable($this->directory)) {
            return;
        }
        $line = sprintf(
            "[%s] %s: %s %s\n",
            date('Y-m-d H:i:s'),
            $level,
            $message,
            $context === [] ? '' : json_encode($this->mask($context), JSON_UNESCAPED_UNICODE),
        );
        @file_put_contents($this->directory . '/app-' . date('Y-m-d') . '.log', $line, FILE_APPEND | LOCK_EX);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function mask(array $data): array
    {
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            foreach (self::SENSITIVE as $needle) {
                if (str_contains($lower, $needle)) {
                    $data[$key] = '***';
                    continue 2;
                }
            }
            if (is_array($value)) {
                $data[$key] = $this->mask($value);
            }
        }

        return $data;
    }
}
