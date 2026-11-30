<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\Contracts;

/**
 * Las aulas de un examen que se confirman el dia del examen: lo que hace falta
 * para elegirlas y para abrir una, con quien la abre como encargado.
 */
interface AperturaDeAulaGateway
{
    /**
     * Lo que se sabe del examen para abrirle aulas, o nulo si no existe.
     *
     * @return array{fecha: string, hora: string, duracion: int, grupos: list<int>, finalizado: bool, aulas: list<int>, asignatura: string, tipo: string}|null
     */
    public function examen(int $examenId): ?array;

    /**
     * Cada aula del catalogo con su ubicacion.
     *
     * @return list<array{id: int, nombre: string, edificio_id: int|null, edificio: string|null, piso: string|null, facultad: string|null}>
     */
    public function catalogo(): array;

    public function existeAula(int $aulaId): bool;

    /**
     * Los examenes de hoy, sin finalizar, que tienen las aulas por confirmar y
     * donde la cuenta es docente o esta en el equipo.
     *
     * @return list<array{id: int, asignatura: string, tipo: string, hora: string, duracion: int, aulas: int, habilitados: int, ingresaron: int}>
     */
    public function porAbrir(int $usuarioId, string $hoy): array;

    /**
     * Agrega el aula al examen con `$usuarioId` como encargado y lo asienta en
     * la bitacora.
     */
    public function abrir(int $examenId, int $aulaId, int $usuarioId): void;
}
