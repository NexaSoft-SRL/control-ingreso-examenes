<?php

declare(strict_types=1);

namespace App\Modules\Habilitacion\Infrastructure\Persistence;

use App\Modules\Administracion\Application\Contracts\BitacoraGateway;
use App\Modules\Habilitacion\Application\Contracts\HabilitacionGateway;
use App\Modules\Habilitacion\Application\DTOs\CifrasHabilitacionData;
use App\Modules\Habilitacion\Application\DTOs\FiltroHabilitacionData;
use App\Modules\Habilitacion\Application\DTOs\GrupoDeExamenData;
use App\Modules\Habilitacion\Application\DTOs\HabilitacionData;
use App\Modules\Habilitacion\Application\DTOs\InscritoData;
use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * Los examenes, sus grupos, las inscripciones, los estudiantes y las aulas
 * son de otros modulos: se leen por nombre de tabla, sin importar sus
 * modelos. El SQL es de PostgreSQL (`DISTINCT ON`, `FILTER`).
 */
final class EloquentHabilitacionGateway implements HabilitacionGateway
{
    use ConvierteColumnas;

    private const LOTE = 500;

    /** El motivo de la inhabilitacion que pone el sistema. */
    public const MOTIVO_SIN_FOTO = 'No subió su foto';

    /** Para buscar sin distinguir mayusculas ni tildes. */
    private const CON_TILDE = 'áéíóúüñÁÉÍÓÚÜÑ';

    private const SIN_TILDE = 'aeiouunaeiouun';

    public function __construct(
        private readonly BitacoraGateway $bitacora,
    ) {}

    public function condicionDe(int $examenId, int $estudianteId): ?HabilitacionData
    {
        $fila = DB::table('habilitaciones as habilitacion')
            ->leftJoin('aulas as aula', 'aula.id', '=', 'habilitacion.aula_id')
            ->leftJoin('users as autor', 'autor.id', '=', 'habilitacion.registrada_por')
            ->where('habilitacion.examen_id', $examenId)
            ->where('habilitacion.estudiante_id', $estudianteId)
            ->select([
                'habilitacion.habilitado',
                'habilitacion.aula_id',
                'aula.nombre as aula_nombre',
                'habilitacion.motivo',
                'habilitacion.registrada_por',
                'autor.name as autor_nombre',
                'habilitacion.updated_at',
                'habilitacion.created_at',
            ])
            ->first();

        if ($fila === null) {
            return null;
        }

        $columnas = $this->columnas($fila);

        return new HabilitacionData(
            examenId: $examenId,
            estudianteId: $estudianteId,
            habilitado: $this->booleano($columnas['habilitado'] ?? null),
            aulaId: $this->enteroONulo($columnas['aula_id'] ?? null),
            aulaNombre: $this->texto($columnas['aula_nombre'] ?? null),
            motivo: $this->texto($columnas['motivo'] ?? null),
            registradaPorId: $this->enteroONulo($columnas['registrada_por'] ?? null),
            registradaPor: $this->texto($columnas['autor_nombre'] ?? null),
            registradaEn: $this->instante(
                $this->texto($columnas['updated_at'] ?? null)
                    ?? $this->texto($columnas['created_at'] ?? null),
            ),
        );
    }

    public function existeExamen(int $examenId): bool
    {
        return DB::table('examenes')->where('id', $examenId)->exists();
    }

