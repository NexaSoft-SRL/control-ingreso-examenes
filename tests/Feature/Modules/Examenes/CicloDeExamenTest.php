<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Examenes;

use App\Modules\Academico\Domain\Models\Asignatura;
use App\Modules\Academico\Domain\Models\Aula;
use App\Modules\Academico\Domain\Models\Docente;
use App\Modules\Academico\Domain\Models\Grupo;
use App\Modules\Examenes\Application\Actions\CerrarExamenesVencidos;
use App\Modules\Examenes\Domain\Models\Examen;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Lo que le pasa a un examen mas alla de su hora: se extiende, se cierra solo
 * pasado el margen o se posterga si no se tomo.
 */
final class CicloDeExamenTest extends TestCase
{
    use ArmaExamenes;
    use RefreshDatabase;

    private Docente $docente;

    private Asignatura $asignatura;

    private Grupo $grupo;

    private Aula $aula;

    protected function setUp(): void
    {
        parent::setUp();

        config(['umss.margen_cierre_minutos' => 60]);
        $this->docente = $this->docenteConCuenta(
            $this->usuarioConPermisos(['examenes', 'seguimiento_vivo']),
            'Blanco Coca Leticia',
        );
        $this->asignatura = $this->asignatura('Taller de Ingeniería de Software', '2010024');
        $this->grupo = $this->grupo($this->docente, $this->asignatura, '1');
        $this->estudiantesInscritos($this->grupo, 2);
        $this->aula = $this->aula('691A');
    }

    private function registrar(): int
    {
        $id = $this->actingAs($this->cuenta($this->docente))
            ->postJson('/api/examenes', $this->cuerpo($this->asignatura, [$this->grupo], [$this->aula]))
            ->assertCreated()
            ->json('data.id');
        $this->assertIsInt($id);

        return $id;
    }

    /**
     * El examen hoy, desde `$inicio` y con la duracion dada: el reloj queda a
     * `$minutosDespues` de su inicio.
     */
    private function hoyA(int $id, int $minutosDespues, int $duracion = 90): void
    {
        $inicio = now()->subMinutes($minutosDespues)->setSecond(0);
        DB::table('examenes')->where('id', $id)->update([
            'fecha' => $inicio->toDateString(),
            'hora_inicio' => $inicio->format('H:i:s'),
            'duracion_minutos' => $duracion,
        ]);
    }

    private function ingreso(int $id): void
    {
        $estudiante = DB::table('inscripciones')->value('estudiante_id');
        DB::table('ingresos')->insert([
            'examen_id' => $id,
            'estudiante_id' => $estudiante,
            'aula_id' => $this->aula->id,
            'medio' => 'QR',
            'es_excepcion' => false,
            'registrado_en' => now(),
        ]);
    }

    public function test_pasado_el_fin_mas_el_margen_el_sistema_lo_cierra_solo(): void
    {
        $id = $this->registrar();
        // Duracion 90 min + margen 60: a los 151 minutos ya venció.
        $this->hoyA($id, 151);

        $cerrados = app(CerrarExamenesVencidos::class)->execute();

        $this->assertSame(1, $cerrados);
        $examen = Examen::findOrFail($id);
        $this->assertNotNull($examen->finalizado_en);
        $this->assertTrue($examen->cierre_automatico);
        $this->assertNull($examen->finalizado_por);
        $this->assertDatabaseHas('bitacora_operaciones', ['operacion' => 'examen.cierre_automatico', 'registro_id' => $id]);
    }

    public function test_dentro_del_margen_sigue_abierto(): void
    {
        $id = $this->registrar();
        $this->hoyA($id, 120);

        $this->assertSame(0, app(CerrarExamenesVencidos::class)->execute());
        $this->assertNull(DB::table('examenes')->where('id', $id)->value('finalizado_en'));
    }

    public function test_lo_que_se_extiende_corre_el_cierre_automatico(): void
    {
        $id = $this->registrar();
        $this->hoyA($id, 120);
        $cuenta = $this->cuenta($this->docente);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/extender", ['minutos' => 60])
            ->assertOk()
            ->assertJsonPath('extendido_minutos', 60);

        // A los 151 min ya no vence: ahora le toca a los 211.
        $this->hoyA($id, 160);
        $this->assertSame(0, app(CerrarExamenesVencidos::class)->execute());
        $this->hoyA($id, 215);
        $this->assertSame(1, app(CerrarExamenesVencidos::class)->execute());
        $this->assertDatabaseHas('bitacora_operaciones', ['operacion' => 'examen.extender', 'registro_id' => $id]);
    }

    public function test_la_extension_tiene_tope_y_pide_un_examen_abierto(): void
    {
        $id = $this->registrar();
        $cuenta = $this->cuenta($this->docente);

        // Aun no abrio: no se extiende.
        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/extender", ['minutos' => 30])
            ->assertStatus(409);

        $this->hoyA($id, 100);
        $this->actingAs($cuenta)->postJson("/api/examenes/{$id}/extender", ['minutos' => 120])->assertOk();
        $this->actingAs($cuenta)->postJson("/api/examenes/{$id}/extender", ['minutos' => 120])->assertOk();
        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/extender", ['minutos' => 30])
            ->assertUnprocessable();
        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/extender", ['minutos' => 2])
            ->assertUnprocessable();
    }

