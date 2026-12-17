<?php

declare(strict_types=1);

namespace Art4\PhpstanJsonSchemaValidator\Tests\Unit\PHPStan;

use Art4\PhpstanJsonSchemaValidator\PHPStan\LoadedFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LoadedFiles::class)]
final class LoadedFilesTest extends TestCase
{
    public function testItStartsEmpty(): void
    {
        $this->assertSame([], (new LoadedFiles())->all());
    }

    public function testItListsEveryPathOnceInTheOrderItWasAdded(): void
    {
        $files = new LoadedFiles();
        $files->add('/b.json');
        $files->add('/a.json');
        $files->add('/b.json');
        $files->add('123');

        $this->assertSame(['/b.json', '/a.json', '123'], $files->all());
    }
}
