<?php

declare(strict_types=1);

namespace App\Modules\Academico\Application\Actions;

use App\Modules\Academico\Application\Contracts\AmbienteGateway;
use App\Modules\Academico\Domain\Enums\TipoDeAmbiente;
use App\Modules\Academico\Domain\Exceptions\AmbienteYaExisteException;

/**
 * La administración suma un ambiente donde tomar exámenes que no viene de la
 * oferta: una cancha, el coliseo, un auditorio. Se elige como cualquier aula.
 */
final readonly class CrearAmbiente
{
    public function __construct(
        private AmbienteGateway $ambientes,
    ) {}

    /**
     * @return array{id: int, nombre: string, tipo: string, edificio_id: int|null, edificio: string|null, piso: string|null, facultad: string|null}
     *
     * @throws AmbienteYaExisteException
     */
    public function execute(
        string $nombre,
        TipoDeAmbiente $tipo,
        ?int $edificioId,
        ?int $facultadId,
        ?string $piso,
        int $usuarioId,
    ): array {
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $nombre));

        if ($this->ambientes->existeNombre($nombre)) {
            throw new AmbienteYaExisteException;
        }

        return $this->ambientes->crear($nombre, $tipo, $edificioId, $facultadId, $piso, $usuarioId);
    }
}
