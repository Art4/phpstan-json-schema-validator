<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\PHPStan;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;
use PhpParser\Node;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The strict mode: reports every part of a schema that is not reflected in the PHPStan type
 * (`format`, `pattern`, `not`, references that cannot be resolved, ...), because the type is
 * then wider than the schema.
 *
 * Only active with `jsonSchemaValidator.strict: true`.
 *
 * @implements Rule<MethodCall>
 */
final readonly class UnmappedKeywordsRule implements Rule
{
    public function __construct(
        private SchemaTypeMapper $mapper,
        private SchemaArgumentResolver $argumentResolver,
        private bool $strict,
    ) {}

    public function getNodeType(): string
    {
        return MethodCall::class;
    }

    /**
     * @param MethodCall                $node
     * @param Scope&DependencyTracker $scope
     *
     * @return list<\PHPStan\Rules\IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $parameter = $node->name instanceof Identifier ? $this->argumentResolver->parameterOf($node->name->toString()) : null;

        if (! $this->strict || $parameter === null || ! \in_array(SchemaValidator::class, $scope->getType($node->var)->getObjectClassNames(), true)) {
            return [];
        }

        $loadedFiles = new LoadedFiles();
        $unmapped = new UnmappedKeywords();

        try {
            foreach ($this->argumentResolver->resolve($node, $parameter, $scope) as $schema) {
                $parameter === 'schemaPath'
                    ? $this->mapper->mapFile($schema, $loadedFiles, $unmapped)
                    : $this->mapper->mapJson($schema, $unmapped);
            }
        } catch (InvalidSchemaException) {
            // The runtime reports a broken schema.
            return [];
        }

        foreach ($loadedFiles->all() as $file) {
            $scope->trackFileDependency($file);
        }

        return \array_map(
            static fn(string $entry): \PHPStan\Rules\RuleError => RuleErrorBuilder::message(\sprintf('The schema uses "%s", which is not reflected in the PHPStan type. The type is wider than the schema.', $entry))
                ->identifier('jsonSchemaValidator.unmappedKeyword')
                ->build(),
            $unmapped->all(),
        );
    }
}
