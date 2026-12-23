// ================================================================
// SECURITY — Traducciones (español / inglés)
// Uso en HTML:  <span data-i18n="clave">Texto por defecto</span>
// Uso en JS:    t('clave')   |   t('clave', {n: 5})  → reemplaza {n}
// Para agregar un idioma: copia el bloque `es`, tradúcelo y añade
// el código en IDIOMAS (aquí) y en IDIOMAS_VALIDOS (includes/ajustes.php).
// ================================================================

const IDIOMAS = { es: 'Español', en: 'English' };
const LOCALES = { es: 'es-MX', en: 'en-US' };

const I18N = {
  es: {
    // Navegación
    nav_principal: 'Principal', nav_dashboard: 'Dashboard', nav_scanner: 'Escanear', nav_salida_masiva: 'Salida masiva',
    nav_gestion: 'Gestión', nav_alumnos: 'Alumnos', nav_ver: 'VER',
    nav_registros: 'Registros', nav_tutores: 'Tutores', nav_usuarios: 'Usuarios de sistema', nav_tutores_academicos: 'Tutores Académicos', nav_semestres: 'Gestión de semestres',
    nav_comunicacion: 'Comunicación', nav_sms: 'SMS',
    nav_sistema: 'Sistema', nav_ajustes: 'Ajustes',
    sistema_activo: ' Sistema activo', cerrar_sesion: 'Cerrar sesión',
    rol_admin: 'Admin', rol_directivo: 'Directivo', rol_empleado: 'Empleado',

    // Títulos de página
    title_dashboard: 'Dashboard', title_scanner: 'Escanear credencial', title_salida_masiva: 'Salida masiva',
    title_alumnos: 'Gestión de alumnos', title_registros: 'Historial de registros',
    title_tutores: 'Tutores / Padres de familia', title_sms: 'Mensajes SMS',
    title_usuarios: 'Usuarios de sistema', title_tutores_academicos: 'Tutores Académicos', title_semestres: 'Gestión de semestres',
    col_tutor_acad: 'Tutor académico', reg_tutor_acad: 'Tutor académico', reg_sin_tutor_acad: 'Sin tutor académico',
    title_ajustes: 'Ajustes',

    // Dashboard
    dash_total_alumnos: 'Total alumnos', dash_registros_hoy: 'Registros hoy',
    dash_entradas_hoy: 'Entradas hoy', dash_sms_enviados: 'SMS enviados',
    dash_actividad: 'Actividad — últimos 7 días', dash_accesos: 'Accesos rápidos',
    dash_dentro: 'Alumnos dentro de la escuela', dash_dentro_total: 'Total',
    dash_dentro_resumen: '{dentro} de {total} alumnos ({pct}%)', dash_dentro_vacio: 'No hay alumnos activos registrados',
    dash_dentro_hora: 'Actualizado a las {hora}',
    ver_foto: 'Ver foto',
    dash_abrir_scanner: 'Abrir escáner de credenciales',
    dash_nuevo_alumno: 'Registrar nuevo alumno', dash_ver_registros: 'Ver registros del día',
    dash_cargando: 'Cargando dashboard…', dash_registros_n: '{n} registros',

    // Escáner
    scan_sistema: 'Sistema de control de acceso', scan_titulo: 'Escanear credencial',
    scan_instruccion: 'Coloca el cursor aquí y escanea la credencial,<br>o escribe el código manualmente.',
    scan_listo: '— listo para escanear —', scan_confirmar: 'para confirmar código manual',
    scan_entrada: 'ENTRADA', scan_salida: 'SALIDA', scan_grupo: 'Grupo', scan_sem: 'Sem.',
    scan_sms_ok: '✓ SMS enviado al tutor',
    scan_sms_cola: 'Enviando SMS al tutor…',
    scan_sms_fail: '⚠ No se pudo enviar el SMS (quedó en el historial)',
    scan_repetido: 'Ya registrado hace un momento (no se duplicó)',
    toast_entrada: '↵ Entrada', toast_salida: '↳ Salida',

    // Registros
    reg_titulo: 'Registros de acceso', reg_vacio: 'Sin registros para esta fecha',
    reg_alumno: 'Alumno', reg_grupo: 'Grupo', reg_evento: 'Evento',
    reg_hora_entrada: 'Hora entrada', reg_hora_salida: 'Hora salida',
    reg_dispositivo: 'Dispositivo', reg_lector: 'Lector principal',

    // Registros → Asistencia por grupo
    reg_asist_titulo: 'Asistencia por grupo',
    reg_asist_ayuda: 'Elige especialidad, semestre, grupo y turno; los resultados aparecen al cambiar cualquier lista.',
    reg_especialidad: 'Especialidad', reg_semestre: 'Semestre', reg_turno: 'Turno', reg_fecha: 'Fecha',
    reg_todas: 'Todas', reg_limpiar: 'Limpiar',
    reg_resultado_de: 'Resultado para', reg_alumnos_n: '{n} alumnos',
    reg_total: 'Total', reg_dentro: 'Dentro de la escuela', reg_salio: 'Ya salió', reg_falto: 'Faltó',
    reg_estado: 'Estado', reg_primera_entrada: 'Entrada', reg_ultima_salida: 'Salida',
    reg_sin_grupo: 'No se encontraron alumnos con ese grupo', reg_todos: 'Todos',
    reg_sem: 'Sem.',

    // Salida masiva
    sm_titulo: 'Salida masiva de alumnos',
    sm_desc: 'Elige a quiénes aplica, escribe el motivo y el sistema registra la salida de los alumnos que siguen dentro y avisa por SMS a sus tutores.',
    sm_especialidad: 'Especialidad', sm_semestre: 'Semestre', sm_grupo: 'Grupo', sm_turno: 'Turno',
    sm_todas: 'Todas', sm_todos: 'Todos', sm_matutino: 'Matutino', sm_vespertino: 'Vespertino',
    sm_motivo: 'Motivo de la salida (se envía por SMS a los tutores)',
    sm_motivo_ph: 'Ej. Suspensión de clases por falla eléctrica',
    sm_sms_vista: 'Así se verá el SMS', sm_caracteres: '{n}/{max}',
    sm_seleccionar: 'Seleccionar todos los que siguen dentro',
    sm_dentro: 'Dentro', sm_ya_salio: 'Ya salió', sm_falto: 'No asistió', sm_sin_tutor: 'Sin tutor',
    sm_btn: 'Registrar salida y enviar SMS', sm_vacio: 'Ningún alumno coincide con estos filtros',
    sm_confirmar: '¿Registrar la salida de {n} alumno(s) y enviar SMS a sus tutores y al tutor académico del grupo?\n\nMotivo: {m}',
    sm_enviando: 'Enviando SMS… {a} de {b}', sm_motivo_req: 'Escribe el motivo de la salida',
    sm_nadie: 'Selecciona al menos un alumno que siga dentro',
    sm_listo: 'Salida registrada a {n} alumno(s) a las {h}', sm_resultado_sms: 'SMS enviados: {ok} · Fallidos: {fail} · Sin tutor: {nt}',
    sm_enviando_ta: 'Avisando al tutor académico… {a} de {b}', sm_resultado_ta: 'Tutores académicos avisados: {ok} de {b}',
    sm_sin_ta: 'Ningún grupo tiene tutor académico con teléfono: no se avisó a nadie',
    sm_estado: 'Estado',

    // Ajustes
    aj_apariencia: 'Apariencia', aj_apariencia_desc: 'Elige cómo se ve el panel. Al seleccionar una opción la verás de inmediato como vista previa; para conservarla presiona «Guardar cambios».',
    aj_tema_oscuro: 'Oscuro', aj_tema_claro: 'Claro', aj_tema_auto: 'Automático',
    aj_tema_oscuro_desc: 'Fondo oscuro. Cómodo con poca luz.', aj_tema_claro_desc: 'Fondo claro. Mejor en lugares iluminados.',
    aj_tema_auto_desc: 'Usa el modo claro u oscuro de tu dispositivo.', aj_tema_en_uso: 'Tema en uso',
    aj_tema_auto_nota: 'según tu dispositivo', aj_tema_previa: 'Vista previa, aún sin guardar',
    aj_alcance_usuario: 'Solo para ti', aj_alcance_sistema: 'Todo el sistema', aj_formatos: 'Formatos',
    aj_idioma_nota: 'El idioma cambia al guardar.',
    aj_cambios_pendientes: 'Tienes cambios sin guardar', aj_todo_guardado: 'Todo guardado',
    aj_idioma: 'Idioma', aj_idioma_desc: 'Idioma de la interfaz del panel. Los SMS a los tutores se envían siempre en español.',
    aj_fecha_hora: 'Fecha y hora', aj_fecha_hora_desc: 'La zona horaria es del sistema completo (afecta registros de entrada/salida y SMS). Los formatos son personales.',
    aj_zona: 'Zona horaria del sistema', aj_zona_solo_admin: 'Solo un administrador o directivo puede cambiar la zona horaria.',
    aj_formato_hora: 'Formato de hora', aj_hora_24: '24 horas (14:30)', aj_hora_12: '12 horas (2:30 p. m.)',
    aj_formato_fecha: 'Formato de fecha', aj_fecha_dmy: 'Día/Mes/Año', aj_fecha_mdy: 'Mes/Día/Año', aj_fecha_ymd: 'Año-Mes-Día',
    aj_vista_previa: 'Vista previa', aj_zona_nota: 'El cambio de zona horaria aplica a los registros nuevos; los anteriores no se modifican.',
    aj_guardar: 'Guardar cambios', aj_restablecer: 'Descartar cambios',
    aj_guardado: 'Ajustes guardados', aj_error: 'No se pudieron guardar los ajustes',
    aj_sin_migracion: 'No se pudieron cargar los ajustes. ¿Ejecutaste migracion_ajustes.sql?',
    am: 'a. m.', pm: 'p. m.',
  },

  en: {
    nav_principal: 'Main', nav_dashboard: 'Dashboard', nav_scanner: 'Scan', nav_salida_masiva: 'Mass exit',
    nav_gestion: 'Management', nav_alumnos: 'Students', nav_ver: 'VIEW',
    nav_registros: 'Records', nav_tutores: 'Guardians', nav_usuarios: 'System users', nav_tutores_academicos: 'Academic Advisors', nav_semestres: 'Semester management',
    nav_comunicacion: 'Communication', nav_sms: 'SMS',
    nav_sistema: 'System', nav_ajustes: 'Settings',
    sistema_activo: ' System active', cerrar_sesion: 'Log out',
    rol_admin: 'Admin', rol_directivo: 'Principal', rol_empleado: 'Staff',

    title_dashboard: 'Dashboard', title_scanner: 'Scan ID card', title_salida_masiva: 'Mass exit',
    title_alumnos: 'Student management', title_registros: 'Access history',
    title_tutores: 'Guardians / Parents', title_sms: 'SMS messages',
    title_usuarios: 'System users', title_tutores_academicos: 'Academic Advisors', title_semestres: 'Semester management',
    col_tutor_acad: 'Academic advisor', reg_tutor_acad: 'Academic advisor', reg_sin_tutor_acad: 'No academic advisor',
    title_ajustes: 'Settings',

    dash_total_alumnos: 'Total students', dash_registros_hoy: 'Records today',
    dash_entradas_hoy: 'Entries today', dash_sms_enviados: 'SMS sent',
    dash_actividad: 'Activity — last 7 days', dash_accesos: 'Quick access',
    dash_dentro: 'Students inside the school', dash_dentro_total: 'Total',
    dash_dentro_resumen: '{dentro} of {total} students ({pct}%)', dash_dentro_vacio: 'No active students registered',
    dash_dentro_hora: 'Updated at {hora}',
    ver_foto: 'View photo',
    dash_abrir_scanner: 'Open ID card scanner',
    dash_nuevo_alumno: 'Register new student', dash_ver_registros: "View today's records",
    dash_cargando: 'Loading dashboard…', dash_registros_n: '{n} records',

    scan_sistema: 'Access control system', scan_titulo: 'Scan ID card',
    scan_instruccion: 'Place the cursor here and scan the ID card,<br>or type the code manually.',
    scan_listo: '— ready to scan —', scan_confirmar: 'to confirm manual code',
    scan_entrada: 'ENTRY', scan_salida: 'EXIT', scan_grupo: 'Group', scan_sem: 'Sem.',
    scan_sms_ok: '✓ SMS sent to guardian',
    scan_sms_cola: 'Sending SMS to guardian…',
    scan_sms_fail: '⚠ SMS could not be sent (kept in history)',
    scan_repetido: 'Already registered a moment ago (not duplicated)',
    toast_entrada: '↵ Entry', toast_salida: '↳ Exit',

    reg_titulo: 'Access records', reg_vacio: 'No records for this date',
    reg_alumno: 'Student', reg_grupo: 'Group', reg_evento: 'Event',
    reg_hora_entrada: 'Entry time', reg_hora_salida: 'Exit time',
    reg_dispositivo: 'Device', reg_lector: 'Main reader',

    // Records → Attendance by group
    reg_asist_titulo: 'Attendance by group',
    reg_asist_ayuda: 'Pick specialty, semester, group and shift; results update whenever you change a list.',
    reg_especialidad: 'Specialty', reg_semestre: 'Semester', reg_turno: 'Shift', reg_fecha: 'Date',
    reg_todas: 'All', reg_limpiar: 'Clear',
    reg_resultado_de: 'Results for', reg_alumnos_n: '{n} students',
    reg_total: 'Total', reg_dentro: 'Inside the school', reg_salio: 'Already left', reg_falto: 'Absent',
    reg_estado: 'Status', reg_primera_entrada: 'Entry', reg_ultima_salida: 'Exit',
    reg_sin_grupo: 'No students found for that group', reg_todos: 'All',
    reg_sem: 'Sem.',

    // Mass exit
    sm_titulo: 'Mass student exit',
    sm_desc: 'Choose who it applies to, write the reason and the system records the exit of students still inside and notifies their guardians by SMS.',
    sm_especialidad: 'Specialty', sm_semestre: 'Semester', sm_grupo: 'Group', sm_turno: 'Shift',
    sm_todas: 'All', sm_todos: 'All', sm_matutino: 'Morning', sm_vespertino: 'Afternoon',
    sm_motivo: 'Reason for the exit (sent by SMS to guardians)',
    sm_motivo_ph: 'e.g. Classes suspended due to power outage',
    sm_sms_vista: 'This is how the SMS will look', sm_caracteres: '{n}/{max}',
    sm_seleccionar: 'Select everyone still inside',
    sm_dentro: 'Inside', sm_ya_salio: 'Already left', sm_falto: 'Absent', sm_sin_tutor: 'No guardian',
    sm_btn: 'Record exit and send SMS', sm_vacio: 'No students match these filters',
    sm_confirmar: 'Record the exit of {n} student(s) and send SMS to their guardians?\n\nReason: {m}',
    sm_enviando: 'Sending SMS… {a} of {b}', sm_motivo_req: 'Write the reason for the exit',
    sm_nadie: 'Select at least one student who is still inside',
    sm_listo: 'Exit recorded for {n} student(s) at {h}', sm_resultado_sms: 'SMS sent: {ok} · Failed: {fail} · No guardian: {nt}',
    sm_enviando_ta: 'Notifying the homeroom tutor… {a} of {b}', sm_resultado_ta: 'Homeroom tutors notified: {ok} of {b}',
    sm_sin_ta: 'No group has a homeroom tutor with a phone: nobody was notified',
    sm_estado: 'Status',

    aj_apariencia: 'Appearance', aj_apariencia_desc: 'Choose how the panel looks. Each option shows instantly as a preview; press “Save changes” to keep it.',
    aj_tema_oscuro: 'Dark', aj_tema_claro: 'Light', aj_tema_auto: 'Automatic',
    aj_tema_oscuro_desc: 'Dark background. Easy on the eyes in low light.', aj_tema_claro_desc: 'Light background. Better in bright places.',
    aj_tema_auto_desc: 'Uses your device’s light or dark mode.', aj_tema_en_uso: 'Current theme',
    aj_tema_auto_nota: 'based on your device', aj_tema_previa: 'Preview, not saved yet',
    aj_alcance_usuario: 'Only you', aj_alcance_sistema: 'Whole system', aj_formatos: 'Formats',
    aj_idioma_nota: 'The language changes when you save.',
    aj_cambios_pendientes: 'You have unsaved changes', aj_todo_guardado: 'All saved',
    aj_idioma: 'Language', aj_idioma_desc: 'Panel interface language. SMS messages to guardians are always sent in Spanish.',
    aj_fecha_hora: 'Date and time', aj_fecha_hora_desc: 'The time zone is system-wide (it affects entry/exit records and SMS). Formats are personal.',
    aj_zona: 'System time zone', aj_zona_solo_admin: 'Only an administrator or principal can change the time zone.',
    aj_formato_hora: 'Time format', aj_hora_24: '24-hour (14:30)', aj_hora_12: '12-hour (2:30 PM)',
    aj_formato_fecha: 'Date format', aj_fecha_dmy: 'Day/Month/Year', aj_fecha_mdy: 'Month/Day/Year', aj_fecha_ymd: 'Year-Month-Day',
    aj_vista_previa: 'Preview', aj_zona_nota: 'A time zone change applies to new records; existing ones are not modified.',
    aj_guardar: 'Save changes', aj_restablecer: 'Discard changes',
    aj_guardado: 'Settings saved', aj_error: 'Could not save settings',
    aj_sin_migracion: 'Could not load settings. Did you run migracion_ajustes.sql?',
    am: 'AM', pm: 'PM',
  },
};

