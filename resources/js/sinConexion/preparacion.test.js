import { beforeEach, describe, expect, it, vi } from 'vitest';
import { agregarEvento, aulasDeHoy, instantaneaDe } from './almacen';
import { estadoDePreparacion, precargarAulasDeHoy } from './flujo';

const instantanea = (id) => {
    const ahora = new Date().toISOString();
    return {
        dispositivo: 'puesto-abc',
        instantanea_en: ahora,
        servidor_ahora: ahora,
        aula: { id, nombre: `Aula ${id}` },
        examenes: [{ id: 3, asignatura: 'Taller', tipo: 'Primer parcial', fecha: '2026-10-12' }],
        estudiantes: [],
    };
};

// Un servidor con dos aulas hoy; `fallan` son las que no dejan descargar.
function servidor({ fallan = [] } = {}) {
    return {
        get: vi.fn((url) => {
            if (url === '/puerta/aulas') {
                return Promise.resolve({
                    data: {
                        data: [
                            { aula_id: 5, nombre: '691A', abierta: false },
                            { aula_id: 9, nombre: '617', abierta: false },
                        ],
                        hoy: '2026-10-12',
                    },
                });
            }
            const id = Number(url.split('/')[3]);
            return fallan.includes(id)
                ? Promise.reject({ response: { status: 409 } })
                : Promise.resolve({ data: instantanea(id) });
        }),
        post: vi.fn().mockResolvedValue({ data: { aplicados: 0 } }),
    };
}

describe('precargarAulasDeHoy', () => {
    beforeEach(() => window.localStorage.clear());

    it('deja guardadas todas las aulas de hoy sin entrar a cada puerta', async () => {
        const api = servidor();

        const estado = await precargarAulasDeHoy(api);

        expect(estado).toEqual({ total: 2, listas: 2 });
        expect(aulasDeHoy()).toEqual([5, 9]);
        expect(instantaneaDe(5)).not.toBeNull();
        expect(instantaneaDe(9)).not.toBeNull();
    });

    it('cierra cada descarga para que no figure como un puesto que no envió lo suyo', async () => {
        const api = servidor();

        await precargarAulasDeHoy(api);

        const cierres = api.post.mock.calls.filter(([url]) => url.endsWith('/sincronizacion'));
        expect(cierres.map(([url]) => url)).toEqual([
            '/puerta/aulas/5/sincronizacion',
            '/puerta/aulas/9/sincronizacion',
        ]);
        expect(cierres[0][1].eventos).toEqual([]);
    });

    it('no vuelve a descargar lo que se guardó hace poco', async () => {
        const api = servidor();
        await precargarAulasDeHoy(api);
        api.get.mockClear();

        await precargarAulasDeHoy(api);

        expect(api.get.mock.calls.map(([url]) => url)).toEqual(['/puerta/aulas']);
    });

    it('no pisa lo decidido sin conexión que aún no llegó al servidor', async () => {
        const api = servidor();
        await precargarAulasDeHoy(api);
        agregarEvento(5, { uid: 'evento-0001-a', resultado: 'ADMITIDO' });
        // Pasa el tiempo de renovación.
        const luego = Date.now() + 30 * 60 * 1000;
        api.get.mockClear();

        await precargarAulasDeHoy(api, luego);

        const descargadas = api.get.mock.calls
            .map(([url]) => url)
            .filter((u) => u.includes('instantanea'));
        expect(descargadas).toEqual(['/puerta/aulas/9/instantanea']);
    });

    it('un aula que no se deja descargar no frena a las demás', async () => {
        const api = servidor({ fallan: [5] });

        const estado = await precargarAulasDeHoy(api);

        expect(estado).toEqual({ total: 2, listas: 1 });
        expect(instantaneaDe(9)).not.toBeNull();
    });

    it('sin aulas hoy no hay nada que preparar', async () => {
        const api = {
            get: vi.fn().mockResolvedValue({ data: { data: [], hoy: '2026-10-12' } }),
            post: vi.fn(),
        };

        expect(await precargarAulasDeHoy(api)).toEqual({ total: 0, listas: 0 });
        expect(estadoDePreparacion()).toEqual({ total: 0, listas: 0 });
    });
});
