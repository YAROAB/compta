<?php

namespace App\Enums;

enum SensFlux: string
{
    use HasOptions;

    case Encaissement = 'encaissement';
    case Decaissement = 'decaissement';

    public function label(): string
    {
        return match ($this) {
            self::Encaissement => 'Encaissement',
            self::Decaissement => 'Décaissement',
        };
    }

    public function signe(): int
    {
        return $this === self::Encaissement ? 1 : -1;
    }
}
