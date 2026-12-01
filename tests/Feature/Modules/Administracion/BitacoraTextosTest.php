<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Administracion;

use App\Modules\Administracion\Application\Queries\ConsultarBitacora;
use Tests\TestCase;

/**
 * La bitácora muestra una frase por operación, no su clave técnica.
 */
final class BitacoraTextosTest extends TestCase
{
    public function test_las_operaciones_nuevas_se_muestran_en_castellano(): void
    {
        $claves = [
            'puerta.cambiar_aula',
            'acceso_aula.cambiar_aula',
            'aula.crear',
            'examen.aula_abrir',
            'examen.extender',
            'examen.postergar',
            'examen.cierre_automatico',
            'examen.cambio.avisar',
            'examen.recordatorio.enviar',
        ];

        foreach ($claves as $clave) {
            $texto = ConsultarBitacora::texto($clave);

            self::assertNotSame($clave, $texto, "«{$clave}» se muestra tal cual");
            self::assertStringNotContainsString('.', $texto);
        }
    }
}
