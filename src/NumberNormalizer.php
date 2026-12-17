<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator;

/**
 * Turns JSON numbers without a fractional part into integers.
 *
 * JSON Schema treats `1.0` as an integer, but json_decode() returns a float for
 * it. Normalizing the data first makes the PHP type match the JSON Schema type:
 * everything that is valid for `integer` is an `int`.
 *
 * Only floats that fit into a PHP integer are converted. A JSON integer outside
 * of that range is decoded as a float by json_decode() and stays one.
 */
final readonly class NumberNormalizer
{
    // 2 ** 63 as a float, the first value that does not fit into a PHP integer.
    private const INT_LIMIT = 9.2233720368547758E+18;

    /**
     * Returns a normalized copy of the data, the argument is not modified.
     */
    public function normalize(mixed $data): mixed
    {
        if (\is_float($data)) {
            return $this->isIntegral($data) ? (int) $data : $data;
        }

        if ($data instanceof \stdClass) {
            $copy = new \stdClass();

            foreach (\get_object_vars($data) as $name => $value) {
                $copy->{$name} = $this->normalize($value);
            }

            return $copy;
        }

        if (\is_array($data)) {
            return \array_map($this->normalize(...), $data);
        }

        return $data;
    }

    /**
     * Whether the float has no fractional part and fits into a PHP integer.
     */
    public function isIntegral(float $value): bool
    {
        return \floor($value) === $value && $value >= -self::INT_LIMIT && $value < self::INT_LIMIT;
    }
}
