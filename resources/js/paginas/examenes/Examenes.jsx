import PropTypes from 'prop-types';
import { useEffect, useState } from 'react';
import { ArrowRight, CalendarDays, Check, Plus, Radio, Timer, UserRound } from 'lucide-react';
import { Link, useLocation } from 'react-router-dom';
import { api } from '../../api/cliente';
import { erroresDe, mensajeDe } from '../../api/errores';
import usarConsulta from '../../api/usarConsulta';
import { useAviso } from '../../componentes/Aviso';
import Boton from '../../componentes/Boton';
import Chips from '../../componentes/Chips';
import Encabezado from '../../componentes/Encabezado';
import EstadoCarga from '../../componentes/EstadoCarga';
import Insignia from '../../componentes/Insignia';
import { usarSesion } from '../../sesion/SesionContexto';
import { colorDeAsignatura, diaMes, fechaLarga, mesDe, plural } from '../../utiles/texto';
import IconoAsignatura from '../../componentes/IconoAsignatura';
import { FORMA_EXAMEN, PASOS, accionDe, estadoDe, pendiente, tipoDe } from './avanceDelExamen';
import rutaDelExamen from './rutaDelExamen';

const FOCO =
    'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-600';
const ENLACE = `inline-flex min-h-10 shrink-0 items-center rounded-lg text-sm font-medium hover:underline ${FOCO}`;

