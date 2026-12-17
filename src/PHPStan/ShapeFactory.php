<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\IntegerType;
use PHPStan\Type\ObjectShapeType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Builds the PHPStan types for JSON arrays (lists) and JSON objects (object shapes).
 *
 * @internal
 */
final readonly class ShapeFactory
{
    public function list(Type $element): Type
    {
        return TypeCombinator::intersect(new ArrayType(new IntegerType(), $element), new AccessoryArrayListType());
    }

    /**
     * @param array<int|string, Type> $properties the types of the known properties by name
     * @param list<string>            $required   the names of the properties that must exist
     */
    public function object(array $properties, array $required): Type
    {
        // PHP turns numeric property names into integer array keys, which object shapes cannot describe.
        if ($properties === [] || \array_filter(\array_keys($properties), \is_int(...)) !== []) {
            return new ObjectType(\stdClass::class);
        }

        return new ObjectShapeType($properties, \array_values(\array_diff(\array_keys($properties), $required)));
    }
}
