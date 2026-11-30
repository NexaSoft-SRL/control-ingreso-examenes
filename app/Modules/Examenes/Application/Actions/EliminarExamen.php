<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Actions;

use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\Contracts\ExamenGateway;
use App\Modules\Examenes\Application\DTOs\CambioDeExamenData;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenConIngresosException;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Solo quien registro el examen lo elimina, y solo mientras la puerta no
 * haya dejado historia (ingresos o incidencias). El aviso a los estudiantes se
 * emite antes de borrar: despues ya no habria a quien avisar.
 */
final readonly class EliminarExamen
{
    public function __construct(
        private ExamenGateway $examenes,
        private AlcanceExamenGateway $alcance,
        private Dispatcher $eventos,
    ) {}

    /**
     * @throws ExamenAjenoException
     * @throws ExamenConIngresosException
     */
    public function execute(int $examenId, int $usuarioId): bool
    {
        if (! $this->examenes->existe($examenId)) {
            return false;
        }

        if (! $this->alcance->loRegistro($usuarioId, $examenId)) {
            throw new ExamenAjenoException;
        }

        if ($this->examenes->tieneIngresos($examenId) || $this->examenes->tieneIncidencias($examenId)) {
            throw new ExamenConIngresosException;
        }

        $this->eventos->dispatch(new CambioDeExamenData($examenId, CambioDeExamenData::CANCELADO));

        return $this->examenes->eliminar($examenId, $usuarioId);
    }
}
