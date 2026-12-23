<?php

namespace App\Enum;

enum Environment: string
{
    case Dev = 'dev';
    case Recette = 'recette';
    case Preprod = 'preprod';
    case Prod = 'prod';

    public function label(): string
    {
        return match ($this) {
            self::Dev => 'Développement',
            self::Recette => 'Recette',
            self::Preprod => 'Préproduction',
            self::Prod => 'Production',
        };
    }

    /** Valeur de APP_ENV sur le serveur : seul le développement garde les outils de débogage. */
    public function appEnv(): string
    {
        return self::Dev === $this ? 'dev' : 'prod';
    }
}
