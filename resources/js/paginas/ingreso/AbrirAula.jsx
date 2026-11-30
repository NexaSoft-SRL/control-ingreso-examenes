import PropTypes from 'prop-types';
import { useState } from 'react';
import { Check, Loader2 } from 'lucide-react';
import { api } from '../../api/cliente';
import { mensajeDe } from '../../api/errores';
import usarConsulta from '../../api/usarConsulta';
import Buscador from '../../componentes/Buscador';
import Chips from '../../componentes/Chips';
import EstadoCarga from '../../componentes/EstadoCarga';
import Insignia from '../../componentes/Insignia';
import { normalizar } from '../../utiles/texto';

const FOCO = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600';
const FILTROS = [
    { valor: 'libres', etiqueta: 'Libres' },
    { valor: 'todas', etiqueta: 'Todas' },
];

const lugar = (a) => [a.edificio, a.piso].filter(Boolean).join(' · ');

// Las aulas para abrir en un examen cuyas aulas se confirman el día del
// examen: primero las libres a esa hora y, entre ellas, las de sus horarios.
// Elegir una la deja a cargo de quien la abre y empieza ahí el control.
export default function AbrirAula({ examenId, onAbierta }) {
    const { datos, cargando, error, recargar } = usarConsulta(
        `/examenes/${examenId}/aulas-disponibles`
    );
    const [filtro, setFiltro] = useState('libres');
    const [buscada, setBuscada] = useState('');
    const [abriendo, setAbriendo] = useState(null);
    const [fallo, setFallo] = useState(null);

    const texto = normalizar(buscada.trim());
    const orden = (a) => (a.libre ? 0 : 2) + (a.sugerida ? 0 : 1);
    const visibles = (datos ?? [])
        .filter((a) => (filtro === 'libres' ? a.libre : true))
        .filter((a) => !texto || normalizar(`${a.nombre} ${lugar(a)}`).includes(texto))
        .sort(
            (a, b) =>
                orden(a) - orden(b) ||
                String(a.nombre).localeCompare(String(b.nombre), 'es', { numeric: true })
        );

    const abrir = async (aula) => {
        setAbriendo(aula.id);
        setFallo(null);
        try {
            await api.post(`/examenes/${examenId}/aulas`, { aula_id: aula.id });
            onAbierta(aula.id);
        } catch (falla) {
            setFallo(mensajeDe(falla, 'No se pudo abrir el aula'));
            setAbriendo(null);
        }
    };

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center gap-2">
                <Chips etiqueta="Aulas" opciones={FILTROS} valor={filtro} onCambiar={setFiltro} />
            </div>
            <Buscador
                valor={buscada}
                onCambiar={setBuscada}
                placeholder="Aula o edificio"
                etiqueta="Buscar aula"
            />
            {fallo && (
                <p role="alert" className="text-sm font-medium text-danger-700">
                    {fallo}
                </p>
            )}
            <EstadoCarga cargando={cargando} error={error} onReintentar={recargar} filas={4}>
                <ul className="max-h-[22rem] divide-y divide-slate-100 overflow-y-auto">
                    {visibles.map((a) => (
                        <li key={a.id}>
                            <button
                                type="button"
                                disabled={a.abierta || abriendo !== null}
                                onClick={() => abrir(a)}
                                className={`-mx-2 flex min-h-14 w-[calc(100%+1rem)] items-center gap-3 rounded-lg px-2 text-left hover:bg-slate-50 disabled:cursor-default disabled:hover:bg-transparent ${FOCO}`}
                            >
                                <span className="min-w-0 flex-1">
                                    <span className="block text-sm font-semibold text-slate-900">
                                        Aula {a.nombre}
                                    </span>
                                    <span className="block truncate text-xs text-slate-600">
                                        {a.libre ? lugar(a) || 'Sin edificio' : a.motivo}
                                    </span>
                                </span>
                                {abriendo === a.id ? (
                                    <Loader2 className="h-4 w-4 animate-spin text-slate-500" />
                                ) : a.abierta ? (
                                    <Insignia tono="exito">
                                        <Check className="h-3 w-3" /> Abierta
                                    </Insignia>
                                ) : a.libre ? (
                                    a.sugerida && <Insignia tono="primario">Sugerida</Insignia>
                                ) : (
                                    <Insignia tono="advertencia">Ocupada</Insignia>
                                )}
                            </button>
                        </li>
                    ))}
                    {visibles.length === 0 && (
                        <li className="py-6 text-center text-sm text-slate-600">
                            {filtro === 'libres' ? 'Ninguna aula libre' : 'Sin resultados'}
                        </li>
                    )}
                </ul>
            </EstadoCarga>
        </div>
    );
}

AbrirAula.propTypes = {
    examenId: PropTypes.number.isRequired,
    onAbierta: PropTypes.func.isRequired,
};
