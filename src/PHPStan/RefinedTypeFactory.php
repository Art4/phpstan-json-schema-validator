<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use PHPStan\Type\Accessory\AccessoryNonEmptyStringType;
use PHPStan\Type\IntegerRangeType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Builds the refined scalar types that keywords like `minimum` and `minLength` allow.
 *
 * @internal
 */
final readonly class RefinedTypeFactory
{
    public function __construct(private IntegerBounds $bounds = new IntegerBounds()) {}

    /**
     * The integer type that the bounds of the schema allow.
     */
    public function integerOf(\stdClass $schema): Type
    {
        return $this->integer($this->bounds->lower($schema), $this->bounds->upper($schema));
    }

    /**
     * `int<min, max>`; a missing bound is open. An empty range (min above max) cannot be satisfied by any
     * value, such a schema is not narrowed further than `int`.
     */
    public function integer(?int $min, ?int $max): Type
    {
        if ($min !== null && $max !== null && $min > $max) {
            return new IntegerType();
        }

        return IntegerRangeType::fromInterval($min, $max);
    }

    public function nonEmptyString(): Type
    {
        return TypeCombinator::intersect(new StringType(), new AccessoryNonEmptyStringType());
    }
}
