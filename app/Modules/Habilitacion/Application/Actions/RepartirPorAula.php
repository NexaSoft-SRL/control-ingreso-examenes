<?php

declare(strict_types=1);

namespace App\Modules\Habilitacion\Application\Actions;

use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\DTOs\CambioDeExamenData;
use App\Modules\Habilitacion\Application\Contracts\HabilitacionGateway;
use App\Modules\Habilitacion\Application\Contracts\RepartoGateway;
use App\Modules\Habilitacion\Application\DTOs\RepartoData;
use App\Modules\Habilitacion\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Habilitacion\Domain\Exceptions\ExamenSinAulasException;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * «Repartir»: los habilitados sin aula van al aula con menos asignados. Se
 * emite para que quienes recibieron su aula puedan enterarse; Ingreso solo
 * avisa si el examen es en los proximos dias.
 */
final readonly class RepartirPorAula
{
    public function __construct(
        private RepartoGateway $reparto,
        private HabilitacionGateway $habilitaciones,
        private AlcanceExamenGateway $alcance,
        private Dispatcher $eventos,
    ) {}

    /**
     * @throws ExamenAjenoException
     * @throws ExamenSinAulasException
     */
    public function execute(int $examenId, int $usuarioId): RepartoData
    {
        if (! $this->alcance->esDocenteDelExamen($usuarioId, $examenId)) {
            throw new ExamenAjenoException;
        }

        $this->habilitaciones->aplicarPlazosDeFoto($examenId, now()->toDateString());

        if ($this->reparto->porAula($examenId) === []) {
            throw new ExamenSinAulasException;
        }

        $resultado = $this->reparto->repartir($examenId, $usuarioId);

        if ($resultado->repartidos > 0) {
            $this->eventos->dispatch(new CambioDeExamenData(
                $examenId,
                CambioDeExamenData::AULA_ASIGNADA,
                estudiantes: $resultado->ubicados,
            ));
        }

        return $resultado;
    }
}