    /**
     * @return list<InscritoData>
     */
    public function listar(
        int $examenId,
        FiltroHabilitacionData $filtros,
        int $pagina,
        int $porPagina,
    ): array {
        $filas = $this->filtrada($examenId, $filtros)
            ->leftJoin('aulas as aula', 'aula.id', '=', 'habilitacion.aula_id')
            ->leftJoin('users as autor', 'autor.id', '=', 'habilitacion.registrada_por')
            ->orderByRaw("translate(lower(estudiante.apellidos), 'áéíóúüñ', 'aeiouun')")
            ->orderByRaw("translate(lower(estudiante.nombres), 'áéíóúüñ', 'aeiouun')")
            ->orderBy('estudiante.id')
            ->forPage($pagina, $porPagina)
            ->select([
                'estudiante.id',
                'estudiante.codigo_universitario',
                'estudiante.documento_identidad',
                'estudiante.nombres',
                'estudiante.apellidos',
                'estudiante.foto',
                'lista.grupo',
                'habilitacion.id as habilitacion_id',
                'habilitacion.habilitado',
                'habilitacion.motivo',
                'habilitacion.updated_at as registrada_el',
                'autor.name as autor_nombre',
                'aula.nombre as aula_nombre',
            ])
            ->get();

        $inscritos = [];

        foreach ($filas as $fila) {
            $columnas = $this->columnas($fila);

            $revisado = ($columnas['habilitacion_id'] ?? null) !== null;
            $habilitado = $revisado && $this->booleano($columnas['habilitado'] ?? null);
            $inhabilitado = $revisado && ! $habilitado;
            $momento = $this->texto($columnas['registrada_el'] ?? null);

            $inscritos[] = new InscritoData(
                estudianteId: $this->entero($columnas['id'] ?? null),
                codigo: $this->texto($columnas['codigo_universitario'] ?? null) ?? '',
                nombre: trim(sprintf(
                    '%s %s',
                    $this->texto($columnas['apellidos'] ?? null) ?? '',
                    $this->texto($columnas['nombres'] ?? null) ?? '',
                )),
                documento: $this->texto($columnas['documento_identidad'] ?? null),
                grupo: $this->texto($columnas['grupo'] ?? null) ?? '',
                estado: match (true) {
                    ! $revisado => FiltroHabilitacionData::PENDIENTE,
                    $habilitado => FiltroHabilitacionData::HABILITADO,
                    default => FiltroHabilitacionData::NO_HABILITADO,
                },
                aula: $this->texto($columnas['aula_nombre'] ?? null),
                motivo: $habilitado ? null : $this->texto($columnas['motivo'] ?? null),
                registradaPor: $inhabilitado ? $this->texto($columnas['autor_nombre'] ?? null) : null,
                registradaEl: $inhabilitado && $momento !== null ? substr($momento, 0, 16) : null,
                conFoto: ($this->texto($columnas['foto'] ?? null) ?? '') !== '',
            );
        }

        return $inscritos;
    }

    /**
     * @return array{todos: int, habilitado: int, no: int, pendiente: int}
     */
    public function condiciones(int $examenId, FiltroHabilitacionData $filtros): array
    {
        $fila = $this->filtrada($examenId, $filtros->sinCondicion())
            ->selectRaw(
                'count(*) as todos, '
                .'count(*) filter (where habilitacion.habilitado) as habilitados, '
                .'count(*) filter (where habilitacion.habilitado = false) as no_habilitados, '
                .'count(*) filter (where habilitacion.id is null) as pendientes'
            )
            ->first();

        $columnas = $fila === null ? [] : $this->columnas($fila);

        return [
            'todos' => $this->entero($columnas['todos'] ?? 0),
            'habilitado' => $this->entero($columnas['habilitados'] ?? 0),
            'no' => $this->entero($columnas['no_habilitados'] ?? 0),
            'pendiente' => $this->entero($columnas['pendientes'] ?? 0),
        ];
    }

    public function cifras(int $examenId): CifrasHabilitacionData
    {
        $fila = $this->base($examenId)
            ->selectRaw(
                'count(*) as inscritos, '
                .'count(*) filter (where habilitacion.habilitado) as habilitados, '
                .'count(*) filter (where habilitacion.habilitado = false) as no_habilitados, '
                .'count(*) filter (where habilitacion.id is null) as sin_revisar, '
                .'count(*) filter (where habilitacion.habilitado and habilitacion.aula_id is null) as sin_aula'
            )
            ->first();

        $columnas = $fila === null ? [] : $this->columnas($fila);

        return new CifrasHabilitacionData(
            inscritos: $this->entero($columnas['inscritos'] ?? 0),
            habilitados: $this->entero($columnas['habilitados'] ?? 0),
            noHabilitados: $this->entero($columnas['no_habilitados'] ?? 0),
            sinRevisar: $this->entero($columnas['sin_revisar'] ?? 0),
            // Con las aulas por confirmar nadie tiene aula aun, y no hace falta:
            // se asigna a la puerta por la que entra.
            sinAula: DB::table('examenes')->where('id', $examenId)->where('aulas_por_confirmar', true)->exists()
                ? 0
                : $this->entero($columnas['sin_aula'] ?? 0),
        );
    }

