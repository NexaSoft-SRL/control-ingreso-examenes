import PropTypes from 'prop-types';
import { CloudCheck, CloudOff, Loader2 } from 'lucide-react';

const TONOS = {
    listo: 'bg-success-50 text-success-800',
    preparando: 'bg-slate-100 text-slate-700',
    falta: 'bg-warning-50 text-warning-800',
};

// Si este equipo ya tiene guardadas las aulas de hoy para seguir trabajando
// aunque se caiga el internet. `preparacion` sale de usarPreparacion. No
// aparece si la cuenta no tiene aulas hoy.
export default function EstadoSinConexion({ preparacion, compacto = false }) {
    const { total, listas, trabajando, persistente } = preparacion;
    if (total === 0) return null;

    const completo = listas >= total;
    const fase = completo ? 'listo' : trabajando ? 'preparando' : 'falta';
    const texto = {
        listo: 'Funciona sin internet',
        preparando: 'Guardando datos…',
        falta: 'Requiere internet',
    }[fase];
    const Icono = { listo: CloudCheck, preparando: Loader2, falta: CloudOff }[fase];
    const detalle = [
        `${listas} de ${total} ${total === 1 ? 'aula guardada' : 'aulas guardadas'} en este equipo`,
        completo && persistente === false ? 'el navegador podría borrarlas si falta espacio' : null,
        fase === 'falta' ? 'abra la aplicación con internet para guardarlas' : null,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <span
            role="status"
            title={detalle}
            aria-label={`${texto}. ${detalle}`}
            className={`inline-flex shrink-0 items-center gap-1.5 rounded-full text-xs font-medium ${TONOS[fase]} ${compacto ? 'h-9 w-9 justify-center' : 'px-2.5 py-1'}`}
        >
            <Icono
                className={`h-4 w-4 ${fase === 'preparando' ? 'animate-spin' : ''}`}
                aria-hidden="true"
            />
            {!compacto && texto}
        </span>
    );
}

EstadoSinConexion.propTypes = {
    preparacion: PropTypes.shape({
        total: PropTypes.number.isRequired,
        listas: PropTypes.number.isRequired,
        trabajando: PropTypes.bool,
        persistente: PropTypes.bool,
    }).isRequired,
    compacto: PropTypes.bool,
};
