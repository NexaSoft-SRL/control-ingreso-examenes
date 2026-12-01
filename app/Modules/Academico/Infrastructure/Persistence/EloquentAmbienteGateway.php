<?php

declare(strict_types=1);

namespace App\Modules\Academico\Infrastructure\Persistence;

use App\Modules\Academico\Application\Contracts\AmbienteGateway;
use App\Modules\Academico\Domain\Enums\TipoDeAmbiente;
use App\Modules\Academico\Domain\Models\Aula;
use App\Modules\Administracion\Application\Contracts\BitacoraGateway;
use Illuminate\Support\Facades\DB;
use LogicException;

final class EloquentAmbienteGateway implements AmbienteGateway
{
    use LeeFilas;

    public function __construct(
        private readonly BitacoraGateway $bitacora,
    ) {}

    public function existeNombre(string $nombre): bool
    {
        return DB::table('aulas')
            ->whereRaw($this->sinTildes('nombre').' = '.$this->sinTildes('?'), [$nombre])
            ->exists();
    }

    public function crear(
        string $nombre,
        TipoDeAmbiente $tipo,
        ?int $edificioId,
        ?int $facultadId,
        ?string $piso,
        int $usuarioId,
    ): array {
        return DB::transaction(function () use ($nombre, $tipo, $edificioId, $facultadId, $piso, $usuarioId): array {
            // Dentro de un edificio la facultad es la del edificio.
            if ($edificioId !== null) {
                $deEdificio = DB::table('edificios')->where('id', $edificioId)->value('facultad_id');
                $facultadId = is_numeric($deEdificio) ? (int) $deEdificio : $facultadId;
            }

            $aula = Aula::create([
                'nombre' => $nombre,
                'tipo' => $tipo->value,
                'edificio_id' => $edificioId,
                'facultad_id' => $facultadId,
                'piso' => $piso,
            ]);

            $this->bitacora->registrar(
                $usuarioId,
                'aula.crear',
                'aulas',
                $aula->id,
                sprintf('%s «%s» creado por la administración.', $tipo->etiqueta(), $nombre),
            );

            $fila = DB::table('aulas as a')
                ->leftJoin('edificios as e', 'e.id', '=', 'a.edificio_id')
                ->leftJoin('facultades as f', 'f.id', '=', 'a.facultad_id')
                ->where('a.id', $aula->id)
                ->first(['a.id', 'a.nombre', 'a.tipo', 'a.edificio_id', 'e.nombre as edificio', 'a.piso', 'f.sigla']);

            if ($fila === null) {
                throw new LogicException('El ambiente recién creado no se encuentra.');
            }

            /** @var array<string, mixed> $columnas */
            $columnas = get_object_vars($fila);

            return [
                'id' => $this->entero($columnas['id'] ?? null),
                'nombre' => $this->cadena($columnas['nombre'] ?? null),
                'tipo' => $this->cadena($columnas['tipo'] ?? null),
                'edificio_id' => $this->enteroONulo($columnas['edificio_id'] ?? null),
                'edificio' => $this->texto($columnas['edificio'] ?? null),
                'piso' => $this->texto($columnas['piso'] ?? null),
                'facultad' => $this->texto($columnas['sigla'] ?? null),
            ];
        }, 3);
    }
}
