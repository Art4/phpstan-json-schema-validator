<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit;

use Art4\PhpstanJsonSchemaValidator\NumberNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(NumberNormalizer::class)]
final class NumberNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function provideData(): iterable
    {
        yield 'integral float' => [1.0, 1];
        yield 'negative integral float' => [-3.0, -3];
        yield 'negative zero' => [-0.0, 0];
        yield 'float with a fraction' => [1.5, 1.5];
        yield 'integer' => [7, 7];
        yield 'float beyond the integer range' => [1.0E+20, 1.0E+20];
        yield 'float beyond the negative integer range' => [-1.0E+20, -1.0E+20];
        yield 'string' => ['1.0', '1.0'];
        yield 'null' => [null, null];
        yield 'bool' => [true, true];
        yield 'list' => [[1.0, 2.5, 'a'], [1, 2.5, 'a']];
        yield 'nested list' => [[[3.0]], [[3]]];
        yield 'empty array' => [[], []];
    }

    #[DataProvider('provideData')]
    public function testNormalize(mixed $data, mixed $expected): void
    {
        $this->assertSame($expected, (new NumberNormalizer())->normalize($data));
    }

    public function testItNormalizesObjectsRecursivelyWithoutModifyingTheOriginal(): void
    {
        $original = \json_decode('{"a": 1.0, "b": {"c": [2.0, 2.5]}, "d": "x", "0": 4.0}');

        $normalized = (new NumberNormalizer())->normalize($original);

        $this->assertEquals(\json_decode('{"a": 1, "b": {"c": [2, 2.5]}, "d": "x", "0": 4}'), $normalized);
        $this->assertSame(1, $normalized->a); // @phpstan-ignore property.nonObject
        $this->assertNotSame($original, $normalized);
        $this->assertIsFloat($original->a);
    }

    public function testIsIntegral(): void
    {
        $numbers = new NumberNormalizer();

        $this->assertTrue($numbers->isIntegral(2.0));
        $this->assertFalse($numbers->isIntegral(2.5));
        $this->assertFalse($numbers->isIntegral(9.2233720368547758E+18));
        $this->assertTrue($numbers->isIntegral(-9.2233720368547758E+18));
        $this->assertFalse($numbers->isIntegral(NAN));
        $this->assertFalse($numbers->isIntegral(INF));
    }
}
