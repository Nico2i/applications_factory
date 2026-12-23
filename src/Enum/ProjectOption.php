<?php

namespace App\Enum;

enum ProjectOption: string
{
    case ApiPlatform = 'api_platform';
    case EasyAdmin = 'easyadmin';
    case Mailer = 'mailer';
    case Messenger = 'messenger';
    case Tests = 'tests';
    case Quality = 'quality';
    case GitlabCi = 'gitlab_ci';

    public function label(): string
    {
        return match ($this) {
            self::ApiPlatform => 'API Platform',
            self::EasyAdmin => 'EasyAdmin',
            self::Mailer => 'Envoi d\'e-mails',
            self::Messenger => 'Tâches asynchrones',
            self::Tests => 'Tests PHPUnit',
            self::Quality => 'Qualité de code',
            self::GitlabCi => 'Intégration continue GitLab',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::ApiPlatform => 'API REST documentée sous /api',
            self::EasyAdmin => 'Bundle d\'administration, nécessite une base de données',
            self::Mailer => 'Symfony Mailer',
            self::Messenger => 'Symfony Messenger',
            self::Tests => 'Avec un premier jeu de tests',
            self::Quality => 'PHPStan et PHP-CS-Fixer',
            self::GitlabCi => 'Fichier .gitlab-ci.yml prêt à l\'emploi',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::ApiPlatform => 'braces',
            self::EasyAdmin => 'list-checks',
            self::Mailer => 'mail',
            self::Messenger => 'workflow',
            self::Tests => 'flask-conical',
            self::Quality => 'sparkles',
            self::GitlabCi => 'git-branch',
        };
    }
}
