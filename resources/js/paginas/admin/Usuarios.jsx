import PropTypes from 'prop-types';
import { useState } from 'react';
import {
    AtSign,
    BookOpenCheck,
    Copy,
    GraduationCap,
    Mail,
    Plus,
    ScanLine,
    ShieldCheck,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { Link, useSearchParams } from 'react-router-dom';
import { api } from '../../api/cliente';
import { erroresDe, mensajeDe } from '../../api/errores';
import usarConsulta from '../../api/usarConsulta';
import usarPaginaServidor from '../../api/usarPaginaServidor';
import { useAviso } from '../../componentes/Aviso';
import Boton from '../../componentes/Boton';
import Buscador from '../../componentes/Buscador';
import Campo from '../../componentes/Campo';
import Chips from '../../componentes/Chips';
import Dato from '../../componentes/Dato';
import Dialogo from '../../componentes/Dialogo';
import Encabezado from '../../componentes/Encabezado';
import EstadoCarga from '../../componentes/EstadoCarga';
import Insignia from '../../componentes/Insignia';
import Paginacion from '../../componentes/Paginacion';
import Seleccion from '../../componentes/Seleccion';
import Tarjeta from '../../componentes/Tarjeta';
import { usarSesion } from '../../sesion/SesionContexto';
import { errorDeNombre, fechaCorta } from '../../utiles/texto';
import PermisosPorRol from './PermisosPorRol';
import { ERROR_USUARIO, normalizarUsuario, usuarioValido } from '../../utiles/usuario';

const ICONO_ROL = { Administrador: ShieldCheck, Docente: BookOpenCheck, Auxiliar: ScanLine };

const POR_PAGINA = 20;
const TH = 'px-4 py-3 font-medium';
const CABECERA = 'bg-slate-50 text-xs font-medium uppercase tracking-wide text-slate-600';
const FICHA =
    'inline-flex min-h-10 shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-3.5 text-sm font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600';
const CORREO = /^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i;
const miles = (n) => Number(n ?? 0).toLocaleString('es-BO');

const FORMA_CUENTA = PropTypes.shape({
    id: PropTypes.number,
    nombre: PropTypes.string,
    usuario: PropTypes.string,
    correo: PropTypes.string,
    rol: PropTypes.string,
    estado: PropTypes.string,
});

// Los mismos estados que en Docentes.
// El último correo de acceso de la cuenta rebotó: la dirección no existe.
function CorreoNoLlego() {
    return (
        <span className="block truncate text-xs font-medium text-danger-700">Correo no llegó</span>
    );
}

const ESTADOS = {
    activo: { tono: 'exito', texto: 'Activo' },
    temporal: { tono: 'primario', texto: 'Contraseña temporal' },
    bloqueado: { tono: 'peligro', texto: 'Bloqueado' },
};

function Estado({ estado }) {
    const forma = ESTADOS[estado] ?? ESTADOS.bloqueado;
    return <Insignia tono={forma.tono}>{forma.texto}</Insignia>;
}

Estado.propTypes = { estado: PropTypes.string };

// La contraseña temporal recién emitida. Solo existe en el estado de quien
// la dibuja: al cerrar deja de estar. `caducaEn` es el instante que da el
// servidor (`caduca_en`).
function ContrasenaTemporal({
    usuario,
    contrasena,
    enviadaA = null,
    caducaEn = null,
    conCorreo,
    avisar,
}) {
    function copiar() {
        const copia = navigator.clipboard?.writeText(contrasena);
        if (!copia) {
            avisar('No se pudo copiar', 'error');
            return;
        }
        copia
            .then(() => avisar('Contraseña copiada'))
            .catch(() => avisar('No se pudo copiar', 'error'));
    }

    return (
        <div className="space-y-3">
            <div className="rounded-lg border border-primary-200 bg-primary-50 p-4">
                <p className="text-xs font-medium uppercase tracking-wide text-primary-700">
                    Contraseña temporal
                </p>
                <div className="mt-2 flex flex-wrap items-center justify-between gap-3">
                    <code className="break-all text-lg font-semibold tracking-wider text-slate-900">
                        {contrasena}
                    </code>
                    <Boton type="button" variante="secundario" onClick={copiar}>
                        <Copy className="h-4 w-4" aria-hidden="true" /> Copiar
                    </Boton>
                </div>
                <p className="mt-2 break-words text-sm text-slate-700">
                    {usuario}
                    {enviadaA
                        ? ` · enviada a ${enviadaA}`
                        : conCorreo
                          ? ' · correo no enviado'
                          : ' · sin correo'}
                </p>
            </div>
            <p className="text-sm text-slate-600">
                {caducaEn ? `Caduca el ${fechaCorta(caducaEn)}` : 'Caduca en 72 horas'}
            </p>
        </div>
    );
}

ContrasenaTemporal.propTypes = {
    usuario: PropTypes.string,
    contrasena: PropTypes.string.isRequired,
    enviadaA: PropTypes.string,
    caducaEn: PropTypes.string,
    conCorreo: PropTypes.bool,
    avisar: PropTypes.func.isRequired,
};

// Usuario sugerido a partir del nombre («Apellidos y nombres»): primer
// nombre y primer apellido («Acha Perez Samuel» → «samuel acha»).
export function sugerirUsuario(nombre) {
    const partes = normalizarUsuario(nombre)
        .replace(/[^a-z\s]/g, '')
        .split(' ')
        .filter(Boolean);
    if (partes.length < 2) return '';
    return partes.length === 2 ? partes.join(' ') : `${partes[partes.length - 1]} ${partes[0]}`;
}

// Alta o edición de una cuenta. `cuenta` sin id es una nueva. Con id suma
// el bloqueo y el restablecimiento de la contraseña.
function FormularioCuenta({ cuenta, roles, onCreada, onGuardada, onCerrar, avisar }) {
    const { usuario: sesion } = usarSesion();
    // La propia cuenta no cambia su rol ni se bloquea.
    const propia = cuenta.id !== undefined && cuenta.id === sesion?.id;
    const nueva = !cuenta.id;
    const [nombre, setNombre] = useState(cuenta.nombre ?? '');
    const [usuario, setUsuario] = useState(cuenta.usuario ?? '');
    // En una cuenta nueva el usuario se sugiere del nombre hasta que se edite.
    const [usuarioEditado, setUsuarioEditado] = useState(!nueva);
    const [correo, setCorreo] = useState(cuenta.correo ?? '');
    const [rol, setRol] = useState(cuenta.rol ?? '');
    const [estado, setEstado] = useState(cuenta.estado ?? 'activo');
    // Al desbloquear vuelve a su estado (temporal si no cambió la contraseña).
    const desbloqueada = cuenta.estado && cuenta.estado !== 'bloqueado' ? cuenta.estado : 'activo';
    const [enviado, setEnviado] = useState(false);
    const [enviando, setEnviando] = useState(false);
    const [errores, setErrores] = useState({});
    const [rechazo, setRechazo] = useState(null);
    // null → 'confirmar' → 'enviando' → la respuesta con la temporal.
    const [temporal, setTemporal] = useState(null);

    const opciones = cuenta.rol && !roles.includes(cuenta.rol) ? [...roles, cuenta.rol] : roles;

    const errorNombre = errorDeNombre(nombre, 3);
    const errorUsuario = !usuario.trim()
        ? 'Obligatorio'
        : !usuarioValido(usuario)
          ? ERROR_USUARIO
          : null;
    const errorCorreo = correo.trim() && !CORREO.test(correo.trim()) ? 'Correo no válido' : null;
    const errorRol = !rol ? 'Obligatorio' : null;

    const cambiar = (campo, poner) => (e) => {
        poner(e.target.value);
        setErrores((previos) => ({ ...previos, [campo]: undefined }));
    };

    function enviar(e) {
        e.preventDefault();
        setEnviado(true);
        setRechazo(null);
        if (errorNombre || errorUsuario || errorCorreo || errorRol || enviando) return;

        const escrito = correo.trim().toLowerCase();
        const cuerpo = {
            nombre: nombre.trim(),
            usuario: normalizarUsuario(usuario),
            correo: escrito === '' ? null : escrito,
            rol,
        };
        if (!nueva && estado !== cuenta.estado) cuerpo.activo = estado !== 'bloqueado';

        const mensaje =
            estado === cuenta.estado
                ? 'Cambios guardados'
                : estado === 'bloqueado'
                  ? 'Cuenta bloqueada'
                  : 'Cuenta desbloqueada';

        setEnviando(true);
        (nueva ? api.post('/usuarios', cuerpo) : api.put(`/usuarios/${cuenta.id}`, cuerpo))
            .then((respuesta) => {
                if (nueva) {
                    onCreada({ ...respuesta.data, conCorreo: escrito !== '' });
                    return;
                }
                onGuardada(mensaje);
            })
            .catch((error) => {
                setEnviando(false);
                const porCampo = erroresDe(error);
                setErrores(porCampo);
                if (Object.keys(porCampo).length === 0) {
                    setRechazo(mensajeDe(error, 'No se pudo guardar'));
                }
            });
    }

    function restablecer() {
        setTemporal('enviando');
        setRechazo(null);
        api.post(`/usuarios/${cuenta.id}/contrasena-temporal`)
            .then((respuesta) => {
                setTemporal(respuesta.data);
                avisar('Contraseña restablecida');
            })
            .catch((error) => {
                setTemporal(null);
                setRechazo(mensajeDe(error, 'No se pudo restablecer'));
            });
    }

    const emitida = temporal !== null && typeof temporal === 'object' ? temporal : null;

    return (
        <Dialogo
            titulo={nueva ? 'Nuevo usuario' : 'Editar usuario'}
            onCerrar={onCerrar}
            acciones={
                <>
                    <Boton variante="secundario" onClick={onCerrar}>
                        Cancelar
                    </Boton>
                    <Boton type="submit" form="formulario-cuenta" cargando={enviando}>
                        {nueva ? 'Crear usuario' : 'Guardar cambios'}
                    </Boton>
                </>
            }
        >
            <form id="formulario-cuenta" className="space-y-4" onSubmit={enviar} noValidate>
                <Campo
                    etiqueta="Nombre"
                    icono={UserRound}
                    requerido
                    formato="letras"
                    maxLength={255}
                    placeholder="Apellidos y nombres"
                    autoFocus
                    value={nombre}
                    error={errores.nombre ?? (enviado ? (errorNombre ?? undefined) : undefined)}
                    validar={() => errorNombre}
                    onChange={(e) => {
                        cambiar('nombre', setNombre)(e);
                        if (!usuarioEditado) setUsuario(sugerirUsuario(e.target.value));
                    }}
                />
                <Campo
                    etiqueta="Usuario"
                    icono={AtSign}
                    requerido
                    maxLength={60}
                    formato="usuario"
                    placeholder="nombre apellido"
                    autoCapitalize="none"
                    autoComplete="off"
                    spellCheck={false}
                    value={usuario}
                    ayuda={nueva && !usuarioEditado && usuario ? 'Sugerido' : undefined}
                    error={errores.usuario ?? (enviado ? (errorUsuario ?? undefined) : undefined)}
                    validar={() => errorUsuario}
                    onChange={(e) => {
                        setUsuarioEditado(true);
                        cambiar('usuario', setUsuario)(e);
                    }}
                />
                <Campo
                    etiqueta="Correo"
                    icono={Mail}
                    type="email"
                    autoCapitalize="none"
                    autoComplete="off"
                    placeholder="usuario@umss.edu.bo"
                    value={correo}
                    error={errores.correo ?? (enviado ? (errorCorreo ?? undefined) : undefined)}
                    validar={() => errorCorreo}
                    onChange={cambiar('correo', setCorreo)}
                />
                <div>
                    <Seleccion
                        etiqueta="Rol"
                        icono={ShieldCheck}
                        requerido
                        value={rol}
                        disabled={propia}
                        aria-invalid={errores.rol ? 'true' : undefined}
                        onChange={cambiar('rol', setRol)}
                    >
                        {!rol && <option value="">{nueva ? 'Elegir rol' : 'Sin rol'}</option>}
                        {opciones.map((r) => (
                            <option key={r}>{r}</option>
                        ))}
                    </Seleccion>
                    {nueva && rol === 'Docente' && !errores.rol && (
                        <span className="mt-1.5 block text-sm text-slate-600">
                            Los docentes se activan en{' '}
                            <Link to="/docentes" className="font-medium text-primary-700 underline">
                                Docentes
                            </Link>
                        </span>
                    )}
                    {(errores.rol || (enviado && errorRol)) && (
                        <span className="mt-1.5 block text-sm text-danger-600">
                            {errores.rol ?? errorRol}
                        </span>
                    )}
                </div>
                {!nueva && (
                    <div className="space-y-3 border-t border-slate-200 pt-4">
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <span className="flex flex-wrap items-center gap-2">
                                <Estado estado={estado} />
                                {estado !== cuenta.estado && (
                                    <span className="text-xs text-slate-600">
                                        Se aplica al guardar
                                    </span>
                                )}
                            </span>
                            <div className="flex flex-wrap gap-2">
                                {temporal === 'confirmar' ? (
                                    <>
                                        <Boton
                                            type="button"
                                            variante="secundario"
                                            tamano="chico"
                                            className="min-h-10"
                                            onClick={() => setTemporal(null)}
                                        >
                                            No
                                        </Boton>
                                        <Boton
                                            type="button"
                                            tamano="chico"
                                            className="min-h-10"
                                            onClick={restablecer}
                                        >
                                            Sí, restablecer contraseña
                                        </Boton>
                                    </>
                                ) : (
                                    <>
                                        <Boton
                                            type="button"
                                            variante="secundario"
                                            tamano="chico"
                                            className="min-h-10"
                                            disabled={temporal === 'enviando'}
                                            onClick={() => setTemporal('confirmar')}
                                        >
                                            Restablecer contraseña
                                        </Boton>
                                        {!propia && (
                                            <Boton
                                                type="button"
                                                variante={
                                                    estado !== 'bloqueado'
                                                        ? 'peligroContorno'
                                                        : 'secundario'
                                                }
                                                tamano="chico"
                                                className="min-h-10"
                                                onClick={() =>
                                                    setEstado(
                                                        estado !== 'bloqueado'
                                                            ? 'bloqueado'
                                                            : desbloqueada
                                                    )
                                                }
                                            >
                                                {estado !== 'bloqueado'
                                                    ? 'Bloquear'
                                                    : 'Desbloquear'}
                                            </Boton>
                                        )}
                                    </>
                                )}
                            </div>
                        </div>
                        {emitida && (
                            <ContrasenaTemporal
                                usuario={cuenta.usuario}
                                contrasena={emitida.contrasena_temporal}
                                enviadaA={emitida.enviada_a}
                                caducaEn={emitida.caduca_en}
                                conCorreo={Boolean(cuenta.correo)}
                                avisar={avisar}
                            />
                        )}
                    </div>
                )}
                {rechazo && (
                    <p role="alert" className="text-sm text-danger-600">
                        {rechazo}
                    </p>
                )}
            </form>
        </Dialogo>
    );
}

FormularioCuenta.propTypes = {
    cuenta: FORMA_CUENTA.isRequired,
    roles: PropTypes.arrayOf(PropTypes.string).isRequired,
    onCreada: PropTypes.func.isRequired,
    onGuardada: PropTypes.func.isRequired,
    onCerrar: PropTypes.func.isRequired,
    avisar: PropTypes.func.isRequired,
};

// HU-15 · No hay registro público: las cuentas se crean aquí. Los roles del
// filtro y de las cifras son los que existen (`meta.conteos`), no una lista
// fija; la matriz de permisos va en PermisosPorRol.
export default function Usuarios() {
    // «Agregar correo» de Docentes llega con `?buscar=usuario`.
    const [parametrosUrl] = useSearchParams();
    const lista = usarPaginaServidor({
        porPagina: POR_PAGINA,
        filtros: { rol: null, bloqueadas: null },
        buscarInicial: parametrosUrl.get('buscar') ?? '',
    });
    const { datos, meta, cargando, error, recargar } = usarConsulta('/usuarios', {
        parametros: lista.parametros,
    });
    const roles = usarConsulta('/roles');
    const { puede } = usarSesion();
    // El estudiante no tiene cuenta: entra con su código SIS y un código al
    // correo, y su portal no tiene permisos que repartir.
    const estudiantes = usarConsulta('/estudiantes/resumen', {
        activa: puede('padron_estudiantes'),
    });
    const [editando, setEditando] = useState(null);
    // La contraseña temporal de la cuenta recién creada, hasta cerrar.
    const [creada, setCreada] = useState(null);
    const [aviso, avisar] = useAviso();

    const { bloqueadas = 0, ...porRol } = meta?.conteos ?? {};
    const nombresDeRol = Object.keys(porRol);
    const rolesParaCuenta = roles.datos ? roles.datos.map((r) => r.nombre) : nombresDeRol;
    const { rol, bloqueadas: soloBloqueadas } = lista.filtros;
    const cuentas = datos ?? [];

    function nuevaCuenta() {
        // El rol se elige a propósito; solo viene puesto si se filtró por uno.
        setEditando({ nombre: '', usuario: '', correo: null, rol: rol ?? '', estado: 'activo' });
    }

    function alCrear(respuesta) {
        // La nueva queda arriba y a la vista: se quitan los filtros.
        setEditando(null);
        setCreada(respuesta);
        lista.ponerFiltros({ rol: null, bloqueadas: null });
        lista.ponerBuscar('');
        avisar('Usuario creado');
        recargar();
        roles.recargar();
    }

    function alGuardar(mensaje) {
        setEditando(null);
        avisar(mensaje);
        recargar();
        roles.recargar();
    }

    // Un rol creado, renombrado o eliminado cambia el filtro y las cifras.
    function alCambiarRoles({ anterior } = {}) {
        if (anterior && rol === anterior) lista.ponerFiltro('rol', null);
        return Promise.all([roles.recargar(), recargar()]);
    }

    return (
        <div className="space-y-6">
            <Encabezado titulo="Usuarios y roles">
                <Boton onClick={nuevaCuenta} disabled={rolesParaCuenta.length === 0}>
                    <Plus className="h-4 w-4" strokeWidth={2.5} aria-hidden="true" />
                    Nuevo usuario
                </Boton>
            </Encabezado>

            {meta && (
                <>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        {nombresDeRol.map((nombre) => (
                            <div key={nombre} className="min-w-0">
                                <Dato
                                    etiqueta={nombre}
                                    icono={ICONO_ROL[nombre] ?? UsersRound}
                                    tono={rol === nombre ? 'primario' : 'neutro'}
                                    onClick={() =>
                                        lista.ponerFiltros({
                                            rol: rol === nombre ? null : nombre,
                                            bloqueadas: null,
                                        })
                                    }
                                    valor={
                                        <>
                                            {miles(porRol[nombre])}{' '}
                                            <span className="hidden text-sm font-normal text-slate-600 sm:inline">
                                                {porRol[nombre] === 1 ? 'cuenta' : 'cuentas'}
                                            </span>
                                        </>
                                    }
                                />
                            </div>
                        ))}
                        {puede('padron_estudiantes') && (
                            <Link
                                to="/estudiantes"
                                title="Sin cuenta: entra con un código que le llega al correo"
                                className="block min-w-0 rounded-xl border border-dashed border-slate-300 bg-white p-4 hover:border-primary-300 hover:bg-primary-50/40 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary-600"
                            >
                                <span className="flex items-start justify-between gap-2">
                                    <span className="min-w-0">
                                        <span className="block text-xs font-medium text-slate-600">
                                            Estudiante · sin cuenta
                                        </span>
                                        <span className="block text-2xl font-semibold leading-tight text-slate-900">
                                            {miles(estudiantes.datos?.estudiantes)}{' '}
                                            <span className="hidden text-sm font-normal text-slate-600 sm:inline">
                                                estudiantes
                                            </span>
                                        </span>
                                    </span>
                                    <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-500">
                                        <GraduationCap
                                            className="h-[1.125rem] w-[1.125rem]"
                                            aria-hidden="true"
                                        />
                                    </span>
                                </span>
                            </Link>
                        )}
                    </div>

                    {/* Un filtro a la vez: elegir uno quita el otro. */}
                    <Chips
                        etiqueta="Filtrar por rol"
                        valor={soloBloqueadas ? '__bloqueadas' : rol}
                        onCambiar={(valor) => lista.ponerFiltros({ rol: valor, bloqueadas: null })}
                        opciones={[
                            { valor: null, etiqueta: 'Todos', conteo: miles(meta.cuentas) },
                            ...nombresDeRol.map((nombre) => ({
                                valor: nombre,
                                etiqueta: nombre,
                                conteo: miles(porRol[nombre]),
                            })),
                        ]}
                        extra={
                            <button
                                type="button"
                                aria-pressed={Boolean(soloBloqueadas)}
                                onClick={() =>
                                    lista.ponerFiltros({
                                        rol: null,
                                        bloqueadas: soloBloqueadas ? null : 1,
                                    })
                                }
                                className={`${FICHA} ${
                                    soloBloqueadas
                                        ? 'border-slate-900 bg-slate-900 text-white'
                                        : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
                                }`}
                            >
                                Bloqueadas{' '}
                                <span
                                    className={soloBloqueadas ? 'text-slate-300' : 'text-slate-500'}
                                >
                                    {miles(bloqueadas)}
                                </span>
                            </button>
                        }
                    />
                </>
            )}

            <Tarjeta sinRelleno titulo="Cuentas">
                <div className="border-b border-slate-200 p-4">
                    <Buscador
                        className="sm:max-w-sm"
                        valor={lista.buscar}
                        onCambiar={lista.ponerBuscar}
                        placeholder="Nombre, usuario o correo"
                        etiqueta="Buscar cuenta"
                    />
                </div>
                <EstadoCarga
                    cargando={cargando}
                    error={error}
                    vacio={datos?.length === 0}
                    textoVacio="Sin resultados"
                    onReintentar={recargar}
                    filas={8}
                >
                    <ul className="divide-y divide-slate-200 sm:hidden">
                        {cuentas.map((u) => (
                            <li key={u.id} className="flex items-center gap-3 px-4 py-3">
                                <div className="min-w-0 flex-1">
                                    <p className="truncate text-sm font-medium text-slate-800">
                                        {u.nombre}
                                    </p>
                                    <p className="truncate text-xs text-slate-600">
                                        {u.usuario} · {u.correo || 'Sin correo'}
                                    </p>
                                    {u.correo_no_llego && <CorreoNoLlego />}
                                    <p className="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-slate-700">
                                        {u.rol ?? 'Sin rol'} <Estado estado={u.estado} />
                                    </p>
                                </div>
                                <Boton
                                    variante="enlace"
                                    tamano="chico"
                                    className="min-h-10 shrink-0"
                                    aria-label={`Editar a ${u.nombre}`}
                                    onClick={() => setEditando(u)}
                                >
                                    Editar
                                </Boton>
                            </li>
                        ))}
                    </ul>
                    <table
                        className="hidden w-full table-fixed text-left text-sm sm:table"
                        aria-label="Cuentas"
                    >
                        <thead className={CABECERA}>
                            <tr>
                                <th scope="col" className={TH}>
                                    Nombre
                                </th>
                                <th scope="col" className={TH}>
                                    Usuario
                                </th>
                                <th scope="col" className={`${TH} w-36`}>
                                    Rol
                                </th>
                                <th scope="col" className={`${TH} w-52`}>
                                    Estado
                                </th>
                                <th scope="col" className={`${TH} w-24`}>
                                    <span className="sr-only">Acciones</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200">
                            {cuentas.map((u) => (
                                <tr key={u.id} className="hover:bg-slate-50">
                                    <td
                                        className="truncate px-4 py-3 font-medium text-slate-800"
                                        title={u.nombre}
                                    >
                                        {u.nombre}
                                    </td>
                                    <td
                                        className="truncate px-4 py-3 text-slate-700"
                                        title={u.correo || 'Sin correo'}
                                    >
                                        {u.usuario}
                                        <span className="block truncate text-xs text-slate-500">
                                            {u.correo || 'Sin correo'}
                                        </span>
                                        {u.correo_no_llego && <CorreoNoLlego />}
                                    </td>
                                    <td
                                        className="truncate px-4 py-3 text-slate-700"
                                        title={u.rol ?? 'Sin rol'}
                                    >
                                        {u.rol ?? 'Sin rol'}
                                    </td>
                                    <td className="px-4 py-3">
                                        <Estado estado={u.estado} />
                                    </td>
                                    <td className="px-4 py-1.5 text-right">
                                        <Boton
                                            variante="enlace"
                                            tamano="chico"
                                            className="min-h-10"
                                            aria-label={`Editar a ${u.nombre}`}
                                            onClick={() => setEditando(u)}
                                        >
                                            Editar
                                        </Boton>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </EstadoCarga>
                {meta && meta.total > 0 && (
                    <Paginacion
                        {...lista.paginacion(meta)}
                        unidad={['cuenta', 'cuentas']}
                        className="border-t border-slate-200"
                    />
                )}
            </Tarjeta>

            <PermisosPorRol
                roles={roles.datos}
                permisos={roles.meta?.permisos ?? []}
                cargando={roles.cargando}
                error={roles.error}
                onReintentar={roles.recargar}
                onCambio={alCambiarRoles}
                avisar={avisar}
            />

            {editando && (
                <FormularioCuenta
                    key={editando.id ?? 'nueva'}
                    cuenta={editando}
                    roles={rolesParaCuenta}
                    onCreada={alCrear}
                    onGuardada={alGuardar}
                    onCerrar={() => setEditando(null)}
                    avisar={avisar}
                />
            )}
            {creada && (
                <Dialogo
                    titulo="Usuario creado"
                    onCerrar={() => setCreada(null)}
                    acciones={<Boton onClick={() => setCreada(null)}>Cerrar</Boton>}
                >
                    <ContrasenaTemporal
                        usuario={creada.data?.usuario}
                        contrasena={creada.contrasena_temporal}
                        enviadaA={creada.enviada_a}
                        caducaEn={creada.caduca_en}
                        conCorreo={creada.conCorreo}
                        avisar={avisar}
                    />
                </Dialogo>
            )}
            {aviso}
        </div>
    );
}
