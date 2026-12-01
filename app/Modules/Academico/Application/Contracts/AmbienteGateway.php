<?php

declare(strict_types=1);

namespace App\Modules\Academico\Application\Contracts;

use App\Modules\Academico\Domain\Enums\TipoDeAmbiente;

/**
 * Altas de ambientes de examen hechas por la administración.
 */
interface AmbienteGateway
{
    public function existeNombre(string $nombre): bool;

    /**
     * Crea el ambiente y asienta la bitácora. La facultad sale del edificio
     * si se indica; si no, se usa la dada. Devuelve el ambiente como lo
     * lista el catálogo de aulas.
     *
     * @return array{id: int, nombre: string, tipo: string, edificio_id: int|null, edificio: string|null, piso: string|null, facultad: string|null}
     */
    public function crear(
        string $nombre,
        TipoDeAmbiente $tipo,
        ?int $edificioId,
        ?int $facultadId,
        ?string $piso,
        int $usuarioId,
    ): array;
}
