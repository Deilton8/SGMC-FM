<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Motor de templates PHP puro.
 *  - "clientes::index"   => app/Modules/Clientes/Views/index.php
 *  - "layouts/main"      => app/Views/layouts/main.php
 * Dentro de um template, $this é esta classe: use $this->partial('...') para incluir fragmentos.
 */
final class View
{
    public function __construct(private readonly string $appPath)
    {
    }

    /** @param array<string, mixed> $data */
    public function render(string $name, array $data = [], ?string $layout = 'main'): string
    {
        $content = $this->capture($this->resolve($name), $data);
        if ($layout === null) {
            return $content;
        }

        return $this->capture($this->resolve('layouts/' . $layout), $data + ['conteudo' => $content]);
    }

    /** @param array<string, mixed> $data */
    public function partial(string $name, array $data = []): string
    {
        return $this->capture($this->resolve($name), $data);
    }

    private function resolve(string $name): string
    {
        if (str_contains($name, '::')) {
            [$module, $file] = explode('::', $name, 2);
            $path = $this->appPath . '/Modules/' . ucfirst($module) . '/Views/' . $file . '.php';
        } else {
            $path = $this->appPath . '/Views/' . $name . '.php';
        }

        if (!is_file($path)) {
            throw new RuntimeException("Template não encontrado: {$name}");
        }

        return $path;
    }

    /** @param array<string, mixed> $data */
    private function capture(string $file, array $data): string
    {
        $render = function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__file;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }

            return (string) ob_get_clean();
        };

        return $render->call($this, $file, $data);
    }
}