    /**
     * @return list<GrupoDeExamenData>
     */
    public function gruposDe(int $examenId, int $usuarioId): array
    {
        $filas = DB::table('examen_grupo as incluido')
            ->join('grupos as grupo', 'grupo.id', '=', 'incluido.grupo_id')
            ->leftJoin('docentes as docente', 'docente.id', '=', 'grupo.docente_id')
            ->where('incluido.examen_id', $examenId)
            ->orderBy('grupo.codigo')
            ->orderBy('grupo.id')
            ->select(['grupo.id', 'grupo.codigo', 'docente.user_id'])
            ->get();

        $grupos = [];

        foreach ($filas as $fila) {
            $columnas = $this->columnas($fila);

            $grupos[] = new GrupoDeExamenData(
                id: $this->entero($columnas['id'] ?? null),
                codigo: $this->texto($columnas['codigo'] ?? null) ?? '',
                propio: $this->enteroONulo($columnas['user_id'] ?? null) === $usuarioId,
            );
        }

        return $grupos;
    }

    /**
     * @return list<int>
     */
    public function estudiantesFiltrados(int $examenId, FiltroHabilitacionData $filtros): array
    {
        return $this->enteros(
            $this->filtrada($examenId, $filtros)->pluck('lista.estudiante_id')->all(),
        );
    }

    /**
     * @param  list<int>  $estudianteIds
     */
    public function cuantosNoInscritos(int $examenId, array $estudianteIds): int
    {
        if ($estudianteIds === []) {
            return 0;
        }

        $inscritos = 0;

        foreach (array_chunk($estudianteIds, self::LOTE) as $lote) {
            $inscritos += DB::table('examen_grupo as incluido')
                ->join('inscripciones as inscripcion', 'inscripcion.grupo_id', '=', 'incluido.grupo_id')
                ->where('incluido.examen_id', $examenId)
                ->whereIn('inscripcion.estudiante_id', $lote)
                ->whereNull('inscripcion.baja_en')
                ->distinct()
                ->count('inscripcion.estudiante_id');
        }

        return count($estudianteIds) - $inscritos;
    }

    /**
     * @param  list<int>  $estudianteIds
     */
    public function cuantosConIngreso(int $examenId, array $estudianteIds): int
    {
        $conIngreso = 0;

        foreach (array_chunk($estudianteIds, self::LOTE) as $lote) {
            $conIngreso += DB::table('ingresos_vigentes as ingresos')
                ->where('examen_id', $examenId)
                ->whereIn('estudiante_id', $lote)
                ->count();
        }

        return $conIngreso;
    }

    public function estudiantesPorCodigos(int $examenId, array $codigos): array
    {
        $hallados = [];

        foreach (array_chunk($codigos, self::LOTE) as $lote) {
            $filas = $this->base($examenId)
                ->whereIn('estudiante.codigo_universitario', $lote)
                ->get(['estudiante.codigo_universitario as codigo', 'lista.estudiante_id as id']);

            foreach ($filas as $fila) {
                $columnas = get_object_vars($fila);
                $codigo = $this->texto($columnas['codigo'] ?? null);

                if ($codigo !== null) {
                    $hallados[$codigo] = $this->entero($columnas['id'] ?? null);
                }
            }
        }

        return $hallados;
    }

    public function cuantosSinCarnet(array $estudianteIds): int
    {
        $sinCarnet = 0;

        foreach (array_chunk($estudianteIds, self::LOTE) as $lote) {
            $sinCarnet += DB::table('estudiantes')
                ->whereIn('id', $lote)
                ->where(function (Builder $fila): void {
                    $fila->whereNull('documento_identidad')->orWhere('documento_identidad', '');
                })
                ->count();
        }

        return $sinCarnet;
    }

