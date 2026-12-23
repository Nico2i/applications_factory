<?php

namespace App\Enum;

enum Frontend: string
{
    case Twig = 'twig';
    case Vue = 'vue';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Twig => 'Twig',
            self::Vue => 'VueJS 3',
            self::None => 'Aucun (API seule)',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Twig => 'Pages rendues par Symfony, sans Node.js.',
            self::Vue => 'Interface VueJS compilée par Vite, servie par Symfony.',
            self::None => 'Le projet expose uniquement des services.',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Twig => 'layout-template',
            self::Vue => 'app-window',
            self::None => 'braces',
        };
    }
}
