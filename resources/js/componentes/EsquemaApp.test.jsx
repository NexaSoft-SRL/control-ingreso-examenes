import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import { Route, Routes, useLocation } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import EsquemaApp from './EsquemaApp';
import { renderConSesion, usuarioDePrueba } from '../test/apoyo';
import { guardarAulasDeHoy } from '../sinConexion/almacen';

function Donde() {
    return <p>Estoy en {useLocation().pathname}</p>;
}

function montar(rol, ruta, cambios) {
    return renderConSesion(
        <Routes>
            <Route path="/login" element={<Donde />} />
            <Route
                path="*"
                element={
                    <EsquemaApp>
                        <Donde />
                    </EsquemaApp>
                }
            />
        </Routes>,
        { usuario: usuarioDePrueba(rol, cambios), ruta }
    );
}

const [lateral, inferior] = [0, 1];
const menus = () => screen.getAllByRole('navigation', { name: 'Principal' });
const enlaces = (menu) =>
    within(menu)
        .getAllByRole('link')
        .map((e) => e.textContent);

describe('EsquemaApp', () => {
    it('muestra el nombre, el rol y cerrar sesión arriba, en el teléfono y en escritorio', () => {
        montar('Docente', '/examenes');

        expect(screen.getAllByText('Blanco Coca Leticia')).toHaveLength(2);
        expect(screen.getAllByText('Docente')).toHaveLength(2);
        expect(screen.getAllByText('BC')).toHaveLength(2);
        expect(screen.getAllByRole('button', { name: 'Cerrar sesión' })).toHaveLength(2);
        // Fijos arriba, pero debajo de la banda de «sin conexión» cuando se ve
        // (`--banda` es su alto; sin banda vale 0).
        expect(screen.getByRole('banner')).toHaveClass('sticky', 'top-[var(--banda,0px)]');
        expect(screen.getByRole('complementary')).toHaveClass(
            'md:sticky',
            'md:top-[var(--banda,0px)]',
            'md:h-[calc(100dvh-var(--banda,0px))]'
        );
        expect(screen.getByText('Estoy en /examenes')).toBeInTheDocument();
    });

    it('el administrador ve sus dos secciones, cuatro vistas en la barra y el resto en «Más»', () => {
        montar('Administrador', '/periodo');

        expect(enlaces(menus()[lateral])).toEqual([
            'Período',
            'Oferta académica',
            'Aulas y mapa',
            'Docentes',
            'Padrón',
            'Reportes',
            'Usuarios y roles',
            'Bitácora',
            'Respaldo',
        ]);
        expect(within(menus()[lateral]).getByText('Preparación')).toBeInTheDocument();
        expect(within(menus()[lateral]).getByText('Sistema')).toBeInTheDocument();
        expect(enlaces(menus()[inferior])).toEqual(['Período', 'Docentes', 'Padrón', 'Reportes']);

        const mas = within(menus()[inferior]).getByRole('button', { name: 'Más' });
        expect(mas).toHaveAttribute('aria-expanded', 'false');
        fireEvent.click(mas);
        const hoja = screen.getByText('Más', { selector: 'p' }).closest('div').parentElement;
        expect(
            within(hoja)
                .getAllByRole('link')
                .map((e) => e.textContent)
        ).toEqual([
            'Oferta académicaPreparación',
            'Aulas y mapaPreparación',
            'Usuarios y rolesSistema',
            'BitácoraSistema',
            'RespaldoSistema',
        ]);

        fireEvent.click(within(hoja).getByRole('link', { name: /Bitácora/ }));
        expect(screen.getByText('Estoy en /bitacora')).toBeInTheDocument();
        expect(screen.queryByText('Más', { selector: 'p' })).not.toBeInTheDocument();
    });

    it('el docente tiene sus cinco vistas en la barra, sin «Más» ni las ocultas', () => {
        montar('Docente', '/examenes');

        expect(enlaces(menus()[lateral])).toEqual([
            'Exámenes',
            'Monitoreo del examen',
            'Punto de control',
            'Mis grupos',
            'Reportes',
        ]);
        expect(enlaces(menus()[inferior])).toEqual([
            'Exámenes',
            'Monitoreo',
            'Control',
            'Mis grupos',
            'Reportes',
        ]);
        expect(screen.queryByRole('button', { name: 'Más' })).not.toBeInTheDocument();
        expect(screen.queryByRole('link', { name: 'Habilitación' })).not.toBeInTheDocument();
    });

    it('el auxiliar ve Control y Mi aula', () => {
        montar('Auxiliar', '/ingreso');

        expect(enlaces(menus()[inferior])).toEqual(['Control', 'Mi aula']);
        expect(screen.getAllByText('Auxiliar')).toHaveLength(2);
    });

    it('las secciones solo se rotulan cuando la cuenta tiene más de una', () => {
        const { unmount } = montar('Docente', '/examenes');
        expect(within(menus()[lateral]).queryByText('Docencia')).not.toBeInTheDocument();
        unmount();

        montar('Docente', '/periodo', { permisos: ['examenes', 'periodo_oferta'] });
        expect(within(menus()[lateral]).getByText('Preparación')).toBeInTheDocument();
        expect(within(menus()[lateral]).getByText('Docencia')).toBeInTheDocument();
    });

    it('un rol creado ve las vistas de sus permisos y su nombre de rol tal cual', () => {
        montar('Docente', '/periodo', {
            rol: 'Coordinación',
            permisos: ['examenes', 'periodo_oferta'],
        });

        expect(enlaces(menus()[lateral])).toEqual(['Período', 'Oferta académica', 'Exámenes']);
        expect(screen.getAllByText('Coordinación')).toHaveLength(2);
    });

    it('con una sola vista no hay barra inferior', () => {
        montar('Administrador', '/bitacora', { permisos: ['bitacora'] });

        expect(menus()).toHaveLength(1);
        expect(enlaces(menus()[lateral])).toEqual(['Bitácora']);
    });

    it('lleva el logo y el nombre de la aplicación', () => {
        montar('Docente', '/examenes');
        expect(screen.getAllByRole('img', { name: 'Escudo de la UMSS' })).toHaveLength(2);
        expect(screen.getByText('Control de exámenes')).toBeInTheDocument();
    });

    it('marca la vista actual y, en una vista oculta, la de la que se viene', () => {
        const { unmount } = montar('Docente', '/en-curso/aula?examen=1&aula=31');
        within(menus()[lateral])
            .getAllByRole('link')
            .forEach((enlace) => {
                const actual = enlace.textContent === 'Monitoreo del examen';
                expect(enlace.getAttribute('aria-current')).toBe(actual ? 'page' : null);
            });
        unmount();

        montar('Docente', '/habilitacion?examen=2');
        expect(within(menus()[inferior]).getByRole('link', { name: 'Exámenes' })).toHaveAttribute(
            'aria-current',
            'page'
        );
    });

    it('solo ofrece las vistas para las que la cuenta tiene permiso', () => {
        montar('Administrador', '/bitacora', { permisos: ['bitacora', 'respaldo_restauracion'] });
        expect(enlaces(menus()[lateral])).toEqual(['Bitácora', 'Respaldo']);
    });

    it('cerrar sesión llama a salir y lleva al acceso', async () => {
        const { sesion } = montar('Auxiliar', '/ingreso');

        fireEvent.click(screen.getAllByRole('button', { name: 'Cerrar sesión' })[0]);
        await waitFor(() => expect(screen.getByText('Estoy en /login')).toBeInTheDocument());
        expect(sesion.salir).toHaveBeenCalledTimes(1);
    });

    it('quien no tiene puerta no ve el estado sin conexión, aunque el navegador guarde aulas de otra cuenta', () => {
        guardarAulasDeHoy([5]);
        montar('Administrador', '/periodo');

        expect(screen.queryByText('Requiere internet')).not.toBeInTheDocument();
        expect(screen.queryByText('Funciona sin internet')).not.toBeInTheDocument();
        window.localStorage.clear();
    });
});
