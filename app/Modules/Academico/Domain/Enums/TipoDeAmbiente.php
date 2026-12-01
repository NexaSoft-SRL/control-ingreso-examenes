<?php

declare(strict_types=1);

namespace App\Modules\Academico\Domain\Enums;

/**
 * Qué clase de lugar es un ambiente de examen. Las que importa la oferta
 * son aulas; la administración suma el resto.
 */
enum TipoDeAmbiente: string
{
    case Aula = 'AULA';
    case Auditorio = 'AUDITORIO';
    case Coliseo = 'COLISEO';
    case Cancha = 'CANCHA';
    case Otro = 'OTRO';

    /**
     * @return list<string>
     */
    public static function valores(): array
    {
        return array_map(
            static fn (self $tipo): string => $tipo->value,
            self::cases(),
        );
    }

    public function etiqueta(): string
    {
        return match ($this) {
            self::Aula => 'Aula',
            self::Auditorio => 'Auditorio',
            self::Coliseo => 'Coliseo',
            self::Cancha => 'Cancha',
            self::Otro => 'Otro',
        };
    }
}
