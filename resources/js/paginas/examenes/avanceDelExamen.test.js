import { describe, expect, it } from 'vitest';
import { PASOS, accionDe, primerPasoPendiente } from './avanceDelExamen';

const examen = (cambios = {}) => ({
    id: 6,
    fecha: '2026-11-26',
    grupos: ['2'],
    inscritos: 29,
    aulas: [],
    auxiliares: 0,
    habilitados: 26,
    qr_emitidos: 26,
    propio: true,
    es_hoy: true,
    aulas_por_confirmar: true,
    estado: 'Aulas por confirmar',
    accion: { clave: 'abrir_aulas', paso: null },
    avance: { grupos: 'ok', aulas: 'luego', auxiliares: 'luego', habilitacion: 'ok', qr: 'ok' },
    ...cambios,
});

describe('avanceDelExamen · aulas por confirmar', () => {
    it('el día del examen la acción lleva al Punto de control', () => {
        expect(accionDe(examen(), true, true, { hoy: '2026-11-26' })).toEqual({
            texto: 'Abrir aulas',
            a: '/control',
        });
    });

    it('antes del día no hay acción: el estado ya lo dice', () => {
        expect(accionDe(examen({ es_hoy: false, fecha: '2026-11-30' }), true, true)).toBeNull();
    });

    it('los pasos de aulas y equipo dicen cuándo se resuelven', () => {
        const detalle = (clave) => PASOS.find((p) => p.clave === clave).detalle(examen());
        expect(detalle('aulas')).toBe('El día del examen');
        expect(detalle('auxiliares')).toBe('Al abrir las aulas');
    });

    it('un paso «luego» no cuenta como pendiente', () => {
        expect(primerPasoPendiente(examen())).toBe(4);
        expect(
            primerPasoPendiente(examen({ avance: { ...examen().avance, habilitacion: 'ahora' } }))
        ).toBe('habilitar');
    });
});
