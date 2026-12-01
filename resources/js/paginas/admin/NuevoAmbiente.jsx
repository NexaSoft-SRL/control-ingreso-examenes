import PropTypes from 'prop-types';
import { useState } from 'react';
import { api } from '../../api/cliente';
import { erroresDe, mensajeDe } from '../../api/errores';
import Boton from '../../componentes/Boton';
import Campo from '../../componentes/Campo';
import Chips from '../../componentes/Chips';
import Dialogo from '../../componentes/Dialogo';
import Seleccion from '../../componentes/Seleccion';

// Lo que no es un aula de la oferta pero sirve para tomar un examen.
export const TIPOS_DE_AMBIENTE = [
    { valor: 'AULA', etiqueta: 'Aula' },
    { valor: 'AUDITORIO', etiqueta: 'Auditorio' },
    { valor: 'COLISEO', etiqueta: 'Coliseo' },
    { valor: 'CANCHA', etiqueta: 'Cancha' },
    { valor: 'OTRO', etiqueta: 'Otro' },
];

export const etiquetaDeTipo = (tipo) =>
    TIPOS_DE_AMBIENTE.find((t) => t.valor === tipo)?.etiqueta ?? null;

// Alta de un ambiente (POST /api/aulas). El edificio es opcional: sin él queda
// «sin edificio», como las aulas que no se pudieron ubicar en el mapa.
export default function NuevoAmbiente({ edificios, onCerrar, onCreado }) {
    const [nombre, setNombre] = useState('');
    const [tipo, setTipo] = useState('COLISEO');
    const [edificioId, setEdificioId] = useState('');
    const [piso, setPiso] = useState('');
    const [errores, setErrores] = useState({});
    const [error, setError] = useState(null);
    const [enviando, setEnviando] = useState(false);

    const crear = async (e) => {
        e.preventDefault();
        if (enviando) return;
        if (nombre.trim().length < 2) return setErrores({ nombre: 'Indique el nombre' });
        setErrores({});
        setError(null);
        setEnviando(true);
        try {
            const { data } = await api.post('/aulas', {
                nombre: nombre.trim(),
                tipo,
                edificio_id: edificioId === '' ? null : Number(edificioId),
                piso: piso.trim() === '' ? null : piso.trim(),
            });
            onCreado(data.data);
        } catch (fallo) {
            const campos = erroresDe(fallo);
            setErrores(campos);
            if (Object.keys(campos).length === 0) setError(mensajeDe(fallo, 'No se pudo crear'));
            setEnviando(false);
        }
    };

    return (
        <Dialogo
            titulo="Nuevo ambiente"
            onCerrar={onCerrar}
            acciones={
                <>
                    <Boton type="button" variante="secundario" onClick={onCerrar}>
                        Cancelar
                    </Boton>
                    <Boton type="submit" form="nuevo-ambiente" cargando={enviando}>
                        Crear ambiente
                    </Boton>
                </>
            }
        >
            <form id="nuevo-ambiente" onSubmit={crear} className="space-y-4" noValidate>
                <Campo
                    etiqueta="Nombre"
                    requerido
                    maxLength={30}
                    placeholder="Coliseo central"
                    value={nombre}
                    onChange={(e) => {
                        setNombre(e.target.value);
                        setErrores({});
                    }}
                    error={errores.nombre}
                />
                <div>
                    <span className="mb-1.5 block text-sm font-medium text-slate-700">Tipo</span>
                    <Chips
                        etiqueta="Tipo"
                        opciones={TIPOS_DE_AMBIENTE}
                        valor={tipo}
                        onCambiar={setTipo}
                    />
                </div>
                <Seleccion
                    etiqueta="Edificio"
                    value={edificioId}
                    onChange={(e) => setEdificioId(e.target.value)}
                >
                    <option value="">Sin edificio</option>
                    {edificios.map((e) => (
                        <option key={e.id} value={String(e.id)}>
                            {e.nombre} · {e.facultad}
                        </option>
                    ))}
                </Seleccion>
                <Campo
                    etiqueta="Piso"
                    maxLength={40}
                    value={piso}
                    onChange={(e) => setPiso(e.target.value)}
                    error={errores.piso}
                />
                {error && (
                    <p role="alert" className="text-sm font-medium text-danger-700">
                        {error}
                    </p>
                )}
            </form>
        </Dialogo>
    );
}

NuevoAmbiente.propTypes = {
    edificios: PropTypes.arrayOf(
        PropTypes.shape({
            id: PropTypes.number.isRequired,
            nombre: PropTypes.string.isRequired,
            facultad: PropTypes.string,
        })
    ).isRequired,
    onCerrar: PropTypes.func.isRequired,
    onCreado: PropTypes.func.isRequired,
};