// Una fila por examen: fecha, asignatura, estado, los cinco pasos a la vista
// y una sola acción, el paso siguiente (o «Monitoreo» el día del examen). Toda
// la tarjeta abre la página del examen, donde están su habilitación, sus
// códigos QR, la edición y la eliminación.
function TarjetaExamen({ e, destacado = false, hoy = null }) {
    const { puede } = usarSesion();
    const puedeHabilitar = puede('habilitacion');
    const puedeEmitir = puede('codigos_qr');
    const accion = accionDe(e, puedeHabilitar, puedeEmitir, {
        hoy,
        puedeReportes: puede('reportes_examenes'),
    });
    // El examen de hoy que no terminó se sigue en vivo; su paso siguiente
    // baja a los enlaces del pie.
    const enCurso = e.es_hoy && !e.rendido && e.aulas.length > 0 && puede('seguimiento_vivo');
    const nombre = e.asignatura.nombre;
    const titulo = `${tipoDe(e)} · ${nombre}`;
    const hechos = PASOS.filter((p) => ['ok', 'luego'].includes(e.avance[p.clave])).length;
    const [dia, mes] = diaMes(e.fecha).split(' ');
    const aulas =
        e.aulas.length === 0
            ? e.aulas_por_confirmar
                ? 'Aulas por confirmar'
                : 'Sin aulas'
            : e.aulas.length > 3
              ? plural(e.aulas.length, 'aula')
              : e.aulas.join(', ');
    // Lo que se puede pulsar dentro de la tarjeta queda por encima del enlace
    // que la cubre entera.
    const ENCIMA = 'relative z-10';

    return (
        <article
            className={`group relative flex min-w-0 flex-col overflow-hidden rounded-xl border bg-white transition-shadow hover:shadow-md md:flex-row ${destacado ? 'border-primary-500 ring-2 ring-primary-500/30' : 'border-slate-200 hover:border-slate-300'}`}
        >
            <div
                className="flex shrink-0 items-center gap-2 border-b border-l-[6px] border-b-slate-200 bg-slate-50 px-4 py-2 text-slate-900 md:w-24 md:flex-col md:justify-center md:gap-0 md:border-b-0 md:border-r md:border-r-slate-200 md:py-3"
                style={{ borderLeftColor: colorDeAsignatura(nombre) }}
            >
                <span className="text-xl font-bold leading-none md:text-2xl">{dia}</span>
                <span className="text-sm font-medium uppercase text-slate-700">{mes}</span>
                <span className="ml-auto text-sm font-medium text-slate-700 md:ml-0">{e.hora}</span>
            </div>
            <div className="min-w-0 flex-1 px-4 py-3 sm:px-5">
                <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                    <div className="min-w-0 flex-1 basis-64">
                        {/* El estado va con el título: es del examen, no de la acción.
                            Si no entra en la línea, baja debajo del título. */}
                        <div className="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                            <span className="flex min-w-0 items-center gap-2">
                                <IconoAsignatura
                                    nombre={nombre}
                                    color={colorDeAsignatura(nombre)}
                                />
                                <h3 className="min-w-0 break-words text-base font-semibold text-slate-900">
                                    <Link
                                        to={rutaDelExamen(e.id)}
                                        className={`rounded after:absolute after:inset-0 group-hover:text-primary-700 ${FOCO}`}
                                    >
                                        {titulo}
                                    </Link>
                                </h3>
                            </span>
                            <span className="flex shrink-0">
                                <Insignia tono={pendiente(e, hoy) ? 'advertencia' : 'exito'} punto>
                                    {estadoDe(e, hoy)}
                                </Insignia>
                            </span>
                        </div>
                        <p className="text-sm text-slate-600">
                            <span className="sm:truncate">
                                {plural(e.grupos.length, 'grupo')} ·{' '}
                                {plural(e.inscritos, 'inscrito')} · {aulas}
                                {e.junto_con > 0 &&
                                    ` · junto con ${plural(e.junto_con, 'examen', 'exámenes')}`}
                                {e.invitados_pendientes > 0 &&
                                    ` · ${plural(e.invitados_pendientes, 'invitación pendiente', 'invitaciones pendientes')}`}
                            </span>{' '}
                            <span className="whitespace-nowrap">
                                · {hechos} de {PASOS.length} pasos
                            </span>
                        </p>
                    </div>
                    <div className={`ml-auto flex items-center gap-x-3 ${ENCIMA}`}>
                        {enCurso ? (
                            <Link
                                to={`/en-curso?examen=${e.id}`}
                                className={`inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-600 px-4 text-sm font-medium text-white hover:bg-primary-700 ${FOCO}`}
                            >
                                <Radio className="h-4 w-4" /> Monitoreo del examen
                            </Link>
                        ) : (
                            accion && (
                                <Link
                                    to={accion.a}
                                    className={`${ENLACE} gap-1.5 text-primary-700`}
                                >
                                    {accion.texto} <ArrowRight className="h-4 w-4" />
                                </Link>
                            )
                        )}
                    </div>
                </div>

                <ol className="mt-3 grid grid-cols-2 gap-2 lg:grid-cols-5" aria-label="Pasos">
                    {PASOS.map(({ clave, Icono, texto, detalle }) => {
                        const hecho = e.avance[clave] === 'ok';
                        const actual = e.avance[clave] === 'ahora';
                        return (
                            <li
                                key={clave}
                                className={`min-w-0 rounded-lg border p-2.5 ${actual ? 'border-warning-200 bg-warning-50' : 'border-slate-200 bg-white'}`}
                            >
                                <span
                                    className={`flex items-center gap-1.5 text-xs font-semibold ${hecho || actual ? 'text-slate-800' : 'text-slate-600'}`}
                                >
                                    {hecho ? (
                                        <Check
                                            className="h-3.5 w-3.5 shrink-0 text-success-600"
                                            strokeWidth={3}
                                        />
                                    ) : (
                                        <Icono
                                            className={`h-3.5 w-3.5 shrink-0 ${actual ? 'text-warning-700' : 'text-slate-500'}`}
                                        />
                                    )}
                                    <span className="truncate">{texto}</span>
                                </span>
                                <span className="mt-0.5 block truncate text-xs text-slate-600">
                                    {detalle(e)}
                                </span>
                            </li>
                        );
                    })}
                </ol>
                <div className="mt-2 flex min-h-10 flex-wrap items-center">
                    <span className="flex min-w-0 flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-600">
                        <span className="inline-flex items-center gap-1.5">
                            <CalendarDays className="h-4 w-4 text-slate-400" aria-hidden="true" />
                            {fechaLarga(e.fecha)}
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <Timer className="h-4 w-4 text-slate-400" aria-hidden="true" />
                            {e.duracion} min
                        </span>
                        {e.registrado_por && (
                            <span className="inline-flex min-w-0 items-center gap-1.5">
                                <UserRound
                                    className="h-4 w-4 shrink-0 text-slate-400"
                                    aria-hidden="true"
                                />
                                <span className="truncate">{e.registrado_por}</span>
                            </span>
                        )}
                    </span>
                </div>
            </div>
        </article>
    );
}