    public function aplicarPlazosDeFoto(int $examenId, string $hoy): void
    {
        $fecha = $this->texto(DB::table('examenes')->where('id', $examenId)->value('fecha'));

        // Un examen pasado queda como estaba.
        if ($fecha === null || substr($fecha, 0, 10) < $hoy) {
            return;
        }

        // El plazo general de fotos que fijo la administracion (el ultimo):
        // vencido, nadie sin foto pasa.
        $plazo = DB::table('plazos_foto')->orderByDesc('id')->first(['hasta', 'fijado_por']);
        $columnasPlazo = $plazo === null ? [] : $this->columnas($plazo);
        $hasta = $this->texto($columnasPlazo['hasta'] ?? null);
        $vencido = $hasta !== null && substr($hasta, 0, 10) < $hoy;
        $fijadoPor = $this->enteroONulo($columnasPlazo['fijado_por'] ?? null);

        DB::transaction(function () use ($examenId, $vencido, $fijadoPor): void {
            // Las que puso el sistema y ya no corresponden: subio la foto o
            // la administracion movio el plazo. Vuelven a «sin revisar».
            $yaNo = DB::table('habilitaciones')
                ->where('examen_id', $examenId)
                ->where('por_foto', true);

            if ($vencido) {
                $yaNo->whereNotIn('estudiante_id', $this->sinFoto($examenId)->select('inscripcion.estudiante_id'));
            }

            $yaNo->delete();

            if (! $vencido) {
                return;
            }

            $faltan = $this->sinFoto($examenId)
                ->whereNotExists(function (Builder $condicion) use ($examenId): void {
                    // Ni las que ya puso, ni las que puso un docente a mano.
                    $condicion->from('habilitaciones as habilitacion')
                        ->whereColumn('habilitacion.estudiante_id', 'inscripcion.estudiante_id')
                        ->where('habilitacion.examen_id', $examenId)
                        ->where('habilitacion.habilitado', false);
                })
                ->select('inscripcion.estudiante_id')
                ->distinct()
                ->get();

            if ($faltan->isEmpty()) {
                return;
            }

            $ahora = now();

            foreach ($faltan->chunk(self::LOTE) as $lote) {
                DB::table('habilitaciones')->upsert(
                    $lote->map(function (object $fila) use ($examenId, $ahora, $fijadoPor): array {
                        $columnas = $this->columnas($fila);

                        return [
                            'examen_id' => $examenId,
                            'estudiante_id' => $this->entero($columnas['estudiante_id'] ?? null),
                            'habilitado' => false,
                            'aula_id' => null,
                            'motivo' => self::MOTIVO_SIN_FOTO,
                            'por_foto' => true,
                            'registrada_por' => $fijadoPor,
                            'created_at' => $ahora,
                            'updated_at' => $ahora,
                        ];
                    })->values()->all(),
                    ['examen_id', 'estudiante_id'],
                    ['habilitado', 'aula_id', 'motivo', 'por_foto', 'registrada_por', 'updated_at'],
                );
            }

            $this->bitacora->registrar(
                null,
                'habilitacion.sin_foto',
                'habilitaciones',
                $examenId,
                sprintf('%d estudiante(s) inhabilitado(s) en el examen %d por no subir su foto hasta el plazo general.', $faltan->count(), $examenId),
            );
        }, 3);
    }

