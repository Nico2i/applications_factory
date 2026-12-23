<?php

namespace App\Enum;

/** Où en est un projet, tel que l'utilisateur le voit. */
enum ProjectState: string
{
    case Draft = 'brouillon';
    case Running = 'en-cours';
    case Failed = 'echec';
    case Delivered = 'livre';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Running => 'En cours',
            self::Failed => 'En échec',
            self::Delivered => 'Livré',
        };
    }

    public function plural(): string
    {
        return match ($this) {
            self::Draft => 'Brouillons',
            self::Delivered => 'Livrés',
            default => $this->label(),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Draft => 'circle-dashed',
            self::Running => 'loader',
            self::Failed => 'triangle-alert',
            self::Delivered => 'circle-check',
        };
    }
}
