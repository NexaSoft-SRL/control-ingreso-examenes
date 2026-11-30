<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Queries;

use App\Modules\Examenes\Application\Contracts\AperturaDeAulaGateway;

/**
 * Los examenes de hoy que esperan que se abran sus aulas.
 */
final readonly class ListarExamenesPorAbrir
{
    public function __construct(
        private AperturaDeAulaGateway $apertura,
    ) {}

    /**
     * @return list<array{id: int, asignatura: string, tipo: string, hora: string, duracion: int, aulas: int, habilitados: int, ingresaron: int}>
     */
    public function execute(int $usuarioId): array
    {
        return $this->apertura->porAbrir($usuarioId, now()->toDateString());
    }
}
