<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\DTOs;

/**
 * Algo cambio en un examen que sus estudiantes deben saber. Se emite como
 * evento y quien envia correos (Ingreso) decide a quienes avisar: los
 * habilitados del examen, o solo `$estudiantes` si viene la lista.
 */
final readonly class CambioDeExamenData
{
    public const POSTERGADO = 'POSTERGADO';

    public const REPROGRAMADO = 'REPROGRAMADO';

    public const CANCELADO = 'CANCELADO';

    public const AULA_QUITADA = 'AULA_QUITADA';

    public const AULA_ASIGNADA = 'AULA_ASIGNADA';

    /**
     * @param  self::*  $tipo
     * @param  list<int>|null  $estudiantes  nulo = todos los habilitados
     */
    public function __construct(
        public int $examenId,
        public string $tipo,
        public ?string $motivo = null,
        public ?string $fechaAnterior = null,
        public ?string $horaAnterior = null,
        public ?int $duracionAnterior = null,
        public ?array $estudiantes = null,
    ) {}
}
