import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import SelectorDeTipo from './SelectorDeTipo';

const TIPOS = [
    { valor: 'PRIMER_PARCIAL', etiqueta: 'Primer parcial' },
    { valor: 'SEGUNDO_PARCIAL', etiqueta: 'Segundo parcial' },
    { valor: 'FINAL', etiqueta: 'Examen final' },
];

describe('SelectorDeTipo', () => {
    it('muestra todos los tipos y marca el elegido', () => {
        render(<SelectorDeTipo tipos={TIPOS} valor="SEGUNDO_PARCIAL" onCambiar={() => {}} />);

        expect(screen.getAllByRole('radio')).toHaveLength(3);
        expect(screen.getByRole('radio', { name: 'Segundo parcial' })).toBeChecked();
        expect(screen.getByRole('radio', { name: 'Examen final' })).not.toBeChecked();
    });

    it('elegir uno avisa su valor', () => {
        const onCambiar = vi.fn();
        render(<SelectorDeTipo tipos={TIPOS} valor="PRIMER_PARCIAL" onCambiar={onCambiar} />);

        fireEvent.click(screen.getByRole('radio', { name: 'Examen final' }));

        expect(onCambiar).toHaveBeenCalledWith('FINAL');
    });

    it('un tipo con el calendario cerrado se ve apagado y no se elige', () => {
        const onCambiar = vi.fn();
        render(
            <SelectorDeTipo
                tipos={TIPOS}
                valor="SEGUNDO_PARCIAL"
                onCambiar={onCambiar}
                cerrado={(valor) => valor === 'PRIMER_PARCIAL'}
            />
        );

        const cerrado = screen.getByRole('radio', { name: /^Primer parcial/ });
        expect(cerrado).toBeDisabled();
        expect(screen.getByText('Calendario cerrado')).toBeInTheDocument();
        fireEvent.click(cerrado);
        expect(onCambiar).not.toHaveBeenCalled();
    });

    it('bloqueado no deja elegir ninguno', () => {
        render(<SelectorDeTipo tipos={TIPOS} valor="FINAL" onCambiar={() => {}} disabled />);

        screen.getAllByRole('radio').forEach((r) => expect(r).toBeDisabled());
    });
});
