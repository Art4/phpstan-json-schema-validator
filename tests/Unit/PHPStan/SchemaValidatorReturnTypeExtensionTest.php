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
use Art4\PhpstanJsonSchemaValidator\PHPStan\SchemaValidatorReturnTypeExtension;
use Art4\PhpstanJsonSchemaValidator\PHPStan\ShapeFactory;
use Art4\PhpstanJsonSchemaValidator\PHPStan\TypeFactory;
use Art4\PhpstanJsonSchemaValidator\PHPStan\UnmappedKeywordDetector;
use Art4\PhpstanJsonSchemaValidator\PHPStan\UnmappedKeywords;
use Art4\PhpstanJsonSchemaValidator\SchemaLoader;
use Art4\PhpstanJsonSchemaValidator\SchemaValidator;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\DependencyTracker;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Testing\PHPStanTestCase;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\Stub;

#[CoversClass(SchemaValidatorReturnTypeExtension::class)]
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
#[UsesClass(UnmappedKeywords::class)]
#[UsesClass(TypeFactory::class)]
#[UsesClass(NumberNormalizer::class)]
#[UsesClass(SchemaLoader::class)]
#[UsesClass(InvalidSchemaException::class)]
/**
 * Tests build PHPStan and php-parser objects by nature, so the coupling limit does not apply to them.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class SchemaValidatorReturnTypeExtensionTest extends PHPStanTestCase
{
    private const SCHEMAS = __DIR__ . '/../../fixtures/schemas';

    public function testItExtendsTheSchemaValidator(): void
    {
        $this->assertSame(SchemaValidator::class, $this->createExtension()->getClass());
    }

    public function testItSupportsTheValidationMethodsOnly(): void
    {
        $extension = $this->createExtension();

        $this->assertTrue($extension->isMethodSupported($this->createMethod('validateFile')));
        $this->assertTrue($extension->isMethodSupported($this->createMethod('validateJson')));
        $this->assertFalse($extension->isMethodSupported($this->createMethod('somethingElse')));
    }

    /**
     * @return iterable<string, array{string, string, ?string}>
     */
    public static function provideSchemas(): iterable
    {
        yield 'file' => ['validateFile', self::SCHEMAS . '/person.json', 'object{name: non-empty-string, age?: int}'];
        yield 'file with relative refs' => ['validateFile', self::SCHEMAS . '/refs/main.json', 'object{name: non-empty-string, age?: int}'];
        yield 'file that does not exist' => ['validateFile', self::SCHEMAS . '/missing.json', null];
        yield 'file that is not valid JSON' => ['validateFile', self::SCHEMAS . '/broken.json', null];
        yield 'json' => ['validateJson', '{"type": "string"}', 'string'];
        yield 'json that is not valid' => ['validateJson', '{', null];
    }

    #[DataProvider('provideSchemas')]
    public function testGetTypeFromMethodCall(string $method, string $schema, ?string $expected): void
    {
        $type = $this->createExtension()->getTypeFromMethodCall(
            $this->createMethod($method),
            $this->createCall($method, new Arg(new String_($schema))),
            $this->createScope(),
        );

        $this->assertSame($expected, $type instanceof Type ? $type->describe(VerbosityLevel::precise()) : null);
    }

    public function testItDoesNotNarrowTheTypeForAnUnknownSchema(): void
    {
        $type = $this->createExtension()->getTypeFromMethodCall(
            $this->createMethod('validateJson'),
            $this->createCall('validateJson', new Arg(new Variable('schema'))),
            $this->createScope(),
        );

        $this->assertNotInstanceOf(Type::class, $type);
    }

    public function testItUnitesTheTypesOfSeveralPossibleSchemas(): void
    {
        $scope = $this->createScope(new UnionType([new ConstantStringType('{"type": "string"}'), new ConstantStringType('{"type": "integer"}')]));

        $type = $this->createExtension()->getTypeFromMethodCall(
            $this->createMethod('validateJson'),
            $this->createCall('validateJson', new Arg(new Variable('schema'))),
            $scope,
        );

        $this->assertInstanceOf(Type::class, $type);
        $this->assertSame('int|string', $type->describe(VerbosityLevel::precise()));
    }

    public function testItTracksEveryReadSchemaFileAsDependency(): void
    {
        $tracked = [];
        $schemas = (string) \realpath(self::SCHEMAS);

        $this->createExtension()->getTypeFromMethodCall(
            $this->createMethod('validateFile'),
            $this->createCall('validateFile', new Arg(new String_(self::SCHEMAS . '/refs/main.json'))),
            $this->createScope(null, $tracked),
        );

        $this->assertSame([
            self::SCHEMAS . '/refs/main.json',
            $schemas . '/refs/defs/name.json',
            $schemas . '/refs/../shared/age.json',
        ], $tracked);
    }

    public function testItTracksAMissingSchemaFileAsDependency(): void
    {
        $tracked = [];

        $this->createExtension()->getTypeFromMethodCall(
            $this->createMethod('validateFile'),
            $this->createCall('validateFile', new Arg(new String_(self::SCHEMAS . '/missing.json'))),
            $this->createScope(null, $tracked),
        );

        $this->assertSame([self::SCHEMAS . '/missing.json'], $tracked);
    }

    private function createExtension(): SchemaValidatorReturnTypeExtension
    {
        return new SchemaValidatorReturnTypeExtension(new SchemaTypeMapper(), new SchemaArgumentResolver());
    }

    private function createMethod(string $name): MethodReflection
    {
        $method = $this->createStub(MethodReflection::class);
        $method->method('getName')->willReturn($name);

        return $method;
    }

    private function createCall(string $method, Arg $schema): MethodCall
    {
        return new MethodCall(new Variable('validator'), $method, [new Arg(new Variable('data')), $schema]);
    }

    /**
     * @param Type|null    $variableType the type of every variable, a plain string by default
     * @param list<string> $tracked      receives the tracked file dependencies
     *
     * @return Scope&DependencyTracker
     */
    private function createScope(?Type $variableType = null, array &$tracked = []): Scope
    {
        /** @var Stub&Scope&DependencyTracker $scope */
        $scope = $this->createStubForIntersectionOfInterfaces([Scope::class, DependencyTracker::class]);
        $scope->method('trackFileDependency')->willReturnCallback(static function (string $file) use (&$tracked): void {
            $tracked[] = $file;
        });
        $scope->method('getType')->willReturnCallback(
            static fn(object $expr): Type => $expr instanceof String_ ? new ConstantStringType($expr->value) : ($variableType ?? new StringType()),
        );

        return $scope;
    }
}