    /**
     * @param  list<int>  $estudianteIds
     */
    public function habilitar(int $examenId, array $estudianteIds, int $usuarioId): int
    {
        if ($estudianteIds === []) {
            return 0;
        }

        return $this->entero(DB::transaction(function () use ($examenId, $estudianteIds, $usuarioId): int {
            $yaHabilitados = [];

            // Tampoco a quien el sistema inhabilito por la foto: lo habilita
            // subirla.
            foreach (array_chunk($estudianteIds, self::LOTE) as $lote) {
                $yaHabilitados = [
                    ...$yaHabilitados,
                    ...$this->enteros(
                        DB::table('habilitaciones')
                            ->where('examen_id', $examenId)
                            ->where(function (Builder $fila): void {
                                $fila->where('habilitado', true)->orWhere('por_foto', true);
                            })
                            ->whereIn('estudiante_id', $lote)
                            ->pluck('estudiante_id')
                            ->all(),
                    ),
                ];
            }

            // Sin carnet no se habilita: lo escribe el estudiante.
            $conCarnet = [];

            foreach (array_chunk($estudianteIds, self::LOTE) as $lote) {
                $conCarnet = [
                    ...$conCarnet,
                    ...$this->enteros(
                        DB::table('estudiantes')
                            ->whereIn('id', $lote)
                            ->whereNotNull('documento_identidad')
                            ->where('documento_identidad', '<>', '')
                            ->pluck('id')
                            ->all(),
                    ),
                ];
            }

            $porHabilitar = array_values(array_intersect(array_diff($estudianteIds, $yaHabilitados), $conCarnet));

            if ($porHabilitar === []) {
                return 0;
            }

            // El aula no va entre las columnas que se actualizan: habilitar
            // no la toca (un no habilitado ya la tiene vacia).
            $this->guardar($examenId, $porHabilitar, true, null, $usuarioId, [
                'habilitado',
                'motivo',
                'por_foto',
                'registrada_por',
                'updated_at',
            ]);

            $cantidad = count($porHabilitar);

            $this->bitacora->registrar(
                $usuarioId,
                'habilitacion.habilitar',
                'habilitaciones',
                $examenId,
                sprintf('%d estudiante(s) habilitado(s) en el examen %d.', $cantidad, $examenId),
            );

            return $cantidad;
        }, 3));
    }

    /**
     * @param  list<int>  $estudianteIds
     */
    public function inhabilitar(int $examenId, array $estudianteIds, string $motivo, int $usuarioId): int
    {
        if ($estudianteIds === []) {
            return 0;
        }

        return $this->entero(DB::transaction(function () use ($examenId, $estudianteIds, $motivo, $usuarioId): int {
            // A mano: deja de ser la del sistema.
            $this->guardar($examenId, $estudianteIds, false, $motivo, $usuarioId, [
                'habilitado',
                'aula_id',
                'motivo',
                'por_foto',
                'registrada_por',
                'updated_at',
            ]);

            $cantidad = count($estudianteIds);

            $this->bitacora->registrar(
                $usuarioId,
                'habilitacion.inhabilitar',
                'habilitaciones',
                $examenId,
                sprintf('%d estudiante(s) inhabilitado(s) en el examen %d.', $cantidad, $examenId),
            );

            return $cantidad;
        }, 3));
    }

    /**
     * @param  list<int>  $estudianteIds
     * @param  list<string>  $actualiza
     */
    private function guardar(
        int $examenId,
        array $estudianteIds,
        bool $habilitado,
        ?string $motivo,
        int $usuarioId,
        array $actualiza,
    ): void {
        $ahora = now();

        foreach (array_chunk($estudianteIds, self::LOTE) as $lote) {
            DB::table('habilitaciones')->upsert(
                array_map(static fn (int $estudianteId): array => [
                    'examen_id' => $examenId,
                    'estudiante_id' => $estudianteId,
                    'habilitado' => $habilitado,
                    'aula_id' => null,
                    'motivo' => $motivo,
                    'por_foto' => false,
                    'registrada_por' => $usuarioId,
                    'created_at' => $ahora,
                    'updated_at' => $ahora,
                ], $lote),
                ['examen_id', 'estudiante_id'],
                $actualiza,
            );
        }
    }

