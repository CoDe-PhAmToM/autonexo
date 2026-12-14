<?php

namespace App\Support;

enum PlanComercial: string
{
    case Piloto = 'piloto';
    case Basico = 'basico';
    case Estandar = 'estandar';

    public const DIAS_PILOTO = 30;

    public function nombre(): string
    {
        return match ($this) {
            self::Piloto => 'Prueba piloto',
            self::Basico => 'Básico',
            self::Estandar => 'Estándar',
        };
    }

    public function tarifa(): int
    {
        return match ($this) {
            self::Piloto => 0,
            self::Basico => 250,
            self::Estandar => 450,
        };
    }

    public function usuarios(): ?int
    {
        return match ($this) {
            self::Piloto => null,
            self::Basico => 3,
            self::Estandar => 8,
        };
    }

    public function stock(): ?int
    {
        return match ($this) {
            self::Piloto => null,
            self::Basico => 30,
            self::Estandar => 80,
        };
    }

    public function incluyeAntiguedad(): bool
    {
        return $this !== self::Basico;
    }
}
