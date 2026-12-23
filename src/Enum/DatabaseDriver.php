<?php

namespace App\Enum;

enum DatabaseDriver: string
{
    case Postgresql = 'postgresql';
    case Mysql = 'mysql';
    case Oracle = 'oci8';
    case Sqlsrv = 'sqlsrv';
    case Sqlite = 'sqlite';

    public function label(): string
    {
        return match ($this) {
            self::Postgresql => 'PostgreSQL',
            self::Mysql => 'MySQL / MariaDB',
            self::Oracle => 'Oracle',
            self::Sqlsrv => 'SQL Server',
            self::Sqlite => 'SQLite',
        };
    }

    public function defaultPort(): ?int
    {
        return match ($this) {
            self::Postgresql => 5432,
            self::Mysql => 3306,
            self::Oracle => 1521,
            self::Sqlsrv => 1433,
            self::Sqlite => null,
        };
    }

    public function defaultServerVersion(): ?string
    {
        return match ($this) {
            self::Postgresql => '16',
            self::Mysql => '8.0.32',
            self::Oracle => '19',
            default => null,
        };
    }

    public function phpExtension(): string
    {
        return match ($this) {
            self::Postgresql => 'pdo_pgsql',
            self::Mysql => 'pdo_mysql',
            self::Oracle => 'oci8',
            self::Sqlsrv => 'sqlsrv',
            self::Sqlite => 'pdo_sqlite',
        };
    }
}
