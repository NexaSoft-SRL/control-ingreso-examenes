<?php

declare(strict_types=1);

namespace App\Modules\Ingreso\Application\Actions;

use App\Modules\Examenes\Application\DTOs\CambioDeExamenData;
use App\Modules\Ingreso\Application\Contracts\CodigoQrGateway;
use App\Modules\Ingreso\Application\Contracts\CorreoQrGateway;

/**
 * Avisa por correo a los habilitados de un examen que algo cambio. Quien
 * recibe se calcula al momento (al cancelar, antes de que el examen se
 * borre) y el envio sale al terminar la peticion: con la cola sincrona un
 * grupo grande tardaria mucho dentro de la respuesta.
 */
final readonly class AvisarCambioDeExamen
{
    /**
     * Dias de anticipacion desde los que importa enterarse del aula.
     */
    private const DIAS_PARA_AULA = 2;

    public function __construct(
        private CodigoQrGateway $codigos,
        private CorreoQrGateway $correo,
    ) {}

    public function execute(CambioDeExamenData $cambio): void
    {
        if (config('umss.avisar_cambios') !== true) {
            return;
        }

        $estudiantes = $cambio->estudiantes;

        // Con el examen lejos, el aula la comunica el aviso del docente; solo
        // se avisa a quien ya esperaba su aula nueva porque le quitaron la suya.
        if (
            $cambio->tipo === CambioDeExamenData::AULA_ASIGNADA
            && ! $this->codigos->seAcerca($cambio->examenId, self::DIAS_PARA_AULA)
        ) {
            $estudiantes = $this->codigos->conAvisoDeCambio($cambio->examenId, $cambio->estudiantes ?? []);

            if ($estudiantes === []) {
                return;
            }
        }

        $destinatarios = $this->codigos->destinatariosDeCambio($cambio->examenId, $estudiantes);

        if ($destinatarios === []) {
            return;
        }

        $cancelado = $cambio->tipo === CambioDeExamenData::CANCELADO;

        app()->terminating(function () use ($cambio, $destinatarios, $cancelado): void {
            // Un envio largo no debe cortarse porque el visitante se fue.
            ignore_user_abort(true);
            set_time_limit(0);

            $existe = $this->codigos->existeExamen($cambio->examenId);

            // Cancelar avisa antes de borrar: si no se borro, no se cancelo.
            if ($cancelado === $existe) {
                return;
            }

            $this->correo->avisarCambio($destinatarios, $cambio, ! $cancelado);
        });
    }
}
