<?php

namespace App\Tests\Unit;

use App\Entity\DatabaseConnection;
use App\Enum\DatabaseDriver;
use App\Generator\DatabaseUrl;
use Doctrine\DBAL\Tools\DsnParser;
use PHPUnit\Framework\TestCase;

final class DatabaseUrlTest extends TestCase
{
    public function testSpecialCharactersSurviveTheRoundTrip(): void
    {
        $c = new DatabaseConnection();
        $c->driver = DatabaseDriver::Mysql;
        $c->host = 'db.example.org';
        $c->databaseName = 'ma_base';
        $c->username = 'app@site';
        $c->password = 'p@ss/w:rd#%é?&';

        $params = (new DsnParser(['mysql' => 'pdo_mysql']))->parse(DatabaseUrl::build($c));

        self::assertSame('app@site', $params['user']);
        self::assertSame('p@ss/w:rd#%é?&', $params['password']);
        self::assertSame(3306, $params['port']);
        self::assertSame('ma_base', $params['dbname']);
        self::assertSame('utf8mb4', $params['charset']);
    }

    public function testEnvNames(): void
    {
        self::assertSame('DATABASE_URL', DatabaseUrl::envName('default'));
        self::assertSame('DATABASE_PAIE_URL', DatabaseUrl::envName('paie'));
    }
}
