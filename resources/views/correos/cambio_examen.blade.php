<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }} · {{ $credencial->examen }}</title>
</head>
<body style="font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #1e293b; margin: 0; padding: 24px; background: #f1f5f9;">
    <div style="max-width: 420px; margin: 0 auto; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px;">
        <p style="margin: 0; font-size: 12px; font-weight: 700; color: #1d4ed8;">
            UMSS{{ $credencial->facultad ? ' · '.$credencial->facultad : '' }}
        </p>
        <p style="margin: 4px 0 16px; font-size: 16px; font-weight: 700;">{{ $titulo }}</p>
        <p style="margin: 0; font-size: 14px; font-weight: 700;">{{ $credencial->examen }}</p>
        <p style="margin: 2px 0 12px; font-size: 13px; color: #475569;">{{ $credencial->estudiante }} · Código {{ $credencial->codigo }}</p>

        @switch($cambio->tipo)
            @case('POSTERGADO')
                <p style="margin: 0; font-size: 14px;">No se toma el {{ $credencial->fecha }}. Se avisará la nueva fecha.</p>
                @if ($cambio->motivo)
                    <p style="margin: 8px 0 0; font-size: 13px; color: #475569;">Motivo: {{ $cambio->motivo }}</p>
                @endif
                @break

            @case('REPROGRAMADO')
                @if ($cambio->fechaAnterior)
                    <p style="margin: 0; font-size: 13px; color: #64748b; text-decoration: line-through;">
                        {{ $cambio->fechaAnterior }} · {{ $cambio->horaAnterior }} · {{ $cambio->duracionAnterior }} min
                    </p>
                @endif
                <p style="margin: 4px 0 0; font-size: 14px; font-weight: 700;">
                    {{ $credencial->fecha }} · {{ $credencial->hora }} · {{ $credencial->duracion }} min
                </p>
                @break

            @case('CANCELADO')
                <p style="margin: 0; font-size: 14px;">El examen del {{ $credencial->fecha }} se canceló.</p>
                @break

            @case('AULA_QUITADA')
                <p style="margin: 0; font-size: 14px;">Tu aula ya no se usa. Se avisará la nueva.</p>
                <p style="margin: 8px 0 0; font-size: 13px; color: #475569;">{{ $credencial->fecha }} · {{ $credencial->hora }}</p>
                @break

            @default
                <p style="margin: 0; font-size: 14px;">{{ $credencial->fecha }} · {{ $credencial->hora }} · {{ $credencial->duracion }} min</p>
                <p style="margin: 4px 0 0; font-size: 14px;">
                    @if ($credencial->aula)
                        <strong>Aula {{ $credencial->aula->nombre }}</strong>@if ($credencial->aula->ubicacion()) · {{ $credencial->aula->ubicacion() }}@endif
                    @else
                        El aula se confirmará posteriormente.
                    @endif
                </p>
        @endswitch
    </div>
</body>
</html>
