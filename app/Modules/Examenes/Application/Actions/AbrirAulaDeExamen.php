<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Actions;

use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\Contracts\AperturaDeAulaGateway;
use App\Modules\Examenes\Application\Contracts\EquipoDeExamenGateway;
use App\Modules\Examenes\Domain\Exceptions\DatoInvalidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;

/**
 * El dia del examen, quien lo atiende abre un aula: queda a su cargo y desde
 * ese momento se escanea ahi. Cualquiera del equipo (el docente del examen o
 * quien ya atiende un aula) puede abrir las que haga falta.
 */
final readonly class AbrirAulaDeExamen
{
    public function __construct(
        private AperturaDeAulaGateway $apertura,
        private AlcanceExamenGateway $alcance,
        private EquipoDeExamenGateway $equipo,
    ) {}

    /**
     * @return bool falso si el examen no existe
     *
     * @throws ExamenAjenoException
     * @throws DatoInvalidoException
     */
    public function execute(int $examenId, int $aulaId, int $usuarioId): bool
    {
        $examen = $this->apertura->examen($examenId);

        if ($examen === null) {
            return false;
        }

        if (! $this->alcance->esDocenteDelExamen($usuarioId, $examenId)
            && ! $this->equipo->estaEnElEquipo($examenId, $usuarioId)) {
            throw new ExamenAjenoException;
        }

        if ($examen['finalizado'] || $examen['fecha'] !== now()->toDateString()) {
            throw new DatoInvalidoException('aula_id', 'Las aulas se abren el día del examen, mientras no haya terminado.');
        }

        if (! $this->apertura->existeAula($aulaId)) {
            throw new DatoInvalidoException('aula_id', 'El aula no existe.');
        }

        if (in_array($aulaId, $examen['aulas'], true)) {
            throw new DatoInvalidoException('aula_id', 'El aula ya está abierta para este examen.');
        }

        $this->apertura->abrir($examenId, $aulaId, $usuarioId);

        return true;
    }
}
