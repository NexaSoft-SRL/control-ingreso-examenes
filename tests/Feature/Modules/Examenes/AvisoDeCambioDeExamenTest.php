<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Examenes;

use App\Modules\Academico\Domain\Models\Asignatura;
use App\Modules\Academico\Domain\Models\Aula;
use App\Modules\Academico\Domain\Models\Docente;
use App\Modules\Academico\Domain\Models\Grupo;
use App\Modules\Ingreso\Infrastructure\Mail\CambioExamenMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Los habilitados reciben un correo cuando el examen se posterga, cambia de
 * dia u hora, se cancela o pierde su aula.
 */
final class AvisoDeCambioDeExamenTest extends TestCase
{
    use ArmaExamenes;
    use RefreshDatabase;

    public function test_postergar_avisa_a_los_habilitados_con_el_motivo(): void
    {
        [$docente, $asignatura, $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$uno, $dos, $sinHabilitar] = $this->estudiantesInscritos($grupo, 3);
        $this->habilitar($examen, [$uno, $dos], $aula);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->postJson("/api/examenes/{$examen->id}/postergar", ['motivo' => 'Feriado local'])
            ->assertOk();

        Mail::assertQueuedCount(2);
        Mail::assertQueued(
            CambioExamenMail::class,
            fn (CambioExamenMail $correo): bool => $correo->hasTo($uno->codigo_universitario.'@est.umss.edu')
                && str_contains((string) $correo->envelope()->subject, 'Examen postergado')
                && str_contains($correo->render(), 'Feriado local'),
        );
        Mail::assertNotQueued(
            CambioExamenMail::class,
            fn (CambioExamenMail $correo): bool => $correo->hasTo($sinHabilitar->codigo_universitario.'@est.umss.edu'),
        );
        $this->assertDatabaseHas('envios_correo', [
            'tipo' => 'CAMBIO_EXAMEN',
            'examen_id' => $examen->id,
            'estudiante_id' => $uno->id,
            'solicitado_por' => null,
        ]);
    }

    public function test_cambiar_el_dia_u_hora_avisa_con_lo_anterior_y_lo_nuevo(): void
    {
        [$docente, $asignatura, $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$uno] = $this->estudiantesInscritos($grupo, 1);
        $this->habilitar($examen, [$uno], $aula);
        $anterior = $examen->fecha->format('Y-m-d');
        $nuevo = $this->diaHabil(9);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->putJson("/api/examenes/{$examen->id}", $this->cuerpo($asignatura, [$grupo], [$aula], ['fecha' => $nuevo]))
            ->assertOk();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(
            CambioExamenMail::class,
            fn (CambioExamenMail $correo): bool => $correo->cambio->fechaAnterior === $anterior
                && $correo->credencial->fecha === $nuevo
                && str_contains($correo->render(), $anterior),
        );
    }

    public function test_guardar_sin_cambiar_dia_hora_ni_aulas_no_avisa(): void
    {
        [$docente, $asignatura, $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$uno] = $this->estudiantesInscritos($grupo, 1);
        $this->habilitar($examen, [$uno], $aula);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->putJson("/api/examenes/{$examen->id}", $this->cuerpo($asignatura, [$grupo], [$aula], [
                'fecha' => $examen->fecha->format('Y-m-d'),
                'hora_inicio' => substr((string) $examen->hora_inicio, 0, 5),
                'duracion_minutos' => $examen->duracion_minutos,
                'normas' => 'Otra norma.',
            ]))
            ->assertOk();

        Mail::assertNothingQueued();
    }

    public function test_quitar_un_aula_avisa_solo_a_sus_estudiantes(): void
    {
        [$docente, $asignatura, $grupo, $seQueda] = $this->armar();
        $seVa = $this->aula('692B');
        $examen = $this->examen($docente, [$grupo], [$seQueda, $seVa]);
        [$uno, $dos] = $this->estudiantesInscritos($grupo, 2);
        $this->habilitar($examen, [$uno], $seQueda);
        $this->habilitar($examen, [$dos], $seVa);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->putJson("/api/examenes/{$examen->id}", $this->cuerpo($asignatura, [$grupo], [$seQueda], [
                'fecha' => $examen->fecha->format('Y-m-d'),
                'hora_inicio' => substr((string) $examen->hora_inicio, 0, 5),
                'duracion_minutos' => $examen->duracion_minutos,
            ]))
            ->assertOk();

        Mail::assertQueuedCount(1);
        Mail::assertQueued(
            CambioExamenMail::class,
            fn (CambioExamenMail $correo): bool => $correo->hasTo($dos->codigo_universitario.'@est.umss.edu')
                && str_contains((string) $correo->envelope()->subject, 'Tu aula cambió'),
        );
    }