    /**
     * Los inscritos de los grupos del examen, una fila por estudiante (con
     * el grupo de menor codigo), unidos a su condicion si la tienen.
     */
    private function base(int $examenId): Builder
    {
        $lista = DB::table('examen_grupo as incluido')
            ->join('inscripciones as inscripcion', 'inscripcion.grupo_id', '=', 'incluido.grupo_id')
            ->join('grupos as grupo', 'grupo.id', '=', 'incluido.grupo_id')
            ->where('incluido.examen_id', $examenId)
            ->whereNull('inscripcion.baja_en')
            ->selectRaw(
                'distinct on (inscripcion.estudiante_id) '
                .'inscripcion.estudiante_id, grupo.id as grupo_id, grupo.codigo as grupo'
            )
            ->orderBy('inscripcion.estudiante_id')
            ->orderBy('grupo.codigo')
            ->orderBy('grupo.id');

        return DB::query()
            ->fromSub($lista, 'lista')
            ->join('estudiantes as estudiante', 'estudiante.id', '=', 'lista.estudiante_id')
            ->leftJoin('habilitaciones as habilitacion', function (JoinClause $union) use ($examenId): void {
                $union
                    ->on('habilitacion.estudiante_id', '=', 'lista.estudiante_id')
                    ->where('habilitacion.examen_id', '=', $examenId);
            });
    }

    /**
     * Los inscritos sin foto de los grupos del examen, sin ingreso al
     * examen.
     */
    private function sinFoto(int $examenId): Builder
    {
        return DB::table('examen_grupo as incluido')
            ->join('inscripciones as inscripcion', 'inscripcion.grupo_id', '=', 'incluido.grupo_id')
            ->join('estudiantes as estudiante', 'estudiante.id', '=', 'inscripcion.estudiante_id')
            ->where('incluido.examen_id', $examenId)
            ->whereNull('inscripcion.baja_en')
            ->where(function (Builder $sinFoto): void {
                $sinFoto->whereNull('estudiante.foto')->orWhere('estudiante.foto', '');
            })
            ->whereNotExists(function (Builder $ingreso) use ($examenId): void {
                $ingreso->from('ingresos_vigentes as ingresos')
                    ->whereColumn('ingresos.estudiante_id', 'inscripcion.estudiante_id')
                    ->where('ingresos.examen_id', $examenId);
            });
    }

    private function filtrada(int $examenId, FiltroHabilitacionData $filtros): Builder
    {
        $consulta = $this->base($examenId);

        if ($filtros->grupoId !== null) {
            $consulta->where('lista.grupo_id', $filtros->grupoId);
        }

        if ($filtros->aulaId !== null) {
            $consulta->where('habilitacion.aula_id', $filtros->aulaId);
        }

        match ($filtros->condicion) {
            FiltroHabilitacionData::HABILITADO => $consulta->where('habilitacion.habilitado', true),
            FiltroHabilitacionData::NO_HABILITADO => $consulta->where('habilitacion.habilitado', false),
            FiltroHabilitacionData::PENDIENTE => $consulta->whereNull('habilitacion.id'),
            default => null,
        };

        foreach ($this->palabras($filtros->buscar) as $palabra) {
            $consulta->whereRaw(
                "translate(lower(concat_ws(' ', estudiante.apellidos, estudiante.nombres, "
                .'estudiante.codigo_universitario, estudiante.documento_identidad)), ?, ?) like ?',
                [self::CON_TILDE, self::SIN_TILDE, '%'.addcslashes($palabra, '\\%_').'%'],
            );
        }

        return $consulta;
    }

    /**
     * Cada palabra tecleada tiene que aparecer en el nombre, el codigo o
     * el documento, en cualquier orden.
     *
     * @return list<string>
     */
    private function palabras(?string $buscar): array
    {
        if ($buscar === null) {
            return [];
        }

        $normalizado = strtr(mb_strtolower($buscar), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
        ]);

        $palabras = preg_split('/[\s,]+/u', $normalizado, -1, PREG_SPLIT_NO_EMPTY);

        return $palabras === false ? [] : $palabras;
    }

    /**
     * @param  array<array-key, mixed>  $valores
     * @return list<int>
     */
    private function enteros(array $valores): array
    {
        return array_values(array_map(fn (mixed $valor): int => $this->entero($valor), $valores));
    }

    private function instante(?string $marca): ?string
    {
        if ($marca === null) {
            return null;
        }

        // La base guarda la hora de la aplicacion (`config('umss.zona_horaria')`).
        return (new DateTimeImmutable($marca))->format(DATE_ATOM);
    }
}
