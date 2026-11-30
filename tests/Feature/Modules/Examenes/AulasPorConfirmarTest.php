<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Examenes;

use App\Modules\Academico\Domain\Models\Asignatura;
use App\Modules\Academico\Domain\Models\Aula;
use App\Modules\Academico\Domain\Models\Docente;
use App\Modules\Academico\Domain\Models\Grupo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Examenes cuyas aulas se confirman el dia del examen: se registran sin aulas,
 * no quedan incompletos y quien los atiende abre las aulas ese dia.
 */
final class AulasPorConfirmarTest extends TestCase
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

        $this->docente = $this->docente('Blanco Coca Leticia');
        $this->asignatura = $this->asignatura('Taller de Ingeniería de Software', '2010024');
        $this->grupo = $this->grupo($this->docente, $this->asignatura, '1');
        $this->estudiantesInscritos($this->grupo, 3);
        $this->aula = $this->aula('691A');
    }

    private function registrar(bool $porConfirmar = true): int
    {
        $id = $this->actingAs($this->cuenta($this->docente))
            ->postJson('/api/examenes', $this->cuerpo(
                $this->asignatura,
                [$this->grupo],
                [],
                ['aulas_por_confirmar' => $porConfirmar],
            ))
            ->assertCreated()
            ->json('data.id');
        $this->assertIsInt($id);

        return $id;
    }

    private function paraHoy(int $examenId): void
    {
        DB::table('examenes')->where('id', $examenId)->update(['fecha' => now()->toDateString()]);
    }

    public function test_con_las_aulas_por_confirmar_no_falta_nada_hasta_el_dia(): void
    {
        $id = $this->registrar();

        $this->actingAs($this->cuenta($this->docente))
            ->getJson("/api/examenes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.aulas_por_confirmar', true)
            ->assertJsonPath('data.avance.aulas', 'luego')
            ->assertJsonPath('data.avance.auxiliares', 'luego')
            ->assertJsonPath('data.estado', 'Falta habilitar estudiantes');
    }

    public function test_sin_la_marca_un_examen_sin_aulas_sigue_incompleto(): void
    {
        $id = $this->registrar(false);

        $this->actingAs($this->cuenta($this->docente))
            ->getJson("/api/examenes/{$id}")
            ->assertOk()
            ->assertJsonPath('data.aulas_por_confirmar', false)
            ->assertJsonPath('data.estado', 'Faltan aulas');
    }

    public function test_el_docente_abre_un_aula_el_dia_del_examen_y_queda_a_su_cargo(): void
    {
        $id = $this->registrar();
        $this->paraHoy($id);
        $cuenta = $this->cuenta($this->docente);

        $this->actingAs($cuenta)
            ->getJson('/api/examenes/por-abrir')
            ->assertOk()
            ->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.aulas', 0);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/aulas", ['aula_id' => $this->aula->id])
            ->assertCreated()
            ->assertJsonPath('aula_id', $this->aula->id);

        $this->assertDatabaseHas('examen_aula', [
            'examen_id' => $id,
            'aula_id' => $this->aula->id,
            'encargado_id' => $cuenta->getKey(),
        ]);
        $this->assertDatabaseHas('bitacora_operaciones', ['operacion' => 'examen.aula_abrir', 'registro_id' => $id]);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/aulas", ['aula_id' => $this->aula->id])
            ->assertUnprocessable();

        $this->actingAs($cuenta)
            ->getJson("/api/examenes/{$id}/aulas-disponibles")
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->aula->id)
            ->assertJsonPath('data.0.abierta', true);
    }

    public function test_no_se_abren_aulas_antes_del_dia_ni_a_quien_no_es_del_examen(): void
    {
        $id = $this->registrar();
        $cuenta = $this->cuenta($this->docente);

        $this->actingAs($cuenta)
            ->postJson("/api/examenes/{$id}/aulas", ['aula_id' => $this->aula->id])
            ->assertUnprocessable();

        $this->paraHoy($id);

        $ajeno = $this->cuenta($this->docente('Taborga Acha Fidel'));

        $this->actingAs($ajeno)
            ->postJson("/api/examenes/{$id}/aulas", ['aula_id' => $this->aula->id])
            ->assertForbidden();

        $this->actingAs($ajeno)
            ->getJson("/api/examenes/{$id}/aulas-disponibles")
            ->assertForbidden();
    }
}
