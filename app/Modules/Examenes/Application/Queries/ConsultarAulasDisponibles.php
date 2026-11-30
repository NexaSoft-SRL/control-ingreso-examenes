<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Queries;

use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\Contracts\AperturaDeAulaGateway;
use App\Modules\Examenes\Application\Contracts\EquipoDeExamenGateway;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;

/**
 * Las aulas para abrir en el examen: cada una con su ubicacion, si esta libre
 * a la hora del examen y, si no, por que. Las del examen ya abiertas se marcan.
 */
final readonly class ConsultarAulasDisponibles
{
    public function __construct(
        private AperturaDeAulaGateway $apertura,
        private AlcanceExamenGateway $alcance,
        private EquipoDeExamenGateway $equipo,
        private ConsultarOpcionesDeAulas $opciones,
    ) {}

    /**
     * @return array{aulas: list<array{id: int, nombre: string, edificio_id: int|null, edificio: string|null, piso: string|null, facultad: string|null, abierta: bool, sugerida: bool, libre: bool, motivo: string|null}>}|null
     *                                                                                                                                                                                                                          nulo si el examen no existe
     *
     * @throws ExamenAjenoException
     */
    public function execute(int $examenId, int $usuarioId): ?array
    {
        $examen = $this->apertura->examen($examenId);

        if ($examen === null) {
            return null;
        }

        if (! $this->alcance->esDocenteDelExamen($usuarioId, $examenId)
            && ! $this->equipo->estaEnElEquipo($examenId, $usuarioId)) {
            throw new ExamenAjenoException;
        }

        $opciones = $this->opciones->execute(
            $examen['grupos'],
            $examen['fecha'],
            $examen['hora'],
            $examen['duracion'],
            $examenId,
        );

        $aulas = [];

        foreach ($this->apertura->catalogo() as $aula) {
            $motivo = null;

            foreach ($opciones->clases[$aula['id']] ?? [] as $clase) {
                if (! $clase['propio']) {
                    $motivo = 'Clase de '.$clase['asignatura'];

                    break;
                }
            }

            $examenesDelAula = $opciones->compartidas[$aula['id']] ?? [];

            if ($motivo === null && $examenesDelAula !== []) {
                $motivo = 'Examen de '.$examenesDelAula[0];
            }

            $aulas[] = [
                ...$aula,
                'abierta' => in_array($aula['id'], $examen['aulas'], true),
                'sugerida' => in_array($aula['id'], $opciones->sugeridas, true),
                'libre' => $motivo === null,
                'motivo' => $motivo,
            ];
        }

        return ['aulas' => $aulas];
    }
}
