<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit\PHPStan;

use Art4\PhpstanJsonSchemaValidator\PHPStan\SchemaArgumentResolver;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\MagicConst\Dir;
use PhpParser\Node\Scalar\String_;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Constant\ConstantStringType;
use PHPStan\Type\StringType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SchemaArgumentResolver::class)]
/**
 * Tests build PHPStan and php-parser objects by nature, so the coupling limit does not apply to them.
 *
 * @SuppressWarnings("PHPMD.CouplingBetweenObjects")
 */
final class SchemaArgumentResolverTest extends TestCase
{
    /**
     * @return iterable<string, array{list<Arg>, list<string>}>
     */
    public static function provideArguments(): iterable
    {
        $data = new Arg(new Variable('data'));
        $path = new String_('/schemas/person.json');

        yield 'constant string' => [[$data, new Arg($path)], ['/schemas/person.json']];
        yield '__DIR__ and a constant string' => [[$data, new Arg(new Concat(new Dir(), new String_('/person.json')))], ['/project/src/person.json']];
        yield 'two concatenations' => [
            [$data, new Arg(new Concat(new Concat(new Dir(), new String_('/schemas')), new String_('/person.json')))],
            ['/project/src/schemas/person.json'],
        ];
        yield 'named argument' => [[$data, new Arg($path, name: new Identifier('schemaPath'))], ['/schemas/person.json']];
        yield 'all arguments named' => [
            [new Arg(new Variable('data'), name: new Identifier('data')), new Arg($path, name: new Identifier('schemaPath'))],
            ['/schemas/person.json'],
        ];
        yield 'one of several constant strings' => [[$data, new Arg(new Variable('either'))], ['/a.json', '/b.json']];
        yield 'several constant strings in a concatenation' => [
            [$data, new Arg(new Concat(new Dir(), new Variable('either')))],
            ['/project/src/a.json', '/project/src/b.json'],
        ];
        yield 'unknown value' => [[$data, new Arg(new Variable('unknown'))], []];
        yield '__DIR__ and an unknown value' => [[$data, new Arg(new Concat(new Dir(), new Variable('unknown')))], []];
        yield 'no schema argument' => [[$data], []];
        yield 'unrelated named argument' => [[$data, new Arg($path, name: new Identifier('other'))], []];
    }

    public function testParameterOf(): void
    {
        $resolver = new SchemaArgumentResolver();

        $this->assertSame('schemaPath', $resolver->parameterOf('validateFile'));
        $this->assertSame('schemaJson', $resolver->parameterOf('validateJson'));
        $this->assertNull($resolver->parameterOf('somethingElse'));
    }

    /**
     * @param list<Arg>    $args
     * @param list<string> $expected
     */
    #[DataProvider('provideArguments')]
    public function testResolve(array $args, array $expected): void
    {
        $call = new MethodCall(new Variable('validator'), 'validateFile', $args);

        $this->assertSame($expected, (new SchemaArgumentResolver())->resolve($call, 'schemaPath', $this->createScope()));
    }

    private function createScope(): Scope
    {
        $scope = $this->createStub(Scope::class);
        $scope->method('getFile')->willReturn('/project/src/some-file.php');
        $scope->method('getType')->willReturnCallback(static function (object $expr): Type {
            if ($expr instanceof String_) {
                return new ConstantStringType($expr->value);
            }

            if ($expr instanceof Variable && $expr->name === 'either') {
                return new UnionType([new ConstantStringType('/a.json'), new ConstantStringType('/b.json')]);
            }

            return new StringType();
        });

        return $scope;
    }
}