    public function test_un_examen_suspendido_no_se_cierra_solo(): void
    {
        $id = $this->registrar();
        $this->hoyA($id, 100);
        $this->actingAs($this->cuenta($this->docente))
            ->postJson("/api/examenes/{$id}/suspender", ['motivo' => 'CORTE_DE_LUZ'])
            ->assertOk();
        $this->hoyA($id, 300);

        $this->assertSame(0, app(CerrarExamenesVencidos::class)->execute());
    }

    public function test_sin_ingresos_pasado_su_dia_figura_sin_registro_y_se_puede_postergar(): void
    {
        $id = $this->registrar();
        $this->hoyA($id, 200);
        app(CerrarExamenesVencidos::class)->execute();
        $cuenta = $this->cuenta($this->docente);

        $this->actingAs($cuenta)
            ->getJson("/api/examenes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.sin_registro', true)
            ->assertJsonPath('data.rendido', true)
            ->assertJsonPath('data.estado', 'Sin registro')
            ->assertJsonPath('data.cierre_automatico', true);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/postergar", ['motivo' => 'El docente no pudo asistir'])
            ->assertOk();

        $this->actingAs($cuenta)
            ->getJson("/api/examenes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.postergado', true)
            ->assertJsonPath('data.motivo_postergacion', 'El docente no pudo asistir')
            ->assertJsonPath('data.rendido', false)
            ->assertJsonPath('data.sin_registro', false)
            ->assertJsonPath('data.estado', 'Postergado')
            ->assertJsonPath('data.accion.clave', 'reprogramar');
        $this->assertDatabaseHas('bitacora_operaciones', ['operacion' => 'examen.postergar', 'registro_id' => $id]);
    }

    public function test_con_un_ingreso_no_se_posterga_ni_figura_sin_registro(): void
    {
        $id = $this->registrar();
        $this->hoyA($id, 200);
        $this->ingreso($id);
        app(CerrarExamenesVencidos::class)->execute();
        $cuenta = $this->cuenta($this->docente);

        $this->actingAs($cuenta)
            ->getJson("/api/examenes/{$id}")
            ->assertJsonPath('data.sin_registro', false)
            ->assertJsonPath('data.rendido', true);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/postergar", ['motivo' => 'Cualquiera'])
            ->assertStatus(409)
            ->assertJsonPath('codigo', 'EXAMEN_CON_INGRESOS');
    }

    public function test_postergar_pide_motivo_y_es_del_docente_del_examen(): void
    {
        $id = $this->registrar();
        $cuenta = $this->cuenta($this->docente);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/postergar", ['motivo' => '  '])
            ->assertUnprocessable();

        $this->actingAs($this->cuenta($this->docente('Taborga Acha Fidel')))
            ->postJson("/api/examenes/{$id}/postergar", ['motivo' => 'No es suyo'])
            ->assertForbidden();
    }

    public function test_reprogramar_un_postergado_lo_deja_por_tomar(): void
    {
        $id = $this->registrar();
        $cuenta = $this->cuenta($this->docente);
        $this->actingAs($cuenta)->postJson("/api/examenes/{$id}/postergar", ['motivo' => 'Feriado'])->assertOk();

        $nuevo = $this->diaHabil(10);
        $this->actingAs($cuenta)
            ->putJson("/api/examenes/{$id}", $this->cuerpo($this->asignatura, [$this->grupo], [$this->aula], ['fecha' => $nuevo]))
            ->assertOk()
            ->assertJsonPath('data.postergado', false)
            ->assertJsonPath('data.rendido', false)
            ->assertJsonPath('data.fecha', $nuevo);

        $examen = Examen::findOrFail($id);
        $this->assertNull($examen->finalizado_en);
        $this->assertNull($examen->postergado_en);
    }

    public function test_en_el_seguimiento_el_fin_incluye_lo_extendido_y_dice_cuando_se_cierra(): void
    {
        $id = $this->registrar();
        $this->hoyA($id, 95);
        $cuenta = $this->cuenta($this->docente);
        $this->actingAs($cuenta)->postJson("/api/examenes/{$id}/extender", ['minutos' => 30])->assertOk();

        $respuesta = $this->actingAs($cuenta)->getJson("/api/examenes/{$id}/en-curso")->assertOk();

        $inicio = now()->subMinutes(95)->setSecond(0);
        $respuesta
            ->assertJsonPath('extendido_minutos', 30)
            ->assertJsonPath('fin', $inicio->copy()->addMinutes(120)->format('H:i'))
            ->assertJsonPath('cierre_automatico', $inicio->copy()->addMinutes(180)->format('H:i'))
            ->assertJsonPath('excedido', false);
    }
}
