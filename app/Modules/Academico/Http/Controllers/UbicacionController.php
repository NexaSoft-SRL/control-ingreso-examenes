<?php

declare(strict_types=1);

namespace App\Modules\Academico\Http\Controllers;

use App\Modules\Academico\Application\Actions\CrearAmbiente;
use App\Modules\Academico\Application\Queries\ListarAulas;
use App\Modules\Academico\Application\Queries\ListarEdificios;
use App\Modules\Academico\Domain\Exceptions\AmbienteYaExisteException;
use App\Modules\Academico\Http\Requests\CrearAmbienteRequest;
use App\Modules\Academico\Http\Requests\FiltroUbicacionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Rutas 28 y 29: edificios del campus y aulas.
 */
final class UbicacionController
{
    public function edificios(FiltroUbicacionRequest $request, ListarEdificios $listar): JsonResponse
    {
        // Los edificios cambian solo al importar: el navegador puede
        // guardarlos una hora.
        return response()
            ->json($listar->execute($request->facultad()))
            ->header('Cache-Control', 'private, max-age=3600');
    }

    public function aulas(FiltroUbicacionRequest $request, ListarAulas $listar): JsonResponse
    {
        return response()->json([
            'data' => $listar->execute($request->facultad(), $request->soloUbicadas()),
        ]);
    }

    /**
     * La administración suma un ambiente (cancha, coliseo, auditorio…).
     */
    public function crear(CrearAmbienteRequest $request, CrearAmbiente $crear): JsonResponse
    {
        $usuarioId = Auth::id();

        try {
            $ambiente = $crear->execute(
                $request->nombre(),
                $request->tipo(),
                $request->edificioId(),
                $request->facultadId(),
                $request->piso(),
                is_int($usuarioId) ? $usuarioId : 0,
            );
        } catch (AmbienteYaExisteException $error) {
            return response()->json([
                'message' => $error->getMessage(),
                'errors' => ['nombre' => [$error->getMessage()]],
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['data' => $ambiente], Response::HTTP_CREATED);
    }
}
