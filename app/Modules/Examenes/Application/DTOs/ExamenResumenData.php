<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Application\DTOs;

/**
 * Un examen en el listado del docente, con sus cifras y su avance.
 */
final readonly class ExamenResumenData
{
    /**
     * @param  list<string>  $grupos
     * @param  list<string>  $aulas
     */
    public function __construct(
        public int $id,
        public int $asignaturaId,
        public string $asignaturaCodigo,
        public string $asignaturaNombre,
        public string $tipo,
        public string $tipoTexto,
        public string $fecha,
        public string $hora,
        public int $duracion,
        public array $grupos,
        public int $inscritos,
        public array $aulas,
        public int $auxiliares,
        public int $habilitados,
        public int $noHabilitados,
        public int $sinRevisar,
        public int $qrEmitidos,
        public AvanceData $avance,
        public bool $propio,
        public string $registradoPor,
        public int $juntoCon,
        public bool $esHoy,
        public bool $rendido,
        // Con historia en la puerta: no se elimina y, con ingresos, solo se
        // cambian las normas y quién atiende.
        public bool $conIngresos = false,
        public bool $conIncidencias = false,
        public int $codigosDeAula = 0,
        // Grupos de otros docentes invitados que aun no responden.
        public int $invitadosPendientes = 0,
        public bool $aulasPorConfirmar = false,
        // No se tomo: cerrado hasta que se reprograme.
        public bool $postergado = false,
        public ?string $motivoPostergacion = null,
        // Paso su hora y nadie ingreso.
        public bool $sinRegistro = false,
        // Lo cerro el sistema, no un docente.
        public bool $cierreAutomatico = false,
        public int $extendidoMinutos = 0,
    ) {}
}
