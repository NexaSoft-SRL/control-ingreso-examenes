<?php

declare(strict_types=1);

return [
    /*
     * Carpeta de la que el importador lee la oferta de GENDA (un JSON por
     * facultad, `locations.json` y `pensum.json`). Las pruebas la apuntan a
     * `tests/Fixtures/genda`.
     */
    'ruta_genda' => env('UMSS_RUTA_GENDA', database_path('umss/genda')),

    // Registro de fuentes publicas: de aqui salen las fechas de los periodos.
    'ruta_fuentes' => env('UMSS_RUTA_FUENTES', database_path('umss/fuentes.json')),

    // Las facultades cuya oferta se importa: clave = nombre de su archivo.
    'facultades' => ['fcyt', 'fce', 'fhce', 'fach'],

    /*
     * Zona horaria unica del sistema: es la de la aplicacion
     * (`config/app.php`, variable `APP_TIMEZONE`) y la de la sesion de
     * PostgreSQL (`config/database.php`). `now()`, la fecha y la hora de un
     * examen y todos los instantes guardados estan en esta zona.
     */
    'zona_horaria' => env('APP_TIMEZONE', 'America/La_Paz'),

    // El correo de un estudiante es su codigo universitario en este dominio.
    'dominio_correo_estudiantes' => 'est.umss.edu',

    // La puerta de un examen abre estos minutos antes de su inicio.
    'minutos_apertura' => (int) env('UMSS_MINUTOS_APERTURA', 60),

    // Un examen sin finalizar se cierra solo pasados estos minutos de su hora
    // prevista de fin (mas lo que el docente haya extendido): muchos se alargan
    // media hora o una hora, pero no quedan abiertos para siempre.
    'margen_cierre_minutos' => (int) env('UMSS_MARGEN_CIERRE', 60),

    // Avisar por correo a los estudiantes habilitados cuando el examen se
    // posterga, se reprograma, se cancela o cambia su aula.
    'avisar_cambios' => (bool) env('UMSS_AVISAR_CAMBIOS', true),

    // El cierre automatico se asienta al terminar una peticion web (como mucho
    // cada 30 segundos): el servidor no tiene tareas programadas.
    // El servidor no tiene tareas programadas: con `true`, el recordatorio de
    // los examenes de manana sale al terminar la primera peticion web despues
    // de las 08:00 (hora de la universidad), una vez al dia. Apagado por
    // defecto: envia correo real a los estudiantes.
    'recordatorios_automaticos' => (bool) env('UMSS_RECORDATORIOS_AUTOMATICOS', false),

    'cierre_automatico' => (bool) env('UMSS_CIERRE_AUTOMATICO', true),

    // El servidor no tiene tareas programadas: las alertas de reportes de los
    // examenes cerrados se procesan al terminar una peticion web, una vez por
    // minuto como mucho. Con `false` quedan solo para el programador.
    'alertas_al_responder' => (bool) env('UMSS_ALERTAS_AL_RESPONDER', true),

    // Respaldo de cada noche. El servidor de TIS no tiene tareas programadas
    // (el planificador de Laravel nunca corre ahi), asi que con `habilitado`
    // el respaldo se genera al terminar la primera peticion web despues de la
    // hora de corte (zona de la aplicacion), una vez al dia, con un candado en
    // la cache (revisa a lo mas cada 5 minutos; tras un intento, no repite
    // antes de `reintento_minutos`). Con planificador no se duplica. Para
    // activarlo en el servidor: UMSS_RESPALDO_AUTOMATICO=true en el .env.
    'respaldo_automatico' => [
        'habilitado' => (bool) env('UMSS_RESPALDO_AUTOMATICO', false),
        'hora' => env('UMSS_RESPALDO_HORA', '03:00'),
        'reintento_minutos' => (int) env('UMSS_RESPALDO_REINTENTO', 30),
    ],

    // Un correo a una direccion que no existe sale bien y despues rebota al
    // buzon del remitente. Con `habilitado` el sistema lee esos avisos por
    // IMAP (cada 10 minutos con el programador, o al terminar una peticion
    // web como mucho cada 5) y marca esos envios como fallidos. Usa la misma
    // cuenta del correo saliente salvo que se indique otra.
    'rebotes' => [
        'habilitado' => (bool) env('UMSS_REVISAR_REBOTES', false),
        'host' => env('UMSS_REBOTES_HOST', 'imap.gmail.com'),
        'puerto' => (int) env('UMSS_REBOTES_PUERTO', 993),
        'usuario' => env('UMSS_REBOTES_USUARIO', env('MAIL_USERNAME')),
        'clave' => env('UMSS_REBOTES_CLAVE', env('MAIL_PASSWORD')),
    ],
];
