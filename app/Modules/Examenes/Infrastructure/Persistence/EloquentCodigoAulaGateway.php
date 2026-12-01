<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Infrastructure\Persistence;

use App\Modules\Administracion\Application\Contracts\BitacoraGateway;
use App\Modules\Examenes\Application\Contracts\CodigoAulaGateway;
use App\Modules\Examenes\Application\DTOs\CodigoAulaData;
use App\Modules\Examenes\Domain\Models\AccesoAula;
use App\Modules\Examenes\Domain\Models\Examen;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * El codigo de seis digitos del examen: con el entra, sin cuenta, quien
 * ayuda a controlar (por ejemplo un estudiante de ultimo momento) y el docente
 * lo autoriza. Vale para todas las aulas del examen.
 */
final class EloquentCodigoAulaGateway implements CodigoAulaGateway
{
    use ConvierteFilas;

    private const INTENTOS = 20;

    /**
     * SQLSTATE de una violacion de indice unico.
     */
    private const VIOLACION_DE_UNICO = '23505';

    public function __construct(
        private readonly BitacoraGateway $bitacora,
    ) {}

    public function consultar(int $examenId): ?CodigoAulaData
    {
        $fila = DB::table('examenes as examen')
            ->join('users as creador', 'creador.id', '=', 'examen.creado_por')
            ->leftJoin('docentes as docente', 'docente.user_id', '=', 'creador.id')
            ->where('examen.id', $examenId)
            ->first([
                'examen.codigo_acceso',
                'examen.fecha',
                'examen.hora_inicio',
                'creador.name as encargado',
                'docente.nombre_completo as encargado_docente',
            ]);

        if ($fila === null) {
            return null;
        }

        $columnas = $this->columnas($fila);
        $examen = Examen::find($examenId);

        return new CodigoAulaData(
            codigo: $this->texto($columnas['codigo_acceso'] ?? null),
            generadoEn: $examen?->codigo_generado_en?->toIso8601String(),
            encargado: $this->texto($columnas['encargado_docente'] ?? null)
                ?? $this->cadena($columnas['encargado'] ?? null),
            examen: $this->fecha($columnas['fecha'] ?? null).' '.$this->hora($columnas['hora_inicio'] ?? null),
        );
    }

    public function generar(int $examenId, int $usuarioId, bool $regenerar): ?CodigoAulaData
    {
        for ($intento = 0; $intento < self::INTENTOS; $intento++) {
            $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            if (Examen::where('codigo_acceso', $codigo)->exists()) {
                continue;
            }

            try {
                $encontrado = $this->guardar($examenId, $usuarioId, $regenerar, $codigo);
            } catch (QueryException $error) {
                // Otro docente genero el mismo codigo a la vez: se prueba
                // con otro.
                if ($error->getCode() === self::VIOLACION_DE_UNICO) {
                    continue;
                }

                throw $error;
            }

            return $encontrado ? $this->consultar($examenId) : null;
        }

        throw new RuntimeException('No se pudo generar un código de examen libre.');
    }

    private function guardar(int $examenId, int $usuarioId, bool $regenerar, string $codigo): bool
    {
        return DB::transaction(function () use ($examenId, $usuarioId, $regenerar, $codigo): bool {
            $examen = Examen::whereKey($examenId)->lockForUpdate()->first();

            if (! $examen instanceof Examen) {
                return false;
            }

            $anterior = $examen->codigo_acceso;

            // Dos consultas a la vez: la segunda se queda con el codigo que
            // genero la primera.
            if ($anterior !== null && ! $regenerar) {
                return true;
            }

            $examen->forceFill(['codigo_acceso' => $codigo, 'codigo_generado_en' => now()])->save();

            // El codigo anterior deja de servir: quien entro con el, sale.
            if ($anterior !== null) {
                AccesoAula::whereIn(
                    'examen_aula_id',
                    DB::table('examen_aula')->where('examen_id', $examenId)->select('id'),
                )
                    ->whereIn('estado', ['PENDIENTE', 'AUTORIZADO'])
                    ->update(['estado' => 'CORTADO', 'resuelto_por' => $usuarioId, 'resuelto_en' => now()]);
            }

            $this->bitacora->registrar(
                $usuarioId,
                $anterior === null ? 'codigo_aula.generar' : 'codigo_aula.regenerar',
                'examenes',
                $examenId,
                $anterior === null
                    ? 'Código de acceso del examen generado.'
                    : 'Código de acceso del examen regenerado: el anterior deja de servir y sus accesos se cierran.',
            );

            return true;
        }, 3);
    }
}
