// Lectura de los errores de la API (sección 3.1 del contrato).

// Cuando el fallo no es de lo que se envió sino del camino: sin conexión, la
// página caducó, demasiados intentos o el servidor falló. El texto del
// servidor en esos casos viene en inglés o no dice nada útil.
export function causaDe(error) {
    const estado = error?.response?.status;
    if (!error?.response) return 'Sin conexión con el servidor · revise su internet';
    if (estado === 419) return 'La página caducó · recárguela e intente de nuevo';
    if (estado === 429) {
        const segundos = Number(error.response.headers?.['retry-after']);
        return Number.isFinite(segundos) && segundos > 0
            ? `Demasiados intentos · espere ${segundos} ${segundos === 1 ? 'segundo' : 'segundos'}`
            : 'Demasiados intentos · espere un momento';
    }
    if (estado >= 500) {
        // Un mensaje propio de la aplicación se conserva; el de fábrica, no.
        const propio = error.response.data?.message;
        if (
            typeof propio === 'string' &&
            propio.trim() !== '' &&
            !/^server error$/i.test(propio.trim())
        ) {
            return null;
        }
        return 'El servidor tuvo un problema · intente de nuevo en unos minutos';
    }
    return null;
}

// El `message` del servidor o el texto por defecto; si el fallo es del
// camino (`causaDe`), esa causa, que guía mejor que un «no se pudo».
// Un 413 (el servidor rechaza el tamaño antes de leer la petición) tiene
// su propio texto: el del servidor viene en inglés.
export function mensajeDe(error, porDefecto = 'No se pudo completar') {
    if (error?.response?.status === 413) return 'Archivo demasiado grande';
    const causa = causaDe(error);
    if (causa) return causa;
    const mensaje = error?.response?.data?.message;
    return typeof mensaje === 'string' && mensaje.trim() !== '' ? mensaje : porDefecto;
}

// Validación 422: `{ campo: 'primer mensaje' }`, para la prop `error` de Campo.
export function erroresDe(error) {
    if (error?.response?.status !== 422) return {};
    const errores = error.response.data?.errors ?? {};
    return Object.fromEntries(
        Object.entries(errores).map(([campo, mensajes]) => [
            campo,
            Array.isArray(mensajes) ? mensajes[0] : String(mensajes),
        ])
    );
}

export function estadoDe(error) {
    return error?.response?.status ?? null;
}

// El `codigo` de un 409 (`EXAMEN_CON_INGRESOS`, `SIN_AULAS`…).
export function codigoDe(error) {
    return error?.response?.data?.codigo ?? null;
}
