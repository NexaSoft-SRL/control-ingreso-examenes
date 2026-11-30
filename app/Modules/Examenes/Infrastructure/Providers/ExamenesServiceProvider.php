<?php

declare(strict_types=1);

namespace App\Modules\Examenes\Infrastructure\Providers;

use App\Modules\Examenes\Application\Actions\CerrarExamenesVencidos;
use App\Modules\Examenes\Application\Actions\RegistrarAuxiliar;
use App\Modules\Examenes\Application\Contracts\AlcanceExamenGateway;
use App\Modules\Examenes\Application\Contracts\AperturaDeAulaGateway;
use App\Modules\Examenes\Application\Contracts\AuxiliarGateway;
use App\Modules\Examenes\Application\Contracts\CalendarioDeAulasGateway;
use App\Modules\Examenes\Application\Contracts\CodigoAulaGateway;
use App\Modules\Examenes\Application\Contracts\ConsultaExamenGateway;
use App\Modules\Examenes\Application\Contracts\EquipoDeExamenGateway;
use App\Modules\Examenes\Application\Contracts\ExamenGateway;
use App\Modules\Examenes\Application\Contracts\InvitacionExamenGateway;
use App\Modules\Examenes\Application\Contracts\PlantillaNormaGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentAlcanceExamenGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentAperturaDeAulaGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentAuxiliarGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentCalendarioDeAulasGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentCodigoAulaGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentConsultaExamenGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentEquipoDeExamenGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentExamenGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentInvitacionExamenGateway;
use App\Modules\Examenes\Infrastructure\Persistence\EloquentPlantillaNormaGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Enlaces contrato -> implementacion del modulo Examenes.
 */
final class ExamenesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AlcanceExamenGateway::class, EloquentAlcanceExamenGateway::class);
        $this->app->bind(ExamenGateway::class, EloquentExamenGateway::class);
        $this->app->bind(EquipoDeExamenGateway::class, EloquentEquipoDeExamenGateway::class);
        $this->app->bind(AperturaDeAulaGateway::class, EloquentAperturaDeAulaGateway::class);
        $this->app->bind(InvitacionExamenGateway::class, EloquentInvitacionExamenGateway::class);
        $this->app->bind(ConsultaExamenGateway::class, EloquentConsultaExamenGateway::class);
        $this->app->bind(CalendarioDeAulasGateway::class, EloquentCalendarioDeAulasGateway::class);
        $this->app->bind(AuxiliarGateway::class, EloquentAuxiliarGateway::class);
        $this->app->bind(CodigoAulaGateway::class, EloquentCodigoAulaGateway::class);
        $this->app->bind(PlantillaNormaGateway::class, EloquentPlantillaNormaGateway::class);

        $this->app->when(RegistrarAuxiliar::class)
            ->needs('$dominioCorreo')
            ->giveConfig('umss.dominio_correo_estudiantes', 'est.umss.edu');
    }

    /**
     * Sin tareas programadas en el servidor, los examenes que nadie finalizo se
     * cierran al terminar una peticion web, como mucho cada 30 segundos (el
     * candado de la cache). Un fallo no afecta a la respuesta, que ya salio.
     */
    public function boot(): void
    {
        $this->app->terminating(function (): void {
            if (config('umss.cierre_automatico') !== true) {
                return;
            }

            if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
                return;
            }

            if (! Cache::add('examenes:cierre_automatico', true, 30)) {
                return;
            }

            try {
                $this->app->make(CerrarExamenesVencidos::class)->execute();
            } catch (Throwable $error) {
                report($error);
            }
        });
    }
}
