<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Http\Controllers;

use App\Modules\Examenes\Application\Actions\ActualizarExamen;
use App\Modules\Examenes\Application\Actions\EliminarExamen;
use App\Modules\Examenes\Application\Actions\FinalizarExamen;
use App\Modules\Examenes\Application\Actions\ReanudarExamen;
use App\Modules\Examenes\Application\Actions\RegistrarExamen;
use App\Modules\Examenes\Application\Actions\SuspenderExamen;
use App\Modules\Examenes\Application\DTOs\AulaDetalleData;
use App\Modules\Examenes\Application\DTOs\EquipoDeExamenData;
use App\Modules\Examenes\Application\DTOs\ExamenDetalleData;
use App\Modules\Examenes\Application\DTOs\ExamenResumenData;
use App\Modules\Examenes\Application\DTOs\GrupoDeExamenData;
use App\Modules\Examenes\Application\DTOs\InvitacionDeExamenData;
use App\Modules\Examenes\Application\DTOs\NormaMarcadaData;
use App\Modules\Examenes\Application\DTOs\PersonaData;
use App\Modules\Examenes\Application\Queries\ConsultarExamen;
use App\Modules\Examenes\Application\Queries\ListarExamenesDelDocente;
use App\Modules\Examenes\Domain\Enums\TipoExamen;
use App\Modules\Examenes\Domain\Exceptions\DatoInvalidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenAjenoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenConIngresosException;
use App\Modules\Examenes\Domain\Exceptions\ExamenNoAbiertoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenNoSuspendidoException;
use App\Modules\Examenes\Domain\Exceptions\ExamenYaSuspendidoException;
use App\Modules\Examenes\Http\Requests\GuardarExamenRequest;
use App\Modules\Examenes\Http\Requests\ListarExamenesRequest;
use App\Modules\Examenes\Http\Requests\SuspenderExamenRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class ExamenController
{
    use RespuestasDeExamen;

    public function index(ListarExamenesRequest $request, ListarExamenesDelDocente $listar): JsonResponse
    {
        $listado = $listar->execute($this->usuarioId(), $request->periodo());

        return response()->json([
            'data' => array_map(
                fn (ExamenResumenData $examen): array => $this->resumen($examen),
                $listado->examenes,
            ),
            'meta' => [
                'periodo' => $listado->periodo,
                'hoy' => $listado->hoy,
                'hora_servidor' => $listado->horaServidor,
            ],
        ]);
    }

    public function tipos(): JsonResponse
    {
        return response()->json([
            'data' => array_map(
                static fn (TipoExamen $tipo): array => [
                    'valor' => $tipo->value,
                    'etiqueta' => $tipo->etiqueta(),
                ],
                TipoExamen::cases(),
            ),
        ]);
    }

    public function show(int $examen, ConsultarExamen $consultar): JsonResponse
    {
        try {
            $detalle = $consultar->execute($examen, $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        }

        if ($detalle === null) {
            return $this->noEncontrado();
        }

        return response()->json(['data' => $this->detalle($detalle)]);
    }

    public function store(GuardarExamenRequest $request, RegistrarExamen $registrar): JsonResponse
    {
        try {
            $detalle = $registrar->execute($request->toData(), $this->usuarioId());
        } catch (DatoInvalidoException $error) {
            return $this->invalido($error);
        }

        if ($detalle === null) {
            return $this->noEncontrado();
        }

        return response()->json([
            'data' => $this->detalle($detalle),
            'message' => 'Examen registrado.',
        ], Response::HTTP_CREATED);
    }

    public function update(GuardarExamenRequest $request, int $examen, ActualizarExamen $actualizar): JsonResponse
    {
        try {
            $detalle = $actualizar->execute($examen, $request->toData(), $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenConIngresosException) {
            return $this->conIngresos(
                'El examen ya tiene ingresos registrados: solo se pueden cambiar las normas y quién atiende cada aula.',
            );
        } catch (DatoInvalidoException $error) {
            return $this->invalido($error);
        }

        if ($detalle === null) {
            return $this->noEncontrado();
        }

        return response()->json([
            'data' => $this->detalle($detalle),
            'message' => 'Examen guardado.',
        ]);
    }

    public function destroy(int $examen, EliminarExamen $eliminar): JsonResponse|Response
    {
        try {
            $eliminado = $eliminar->execute($examen, $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenConIngresosException) {
            return $this->conIngresos(
                'El examen ya tiene ingresos o incidencias registrados: no se puede eliminar.',
            );
        }

        return $eliminado ? response()->noContent() : $this->noEncontrado();
    }

    public function finalizar(int $examen, FinalizarExamen $finalizar): JsonResponse
    {
        try {
            $cierre = $finalizar->execute($examen, $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenNoAbiertoException) {
            return response()->json([
                'message' => 'El examen no está abierto: no se puede finalizar.',
                'codigo' => 'EXAMEN_NO_ABIERTO',
            ], Response::HTTP_CONFLICT);
        }

        if ($cierre === null) {
            return $this->noEncontrado();
        }

        return response()->json([
            'message' => 'Examen finalizado.',
            'finalizado_en' => $cierre,
        ]);
    }

    public function suspender(SuspenderExamenRequest $request, int $examen, SuspenderExamen $suspender): JsonResponse
    {
        try {
            $instante = $suspender->execute(
                $examen,
                $this->usuarioId(),
                $request->motivo(),
                $request->descripcion()
            );
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenNoAbiertoException) {
            return response()->json([
                'message' => 'Solo se suspende un examen abierto.',
                'codigo' => 'EXAMEN_NO_ABIERTO',
            ], Response::HTTP_CONFLICT);
        } catch (ExamenYaSuspendidoException) {
            return response()->json([
                'message' => 'El examen ya está suspendido.',
                'codigo' => 'EXAMEN_SUSPENDIDO',
            ], Response::HTTP_CONFLICT);
        }

        if ($instante === null) {
            return $this->noEncontrado();
        }

        return response()->json([
            'message' => 'Examen suspendido.',
            'suspendido_en' => $instante,
        ]);
    }

    public function reanudar(int $examen, ReanudarExamen $reanudar): JsonResponse
    {
        try {
            $instante = $reanudar->execute($examen, $this->usuarioId());
        } catch (ExamenAjenoException) {
            return $this->ajeno();
        } catch (ExamenNoSuspendidoException) {
            return response()->json([
                'message' => 'El examen no está suspendido.',
                'codigo' => 'EXAMEN_NO_SUSPENDIDO',
            ], Response::HTTP_CONFLICT);
        }

        if ($instante === null) {
            return $this->noEncontrado();
        }

        return response()->json([
            'message' => 'Examen reanudado.',
            'reanudado_en' => $instante,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function resumen(ExamenResumenData $examen): array
    {
        return [
            'id' => $examen->id,
            'asignatura' => [
                'id' => $examen->asignaturaId,
                'codigo' => $examen->asignaturaCodigo,
                'nombre' => $examen->asignaturaNombre,
            ],
            'tipo' => $examen->tipo,
            'tipo_texto' => $examen->tipoTexto,
            'fecha' => $examen->fecha,
            'hora' => $examen->hora,
            'duracion' => $examen->duracion,
            'grupos' => $examen->grupos,
            'inscritos' => $examen->inscritos,
            'aulas' => $examen->aulas,
            'auxiliares' => $examen->auxiliares,
            'habilitados' => $examen->habilitados,
            'no_habilitados' => $examen->noHabilitados,
            'sin_revisar' => $examen->sinRevisar,
            'qr_emitidos' => $examen->qrEmitidos,
            'avance' => [
                'grupos' => $examen->avance->grupos,
                'aulas' => $examen->avance->aulas,
                'auxiliares' => $examen->avance->auxiliares,
                'habilitacion' => $examen->avance->habilitacion,
                'qr' => $examen->avance->qr,
            ],
            'estado' => $examen->avance->estado,
            'accion' => [
                'clave' => $examen->avance->accion,
                'paso' => $examen->avance->paso,
            ],
            'propio' => $examen->propio,
            'registrado_por' => $examen->registradoPor,
            'junto_con' => $examen->juntoCon,
            'es_hoy' => $examen->esHoy,
            'rendido' => $examen->rendido,
            'con_ingresos' => $examen->conIngresos,
            'con_incidencias' => $examen->conIncidencias,
            'codigos_aula' => $examen->codigosDeAula,
            'invitados_pendientes' => $examen->invitadosPendientes,
            'aulas_por_confirmar' => $examen->aulasPorConfirmar,
            'postergado' => $examen->postergado,
            'motivo_postergacion' => $examen->motivoPostergacion,
            'sin_registro' => $examen->sinRegistro,
            'cierre_automatico' => $examen->cierreAutomatico,
            'extendido_minutos' => $examen->extendidoMinutos,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detalle(ExamenDetalleData $examen): array
    {
        return array_merge($this->resumen($examen->resumen), [
            'normas' => $examen->normas,
            'normas_marcadas' => array_map(
                static fn (NormaMarcadaData $norma): array => [
                    'id' => $norma->id,
                    'plantilla_id' => $norma->plantillaId,
                    'texto' => $norma->texto,
                ],
                $examen->normasMarcadas,
            ),
            'grupos_detalle' => array_map(
                static fn (GrupoDeExamenData $grupo): array => [
                    'id' => $grupo->id,
                    'codigo' => $grupo->codigo,
                    'docente' => $grupo->docente,
                    'docente_usuario_id' => $grupo->docenteUsuarioId,
                    'inscritos' => $grupo->inscritos,
                    'propio' => $grupo->propio,
                ],
                $examen->grupos,
            ),
            'invitaciones' => array_map(
                static fn (InvitacionDeExamenData $invitacion): array => [
                    'id' => $invitacion->id,
                    'grupo_id' => $invitacion->grupoId,
                    'grupo_codigo' => $invitacion->grupoCodigo,
                    'docente' => $invitacion->docente,
                    'estado' => $invitacion->estado,
                ],
                $examen->invitaciones,
            ),
            'equipo' => array_map(
                static fn (EquipoDeExamenData $persona): array => [
                    'id' => $persona->id,
                    'nombre' => $persona->nombre,
                    'es_docente' => $persona->esDocente,
                    'es_auxiliar' => $persona->esAuxiliar,
                    'a_cargo' => $persona->aCargo,
                    'agregado_por' => $persona->agregadoPor,
                    'agregado_por_nombre' => $persona->agregadoPorNombre,
                    'puede_quitar' => $persona->puedeQuitar,
                ],
                $examen->equipo,
            ),
            'aulas_detalle' => array_map(
                static fn (AulaDetalleData $aula): array => [
                    'aula_id' => $aula->aulaId,
                    'nombre' => $aula->nombre,
                    'ubicacion' => $aula->ubicacion,
                    'edificio_id' => $aula->edificioId,
                    'encargado' => [
                        'id' => $aula->encargado->id,
                        'nombre' => $aula->encargado->nombre,
                        'es_docente' => $aula->encargado->esDocente,
                    ],
                    'apoyo' => array_map(
                        static fn (PersonaData $persona): array => [
                            'id' => $persona->id,
                            'nombre' => $persona->nombre,
                            'agregado_por' => $persona->agregadoPor,
                        ],
                        $aula->apoyo,
                    ),
                    'usa_codigo' => $aula->usaCodigo,
                ],
                $examen->aulas,
            ),
        ]);
    }
}