// Etiquetas amigables de zonas horarias (si falta alguna se muestra el identificador IANA)
const ZONA_LABELS = {
  'America/Mexico_City':  { es: 'Ciudad de México (Centro)',     en: 'Mexico City (Central)' },
  'America/Cancun':       { es: 'Cancún (Sureste)',              en: 'Cancún (Southeast)' },
  'America/Chihuahua':    { es: 'Chihuahua',                     en: 'Chihuahua' },
  'America/Hermosillo':   { es: 'Hermosillo (Sonora)',           en: 'Hermosillo (Sonora)' },
  'America/Mazatlan':     { es: 'Mazatlán (Pacífico)',           en: 'Mazatlán (Pacific)' },
  'America/Tijuana':      { es: 'Tijuana (Noroeste)',            en: 'Tijuana (Northwest)' },
  'America/Bogota':       { es: 'Bogotá',                        en: 'Bogotá' },
  'America/New_York':     { es: 'Nueva York (Este EE. UU.)',     en: 'New York (US Eastern)' },
  'America/Los_Angeles':  { es: 'Los Ángeles (Pacífico EE. UU.)', en: 'Los Angeles (US Pacific)' },
  'Europe/Madrid':        { es: 'Madrid',                        en: 'Madrid' },
  'UTC':                  { es: 'UTC (Tiempo universal)',        en: 'UTC (Universal time)' },
};

let LANG = (typeof AJUSTES_INICIALES !== 'undefined' && I18N[AJUSTES_INICIALES.idioma])
  ? AJUSTES_INICIALES.idioma : 'es';

function t(key, vars) {
  let txt = (I18N[LANG] && I18N[LANG][key]) ?? I18N.es[key] ?? key;
  if (vars) for (const k in vars) txt = txt.replaceAll(`{${k}}`, vars[k]);
  return txt;
}

// Traduce todos los elementos [data-i18n] del documento
function applyI18n(root = document) {
  document.documentElement.lang = LANG;
  root.querySelectorAll('[data-i18n]').forEach(el => { el.innerHTML = t(el.dataset.i18n); });
}
