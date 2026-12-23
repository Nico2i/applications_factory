<?php

namespace App\Enum;

enum SsoMode: string
{
    case None = 'none';
    case Header = 'header';
    case Oidc = 'oidc';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Sans SSO',
            self::Header => 'LemonLDAP, en-tête HTTP',
            self::Oidc => 'LemonLDAP, OpenID Connect',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::None => 'L\'authentification reste à écrire dans l\'application.',
            self::Header => 'Le handler LemonLDAP protège le site et transmet l\'identifiant.',
            self::Oidc => 'L\'application dialogue avec le portail LemonLDAP.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::None => 'user',
            self::Header => 'shield-check',
            self::Oidc => 'key-round',
        };
    }
}
