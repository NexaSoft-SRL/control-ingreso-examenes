<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Infrastructure\Persistence;

use App\Modules\Administracion\Application\Contracts\BitacoraGateway;
use App\Modules\Examenes\Application\Contracts\AperturaDeAulaGateway;
use App\Modules\Examenes\Domain\Enums\TipoExamen;
use App\Modules\Examenes\Domain\Models\ExamenAula;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Las aulas, los edificios y los grupos son de otros modulos: se leen por
 * nombre de tabla, sin importar sus modelos.
 */
final class EloquentAperturaDeAulaGateway implements AperturaDeAulaGateway
{
    use ConvierteFilas;

    public function __construct(
        private readonly BitacoraGateway $bitacora,
    ) {}

    public function examen(int $examenId): ?array
    {
        $fila = DB::table('examenes as examen')
            ->join('asignaturas as asignatura', 'asignatura.id', '=', 'examen.asignatura_id')
            ->where('examen.id', $examenId)
            ->first([
                'examen.fecha',
                'examen.hora_inicio',
                'examen.duracion_minutos',
                'examen.tipo',
                'examen.finalizado_en',
                'asignatura.nombre',
            ]);

        if ($fila === null) {
            return null;
        }

        $columnas = $this->columnas($fila);

        return [
            'fecha' => $this->fecha($columnas['fecha'] ?? null),
            'hora' => $this->hora($columnas['hora_inicio'] ?? null),
            'duracion' => $this->entero($columnas['duracion_minutos'] ?? null),
            'grupos' => array_values(array_map(
                fn (mixed $id): int => $this->entero($id),
                DB::table('examen_grupo')->where('examen_id', $examenId)->pluck('grupo_id')->all(),
            )),
            'finalizado' => $this->cadena($columnas['finalizado_en'] ?? null) !== '',
            'aulas' => array_values(array_map(
                fn (mixed $id): int => $this->entero($id),
                DB::table('examen_aula')->where('examen_id', $examenId)->pluck('aula_id')->all(),
            )),
            'asignatura' => $this->cadena($columnas['nombre'] ?? null),
            'tipo' => TipoExamen::from($this->cadena($columnas['tipo'] ?? null))->etiqueta(),
        ];
    }

    public function catalogo(): array
    {
        $aulas = [];

        $filas = DB::table('aulas as aula')
            ->leftJoin('edificios as edificio', 'edificio.id', '=', 'aula.edificio_id')
            ->leftJoin('facultades as facultad', 'facultad.id', '=', 'aula.facultad_id')
            ->orderBy('aula.nombre')
            ->get([
                'aula.id',
                'aula.nombre',
                'aula.edificio_id',
                'edificio.nombre as edificio',
                'aula.piso',
                'facultad.sigla as facultad',
            ]);

        foreach ($filas as $fila) {
            $columnas = $this->columnas($fila);

            $aulas[] = [
                'id' => $this->entero($columnas['id'] ?? null),
                'nombre' => $this->cadena($columnas['nombre'] ?? null),
                'edificio_id' => $this->enteroONulo($columnas['edificio_id'] ?? null),
                'edificio' => $this->texto($columnas['edificio'] ?? null),
                'piso' => $this->texto($columnas['piso'] ?? null),
                'facultad' => $this->texto($columnas['facultad'] ?? null),
            ];
        }

        return $aulas;
    }

    public function existeAula(int $aulaId): bool
    {
        return DB::table('aulas')->where('id', $aulaId)->exists();
    }

    public function porAbrir(int $usuarioId, string $hoy): array
    {
        $filas = DB::table('examenes as examen')
            ->join('asignaturas as asignatura', 'asignatura.id', '=', 'examen.asignatura_id')
            ->whereDate('examen.fecha', $hoy)
            ->whereNull('examen.finalizado_en')
            ->where('examen.aulas_por_confirmar', true)
            ->where(function (Builder $alcance) use ($usuarioId): void {
                $alcance
                    ->where('examen.creado_por', $usuarioId)
                    ->orWhereExists(function (Builder $docente) use ($usuarioId): void {
                        $docente->selectRaw('1')
                            ->from('examen_grupo as incluido')
                            ->join('grupos as grupo', 'grupo.id', '=', 'incluido.grupo_id')
                            ->join('docentes as profesor', 'profesor.id', '=', 'grupo.docente_id')
                            ->whereColumn('incluido.examen_id', 'examen.id')
                            ->where('profesor.user_id', $usuarioId);
                    })
                    ->orWhereExists(function (Builder $equipo) use ($usuarioId): void {
                        $equipo->selectRaw('1')
                            ->from('examen_aula as asignada')
                            ->whereColumn('asignada.examen_id', 'examen.id')
                            ->where(function (Builder $persona) use ($usuarioId): void {
                                $persona->where('asignada.encargado_id', $usuarioId)
                                    ->orWhereExists(function (Builder $apoyo) use ($usuarioId): void {
                                        $apoyo->selectRaw('1')
                                            ->from('examen_aula_apoyo as de_apoyo')
                                            ->whereColumn('de_apoyo.examen_aula_id', 'asignada.id')
                                            ->where('de_apoyo.user_id', $usuarioId);
                                    });
                            });
                    });
            })
            ->orderBy('examen.hora_inicio')
            ->orderBy('examen.id')
            ->get([
                'examen.id',
                'examen.tipo',
                'examen.hora_inicio',
                'examen.duracion_minutos',
                'asignatura.nombre',
            ]);

        $examenes = [];

        foreach ($filas as $fila) {
            $columnas = $this->columnas($fila);
            $id = $this->entero($columnas['id'] ?? null);

            $examenes[] = [
                'id' => $id,
                'asignatura' => $this->cadena($columnas['nombre'] ?? null),
                'tipo' => TipoExamen::from($this->cadena($columnas['tipo'] ?? null))->etiqueta(),
                'hora' => $this->hora($columnas['hora_inicio'] ?? null),
                'duracion' => $this->entero($columnas['duracion_minutos'] ?? null),
                'aulas' => DB::table('examen_aula')->where('examen_id', $id)->count(),
                'habilitados' => DB::table('habilitaciones')->where('examen_id', $id)->where('habilitado', true)->count(),
                'ingresaron' => DB::table('ingresos_vigentes')->where('examen_id', $id)->count(),
            ];
        }

        return $examenes;
    }

    public function abrir(int $examenId, int $aulaId, int $usuarioId): void
    {
        DB::transaction(function () use ($examenId, $aulaId, $usuarioId): void {
            ExamenAula::create([
                'examen_id' => $examenId,
                'aula_id' => $aulaId,
                'encargado_id' => $usuarioId,
            ]);

            $nombre = $this->texto(DB::table('aulas')->where('id', $aulaId)->value('nombre')) ?? 'un aula';
            $cuenta = $this->texto(DB::table('users')->where('id', $usuarioId)->value('name')) ?? 'Una cuenta';

            $this->bitacora->registrar(
                $usuarioId,
                'examen.aula_abrir',
                'examenes',
                $examenId,
                sprintf('%s abrió el aula %s el día del examen.', $cuenta, $nombre),
            );
        }, 3);
    }
}
