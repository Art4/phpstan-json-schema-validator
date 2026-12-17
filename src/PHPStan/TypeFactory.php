<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use Art4\PhpstanJsonSchemaValidator\NumberNormalizer;
use PHPStan\Type\BooleanType;
use PHPStan\Type\ConstantTypeHelper;
use PHPStan\Type\FloatType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\MixedType;
use PHPStan\Type\NullType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Builds the scalar and combined PHPStan types the mapper needs and keeps the mapper free of PHPStan's static helpers.
 *
 * @internal
 */
final readonly class TypeFactory
{
    public function __construct(
        private NumberNormalizer $numbers = new NumberNormalizer(),
        private ShapeFactory $shapes = new ShapeFactory(),
    ) {}

    public function mixed(): Type
    {
        return new MixedType();
    }

    /**
     * The type of a JSON primitive (`string`, `number`, `boolean`, `null`; `integer` is built by RefinedTypeFactory), `mixed` for any other name.
     */
    public function primitive(string $jsonType): Type
    {
        return match ($jsonType) {
            'string' => new StringType(),
            'number' => TypeCombinator::union(new IntegerType(), new FloatType()),
            'boolean' => new BooleanType(),
            'null' => new NullType(),
            default => new MixedType(),
        };
    }

    /**
     * The type of a constant JSON scalar (or null), `mixed` for arrays and objects.
     *
     * Like the validated data, a float without a fractional part is an integer.
     */
    public function literal(mixed $value): Type
    {
        if (\is_float($value) && $this->numbers->isIntegral($value)) {
            return ConstantTypeHelper::getTypeFromValue((int) $value);
        }

        if (\is_scalar($value) || $value === null) {
            return ConstantTypeHelper::getTypeFromValue($value);
        }

        return new MixedType();
    }

    /**
     * @param non-empty-list<Type> $types
     */
    public function union(array $types): Type
    {
        return TypeCombinator::union(...$types);
    }

    /**
     * @param non-empty-list<Type> $types
     */
    public function intersection(array $types): Type
    {
        return TypeCombinator::intersect(...$this->shapes->mergeShapes($types));
    }
}
