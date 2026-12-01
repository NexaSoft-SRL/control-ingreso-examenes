<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Examenes;

use App\Modules\Examenes\Domain\Models\AccesoAula;
use App\Modules\Examenes\Domain\Models\Examen;
use App\Modules\Examenes\Domain\Models\ExamenAula;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El codigo de acceso del examen: seis digitos, unico, regenerable; lo ve y
 * lo cambia cualquier docente del examen. Con el entra, sin cuenta, quien
 * ayuda a controlar, y el docente lo autoriza. Consultarlo (GET) no lo
 * genera: eso lo hace solo el POST.
 */
final class CodigoDeAulaTest extends TestCase
{
    use ArmaExamenes;
    use RefreshDatabase;

    public function test_consulting_the_code_does_not_generate_it(): void
    {
        $docente = $this->docente();
        $examen = $this->examen($docente, [$this->grupo($docente)], [$this->aula(), $this->aula()], [
            'fecha' => '2026-10-12',
            'hora_inicio' => '08:15:00',
        ]);
        $cuenta = $this->cuenta($docente);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        for ($vez = 0; $vez < 2; $vez++) {
            $this->actingAs($cuenta)
                ->getJson($ruta)
                ->assertOk()
                ->assertJsonPath('data.codigo', null)
                ->assertJsonPath('data.generado_en', null)
                ->assertJsonPath('data.examen', '2026-10-12 08:15');
        }

        $this->assertDatabaseHas('examenes', ['id' => $examen->id, 'codigo_acceso' => null]);
        $this->assertDatabaseCount('bitacora_operaciones', 0);

        $this->actingAs($cuenta)
            ->getJson("/api/examenes/{$examen->id}")
            ->assertJsonPath('data.aulas_detalle.0.usa_codigo', false);
    }

    public function test_the_code_is_generated_on_request_and_then_kept(): void
    {
        $docente = $this->docente();
        $examen = $this->examen($docente, [$this->grupo($docente)], [$this->aula(), $this->aula()], [
            'fecha' => '2026-10-12',
            'hora_inicio' => '08:15:00',
        ]);
        $cuenta = $this->cuenta($docente);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        $respuesta = $this->actingAs($cuenta)
            ->postJson($ruta)
            ->assertOk()
            ->assertJsonPath('message', 'Código generado.')
            ->assertJsonPath('data.examen', '2026-10-12 08:15');

        $codigo = $respuesta->json('data.codigo');

        $this->assertIsString($codigo);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $codigo);
        $generadoEn = $respuesta->json('data.generado_en');

        $this->assertIsString($generadoEn);
        $this->assertStringEndsWith('-04:00', $generadoEn);
        $this->assertDatabaseHas('examenes', ['id' => $examen->id, 'codigo_acceso' => $codigo]);

        $this->actingAs($cuenta)
            ->getJson($ruta)
            ->assertOk()
            ->assertJsonPath('data.codigo', $codigo)
            ->assertJsonPath('data.generado_en', $generadoEn);

