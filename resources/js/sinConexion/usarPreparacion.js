import { useEffect, useState } from 'react';
import { api } from '../api/cliente';
import { pedirPersistencia } from './entorno';
import { estadoDePreparacion, precargarAulasDeHoy } from './flujo';

// Cada cuánto se revisa que las aulas de hoy estén listas.
const REVISION_MS = 5 * 60 * 1000;

// Una sola preparación a la vez, aunque la pidan varios componentes.
let enCurso = null;

function preparar() {
    if (enCurso) return enCurso;
    enCurso = precargarAulasDeHoy(api)
        .catch(() => estadoDePreparacion())
        .finally(() => {
            enCurso = null;
        });
    return enCurso;
}

// Deja listas, en segundo plano, las aulas que la cuenta atiende hoy y dice
// cómo van: `total` aulas, `listas` ya guardadas, `trabajando` mientras
// descarga y `persistente` si el navegador promete no borrarlas. Sin conexión
// solo informa de lo ya guardado.
export default function usePreparacion(activa) {
    const [estado, setEstado] = useState(() => estadoDePreparacion());
    const [trabajando, setTrabajando] = useState(false);
    const [persistente, setPersistente] = useState(null);

    useEffect(() => {
        if (!activa) return undefined;
        let vivo = true;

        const ciclo = async () => {
            if (typeof navigator !== 'undefined' && navigator.onLine === false) {
                if (vivo) setEstado(estadoDePreparacion());
                return;
            }
            setTrabajando(true);
            const nuevo = await preparar();
            if (!vivo) return;
            setTrabajando(false);
            setEstado(nuevo);
        };
        const alVolver = () => {
            if (!document.hidden) ciclo();
        };

        ciclo();
        pedirPersistencia().then((p) => vivo && setPersistente(p));
        const reloj = setInterval(ciclo, REVISION_MS);
        window.addEventListener('online', ciclo);
        document.addEventListener('visibilitychange', alVolver);
        return () => {
            vivo = false;
            clearInterval(reloj);
            window.removeEventListener('online', ciclo);
            document.removeEventListener('visibilitychange', alVolver);
        };
    }, [activa]);

    return { ...estado, trabajando, persistente };
}
