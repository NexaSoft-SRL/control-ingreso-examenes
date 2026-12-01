import { render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import ModoSinConexion from './ModoSinConexion';
import { estadoSinConexion } from '../../sinConexion/flujo';

vi.mock('../../api/cliente');
vi.mock('../../sinConexion/flujo', () => ({
    estadoSinConexion: vi.fn(),
    prepararSinConexion: vi.fn(),
    sincronizar: vi.fn(),
}));
vi.mock('../../sinConexion/entorno', () => ({
    almacenamientoDisponible: () => true,
    esNavegacionPrivada: () => Promise.resolve(false),
    pedirPersistencia: () => Promise.resolve(true),
}));

const montar = () =>
    render(
        <MemoryRouter>
            <ModoSinConexion aulaId={78} enLinea={false} />
        </MemoryRouter>
    );

describe('ModoSinConexion', () => {
    beforeEach(() => vi.clearAllMocks());

    it('con la lista guardada dice que puede seguir, cuántos y a qué hora se guardó', () => {
        estadoSinConexion.mockReturnValue({
            preparado: true,
            vigente: true,
            pendientes: 0,
            estudiantes: 29,
            guardadoMs: new Date(2026, 10, 30, 21, 5).getTime(),
        });
        montar();

        expect(screen.getByText('Si se cae el internet')).toBeVisible();
        expect(screen.getByText('Puede seguir')).toBeVisible();
        expect(screen.getByText('29 estudiantes guardados · 21:05')).toBeVisible();
        expect(screen.getByRole('button', { name: /Actualizar lista/ })).toBeVisible();
    });

    it('sin lista guardada avisa y ofrece guardarla', () => {
        estadoSinConexion.mockReturnValue({
            preparado: false,
            vigente: false,
            pendientes: 0,
            estudiantes: 0,
            guardadoMs: null,
        });
        montar();

        expect(screen.getByText('Sin guardar')).toBeVisible();
        expect(screen.getByRole('button', { name: /Guardar lista/ })).toBeVisible();
    });

    it('una lista de otro día no sirve', () => {
        estadoSinConexion.mockReturnValue({
            preparado: true,
            vigente: false,
            pendientes: 0,
            estudiantes: 29,
            guardadoMs: 1,
        });
        montar();

        expect(screen.getByText('Datos de otro día')).toBeVisible();
    });
});