        // Es del examen: todas sus aulas dicen que usan codigo.
        $detalle = $this->actingAs($cuenta)->getJson("/api/examenes/{$examen->id}");
        $detalle->assertJsonPath('data.aulas_detalle.0.usa_codigo', true);
        $detalle->assertJsonPath('data.aulas_detalle.1.usa_codigo', true);
    }

    public function test_regenerating_replaces_the_code(): void
    {
        $docente = $this->docente();
        $examen = $this->examen($docente, [$this->grupo($docente)], [$this->aula()]);
        $cuenta = $this->cuenta($docente);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        $anterior = $this->actingAs($cuenta)->postJson($ruta)->json('data.codigo');

        $nuevo = $this->actingAs($cuenta)
            ->postJson($ruta)
            ->assertOk()
            ->assertJsonPath('message', 'Código regenerado.')
            ->assertJsonStructure(['data' => ['codigo', 'generado_en', 'encargado', 'examen']])
            ->json('data.codigo');

        $this->assertIsString($nuevo);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $nuevo);
        $this->assertNotSame($anterior, $nuevo);
        $this->assertDatabaseMissing('examenes', ['codigo_acceso' => $anterior]);
        $this->assertDatabaseHas('examenes', ['id' => $examen->id, 'codigo_acceso' => $nuevo]);
    }

    public function test_regenerating_closes_the_accesses_opened_with_the_previous_code(): void
    {
        $docente = $this->docente();
        $examen = $this->examen($docente, [$this->grupo($docente)], [$this->aula(), $this->aula()]);
        $cuenta = $this->cuenta($docente);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        $this->actingAs($cuenta)->postJson($ruta)->assertOk();
        [$primera, $segunda] = ExamenAula::where('examen_id', $examen->id)->orderBy('id')->get()->all();

        // Un acceso abierto en cada aula del examen.
        $accesos = [
            AccesoAula::create(['examen_aula_id' => $primera->id, 'nombre' => 'Vargas Arce Sergio', 'creado_en' => now()]),
            AccesoAula::create(['examen_aula_id' => $segunda->id, 'nombre' => 'Rojas Ledezma Andrea', 'creado_en' => now()]),
        ];

        $vale = static fn (AccesoAula $acceso): bool => AccesoAula::query()
            ->where('id', $acceso->id)
            ->whereIn('estado', ['PENDIENTE', 'AUTORIZADO'])
            ->exists();

        $this->assertTrue($vale($accesos[0]));
        $this->assertTrue($vale($accesos[1]));

        $this->actingAs($cuenta)->postJson($ruta)->assertOk();

        // Los accesos no se borran (los ingresos los nombran): dejan de valer.
        $this->assertFalse($vale($accesos[0]));
        $this->assertFalse($vale($accesos[1]));
        $this->assertDatabaseHas('accesos_aula', ['id' => $accesos[0]->id, 'estado' => 'CORTADO']);

        // Uno abierto despues con el codigo nuevo si vale.
        $this->travel(5)->seconds();

        $nuevo = AccesoAula::create(['examen_aula_id' => $primera->id, 'nombre' => 'Quiroga Marcelo', 'creado_en' => now()]);

        $this->assertDatabaseHas('accesos_aula', ['id' => $nuevo->id, 'estado' => 'PENDIENTE']);
    }

    public function test_each_exam_has_its_own_code(): void
    {
        $docente = $this->docente();
        $cuenta = $this->cuenta($docente);
        $codigos = [];

        for ($i = 0; $i < 6; $i++) {
            $examen = $this->examen($docente, [$this->grupo($docente)], [$this->aula(), $this->aula()]);

            $codigo = $this->actingAs($cuenta)
                ->postJson("/api/examenes/{$examen->id}/codigo")
                ->assertOk()
                ->json('data.codigo');

            $this->assertIsString($codigo);
            $codigos[] = $codigo;
        }

        $this->assertCount(6, array_unique($codigos));
    }

    public function test_any_teacher_of_the_exam_handles_the_code_but_not_a_stranger(): void
    {
        $registra = $this->docente();
        $sumado = $this->docente();
        $ajeno = $this->docente();
        $asignatura = $this->asignatura();
        $examen = $this->examen($registra, [
            $this->grupo($registra, $asignatura),
            $this->grupo($sumado, $asignatura),
        ], [$this->aula()]);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        $this->actingAs($this->cuenta($sumado))->getJson($ruta)->assertOk()->assertJsonPath('data.codigo', null);
        $this->actingAs($this->cuenta($sumado))->postJson($ruta)->assertOk();
        $this->actingAs($this->cuenta($sumado))->getJson($ruta)->assertOk()->assertJsonPath(
            'data.codigo',
            Examen::whereKey($examen->id)->value('codigo_acceso'),
        );

        $this->actingAs($this->cuenta($ajeno))
            ->getJson($ruta)
            ->assertForbidden()
            ->assertExactJson(['message' => 'Este examen no está a su cargo.', 'alcance' => true]);

        $codigo = Examen::whereKey($examen->id)->value('codigo_acceso');

        $this->actingAs($this->cuenta($ajeno))
            ->postJson($ruta)
            ->assertForbidden()
            ->assertJsonPath('alcance', true);

        $this->assertSame($codigo, Examen::whereKey($examen->id)->value('codigo_acceso'));
    }

    public function test_an_exam_that_does_not_exist_is_not_found(): void
    {
        $docente = $this->docente();
        $cuenta = $this->cuenta($docente);

        $this->actingAs($cuenta)
            ->getJson('/api/examenes/999999/codigo')
            ->assertNotFound()
            ->assertJsonPath('message', 'Examen no encontrado.');

        $this->actingAs($cuenta)->postJson('/api/examenes/999999/codigo')->assertNotFound();
        $this->actingAs($cuenta)->getJson('/api/examenes/abc/codigo')->assertNotFound();
    }

    public function test_generating_and_regenerating_are_recorded_in_the_audit_log(): void
    {
        $docente = $this->docente();
        $examen = $this->examen($docente, [$this->grupo($docente)], [$this->aula()]);
        $cuenta = $this->cuenta($docente);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        $this->actingAs($cuenta)->postJson($ruta)->assertOk()->assertJsonPath('message', 'Código generado.');
        // Consultarlo no asienta nada.
        $this->actingAs($cuenta)->getJson($ruta)->assertOk();

        $this->assertDatabaseCount('bitacora_operaciones', 1);
        $this->assertDatabaseHas('bitacora_operaciones', [
            'operacion' => 'codigo_aula.generar',
            'tabla_afectada' => 'examenes',
            'registro_id' => $examen->id,
            'usuario_id' => $cuenta->id,
        ]);

        $this->actingAs($cuenta)->postJson($ruta)->assertOk()->assertJsonPath('message', 'Código regenerado.');

        $this->assertDatabaseHas('bitacora_operaciones', [
            'operacion' => 'codigo_aula.regenerar',
            'registro_id' => $examen->id,
            'usuario_id' => $cuenta->id,
        ]);
    }

    public function test_the_code_needs_a_session_and_the_permission(): void
    {
        $docente = $this->docente();
        $aula = $this->aula();
        $examen = $this->examen($docente, [$this->grupo($docente)], [$aula]);
        $ruta = "/api/examenes/{$examen->id}/codigo";

        $this->getJson($ruta)->assertUnauthorized();
        $this->postJson($ruta)->assertUnauthorized();

        // El auxiliar a cargo del aula no tiene la pantalla de examenes.
        $auxiliar = $this->usuarioConRol('Auxiliar');
        $this->ponerACargo($examen, $aula, $auxiliar);

        $this->actingAs($auxiliar)->getJson($ruta)->assertForbidden()->assertJsonPath('permiso_requerido', 'examenes');
        $this->actingAs($auxiliar)->postJson($ruta)->assertForbidden()->assertJsonPath('permiso_requerido', 'examenes');

        $this->assertDatabaseHas('examenes', ['id' => $examen->id, 'codigo_acceso' => null]);
    }
}
