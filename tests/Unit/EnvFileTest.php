<?php

namespace App\Tests\Unit;

use App\Generator\EnvFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

final class EnvFileTest extends TestCase
{
    /** @return iterable<array{string}> */
    public static function values(): iterable
    {
        yield [''];
        yield ['simple'];
        yield ['avec espace # et dièse'];
        yield ['p$a$${HOME}`id`$(id)'];
        yield ['gui"llemets\\et\\\\barres'];
        yield ["l'apostrophe \$HOME \"et\" \\ le reste `id`"];
        yield ['mysql://u:p%40ss%27@h:3306/db?serverVersion=8.0.32&charset=utf8mb4'];
    }

    #[DataProvider('values')]
    public function testDotenvReadsBackTheExactValue(string $value): void
    {
        self::assertSame(['CLE' => $value], (new Dotenv())->parse(EnvFile::render(['CLE' => $value])));
    }

    public function testParse(): void
    {
        self::assertSame(['A' => '1', 'B' => 'x y'], EnvFile::parse("A=1\n\n# commentaire\r\nB=\"x y\""));
        self::assertSame('pas bon', EnvFile::firstInvalidLine("A=1\npas bon"));
        self::assertNull(EnvFile::firstInvalidLine(null));
    }
}
