<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Actions;

use App\Modules\Examenes\Application\Contracts\ExamenGateway;

/**
 * Cierra solos los examenes que nadie finalizo y ya pasaron su hora prevista
 * de fin mas el margen (y lo que el docente extendio). Quedan finalizados al
 * instante en que vencieron, asi que la puerta, el seguimiento y los reportes
 * los tratan igual que a uno finalizado a mano.
 */
final readonly class CerrarExamenesVencidos
{
    public function __construct(
        private ExamenGateway $examenes,
    ) {}

    public function execute(): int
    {
        $margen = config('umss.margen_cierre_minutos', 60);

        return $this->examenes->cerrarVencidos(
            now()->format('Y-m-d H:i:s'),
            is_numeric($margen) ? max(0, (int) $margen) : 60,
        );
    }
}
