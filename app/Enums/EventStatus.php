<?php

namespace App\Enums;

enum EventStatus: string
{
    case Configuration = 'configuration';
    case Registration = 'registration';
    case Drawing = 'drawing';
    case Finished = 'finished';

    public function acceptsParticipants(): bool
    {
        return in_array($this, [self::Configuration, self::Registration], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Configuration => 'En configuración',
            self::Registration => 'Registro abierto',
            self::Drawing => 'Registro cerrado',
            self::Finished => 'Finalizado',
        };
    }
}
