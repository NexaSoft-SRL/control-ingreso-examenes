<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Actions;

use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\Contracts\ExamenGateway;
use App\Modules\Examenes\Domain\Exceptions\DatoInvalidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenNoAbiertoException;

/**
 * Un docente del examen lo alarga cuando se extiende: el cierre automatico se
 * corre esos minutos. Tiene un tope para que no se vuelva una forma de dejarlo
 * abierto sin fin; ahi hay que finalizarlo.
 */
final readonly class ExtenderExamen
{
    public const TOPE_MINUTOS = 240;

    public function __construct(
        private ExamenGateway $examenes,
        private AlcanceExamenGateway $alcance,
    ) {}

    /**
     * Null si el examen no existe; si no, lo extendido en total.
     *
     * @throws ExamenAjenoException
     * @throws ExamenNoAbiertoException
     * @throws DatoInvalidoException
     */
    public function execute(int $examenId, int $usuarioId, int $minutos): ?int
    {
        if (! $this->examenes->existe($examenId)) {
            return null;
        }

        if (! $this->alcance->esDocenteDelExamen($usuarioId, $examenId)) {
            throw new ExamenAjenoException;
        }

        if ($minutos < 5 || $minutos > 120) {
            throw new DatoInvalidoException('minutos', 'Entre 5 y 120 minutos.');
        }

        $actual = $this->examenes->actual($examenId);

        if ($actual !== null && $actual->extendidoMinutos + $minutos > self::TOPE_MINUTOS) {
            throw new DatoInvalidoException('minutos', 'Ya no se puede extender más: finalice el examen.');
        }

        return $this->examenes->extender($examenId, $usuarioId, $minutos)
            ?? throw new ExamenNoAbiertoException;
    }
}
