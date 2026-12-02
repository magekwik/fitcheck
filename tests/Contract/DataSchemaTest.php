<?php

declare(strict_types=1);

namespace Magekwik\FitCheck\Tests\Contract;

use Magekwik\FitCheck\Data\DataPaths;
use Magekwik\FitCheck\Data\SchemaValidator;
use PHPUnit\Framework\TestCase;

final class DataSchemaTest extends TestCase
{
    public function testBundledMatrixMatchesItsSchema(): void
    {
        $dir = DataPaths::bundledDir();
        self::assertSame([], SchemaValidator::errors((string) file_get_contents($dir . '/matrix.json'), $dir . '/matrix.schema.json'));
    }

    public function testBundledEolDataMatchesItsSchema(): void
    {
        $dir = DataPaths::bundledDir();
        self::assertSame([], SchemaValidator::errors((string) file_get_contents($dir . '/eol.json'), $dir . '/eol.schema.json'));
    }

    public function testMatrixSchemaRejectsInventedShapes(): void
    {
        $dir = DataPaths::bundledDir();
        $bad = '{"schema":1,"generated":"2026-12-02","lines":{},"distributions":{},"versions":{"2.4.9":{"line":"2.4.9","supported":{"php":["latest"]},"installable":{"php":null},"verified":false}}}';
        self::assertNotSame([], SchemaValidator::errors($bad, $dir . '/matrix.schema.json'));
    }
}