TarjetaExamen.propTypes = {
    e: FORMA_EXAMEN.isRequired,
    destacado: PropTypes.bool,
    hoy: PropTypes.string,
};

// Los exámenes del docente en el período, de todas sus asignaturas. El de
// hoy (o el próximo) va primero; el color de la asignatura queda solo en
// el bloque de la fecha. Se filtra por asignatura.
// Los exámenes a los que otro docente invitó un grupo suyo: hasta que acepta,
// el grupo no entra al examen. Aceptar o rechazar recarga la lista.
function Invitaciones({ invitaciones, onResuelta, onAviso }) {
    const [respondiendo, setRespondiendo] = useState(null);

    async function responder(invitacion, accion) {
        setRespondiendo(invitacion.id);
        try {
            await api.post(`/examenes/invitaciones/${invitacion.id}/${accion}`);
            onAviso(accion === 'aceptar' ? 'Invitación aceptada' : 'Invitación rechazada');
        } catch (fallo) {
            onAviso(erroresDe(fallo).grupos ?? mensajeDe(fallo, 'No se pudo responder'), 'error');
        } finally {
            setRespondiendo(null);
            onResuelta();
        }
    }

    return (
        <section aria-label="Invitaciones" className="space-y-2">
            <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-600">
                Invitaciones · {invitaciones.length}
            </h2>
            {invitaciones.map((i) => (
                <article
                    key={i.id}
                    className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3"
                >
                    <div className="min-w-0 flex-1 basis-64">
                        <p className="break-words text-sm font-semibold text-slate-900">
                            {i.examen.tipo_texto} · {i.examen.asignatura.nombre} · Grupo{' '}
                            {i.grupo.codigo}
                        </p>
                        <p className="text-sm text-slate-700">
                            {fechaLarga(i.examen.fecha)}, {i.examen.hora} · {i.examen.duracion} min
                            {i.examen.aulas.length > 0 && ` · ${i.examen.aulas.join(', ')}`}
                        </p>
                        <p className="text-xs text-slate-600">Invita {i.invitado_por}</p>
                    </div>
                    <div className="ml-auto flex gap-2">
                        <Boton
                            type="button"
                            variante="secundario"
                            disabled={respondiendo === i.id}
                            aria-label={`Rechazar la invitación a ${i.examen.asignatura.nombre}`}
                            onClick={() => responder(i, 'rechazar')}
                        >
                            Rechazar
                        </Boton>
                        <Boton
                            type="button"
                            cargando={respondiendo === i.id}
                            aria-label={`Aceptar la invitación a ${i.examen.asignatura.nombre}`}
                            onClick={() => responder(i, 'aceptar')}
                        >
                            Aceptar
                        </Boton>
                    </div>
                </article>
            ))}
        </section>
    );
}

Invitaciones.propTypes = {
    invitaciones: PropTypes.array.isRequired,
    onResuelta: PropTypes.func.isRequired,
    onAviso: PropTypes.func.isRequired,
};

// Hoy y mañana: los exámenes propios que todavía no tienen aulas. Si las aulas
// se confirman el día del examen, el recordatorio es abrirlas ese día.
function diaSiguiente(fecha) {
    const d = new Date(`${fecha}T12:00:00`);
    d.setDate(d.getDate() + 1);
    return [
        d.getFullYear(),
        String(d.getMonth() + 1).padStart(2, '0'),
        String(d.getDate()).padStart(2, '0'),
    ].join('-');
}

export function pendientesDeAulas(examenes, hoy) {
    if (!hoy) return [];
    const manana = diaSiguiente(hoy);
    return examenes
        .filter(
            (e) =>
                e.propio &&
                !e.rendido &&
                !e.postergado &&
                e.aulas.length === 0 &&
                (e.fecha === hoy || e.fecha === manana)
        )
        .map((e) => {
            const esHoy = e.fecha === hoy;
            if (e.aulas_por_confirmar) {
                return esHoy
                    ? { e, cuando: 'Hoy', accion: { texto: 'Abrir aulas', a: '/control' } }
                    : {
                          e,
                          cuando: 'Mañana',
                          accion: {
                              texto: 'Elegir ahora',
                              a: `/examenes/nuevo?examen=${e.id}&paso=2`,
                          },
                      };
            }
            return {
                e,
                cuando: esHoy ? 'Hoy' : 'Mañana',
                accion: { texto: 'Elegir aulas', a: `/examenes/nuevo?examen=${e.id}&paso=2` },
            };
        });
}

