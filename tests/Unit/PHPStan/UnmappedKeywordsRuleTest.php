<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit\PHPStan;

use Art4\PhpstanJsonSchemaValidator\Exception\InvalidSchemaException;
use Art4\PhpstanJsonSchemaValidator\NumberNormalizer;
use Art4\PhpstanJsonSchemaValidator\PHPStan\IntegerBounds;
use Art4\PhpstanJsonSchemaValidator\PHPStan\LoadedFiles;
use Art4\PhpstanJsonSchemaValidator\PHPStan\MappingContext;
use Art4\PhpstanJsonSchemaValidator\PHPStan\RefinedTypeFactory;
use Art4\PhpstanJsonSchemaValidator\PHPStan\RefResolver;
use Art4\PhpstanJsonSchemaValidator\PHPStan\ResolvedRef;
use Art4\PhpstanJsonSchemaValidator\PHPStan\SchemaArgumentResolver;
use Art4\PhpstanJsonSchemaValidator\PHPStan\SchemaTypeMapper;
use Art4\PhpstanJsonSchemaValidator\PHPStan\ShapeFactory;
use Art4\PhpstanJsonSchemaValidator\PHPStan\TypeFactory;
use Art4\PhpstanJsonSchemaValidator\PHPStan\UnmappedKeywordDetector;
use Art4\PhpstanJsonSchemaValidator\PHPStan\UnmappedKeywords;
use Art4\PhpstanJsonSchemaValidator\PHPStan\UnmappedKeywordsRule;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Stub;

/**
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
#[CoversClass(UnmappedKeywordsRule::class)]
#[UsesClass(UnmappedKeywords::class)]
#[UsesClass(SchemaArgumentResolver::class)]
#[UsesClass(SchemaTypeMapper::class)]
#[UsesClass(LoadedFiles::class)]
#[UsesClass(MappingContext::class)]
#[UsesClass(RefResolver::class)]
#[UsesClass(ResolvedRef::class)]
#[UsesClass(ShapeFactory::class)]
#[UsesClass(RefinedTypeFactory::class)]
#[UsesClass(IntegerBounds::class)]
#[UsesClass(UnmappedKeywordDetector::class)]
#[UsesClass(TypeFactory::class)]
#[UsesClass(NumberNormalizer::class)]
#[UsesClass(SchemaLoader::class)]
#[UsesClass(InvalidSchemaException::class)]
final class UnmappedKeywordsRuleTest extends PHPStanTestCase
{
    private const SCHEMAS = __DIR__ . '/../../fixtures/schemas';

    public function testItRunsOnMethodCalls(): void
    {
        $this->assertSame(MethodCall::class, $this->createRule(true)->getNodeType());
    }

    public function testItReportsEveryUnmappedPartOfAFileSchema(): void
    {
        $errors = $this->createRule(true)->processNode(
            $this->createCall('validateFile', new String_(self::SCHEMAS . '/unmapped.json')),
            $this->createScope(new ObjectType(SchemaValidator::class)),
        );

        $this->assertSame([
            'The schema uses "format", which is not reflected in the PHPStan type. The type is wider than the schema.',
            'The schema uses "$ref missing.json", which is not reflected in the PHPStan type. The type is wider than the schema.',
        ], \array_map(static fn(\PHPStan\Rules\IdentifierRuleError $error): string => $error->getMessage(), $errors));
        $this->assertSame('jsonSchemaValidator.unmappedKeyword', $errors[0]->getIdentifier());
    }

    public function testItReportsEveryUnmappedPartOfAnInlineSchema(): void
    {
        $errors = $this->createRule(true)->processNode(
            $this->createCall('validateJson', new String_('{"type": "string", "pattern": "^a"}')),
            $this->createScope(new ObjectType(SchemaValidator::class)),
        );

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('"pattern"', $errors[0]->getMessage());
    }

    public function testItReportsNothingIfNothingIsLost(): void
    {
        $errors = $this->createRule(true)->processNode(
            $this->createCall('validateFile', new String_(self::SCHEMAS . '/person.json')),
            $this->createScope(new ObjectType(SchemaValidator::class)),
        );

        $this->assertSame([], $errors);
    }

    public function testItReportsNothingIfTheModeIsNotStrict(): void
    {
        $errors = $this->createRule(false)->processNode(
            $this->createCall('validateJson', new String_('{"format": "email"}')),
            $this->createScope(new ObjectType(SchemaValidator::class)),
        );

        $this->assertSame([], $errors);
    }

    public function testItIgnoresOtherClasses(): void
    {
        $errors = $this->createRule(true)->processNode(
            $this->createCall('validateJson', new String_('{"format": "email"}')),
            $this->createScope(new ObjectType(\stdClass::class)),
        );

        $this->assertSame([], $errors);
    }

    public function testItIgnoresOtherMethods(): void
    {
        $call = new MethodCall(new Variable('validator'), 'somethingElse', [new Arg(new Variable('data')), new Arg(new String_('{"format": "email"}'))]);

        $this->assertSame([], $this->createRule(true)->processNode($call, $this->createScope(new ObjectType(SchemaValidator::class))));
    }

    public function testItIgnoresDynamicMethodNames(): void
    {
        $call = new MethodCall(new Variable('validator'), new Variable('method'), [new Arg(new Variable('data')), new Arg(new String_('{"format": "email"}'))]);

        $this->assertSame([], $this->createRule(true)->processNode($call, $this->createScope(new ObjectType(SchemaValidator::class))));
    }

    public function testItReportsNothingForABrokenSchema(): void
    {
        $errors = $this->createRule(true)->processNode(
            $this->createCall('validateJson', new String_('{')),
            $this->createScope(new ObjectType(SchemaValidator::class)),
        );

        $this->assertSame([], $errors);
    }

    public function testItTracksTheSchemaFilesAsDependencies(): void
    {
        $tracked = [];

        $this->createRule(true)->processNode(
            $this->createCall('validateFile', new String_(self::SCHEMAS . '/person.json')),
            $this->createScope(new ObjectType(SchemaValidator::class), $tracked),
        );

        $this->assertSame([self::SCHEMAS . '/person.json'], $tracked);
    }

    private function createRule(bool $strict): UnmappedKeywordsRule
    {
        return new UnmappedKeywordsRule(new SchemaTypeMapper(), new SchemaArgumentResolver(), $strict);
    }

    private function createCall(string $method, String_ $schema): MethodCall
    {
        return new MethodCall(new Variable('validator'), $method, [new Arg(new Variable('data')), new Arg($schema)]);
    }

    /**
     * @param list<string> $tracked receives the tracked file dependencies
     *
     * @return Scope&DependencyTracker
     */
    private function createScope(Type $validatorType, array &$tracked = []): Scope
    {
        /** @var Stub&Scope&DependencyTracker $scope */
        $scope = $this->createStubForIntersectionOfInterfaces([Scope::class, DependencyTracker::class]);
        $scope->method('trackFileDependency')->willReturnCallback(static function (string $file) use (&$tracked): void {
            $tracked[] = $file;
        });
        $scope->method('getType')->willReturnCallback(
            static fn(object $expr): Type => $expr instanceof String_ ? new ConstantStringType($expr->value) : ($expr instanceof Variable && $expr->name === 'validator' ? $validatorType : new StringType()),
        );

        return $scope;
    }
}
