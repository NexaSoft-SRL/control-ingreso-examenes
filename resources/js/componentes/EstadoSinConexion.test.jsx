import { render, screen } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import EstadoSinConexion from './EstadoSinConexion';

const montar = (preparacion, compacto = false) =>
    render(<EstadoSinConexion preparacion={preparacion} compacto={compacto} />);

describe('EstadoSinConexion', () => {
    it('sin aulas hoy no aparece', () => {
        const { container } = montar({ total: 0, listas: 0 });
        expect(container).toBeEmptyDOMElement();
    });

    it('con todas las aulas guardadas dice que está listo', () => {
        montar({ total: 2, listas: 2, persistente: true });
        const estado = screen.getByRole('status');
        expect(estado).toHaveTextContent('Funciona sin internet');
        expect(estado).toHaveAttribute('title', '2 de 2 aulas guardadas en este equipo');
    });

    it('con aulas por guardar avisa que falta preparar', () => {
        montar({ total: 3, listas: 1 });
        expect(screen.getByRole('status')).toHaveTextContent('Requiere internet');
        expect(screen.getByRole('status').title).toMatch(/abra la aplicación con internet/);
    });

    it('mientras descarga dice que está preparando', () => {
        montar({ total: 3, listas: 1, trabajando: true });
        expect(screen.getByRole('status')).toHaveTextContent('Guardando datos…');
    });

    it('si el navegador no promete conservarlo, lo dice en el detalle', () => {
        montar({ total: 1, listas: 1, persistente: false });
        expect(screen.getByRole('status').title).toMatch(/podría borrarlas/);
    });

    it('en el teléfono va solo con ícono y conserva el nombre accesible', () => {
        montar({ total: 1, listas: 1 }, true);
        const estado = screen.getByRole('status');
        expect(estado).not.toHaveTextContent('Funciona sin internet');
        expect(estado).toHaveAttribute(
            'aria-label',
            expect.stringContaining('Funciona sin internet')
        );
    });
});
