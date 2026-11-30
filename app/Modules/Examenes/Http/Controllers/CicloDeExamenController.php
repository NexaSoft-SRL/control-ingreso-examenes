<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Http\Controllers;

use App\Modules\Examenes\Application\Actions\ExtenderExamen;
use App\Modules\Examenes\Application\Actions\PostergarExamen;
use App\Modules\Examenes\Domain\Exceptions\DatoInvalidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenConIngresosException;
use App\Modules\Examenes\Domain\Exceptions\ExamenNoAbiertoException;
use App\Modules\Examenes\Http\Requests\ExtenderExamenRequest;
use App\Modules\Examenes\Http\Requests\PostergarExamenRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/**
 * Lo que le pasa a un examen mas alla de su hora: se alarga o se posterga.
 */
final class CicloDeExamenController
{
    use RespuestasDeExamen;

    public function extender(ExtenderExamenRequest $request, int $examen, ExtenderExamen $extender): JsonResponse
    {
        try {
            $total = $extender->execute($examen, $this->usuarioId(), $request->minutos());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenNoAbiertoException) {
            return response()->json([
                'message' => 'El examen no está abierto: no se puede extender.',
                'codigo' => 'EXAMEN_NO_ABIERTO',
            ], Response::HTTP_CONFLICT);
        } catch (DatoInvalidoException $error) {
            return $this->invalido($error);
        }

        return $total === null
            ? $this->noEncontrado()
            : response()->json(['message' => 'Examen extendido.', 'extendido_minutos' => $total]);
    }

    public function postergar(PostergarExamenRequest $request, int $examen, PostergarExamen $postergar): JsonResponse
    {
        try {
            $hecho = $postergar->execute($examen, $this->usuarioId(), $request->motivo());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenConIngresosException) {
            return $this->conIngresos('El examen ya tiene ingresos: se tomó, no se puede postergar.');
        } catch (DatoInvalidoException $error) {
            return $this->invalido($error);
        }

        return $hecho
            ? response()->json(['message' => 'Examen postergado.'])
            : $this->noEncontrado();
    }
}
