<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit\PHPStan;

use Art4\PhpstanJsonSchemaValidator\PHPStan\UnmappedKeywords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnmappedKeywords::class)]
final class UnmappedKeywordsTest extends TestCase
{
    public function testItListsEveryEntryOnceInTheOrderItWasFound(): void
    {
        $unmapped = new UnmappedKeywords();

        $this->assertSame([], $unmapped->all());

        $unmapped->add('pattern');
        $unmapped->add('format');
        $unmapped->add('pattern');
        $unmapped->add('123');

        $this->assertSame(['pattern', 'format', '123'], $unmapped->all());
    }
}
