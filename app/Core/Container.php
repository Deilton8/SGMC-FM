<?php

declare(strict_types=1);

namespace App\Core;

use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Contentor de injeção de dependências com autowiring por reflexão.
 * Cada classe é instanciada uma única vez por pedido.
 */
final class Container
{
    private static ?self $instance = null;

    /** @var array<string, object> */
    private array $instances = [];

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function set(string $id, object $instance): void
    {
        $this->instances[$id] = $instance;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function get(string $id): object
    {
        return $this->instances[$id] ??= $this->build($id);
    }

    private function build(string $class): object
    {
        if (!class_exists($class)) {
            throw new RuntimeException("Classe não encontrada: {$class}");
        }

        $constructor = (new ReflectionClass($class))->getConstructor();
        if ($constructor === null) {
            return new $class();
        }

        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
            } elseif ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
            } else {
                throw new RuntimeException("Não é possível resolver \${$parameter->getName()} em {$class}");
            }
        }

        return new $class(...$arguments);
    }
}