function RecordatorioDeAulas({ pendientes }) {
    return (
        <section aria-label="Aulas pendientes" className="space-y-2">
            <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-600">
                Aulas pendientes · {pendientes.length}
            </h2>
            {pendientes.map(({ e, cuando, accion }) => (
                <article
                    key={e.id}
                    className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3"
                >
                    <p className="min-w-0 flex-1 basis-64 break-words text-sm text-slate-900">
                        <strong className="font-semibold">
                            {cuando} · {e.hora}
                        </strong>{' '}
                        {tipoDe(e)} · {e.asignatura.nombre}
                        <span className="block text-xs text-slate-700">
                            {e.aulas_por_confirmar
                                ? 'Aulas por confirmar el día del examen'
                                : 'Sin aulas elegidas'}
                        </span>
                    </p>
                    <Link
                        to={accion.a}
                        className={`${ENLACE} ml-auto gap-1.5 font-semibold text-primary-700`}
                    >
                        {accion.texto} <ArrowRight className="h-4 w-4" />
                    </Link>
                </article>
            ))}
        </section>
    );
}

RecordatorioDeAulas.propTypes = {
    pendientes: PropTypes.array.isRequired,
};

// Los exámenes que comparten fecha y hora, juntos y en el orden de la lista.
function porHora(examenes) {
    const grupos = [];
    for (const e of examenes) {
        const ultimo = grupos[grupos.length - 1];
        if (ultimo && ultimo[0].fecha === e.fecha && ultimo[0].hora === e.hora) ultimo.push(e);
        else grupos.push([e]);
    }
    return grupos;
}

// Uno solo va como tarjeta; dos o más a la misma hora, en un marco con su
// fecha y hora.
function GrupoPorHora({ examenes, hoy, destacado = false }) {
    if (examenes.length === 1) {
        return <TarjetaExamen e={examenes[0]} hoy={hoy} destacado={destacado} />;
    }
    const { fecha, hora } = examenes[0];
    return (
        <div
            role="group"
            aria-label={`${plural(examenes.length, 'examen', 'exámenes')} el ${fechaLarga(fecha)} a las ${hora}`}
            className={`space-y-2 rounded-2xl border bg-primary-50/50 p-2 ${destacado ? 'border-primary-500 ring-2 ring-primary-500/30' : 'border-primary-200'}`}
        >
            <p className="px-2 pt-1 text-xs font-semibold text-primary-800">
                {fechaLarga(fecha)} · {hora} · {examenes.length} exámenes a la misma hora
            </p>
            {examenes.map((e) => (
                <TarjetaExamen key={e.id} e={e} hoy={hoy} destacado={false} />
            ))}
        </div>
    );
}

GrupoPorHora.propTypes = {
    examenes: PropTypes.arrayOf(
        PropTypes.shape({ fecha: PropTypes.string, hora: PropTypes.string })
    ).isRequired,
    hoy: PropTypes.string,
    destacado: PropTypes.bool,
};

