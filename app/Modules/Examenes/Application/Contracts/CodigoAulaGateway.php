<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Contracts;

use App\Modules\Examenes\Application\DTOs\CodigoAulaData;

interface CodigoAulaGateway
{
    /**
     * El codigo del examen. Nulo si el examen no existe.
     */
    public function consultar(int $examenId): ?CodigoAulaData;

    /**
     * Genera el codigo de seis digitos del examen, con el que entra quien
     * controla sin cuenta. Con `$regenerar` reemplaza el que hubiera: el
     * anterior deja de servir y los accesos abiertos con el quedan cerrados.
     * Sin `$regenerar` conserva el que ya exista.
     */
    public function generar(int $examenId, int $usuarioId, bool $regenerar): ?CodigoAulaData;
}
