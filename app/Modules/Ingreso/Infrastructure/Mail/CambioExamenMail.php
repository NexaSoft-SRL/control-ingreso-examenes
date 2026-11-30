<?php

declare(strict_types=1);

namespace App\Modules\Ingreso\Infrastructure\Mail;

use App\Modules\Examenes\Application\DTOs\CambioDeExamenData;
use App\Modules\Ingreso\Application\DTOs\CredencialData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lo que cambio en un examen para un estudiante: postergado, nueva fecha u
 * hora, cancelado o cambio de aula. Marca su fila de `envios_correo` al
 * salir y, si falla, deja el error.
 */
final class CambioExamenMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public CredencialData $credencial,
        public CambioDeExamenData $cambio,
        public int $envioId,
    ) {}

    public static function titulo(string $tipo): string
    {
        return match ($tipo) {
            CambioDeExamenData::POSTERGADO => 'Examen postergado',
            CambioDeExamenData::REPROGRAMADO => 'Cambió el día u hora del examen',
            CambioDeExamenData::CANCELADO => 'Examen cancelado',
            CambioDeExamenData::AULA_QUITADA => 'Tu aula cambió',
            default => 'Tu aula del examen',
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: self::titulo($this->cambio->tipo).' · '.$this->credencial->examen,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'correos.cambio_examen',
            with: [
                'credencial' => $this->credencial,
                'cambio' => $this->cambio,
                'titulo' => self::titulo($this->cambio->tipo),
            ],
        );
    }

    public function send($mailer)
    {
        $enviado = parent::send($mailer);
        $ahora = now();

        DB::table('envios_correo')
            ->where('id', $this->envioId)
            ->update([
                'estado' => 'ENVIADO',
                'error' => null,
                'enviado_en' => $ahora,
                'updated_at' => $ahora,
            ]);

        return $enviado;
    }

    public function failed(Throwable $error): void
    {
        CodigoQrMail::marcarFallido($this->envioId, $error->getMessage());
    }
}