export default function Examenes() {
    const { datos, meta, cargando, error, recargar } = usarConsulta('/examenes');
    const invitaciones = usarConsulta('/examenes/invitaciones');
    const [asignatura, setAsignatura] = useState(null);
    const [aviso, avisar] = useAviso();
    // El aviso que deja la página del examen al eliminarlo.
    const { state } = useLocation();
    const avisoAlVolver = state?.aviso;
    useEffect(() => {
        if (avisoAlVolver) avisar(avisoAlVolver);
    }, [avisoAlVolver, avisar]);

    const examenes = [...(datos ?? [])].sort((a, b) =>
        `${a.fecha}${a.hora}`.localeCompare(`${b.fecha}${b.hora}`)
    );
    const hoy = meta?.hoy ?? null;
    const asignaturas = [
        ...new Map(examenes.map((e) => [e.asignatura.id, e.asignatura])).values(),
    ].sort((a, b) => a.nombre.localeCompare(b.nombre, 'es'));

    const deLaAsignatura = (e) => asignatura === null || e.asignatura.id === asignatura;
    const visible = deLaAsignatura;
    // El de hoy que no terminó o, si no hay, el próximo.
    const primero = examenes.find((e) => !e.rendido && (!hoy || e.fecha >= hoy)) ?? null;
    const destacado = primero && visible(primero) ? primero : null;
    // Con el destacado van los que son a su misma fecha y hora.
    const delDestacado = destacado
        ? examenes.filter(
              (e) => visible(e) && e.fecha === destacado.fecha && e.hora === destacado.hora
          )
        : [];
    const lista = examenes.filter((e) => visible(e) && !delDestacado.includes(e));
    const meses = [...new Set(lista.map((e) => e.fecha.slice(0, 7)))];

    const opciones = [
        {
            valor: null,
            etiqueta: 'Todas',
            conteo: examenes.length,
        },
        ...asignaturas.map((a) => ({
            valor: a.id,
            etiqueta: a.nombre,
            color: colorDeAsignatura(a.nombre),
            icono: (
                <IconoAsignatura
                    nombre={a.nombre}
                    color={colorDeAsignatura(a.nombre)}
                    tamano="xs"
                />
            ),
            conteo: examenes.filter((e) => e.asignatura.id === a.id).length,
        })),
    ];

    const subtitulo = datos
        ? [
              meta?.periodo ? `Período ${meta.periodo}` : null,
              plural(examenes.length, 'examen', 'exámenes'),
              plural(asignaturas.length, 'asignatura'),
          ]
              .filter(Boolean)
              .join(' · ')
        : undefined;

    return (
        <div className="space-y-6">
            <Encabezado titulo="Exámenes" subtitulo={subtitulo}>
                <Link
                    to="/calendario"
                    className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-primary-200 bg-white px-4 text-sm font-semibold text-primary-800 hover:bg-primary-50 ${FOCO}`}
                >
                    <CalendarDays className="h-4 w-4" aria-hidden="true" /> Calendario
                </Link>
                <Link
                    to="/examenes/nuevo"
                    className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary-600 px-4 text-sm font-medium text-white hover:bg-primary-700 ${FOCO}`}
                >
                    <Plus className="h-4 w-4" strokeWidth={2.5} /> Registrar examen
                </Link>
            </Encabezado>

            {pendientesDeAulas(examenes, meta?.hoy).length > 0 && (
                <RecordatorioDeAulas pendientes={pendientesDeAulas(examenes, meta?.hoy)} />
            )}

            {(invitaciones.datos ?? []).length > 0 && (
                <Invitaciones
                    invitaciones={invitaciones.datos}
                    onAviso={avisar}
                    onResuelta={() => {
                        invitaciones.recargar();
                        recargar();
                    }}
                />
            )}

            <EstadoCarga cargando={cargando} error={error} onReintentar={recargar}>
                <Chips
                    opciones={opciones}
                    valor={asignatura}
                    onCambiar={setAsignatura}
                    etiqueta="Asignatura"
                />

                {destacado && (
                    <section className="space-y-2">
                        <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-600">
                            {destacado.fecha === hoy ? 'Hoy' : 'Próximo'}
                        </h2>
                        <GrupoPorHora examenes={delDestacado} hoy={hoy} destacado />
                    </section>
                )}

                {meses.map((mes) => {
                    const delMes = lista.filter((e) => e.fecha.startsWith(mes));
                    return (
                        <section key={mes} className="space-y-2">
                            <h2 className="text-xs font-semibold uppercase tracking-wide text-slate-600">
                                {mesDe(`${mes}-01`)} · {delMes.length}
                            </h2>
                            {porHora(delMes).map((grupo) => (
                                <GrupoPorHora key={grupo[0].id} examenes={grupo} hoy={hoy} />
                            ))}
                        </section>
                    );
                })}

                {!destacado && lista.length === 0 && (
                    <div className="flex flex-col items-center gap-3 py-10 text-center">
                        <p className="text-sm text-slate-600">Sin exámenes</p>
                        <Link
                            to="/examenes/nuevo"
                            className={`inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-primary-200 bg-white px-4 text-sm font-semibold text-primary-800 hover:bg-primary-50 ${FOCO}`}
                        >
                            <Plus className="h-4 w-4" strokeWidth={2.5} /> Registrar examen
                        </Link>
                    </div>
                )}
            </EstadoCarga>

            {aviso}
        </div>
    );
}
