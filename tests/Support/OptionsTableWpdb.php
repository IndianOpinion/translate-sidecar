<?php

declare(strict_types=1);

namespace IndianOpinion\TranslateSidecar\Tests\Support;

/**
 * A wpdb stand-in with a shared options table that understands the four
 * statements of the store's named lock. Several stores built on instances
 * that share one table behave like several PHP processes on one database.
 */
final class OptionsTableWpdb
{
    public string $prefix = 'wp_';
    public string $options = 'wp_options';
    public string $last_error = '';

    /**
     * @param \ArrayObject<string, string> $table option name to value, shared between instances
     */
    public function __construct(public \ArrayObject $table)
    {
    }

    public function prepare(string $sql, mixed ...$args): string
    {
        return (string) json_encode([$sql, array_map('strval', $args)]);
    }

    public function query(string $prepared): int
    {
        [$sql, $args] = json_decode($prepared, true);
        if (str_starts_with($sql, 'INSERT IGNORE')) {
            if (isset($this->table[$args[0]])) {
                return 0;
            }
            $this->table[$args[0]] = $args[1];

            return 1;
        }
        if (str_starts_with($sql, 'UPDATE')) {
            if (($this->table[$args[1]] ?? null) !== $args[2]) {
                return 0;
            }
            $this->table[$args[1]] = $args[0];

            return 1;
        }
        if (str_starts_with($sql, 'DELETE')) {
            $conditional = str_contains($sql, 'option_value');
            if (!isset($this->table[$args[0]]) || ($conditional && $this->table[$args[0]] !== $args[1])) {
                return 0;
            }
            unset($this->table[$args[0]]);

            return 1;
        }
        throw new \LogicException('Unexpected statement: ' . $sql);
    }

    public function get_var(string $prepared): ?string
    {
        [, $args] = json_decode($prepared, true);

        return $this->table[$args[0]] ?? null;
    }

    /** Sets a lock's expiry into the past, as if its holder overran. */
    public function expire(string $name): void
    {
        $option = 'translate_sidecar_lock_' . $name;
        $value = (string) $this->table[$option];
        $colon = strpos($value, ':');
        $this->table[$option] = '1' . ($colon === false ? '' : substr($value, $colon));
    }
}
