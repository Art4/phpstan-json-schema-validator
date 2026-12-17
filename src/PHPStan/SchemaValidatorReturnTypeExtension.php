<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;
use PhpParser\Node\Expr\MethodCall;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Type\DynamicMethodReturnTypeExtension;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Narrows the return type of SchemaValidator::validateFile() and ::validateJson()
 * to the type that the schema describes.
 *
 * This only works if the schema argument is a constant string, optionally
 * built with `__DIR__` and the concatenation operator (PHPStan itself does not
 * treat `__DIR__` as a constant). Otherwise the return type stays `mixed`.
 *
 * The schema files are tracked as dependencies of the analysed file, so
 * PHPStan's result cache notices when a schema changes.
 */
final readonly class SchemaValidatorReturnTypeExtension implements DynamicMethodReturnTypeExtension
{
    private const SCHEMA_PARAMETERS = [
        'validateFile' => 'schemaPath',
        'validateJson' => 'schemaJson',
    ];

    public function __construct(
        private SchemaTypeMapper $mapper,
        private SchemaArgumentResolver $argumentResolver,
    ) {}

    public function getClass(): string
    {
        return SchemaValidator::class;
    }

    public function isMethodSupported(MethodReflection $methodReflection): bool
    {
        return isset(self::SCHEMA_PARAMETERS[$methodReflection->getName()]);
    }

    /**
     * @param Scope&DependencyTracker $scope
     */
    public function getTypeFromMethodCall(MethodReflection $methodReflection, MethodCall $methodCall, Scope $scope): ?Type
    {
        $method = $methodReflection->getName();
        $schemas = $this->argumentResolver->resolve($methodCall, self::SCHEMA_PARAMETERS[$method] ?? '', $scope);

        $loadedFiles = new LoadedFiles();
        $types = [];

        try {
            foreach ($schemas as $schema) {
                $types[] = $method === 'validateFile'
                    ? $this->mapper->mapFile($schema, $loadedFiles)
                    : $this->mapper->mapJson($schema);
            }
        } catch (InvalidSchemaException) {
            // The runtime reports a broken schema; the analysis just does not narrow the type.
            $types = [];
        }

        // The cached result for the analysed file is outdated as soon as one of the schema files changes.
        foreach ($loadedFiles->all() as $file) {
            $scope->trackFileDependency($file);
        }

        return $types === [] ? null : TypeCombinator::union(...$types);
    }
}
