import PropTypes from 'prop-types';
import { Check, ClipboardCheck, ClipboardList, GraduationCap, Repeat, Users } from 'lucide-react';

// Un icono por tipo: se reconoce antes de leer.
const ICONOS = {
    PRIMER_PARCIAL: ClipboardList,
    SEGUNDO_PARCIAL: ClipboardCheck,
    FINAL: GraduationCap,
    SEGUNDA_INSTANCIA: Repeat,
    MESA: Users,
};

// El tipo de examen como tarjetas para tocar, en lugar de una lista
// desplegable: son cinco y se ven todos a la vez. Un tipo con el calendario
// cerrado se ve apagado y no se puede elegir.
export default function SelectorDeTipo({
    tipos,
    valor,
    onCambiar,
    cerrado = () => false,
    disabled = false,
}) {
    return (
        <div role="radiogroup" aria-labelledby="tipo-etiqueta">
            <span id="tipo-etiqueta" className="mb-1.5 block text-sm font-medium text-slate-700">
                Tipo
                <span className="ml-0.5 text-danger-600" aria-hidden="true">
                    *
                </span>
            </span>
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-5">
                {tipos.map((t) => {
                    const Icono = ICONOS[t.valor] ?? ClipboardList;
                    const activo = valor === t.valor;
                    const apagado = disabled || cerrado(t.valor);
                    return (
                        <button
                            key={t.valor}
                            type="button"
                            role="radio"
                            aria-checked={activo}
                            disabled={apagado}
                            onClick={() => onCambiar(t.valor)}
                            className={`relative flex min-h-16 flex-col items-start justify-center gap-1 rounded-lg border px-3 py-2 text-left text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500/50 disabled:cursor-not-allowed ${
                                activo
                                    ? 'border-primary-600 bg-primary-50 text-primary-800 ring-1 ring-primary-600'
                                    : 'border-slate-300 bg-white text-slate-700 hover:border-primary-300 hover:bg-slate-50 disabled:bg-slate-100 disabled:text-slate-400 disabled:hover:border-slate-300'
                            }`}
                        >
                            <Icono className="h-5 w-5" aria-hidden="true" />
                            <span>{t.etiqueta}</span>
                            {cerrado(t.valor) && (
                                <span className="text-xs font-normal">Calendario cerrado</span>
                            )}
                            {activo && (
                                <Check
                                    className="absolute right-2 top-2 h-4 w-4 text-primary-700"
                                    aria-hidden="true"
                                />
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}

SelectorDeTipo.propTypes = {
    tipos: PropTypes.arrayOf(
        PropTypes.shape({
            valor: PropTypes.string.isRequired,
            etiqueta: PropTypes.string.isRequired,
        })
    ).isRequired,
    valor: PropTypes.string,
    onCambiar: PropTypes.func.isRequired,
    cerrado: PropTypes.func,
    disabled: PropTypes.bool,
};
