import PropTypes from 'prop-types';
import { useState } from 'react';
import { CalendarClock, CalendarX } from 'lucide-react';
import { Link } from 'react-router-dom';
import { api } from '../../api/cliente';
import { erroresDe, mensajeDe } from '../../api/errores';
import Boton from '../../componentes/Boton';
import Campo from '../../componentes/Campo';
import Dialogo from '../../componentes/Dialogo';
import { FORMA_EXAMEN, tipoDe } from './avanceDelExamen';

const FOCO =
    'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600';
const BOTON = `inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 text-sm font-medium ${FOCO}`;

// Un examen que no se tomó se posterga, con su motivo, y se reprograma
// cuando haya nueva fecha. Solo si nadie ingresó: con un ingreso se tomó.
// `onHecho` corre tras postergar, para releer el examen.
export function PostergarExamen({ examen, onHecho }) {
    const [abierto, setAbierto] = useState(false);
    const [motivo, setMotivo] = useState('');
    const [enviando, setEnviando] = useState(false);
    const [error, setError] = useState(null);

    const cerrar = () => {
        setAbierto(false);
        setMotivo('');
        setError(null);
    };

    const postergar = async () => {
        setEnviando(true);
        setError(null);
        try {
            await api.post(`/examenes/${examen.id}/postergar`, { motivo: motivo.trim() });
            cerrar();
            onHecho('Examen postergado');
        } catch (fallo) {
            setError(erroresDe(fallo).motivo ?? mensajeDe(fallo, 'No se pudo postergar'));
        } finally {
            setEnviando(false);
        }
    };

    return (
        <>
            <button
                type="button"
                onClick={() => setAbierto(true)}
                className={`${BOTON} border border-slate-300 bg-white text-slate-700 hover:bg-slate-50`}
            >
                <CalendarX className="h-4 w-4" /> Postergar
            </button>
            <Dialogo
                titulo="Postergar examen"
                abierto={abierto}
                onCerrar={cerrar}
                acciones={
                    <>
                        <Boton type="button" variante="secundario" onClick={cerrar}>
                            Cancelar
                        </Boton>
                        <Boton
                            type="button"
                            cargando={enviando}
                            disabled={motivo.trim().length < 3}
                            onClick={postergar}
                        >
                            Postergar
                        </Boton>
                    </>
                }
            >
                <form
                    className="space-y-3"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (motivo.trim().length >= 3 && !enviando) postergar();
                    }}
                >
                    <p className="text-sm font-medium text-slate-800">
                        {tipoDe(examen)} · {examen.asignatura.nombre}
                    </p>
                    <Campo
                        etiqueta="Motivo"
                        requerido
                        autoFocus
                        maxLength={500}
                        placeholder="Ej.: El docente no pudo asistir"
                        value={motivo}
                        onChange={(e) => setMotivo(e.target.value)}
                        error={error}
                    />
                </form>
            </Dialogo>
        </>
    );
}

PostergarExamen.propTypes = {
    examen: FORMA_EXAMEN.isRequired,
    onHecho: PropTypes.func.isRequired,
};

// Lo que dice un examen postergado y cómo se reprograma.
export function AvisoDePostergado({ examen }) {
    return (
        <div className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-sm text-warning-900">
            <CalendarClock className="h-5 w-5 shrink-0" aria-hidden="true" />
            <p className="min-w-0 flex-1">
                <strong className="font-semibold">Postergado</strong>
                {examen.motivo_postergacion && ` · ${examen.motivo_postergacion}`}
            </p>
            {examen.propio && (
                <Link
                    to={`/examenes/nuevo?examen=${examen.id}&paso=0`}
                    className={`${BOTON} bg-primary-600 text-white hover:bg-primary-700`}
                >
                    Reprogramar
                </Link>
            )}
        </div>
    );
}

AvisoDePostergado.propTypes = {
    examen: FORMA_EXAMEN.isRequired,
};
