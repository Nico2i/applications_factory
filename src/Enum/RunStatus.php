<?php

namespace App\Enum;

enum RunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Success = 'success';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente',
            self::Running => 'En cours',
            self::Success => 'Réussie',
            self::Failed => 'En échec',
        };
    }

    public function isFinished(): bool
    {
        return self::Success === $this || self::Failed === $this;
    }
}
