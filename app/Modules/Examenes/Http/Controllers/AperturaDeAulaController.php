<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Http\Controllers;

use App\Modules\Examenes\Application\Actions\AbrirAulaDeExamen;
use App\Modules\Examenes\Application\Queries\ConsultarAulasDisponibles;
use App\Modules\Examenes\Application\Queries\ListarExamenesPorAbrir;
use App\Modules\Examenes\Domain\Exceptions\DatoInvalidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Examenes\Http\Requests\AbrirAulaRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Las aulas que se confirman el dia del examen: cuales examenes las esperan,
 * cuales aulas hay para abrir y la apertura misma.
 */
final class AperturaDeAulaController
{
    use RespuestasDeExamen;

    public function porAbrir(ListarExamenesPorAbrir $listar): JsonResponse
    {
        return response()->json(['data' => $listar->execute($this->usuarioId())]);
    }

    public function disponibles(int $examen, ConsultarAulasDisponibles $consultar): JsonResponse
    {
        try {
            $datos = $consultar->execute($examen, $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        }

        return $datos === null
            ? $this->noEncontrado()
            : response()->json(['data' => $datos['aulas']]);
    }

    public function abrir(AbrirAulaRequest $request, int $examen, AbrirAulaDeExamen $abrir): JsonResponse
    {
        try {
            $abierto = $abrir->execute($examen, $request->aulaId(), $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (DatoInvalidoException $error) {
            return $this->invalido($error);
        }

        return $abierto
            ? response()->json(['message' => 'Aula abierta.', 'aula_id' => $request->aulaId()], Response::HTTP_CREATED)
            : $this->noEncontrado();
    }
}
