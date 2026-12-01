<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use Throwable;

/**
 * Camada fina sobre PDO: ligação preguiçosa, prepared statements sempre
 * (sem emulação), transações aninháveis e helpers de leitura/escrita.
 */
final class Database
{
    private ?PDO $pdo = null;
    private int $depth = 0;

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $c = Config::get('app.db');
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], (int) $c['port'], $c['name']);

            try {
                $this->pdo = new PDO($dsn, (string) $c['user'], (string) $c['pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_STRINGIFY_FETCHES  => false,
                ]);
            } catch (PDOException $e) {
                // Nunca expor credenciais na mensagem de erro.
                throw new \RuntimeException('Não foi possível ligar à base de dados.', 0, $e);
            }

            // Mesma collation do esquema (evita "Illegal mix of collations" em CAST/CONCAT) e fuso igual ao do PHP.
            $this->pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '" . date('P') . "'");
        }

        return $this->pdo;
    }

    /** @param array<int|string, mixed> $params @return list<array<string, mixed>> */
    public function select(string $sql, array $params = []): array
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /** @param array<int|string, mixed> $params @return array<string, mixed>|null */
    public function first(string $sql, array $params = []): ?array
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($params);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<int|string, mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($params);
        $value = $statement->fetchColumn();

        return $value === false ? null : $value;
    }

    /** @param array<int|string, mixed> $params Devolve o número de linhas afetadas. */
    public function execute(string $sql, array $params = []): int
    {
        $statement = $this->pdo()->prepare($sql);
        $statement->execute($params);

        return $statement->rowCount();
    }

    /** @param array<string, mixed> $data Insere uma linha e devolve o id gerado. */
    public function insert(string $table, array $data): int
    {
        $columns = array_keys($data);
        $sql = sprintf(
            'INSERT INTO `%s` (%s) VALUES (%s)',
            $table,
            implode(', ', array_map(static fn (string $c): string => "`{$c}`", $columns)),
            implode(', ', array_fill(0, count($columns), '?')),
        );
        $this->execute($sql, array_values($data));

        return (int) $this->pdo()->lastInsertId();
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $where */
    public function update(string $table, array $data, array $where): int
    {
        $set = implode(', ', array_map(static fn (string $c): string => "`{$c}` = ?", array_keys($data)));
        $cond = implode(' AND ', array_map(static fn (string $c): string => "`{$c}` = ?", array_keys($where)));

        return $this->execute("UPDATE `{$table}` SET {$set} WHERE {$cond}", [...array_values($data), ...array_values($where)]);
    }

    /**
     * Executa $callback numa transação. Chamadas aninhadas reutilizam a transação
     * externa; qualquer exceção reverte tudo e é relançada.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $outermost = $this->depth === 0;
        if ($outermost) {
            $this->pdo()->beginTransaction();
        }
        $this->depth++;

        try {
            $result = $callback();
            $this->depth--;
            if ($outermost) {
                $this->pdo()->commit();
            }

            return $result;
        } catch (Throwable $e) {
            $this->depth--;
            if ($outermost && $this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            throw $e;
        }
    }

    /** Escapa curingas do LIKE para pesquisas literais. */
    public static function like(string $term): string
    {
        return '%' . addcslashes($term, '%_\\') . '%';
    }
}
