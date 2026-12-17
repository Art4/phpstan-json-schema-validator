<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use Art4\PhpstanJsonSchemaValidator\NumberNormalizer;

/**
 * Reads the integer range that `minimum`, `maximum`, `exclusiveMinimum` and
 * `exclusiveMaximum` of a schema allow.
 *
 * A bound that is not a number (draft 4 used a boolean `exclusiveMinimum`) or
 * does not fit into a PHP integer is ignored, which only makes the range wider.
 *
 * @internal
 */
final readonly class IntegerBounds
{
    public function __construct(private NumberNormalizer $numbers = new NumberNormalizer()) {}

    /**
     * The smallest integer the schema allows, null if there is no lower bound.
     */
    public function lower(\stdClass $schema): ?int
    {
        $candidates = [];

        if (\is_int($schema->minimum ?? null) || \is_float($schema->minimum ?? null)) {
            $candidates[] = $this->toInt(\ceil($schema->minimum));
        }

        if (\is_int($schema->exclusiveMinimum ?? null) || \is_float($schema->exclusiveMinimum ?? null)) {
            $candidates[] = $this->toInt(\floor($schema->exclusiveMinimum) + 1);
        }

        $candidates = \array_filter($candidates, static fn(?int $bound): bool => $bound !== null);

        return $candidates === [] ? null : \max($candidates);
    }

    /**
     * The largest integer the schema allows, null if there is no upper bound.
     */
    public function upper(\stdClass $schema): ?int
    {
        $candidates = [];

        if (\is_int($schema->maximum ?? null) || \is_float($schema->maximum ?? null)) {
            $candidates[] = $this->toInt(\floor($schema->maximum));
        }

        if (\is_int($schema->exclusiveMaximum ?? null) || \is_float($schema->exclusiveMaximum ?? null)) {
            $candidates[] = $this->toInt(\ceil($schema->exclusiveMaximum) - 1);
        }

        $candidates = \array_filter($candidates, static fn(?int $bound): bool => $bound !== null);

        return $candidates === [] ? null : \min($candidates);
    }

    private function toInt(float $value): ?int
    {
        return $this->numbers->isIntegral($value) ? (int) $value : null;
    }
}
