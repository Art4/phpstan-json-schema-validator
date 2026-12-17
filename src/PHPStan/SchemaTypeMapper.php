<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;
use PHPStan\Type\Type;

/**
 * Computes the PHPStan type of the data that a JSON Schema accepts.
 *
 * The data is expected to come from json_decode() without `$associative`, so
 * JSON objects are \stdClass.
 *
 * The type must never be narrower than what the schema guarantees. Whatever
 * cannot be expressed as a PHPStan type is widened (in the worst case to
 * `mixed`). Every keyword that is mapped is a necessary condition of the
 * schema, so the types of several keywords are intersected.
 *
 * The validator normalizes JSON numbers without a fractional part to integers
 * (see NumberNormalizer), so `integer` maps to `int` and the literals of `enum`
 * and `const` are normalized the same way.
 *
 * Known gap: a JSON integer outside of the PHP integer range is decoded by
 * json_decode() as a float, so it is not an `int` although the schema calls it
 * an `integer`.
 */
final readonly class SchemaTypeMapper
{
    private RefResolver $refResolver;

    private TypeFactory $types;

    private ShapeFactory $shapes;

    private RefinedTypeFactory $refined;

    private IntegerBounds $bounds;

    public function __construct(private SchemaLoader $loader = new SchemaLoader())
    {
        $this->refResolver = new RefResolver($loader);
        $this->types = new TypeFactory();
        $this->shapes = new ShapeFactory();
        $this->refined = new RefinedTypeFactory();
        $this->bounds = new IntegerBounds();
    }

    /**
     * @param LoadedFiles|null $loadedFiles receives the schema file and every file it references, even if reading fails
     *
     * @throws InvalidSchemaException if the schema file cannot be read
     */
    public function mapFile(string $path, ?LoadedFiles $loadedFiles = null): Type
    {
        $loadedFiles ??= new LoadedFiles();
        $loadedFiles->add($path);

        $schema = $this->loader->loadFile($path);
        $realPath = (string) \realpath($path);

        return $this->map($schema, new MappingContext($schema, \dirname($realPath), $realPath, $loadedFiles));
    }

    /**
     * @throws InvalidSchemaException if the schema is not valid JSON
     */
    public function mapJson(string $json): Type
    {
        $schema = $this->loader->loadJson($json);

        return $this->map($schema, new MappingContext($schema, null, 'inline', new LoadedFiles()));
    }

    private function map(mixed $schema, MappingContext $context): Type
    {
        if (! $schema instanceof \stdClass) {
            return $this->types->mixed();
        }

        $parts = [];

        foreach (\get_object_vars($schema) as $keyword => $value) {
            $part = match ($keyword) {
                'type' => $this->mapTypeKeyword($value, $schema, $context),
                'const' => $this->types->literal($value),
                'enum' => $this->mapEnum($value),
                'anyOf', 'oneOf' => $this->mapAlternatives($value, $context),
                'allOf' => $this->mapAllOf($value, $context),
                '$ref' => $this->mapRef($value, $context),
                default => null,
            };

            if ($part instanceof Type) {
                $parts[] = $part;
            }
        }

        if ($parts === []) {
            return $this->types->mixed();
        }

        return $this->types->intersection($parts);
    }

    private function mapTypeKeyword(mixed $type, \stdClass $schema, MappingContext $context): Type
    {
        $names = \is_string($type) ? [$type] : $type;

        if (! \is_array($names) || $names === []) {
            return $this->types->mixed();
        }

        return $this->types->union(\array_values(\array_map(
            fn(mixed $name): Type => \is_string($name) ? $this->mapTypeName($name, $schema, $context) : $this->types->mixed(),
            $names,
        )));
    }

    private function mapTypeName(string $name, \stdClass $schema, MappingContext $context): Type
    {
        return match ($name) {
            'string' => $this->mapString($schema),
            'integer' => $this->refined->integer($this->bounds->lower($schema), $this->bounds->upper($schema)),
            'array' => $this->mapArray($schema, $context),
            'object' => $this->mapObject($schema, $context),
            default => $this->types->primitive($name),
        };
    }

    private function mapString(\stdClass $schema): Type
    {
        return $this->atLeast($schema->minLength ?? null, 1) ? $this->refined->nonEmptyString() : $this->types->primitive('string');
    }

    private function mapArray(\stdClass $schema, MappingContext $context): Type
    {
        $items = $schema->items ?? null;
        $prefix = \is_array($schema->prefixItems ?? null) ? \array_map(fn(mixed $item): Type => $this->map($item, $context), $schema->prefixItems) : [];
        $nonEmpty = $this->atLeast($schema->minItems ?? null, 1);

        if ($prefix !== [] && $items === false) {
            return $this->shapes->tuple(\array_values($prefix), \is_int($schema->minItems ?? null) ? \max(0, $schema->minItems) : 0);
        }

        // Without `prefixItems`, `items` describes every element; with them, the elements after the prefix.
        $element = $items instanceof \stdClass
            ? $this->types->union([...\array_values($prefix), $this->map($items, $context)])
            : $this->types->mixed();

        return $nonEmpty ? $this->shapes->nonEmptyList($element) : $this->shapes->list($element);
    }

    private function atLeast(mixed $value, int $minimum): bool
    {
        return (\is_int($value) || \is_float($value)) && $value >= $minimum;
    }

    private function mapObject(\stdClass $schema, MappingContext $context): Type
    {
        $properties = $schema->properties ?? null;
        $required = \is_array($schema->required ?? null) ? \array_values(\array_filter($schema->required, \is_string(...))) : [];

        $types = [];

        foreach ($properties instanceof \stdClass ? \get_object_vars($properties) : [] as $name => $subSchema) {
            $types[$name] = $this->map($subSchema, $context);
        }

        foreach ($required as $name) {
            $types[$name] ??= $this->types->mixed();
        }

        return $this->shapes->object($types, $required);
    }

    private function mapEnum(mixed $values): Type
    {
        if (! \is_array($values) || $values === []) {
            return $this->types->mixed();
        }

        return $this->types->union(\array_values(\array_map($this->types->literal(...), $values)));
    }

    private function mapAlternatives(mixed $branches, MappingContext $context): Type
    {
        if (! \is_array($branches) || $branches === []) {
            return $this->types->mixed();
        }

        return $this->types->union(\array_values(\array_map(fn(mixed $branch): Type => $this->map($branch, $context), $branches)));
    }

    private function mapAllOf(mixed $branches, MappingContext $context): Type
    {
        if (! \is_array($branches) || $branches === []) {
            return $this->types->mixed();
        }

        return $this->types->intersection(\array_values(\array_map(fn(mixed $branch): Type => $this->map($branch, $context), $branches)));
    }

    private function mapRef(mixed $ref, MappingContext $context): Type
    {
        $resolved = \is_string($ref) ? $this->refResolver->resolve($ref, $context) : null;

        // A reference that cannot be resolved, or leads back to itself, is not narrowed.
        if (! $resolved instanceof ResolvedRef || \in_array($resolved->key, $context->visiting, true)) {
            return $this->types->mixed();
        }

        return $this->map($resolved->schema, $resolved->context);
    }
}
