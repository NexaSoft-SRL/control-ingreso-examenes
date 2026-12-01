import { describe, expect, it } from 'vitest';
import { causaDe, codigoDe, erroresDe, estadoDe, mensajeDe } from './errores';
import { errorHttp } from '../test/apoyo';

describe('errores de la API', () => {
    it('toma el mensaje del servidor o el texto por defecto', () => {
        expect(mensajeDe(errorHttp(409, { message: 'Examen con ingresos.' }))).toBe(
            'Examen con ingresos.'
        );
        expect(mensajeDe(errorHttp(404), 'No se pudo guardar')).toBe('No se pudo guardar');
    });

    it('dice la causa cuando el fallo es del camino y no de lo enviado', () => {
        expect(mensajeDe(new Error('red'), 'No se pudo guardar')).toBe(
            'Sin conexión con el servidor · revise su internet'
        );
        expect(mensajeDe(errorHttp(419), 'No se pudo guardar')).toBe(
            'La página caducó · recárguela e intente de nuevo'
        );
        expect(mensajeDe(errorHttp(429), 'No se pudo guardar')).toBe(
            'Demasiados intentos · espere un momento'
        );
        expect(causaDe({ response: { status: 429, headers: { 'retry-after': '30' } } })).toBe(
            'Demasiados intentos · espere 30 segundos'
        );
        expect(mensajeDe(errorHttp(500, { message: 'Server Error' }), 'No se pudo guardar')).toBe(
            'El servidor tuvo un problema · intente de nuevo en unos minutos'
        );
        expect(mensajeDe(errorHttp(500, { message: 'No se pudo generar.' }), 'Otro')).toBe(
            'No se pudo generar.'
        );
    });

    it('convierte la validación 422 en un mensaje por campo', () => {
        const error = errorHttp(422, {
            message: '…',
            errors: { usuario: ['En uso', 'Otro'], correo: ['No válido'] },
        });
        expect(erroresDe(error)).toEqual({ usuario: 'En uso', correo: 'No válido' });
        expect(erroresDe(errorHttp(500))).toEqual({});
    });

    it('lee el estado y el código', () => {
        expect(estadoDe(errorHttp(423))).toBe(423);
        expect(estadoDe(new Error('red'))).toBeNull();
        expect(codigoDe(errorHttp(409, { codigo: 'SIN_AULAS' }))).toBe('SIN_AULAS');
    });
});
