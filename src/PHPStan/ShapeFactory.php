<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use PHPStan\Type\Accessory\AccessoryArrayListType;
use PHPStan\Type\Accessory\NonEmptyArrayType;
use PHPStan\Type\ArrayType;
use PHPStan\Type\Constant\ConstantArrayTypeBuilder;
use PHPStan\Type\Constant\ConstantIntegerType;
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

    public function nonEmptyList(Type $element): Type
    {
        return TypeCombinator::intersect($this->list($element), new NonEmptyArrayType());
    }

    /**
     * A list with a fixed number of elements, e.g. `array{string, int}`.
     *
     * @param list<Type> $elements the type of every position
     * @param int        $required the number of leading positions that must exist, the others are optional
     */
    public function tuple(array $elements, int $required): Type
    {
        $builder = ConstantArrayTypeBuilder::createEmpty();

        foreach ($elements as $position => $element) {
            $builder->setOffsetValueType(new ConstantIntegerType($position), $element, $position >= $required);
        }

        return $builder->getArray();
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

    /**
     * Merges all object shapes among the types into one and drops plain \stdClass types next to it.
     *
     * An object shape says more than a plain \stdClass, and PHPStan's own intersection of two object shapes
     * is `never`, which would be wrong here: `object{a: string}` and `object{b: int}` become
     * `object{a: string, b: int}`. A property is optional only if it is optional in every shape; its type is the
     * intersection of its types. Types without an object shape are returned unchanged.
     *
     * @param non-empty-list<Type> $types
     *
     * @return non-empty-list<Type>
     */
    public function mergeShapes(array $types): array
    {
        $shapes = [];
        $others = [];

        foreach ($types as $type) {
            // ObjectShapeType is the type built in this class; there is no other way to read its properties.
            if ($type instanceof ObjectShapeType) { // @phpstan-ignore phpstanApi.instanceofType
                $shapes[] = $type;

                continue;
            }

            $others[] = $type;
        }

        if ($shapes === []) {
            return $types;
        }

        $others = \array_values(\array_filter($others, static fn(Type $type): bool => $type->getObjectClassNames() !== [\stdClass::class]));

        return [...$others, $this->merge($shapes)];
    }

    /**
     * @param non-empty-list<ObjectShapeType> $shapes
     */
    private function merge(array $shapes): ObjectShapeType
    {
        $properties = [];
        $optional = [];

        foreach ($shapes as $shape) {
            foreach ($shape->getProperties() as $name => $type) {
                $isOptional = \in_array($name, $shape->getOptionalProperties(), true);

                $properties[$name] = isset($properties[$name]) ? TypeCombinator::intersect($properties[$name], $type) : $type;
                $optional[$name] = ($optional[$name] ?? true) && $isOptional;
            }
        }

        return new ObjectShapeType($properties, \array_keys(\array_filter($optional)));
    }
}
