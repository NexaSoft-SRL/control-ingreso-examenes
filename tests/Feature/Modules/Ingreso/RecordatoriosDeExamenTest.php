<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Ingreso;

use App\Modules\Ingreso\Application\Contracts\CodigoQrGateway;
use App\Modules\Ingreso\Infrastructure\Mail\RecordatorioExamenMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

final class RecordatoriosDeExamenTest extends TestCase
{
    use EscenarioDePuerta;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->armarExamen();
    }

    public function test_it_sends_one_reminder_to_each_enrolled_student_for_tomorrows_exam_only_once(): void
    {
        $this->examen->update(['fecha' => '2026-10-13']);

        [$primero, $segundo] = $this->habilitados(2);

        $tercero = $this->estudiantesInscritos($this->grupo, 1)[0];

        $destinatarios = [$primero, $segundo, $tercero];

        // Comprobamos que el gateway encuentra el examen de mañana.
        $gateway = app(
            CodigoQrGateway::class
        );

        self::assertSame(
            [$this->examen->id],
            $gateway->examenesParaRecordatorio('2026-10-13'),
            'El gateway no está encontrando el examen de mañana.'
        );

        // Comprobamos que encuentra los tres estudiantes inscritos.
        self::assertCount(
            3,
            $gateway->destinatariosParaRecordatorio($this->examen->id),
            'El gateway no está encontrando los tres estudiantes inscritos.'
        );

        Mail::fake();

        $this->comando('examenes:recordatorios')
            ->expectsOutputToContain('3 recordatorio(s) de examen enviados.')
            ->assertExitCode(0);

        Mail::assertQueuedCount(3);

        foreach ($destinatarios as $estudiante) {
            Mail::assertQueued(
                RecordatorioExamenMail::class,
                fn (RecordatorioExamenMail $correo): bool => $correo->hasTo(
                    $estudiante->codigo_universitario.'@est.umss.edu'
                )
                    && $correo->credencial->fecha === '2026-10-13'
                    && str_contains(
                        $correo->render(),
                        'Recordatorio: mañana tienes examen'
                    ),
            );

            $this->assertDatabaseHas('envios_correo', [
                'tipo' => 'RECORDATORIO_EXAMEN',
                'examen_id' => $this->examen->id,
                'estudiante_id' => $estudiante->id,
                'estado' => 'PENDIENTE',
                'solicitado_por' => null,
            ]);
        }

        Mail::assertQueued(
            RecordatorioExamenMail::class,
            fn (RecordatorioExamenMail $correo): bool => $correo->hasTo(
                $tercero->codigo_universitario.'@est.umss.edu'
            )
                && str_contains(
                    $correo->render(),
                    'El aula se confirmará posteriormente.'
                ),
        );

        $this->comando('examenes:recordatorios')
            ->expectsOutputToContain('0 recordatorio(s) de examen enviados.')
            ->assertExitCode(0);

        Mail::assertQueuedCount(3);

        $this->assertDatabaseCount('envios_correo', 3);
    }

    public function test_it_does_not_send_for_exams_that_are_not_tomorrow(): void
    {
        Mail::fake();

        $this->examen->update(['fecha' => '2026-10-14']);

        $this->habilitados(1);

        $this->comando('examenes:recordatorios')->assertExitCode(0);

        Mail::assertNothingQueued();

        $this->assertDatabaseCount('envios_correo', 0);
    }

    public function test_it_does_not_send_for_exams_without_enrolled_students(): void
    {
        Mail::fake();

        $this->examen->update(['fecha' => '2026-10-13']);

        $this->comando('examenes:recordatorios')->assertExitCode(0);

        Mail::assertNothingQueued();

        $this->assertDatabaseCount('envios_correo', 0);
    }

    public function test_it_does_not_remind_disabled_students(): void
    {
        $this->examen->update(['fecha' => '2026-10-13']);
        [$habilitado] = $this->habilitados(1);
        $inhabilitado = $this->estudiantesInscritos($this->grupo, 1)[0];
        $this->inhabilitar($this->examen, [$inhabilitado]);
        Mail::fake();

        $this->comando('examenes:recordatorios')->assertExitCode(0);

        Mail::assertQueuedCount(1);
        Mail::assertQueued(
            RecordatorioExamenMail::class,
            fn (RecordatorioExamenMail $correo): bool => $correo->hasTo($habilitado->codigo_universitario.'@est.umss.edu'),
        );
    }

    public function test_without_a_scheduler_the_first_request_after_eight_sends_the_reminders_once_a_day(): void
    {
        config(['umss.recordatorios_automaticos' => true]);
        Cache::flush();
        $this->examen->update(['fecha' => '2026-10-13']);
        $this->habilitados(2);
        Mail::fake();

        $this->fijarHora('2026-10-12 07:59:00');
        $this->getJson('/api/auth/sesion');
        Mail::assertNothingQueued();

        $this->fijarHora('2026-10-12 08:01:00');
        $this->getJson('/api/auth/sesion');
        Mail::assertQueuedCount(2);

        $this->getJson('/api/auth/sesion');
        Mail::assertQueuedCount(2);
    }

    public function test_the_automatic_reminders_are_off_by_default(): void
    {
        Cache::flush();
        $this->examen->update(['fecha' => '2026-10-13']);
        $this->habilitados(1);
        Mail::fake();

        $this->fijarHora('2026-10-12 09:00:00');
        $this->getJson('/api/auth/sesion');

        Mail::assertNothingQueued();
    }

    public function test_the_reminder_command_is_scheduled_daily_at_eight_in_the_local_timezone(): void
    {
        $eventos = $this->app->make(Schedule::class)->events();

        $recordatorio = collect($eventos)->first(
            static fn ($evento): bool => str_contains(
                (string) $evento->command,
                'examenes:recordatorios'
            ),
        );

        self::assertNotNull($recordatorio);

        self::assertSame('0 8 * * *', $recordatorio->expression);

        self::assertSame('America/La_Paz', $recordatorio->timezone);
    }

    private function comando(string $nombre): PendingCommand
    {
        $comando = $this->artisan($nombre);

        $this->assertInstanceOf(PendingCommand::class, $comando);

        return $comando;
    }
}