    public function test_cancelar_avisa_aunque_el_examen_ya_no_exista(): void
    {
        [$docente, , $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$uno, $dos] = $this->estudiantesInscritos($grupo, 2);
        $this->habilitar($examen, [$uno, $dos], $aula);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->deleteJson("/api/examenes/{$examen->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('examenes', ['id' => $examen->id]);
        Mail::assertQueuedCount(2);
        Mail::assertQueued(
            CambioExamenMail::class,
            fn (CambioExamenMail $correo): bool => str_contains((string) $correo->envelope()->subject, 'Examen cancelado'),
        );
        $this->assertDatabaseHas('envios_correo', [
            'tipo' => 'CAMBIO_EXAMEN',
            'examen_id' => null,
            'estudiante_id' => $uno->id,
        ]);
    }

    public function test_un_examen_que_no_se_pudo_eliminar_no_avisa(): void
    {
        [$docente, , $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$uno] = $this->estudiantesInscritos($grupo, 1);
        $this->habilitar($examen, [$uno], $aula);
        DB::table('ingresos')->insert([
            'examen_id' => $examen->id,
            'estudiante_id' => $uno->id,
            'aula_id' => $aula->id,
            'medio' => 'QR',
            'es_excepcion' => false,
            'registrado_en' => now(),
        ]);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->deleteJson("/api/examenes/{$examen->id}")
            ->assertStatus(409);

        Mail::assertNothingQueued();
    }

    public function test_no_avisa_a_inhabilitados_y_si_a_quien_ya_recibio_algo_del_examen(): void
    {
        [$docente, , $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$habilitado, $inhabilitado, $conRecordatorio, $sinNada] = $this->estudiantesInscritos($grupo, 4);
        $this->habilitar($examen, [$habilitado], $aula);
        $this->inhabilitar($examen, [$inhabilitado]);
        DB::table('envios_correo')->insert([
            'tipo' => 'RECORDATORIO_EXAMEN',
            'destinatario' => $conRecordatorio->codigo_universitario.'@est.umss.edu',
            'examen_id' => $examen->id,
            'estudiante_id' => $conRecordatorio->id,
            'estado' => 'ENVIADO',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->postJson("/api/examenes/{$examen->id}/postergar", ['motivo' => 'Feriado local'])
            ->assertOk();

        Mail::assertQueuedCount(2);
        foreach ([$habilitado, $conRecordatorio] as $estudiante) {
            Mail::assertQueued(
                CambioExamenMail::class,
                fn (CambioExamenMail $correo): bool => $correo->hasTo($estudiante->codigo_universitario.'@est.umss.edu'),
            );
        }
    }

    public function test_el_aviso_se_apaga_con_la_configuracion(): void
    {
        config(['umss.avisar_cambios' => false]);
        [$docente, , $grupo, $aula] = $this->armar();
        $examen = $this->examen($docente, [$grupo], [$aula]);
        [$uno] = $this->estudiantesInscritos($grupo, 1);
        $this->habilitar($examen, [$uno], $aula);
        Mail::fake();

        $this->actingAs($this->cuenta($docente))
            ->postJson("/api/examenes/{$examen->id}/postergar", ['motivo' => 'Feriado local'])
            ->assertOk();

        Mail::assertNothingQueued();
    }

    /**
     * @return array{0: Docente, 1: Asignatura, 2: Grupo, 3: Aula}
     */
    private function armar(): array
    {
        $docente = $this->docenteConCuenta($this->usuarioConPermisos(['examenes']), 'Blanco Coca Leticia');
        $asignatura = $this->asignatura('Taller de Ingeniería de Software', '2010024');

        return [$docente, $asignatura, $this->grupo($docente, $asignatura, '1'), $this->aula('691A')];
    }
}
