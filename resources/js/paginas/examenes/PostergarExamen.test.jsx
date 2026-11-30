import { fireEvent, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { AvisoDePostergado, PostergarExamen } from './PostergarExamen';
import { api } from '../../api/cliente';
import { errorHttp, renderConSesion, simularApi } from '../../test/apoyo';

vi.mock('../../api/cliente');

const EXAMEN = {
    id: 6,
    asignatura: { id: 53, nombre: 'Taller de Ingeniería de Software' },
    tipo_texto: 'Segundo parcial',
    fecha: '2026-11-24',
    grupos: ['2'],
    aulas: ['606'],
    avance: { grupos: 'ok', aulas: 'ok', auxiliares: 'ok', habilitacion: 'ok', qr: 'ok' },
    propio: true,
};

describe('PostergarExamen', () => {
    beforeEach(() =>
        simularApi(api, { 'POST /examenes/6/postergar': { message: 'Examen postergado.' } })
    );

    it('pide el motivo y posterga', async () => {
        const onHecho = vi.fn();
        renderConSesion(<PostergarExamen examen={EXAMEN} onHecho={onHecho} />, { ruta: '/' });

        fireEvent.click(screen.getByRole('button', { name: 'Postergar' }));
        const enviar = screen.getAllByRole('button', { name: 'Postergar' }).at(-1);
        expect(enviar).toBeDisabled();

        fireEvent.change(screen.getByLabelText(/Motivo/), {
            target: { value: ' El docente no pudo asistir ' },
        });
        fireEvent.click(screen.getAllByRole('button', { name: 'Postergar' }).at(-1));

        await waitFor(() =>
            expect(api.post).toHaveBeenCalledWith('/examenes/6/postergar', {
                motivo: 'El docente no pudo asistir',
            })
        );
        await waitFor(() => expect(onHecho).toHaveBeenCalledWith('Examen postergado'));
    });

    it('si el servidor lo rechaza lo dice y no cierra', async () => {
        simularApi(api, {
            'POST /examenes/6/postergar': errorHttp(409, {
                message: 'El examen ya tiene ingresos: se tomó, no se puede postergar.',
                codigo: 'EXAMEN_CON_INGRESOS',
            }),
        });
        const onHecho = vi.fn();
        renderConSesion(<PostergarExamen examen={EXAMEN} onHecho={onHecho} />, { ruta: '/' });

        fireEvent.click(screen.getByRole('button', { name: 'Postergar' }));
        fireEvent.change(screen.getByLabelText(/Motivo/), { target: { value: 'Feriado' } });
        fireEvent.click(screen.getAllByRole('button', { name: 'Postergar' }).at(-1));

        expect(await screen.findByText(/ya tiene ingresos/)).toBeInTheDocument();
        expect(onHecho).not.toHaveBeenCalled();
    });
});

describe('AvisoDePostergado', () => {
    it('dice el motivo y ofrece reprogramar a quien lo registró', () => {
        renderConSesion(
            <AvisoDePostergado
                examen={{ ...EXAMEN, postergado: true, motivo_postergacion: 'Feriado' }}
            />,
            { ruta: '/' }
        );

        expect(screen.getByText(/Feriado/)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Reprogramar' })).toHaveAttribute(
            'href',
            '/examenes/nuevo?examen=6&paso=0'
        );
    });

    it('un colaborador ve el aviso pero no reprograma', () => {
        renderConSesion(
            <AvisoDePostergado examen={{ ...EXAMEN, propio: false, postergado: true }} />,
            { ruta: '/' }
        );

        expect(screen.queryByRole('link', { name: 'Reprogramar' })).not.toBeInTheDocument();
    });
});
