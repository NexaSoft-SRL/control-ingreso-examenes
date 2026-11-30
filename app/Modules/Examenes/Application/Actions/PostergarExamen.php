<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Actions;

use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\Contracts\ExamenGateway;
use App\Modules\Examenes\Application\DTOs\CambioDeExamenData;
use App\Modules\Examenes\Domain\Exceptions\DatoInvalidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenConIngresosException;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Un docente del examen lo posterga: no se tomo. Solo si nadie ingreso; con
 * un ingreso, el examen se tomo y se finaliza. Queda cerrado hasta que se
 * reprograme (cambiar su dia u hora lo vuelve a dejar por tomar).
 */
final readonly class PostergarExamen
{
    public function __construct(
        private ExamenGateway $examenes,
        private AlcanceExamenGateway $alcance,
        private Dispatcher $eventos,
    ) {}

    /**
     * Falso si el examen no existe.
     *
     * @throws ExamenAjenoException
     * @throws ExamenConIngresosException
     * @throws DatoInvalidoException
     */
    public function execute(int $examenId, int $usuarioId, string $motivo): bool
    {
        if (! $this->examenes->existe($examenId)) {
            return false;
        }

        if (! $this->alcance->esDocenteDelExamen($usuarioId, $examenId)) {
            throw new ExamenAjenoException;
        }

        $motivo = trim($motivo);

        if (mb_strlen($motivo) < 3) {
            throw new DatoInvalidoException('motivo', 'Indique el motivo.');
        }

        if ($this->examenes->tieneIngresos($examenId)) {
            throw new ExamenConIngresosException;
        }

        if (! $this->examenes->postergar($examenId, $usuarioId, $motivo)) {
            throw new DatoInvalidoException('motivo', 'El examen ya está postergado.');
        }

        $this->eventos->dispatch(new CambioDeExamenData($examenId, CambioDeExamenData::POSTERGADO, $motivo));

        return true;
    }
}
