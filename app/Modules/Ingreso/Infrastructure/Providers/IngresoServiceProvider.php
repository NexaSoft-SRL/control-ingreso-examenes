<?php

declare(strict_types=1);

namespace App\Modules\Ingreso\Infrastructure\Providers;

use App\Modules\Estudiantes\Application\Contracts\CodigosQrDelEstudiante;
use App\Modules\Examenes\Application\DTOs\CambioDeExamenData;
use App\Modules\Ingreso\Application\Actions\AvisarCambioDeExamen;
use App\Modules\Ingreso\Application\Actions\EnviarRecordatoriosDeExamen;
use App\Modules\Ingreso\Application\Contracts\AccesoAulaGateway;
use App\Modules\Ingreso\Application\Contracts\AlmacenVideos;
use App\Modules\Ingreso\Application\Contracts\AnulacionIngresoGateway;
use App\Modules\Ingreso\Application\Contracts\CodigoQrGateway;
use App\Modules\Ingreso\Application\Contracts\CondicionHabilitacionGateway;
use App\Modules\Ingreso\Application\Contracts\ControlPuertaGateway;
use App\Modules\Ingreso\Application\Contracts\CorreoQrGateway;
use App\Modules\Ingreso\Application\Contracts\GeneradorImagenQr;
use App\Modules\Ingreso\Application\Contracts\IncidenciaGateway;
use App\Modules\Ingreso\Application\Contracts\IncidenciasComunesGateway;
use App\Modules\Ingreso\Application\Contracts\IngresoGateway;
use App\Modules\Ingreso\Application\Contracts\PuertaGateway;
use App\Modules\Ingreso\Application\Contracts\SinConexionGateway;
use App\Modules\Ingreso\Application\Contracts\Transaccion;
use App\Modules\Ingreso\Infrastructure\Files\AlmacenVideosEnDisco;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentAccesoAulaGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentAnulacionIngresoGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentCodigoQrGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentCondicionHabilitacionGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentControlPuertaGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentCorreoQrGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentIncidenciaGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentIncidenciasComunesGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentIngresoGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentPuertaGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\EloquentSinConexionGateway;
use App\Modules\Ingreso\Infrastructure\Persistence\TransaccionDeBaseDeDatos;
use App\Modules\Ingreso\Infrastructure\QR\CodigosQrDelEstudianteEmitidos;
use App\Modules\Ingreso\Infrastructure\QR\GeneradorImagenQrEndroid;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

/**
 * Enlaces contrato -> implementacion del modulo Ingreso.
 */
final class IngresoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AccesoAulaGateway::class, EloquentAccesoAulaGateway::class);
        $this->app->bind(ControlPuertaGateway::class, EloquentControlPuertaGateway::class);
        $this->app->bind(CodigoQrGateway::class, EloquentCodigoQrGateway::class);
        $this->app->bind(CondicionHabilitacionGateway::class, EloquentCondicionHabilitacionGateway::class);
        $this->app->bind(CorreoQrGateway::class, EloquentCorreoQrGateway::class);
        $this->app->bind(SinConexionGateway::class, EloquentSinConexionGateway::class);
        $this->app->bind(GeneradorImagenQr::class, GeneradorImagenQrEndroid::class);
        $this->app->bind(CodigosQrDelEstudiante::class, CodigosQrDelEstudianteEmitidos::class);
        $this->app->bind(IncidenciaGateway::class, EloquentIncidenciaGateway::class);
        $this->app->bind(IncidenciasComunesGateway::class, EloquentIncidenciasComunesGateway::class);
        $this->app->bind(AlmacenVideos::class, AlmacenVideosEnDisco::class);
        $this->app->bind(IngresoGateway::class, EloquentIngresoGateway::class);
        $this->app->bind(AnulacionIngresoGateway::class, EloquentAnulacionIngresoGateway::class);
        $this->app->bind(PuertaGateway::class, EloquentPuertaGateway::class);
        $this->app->bind(Transaccion::class, TransaccionDeBaseDeDatos::class);
    }

    public function boot(): void
    {
        Event::listen(CambioDeExamenData::class, [AvisarCambioDeExamen::class, 'execute']);

        $this->app->terminating(function (): void {
            $this->enviarRecordatoriosDelDia();
        });
    }

    /**
     * Sin planificador, el recordatorio del dia siguiente sale con la primera
     * peticion despues de las 08:00. Quien ya lo recibio no lo recibe de
     * nuevo; si falla, se reintenta a la media hora.
     */
    private function enviarRecordatoriosDelDia(): void
    {
        if (config('umss.recordatorios_automaticos') !== true) {
            return;
        }

        if ($this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            return;
        }

        $zona = config('umss.zona_horaria');
        $ahora = now(is_string($zona) ? $zona : 'America/La_Paz');

        if ($ahora->hour < 8) {
            return;
        }

        $clave = 'ingreso:recordatorios:'.$ahora->toDateString();

        if (! Cache::add($clave, true, 86400)) {
            return;
        }

        try {
            ignore_user_abort(true);
            set_time_limit(0);

            $this->app->make(EnviarRecordatoriosDeExamen::class)->execute();
        } catch (Throwable $error) {
            report($error);
            Cache::put($clave, true, 1800);
        }
    }
}
