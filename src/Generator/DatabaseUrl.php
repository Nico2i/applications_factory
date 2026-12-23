<?php

namespace App\Generator;

use App\Entity\DatabaseConnection;
use App\Enum\DatabaseDriver;

final class DatabaseUrl
{
    public static function envName(string $connection): string
    {
        return 'default' === $connection ? 'DATABASE_URL' : 'DATABASE_'.strtoupper($connection).'_URL';
    }

    public static function build(DatabaseConnection $c): string
    {
        if (DatabaseDriver::Sqlite === $c->driver) {
            return 'sqlite:///%kernel.project_dir%/var/'.$c->databaseName;
        }

        return self::compose($c->driver, (string) $c->username, (string) $c->password, (string) $c->host, $c->port, (string) $c->databaseName, $c->serverVersion);
    }

    /** Valeur factice pour le .env commité : aucun identifiant réel ne doit y figurer. */
    public static function placeholder(DatabaseDriver $driver, string $database, ?string $serverVersion): string
    {
        if (DatabaseDriver::Sqlite === $driver) {
            return 'sqlite:///%kernel.project_dir%/var/'.$database;
        }

        return self::compose($driver, 'app', 'a-remplacer', '127.0.0.1', null, $database, $serverVersion);
    }

    private static function compose(DatabaseDriver $driver, string $user, #[\SensitiveParameter] string $password, string $host, ?int $port, string $database, ?string $serverVersion): string
    {
        $query = [];
        if (DatabaseDriver::Oracle === $driver) {
            // Le nom saisi est un service Oracle, pas un SID.
            $query['service'] = '1';
        }
        if (null !== $version = $serverVersion ?? $driver->defaultServerVersion()) {
            $query['serverVersion'] = $version;
        }
        $charset = match ($driver) {
            DatabaseDriver::Mysql => 'utf8mb4',
            DatabaseDriver::Postgresql => 'utf8',
            DatabaseDriver::Oracle => 'AL32UTF8',
            default => null,
        };
        if (null !== $charset) {
            $query['charset'] = $charset;
        }

        return \sprintf(
            '%s://%s:%s@%s:%d/%s%s',
            $driver->value,
            rawurlencode($user),
            rawurlencode($password),
            $host,
            $port ?? $driver->defaultPort(),
            rawurlencode($database),
            $query ? '?'.http_build_query($query) : '',
        );
    }
}
