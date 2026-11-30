<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Examenes;

use App\Modules\Examenes\Domain\Rules\AvanceDeExamen;
use PHPUnit\Framework\TestCase;

/**
 * Con las aulas por confirmar, un examen sin aulas no esta incompleto: se
 * habilita y se emiten los codigos antes, y el aula se abre el dia del examen.
 */
final class AvanceDeExamenAulasPorConfirmarTest extends TestCase
{
    public function test_sin_aulas_y_sin_la_marca_faltan_aulas(): void
    {
        $avance = AvanceDeExamen::calcular(0, 0, 10, 0);

        $this->assertSame('Faltan aulas', $avance['estado']);
        $this->assertSame('elegir_aulas', $avance['accion']);
    }

    public function test_con_la_marca_lo_primero_es_habilitar(): void
    {
        $avance = AvanceDeExamen::calcular(0, 0, 10, 0, 0, 0, true);

        $this->assertSame('Falta habilitar estudiantes', $avance['estado']);
        $this->assertSame('luego', $avance['aulas']);
        $this->assertSame('luego', $avance['auxiliares']);
    }

    public function test_habilitados_sin_aula_se_emiten_codigos_sin_repartir(): void
    {
        $avance = AvanceDeExamen::calcular(0, 20, 0, 0, 0, 20, true);

        $this->assertSame('Faltan códigos QR', $avance['estado']);
        $this->assertSame('emitir_qr', $avance['accion']);
        $this->assertSame('ok', $avance['habilitacion']);
    }

    public function test_con_todo_listo_solo_queda_abrir_las_aulas(): void
    {
        $avance = AvanceDeExamen::calcular(0, 20, 0, 20, 0, 20, true);

        $this->assertSame('Aulas por confirmar', $avance['estado']);
        $this->assertSame('abrir_aulas', $avance['accion']);
        $this->assertSame('ok', $avance['qr']);
    }

    public function test_abiertas_las_aulas_el_reparto_sigue_siendo_opcional(): void
    {
        $avance = AvanceDeExamen::calcular(2, 20, 0, 20, 1, 20, true);

        $this->assertSame('Listo', $avance['estado']);
        $this->assertSame('ok', $avance['aulas']);
    }

    public function test_sin_la_marca_con_aulas_el_reparto_sigue_siendo_obligatorio(): void
    {
        $avance = AvanceDeExamen::calcular(2, 20, 0, 0, 1, 20);

        $this->assertSame('Falta repartir estudiantes', $avance['estado']);
    }
}
