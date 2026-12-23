<?php
// ============================================================
// SECURITY — API REST interna (api.php)
// Todos los endpoints retornan JSON
// ============================================================
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/sms.php';
require_once __DIR__ . '/includes/ajustes.php';
require_once __DIR__ . '/includes/actualizador.php';

header('Content-Type: application/json; charset=utf-8');
// Un aviso de PHP (warning/notice) escrito en pantalla rompe el JSON y el panel muestra "Unexpected token".
// Se guarda en el log de PHP (xampp/php/logs/php_error_log) en vez de mostrarse.
ini_set('display_errors', '0');

// Verificar sesión activa en todas las peticiones
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// Acciones que requieren rol admin/directivo (no permitidas a empleados)
$action_admin = ['alumno_save','alumno_delete','tutor_save','tutor_delete','tutor_sms','tutor_academico_save','tutor_academico_delete','tutor_academico_sms',
                 'sms_enviar','salida_masiva_preview','salida_masiva',
                 'semestre_save','semestre_delete','semestres_avanzar','alumnos_importar','alumnos_exportar'];
if (in_array($action, $action_admin, true) && !puede_editar('alumnos')) {
    json_response(['error' => 'No tienes permiso para realizar esta acción.'], 403);
}

// Módulo que debe poder usar el usuario para ejecutar cada acción de LECTURA.
// (Antes, un empleado podía pedir directamente la lista de tutores, el historial de SMS o los registros
//  aunque el menú no se los mostrara.)
$permiso_accion = [
    'alumnos_list' => 'alumnos', 'alumno_get' => 'alumnos',
    'escanear' => 'scanner', 'sms_procesar' => 'scanner',
    'registros_list' => 'registros', 'grupos_list' => 'registros',
    'tutores_list' => 'tutores',
    'sms_logs' => 'sms', 'gateway_status' => 'sms', 'sms_reportes' => 'sms',
    'dashboard' => 'dashboard',
];
if (isset($permiso_accion[$action]) && !puede_acceder($permiso_accion[$action])) {
    json_response(['error' => 'No tienes permiso para ver esta información.'], 403);
}

// Módulo "Usuarios de sistema": exclusivo del rol admin
if (str_starts_with($action, 'usuario') && !es_admin_sistema()) {
    json_response(['error' => 'Solo el administrador puede gestionar los usuarios del sistema.'], 403);
}
// Apagar o reiniciar la Raspberry: solo el administrador (deja sin SMS y sin tablero a todos)
if (in_array($action, ['gateway_apagar', 'gateway_reiniciar'], true) && !es_admin_sistema()) {
    json_response(['error' => 'Solo el administrador puede apagar o reiniciar la Raspberry.'], 403);
}
if (in_array($action, ['gateway_apagar', 'gateway_reiniciar'], true) && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['error' => 'Método no permitido.'], 405);
}

// Actualizaciones: instalan código en el servidor, así que solo el administrador
if (str_starts_with($action, 'act_') && !es_admin_sistema()) {
    json_response(['error' => 'Solo el administrador puede actualizar el sistema.'], 403);
}

// Ya se verificó la sesión: se libera el "candado" del archivo de sesión.
// Si no, mientras un SMS tarda en enviarse, el siguiente escaneo se queda esperando.
// ($_SESSION sigue disponible para leer.)
session_write_close();

// Segundos durante los que un segundo escaneo del MISMO alumno se considera rebote (Enter doble, lector que repite)
const ESCANEO_ANTIREBOTE_SEG = 10;

// Las constantes deben declararse ANTES del match: en PHP una `const` escrita más abajo
// todavía no existe cuando se ejecuta la acción (daba "Undefined constant").
const ROLES_VALIDOS = ['admin', 'directivo', 'empleado'];
const SEMESTRE_MAX  = 12;   // número más alto que se puede dar de alta en Gestión de semestres

try {
    match ($action) {
        // ── Alumnos ────────────────────────────────────────────
        'alumnos_list'   => alumnos_list(),
        'alumno_get'     => alumno_get(),
        'alumno_save'    => alumno_save(),
        'alumno_delete'  => alumno_delete(),
        'alumnos_importar' => alumnos_importar(),
        'alumnos_exportar' => alumnos_exportar(),

        // ── Catálogos ──────────────────────────────────────────
        'especialidades_list' => especialidades_list(),
        'grupos_catalogo'     => grupos_catalogo(),

        // ── Semestres (Gestión → "Gestión de semestres") ───────
        'semestres_list'    => semestres_list(),
        'semestre_save'     => semestre_save(),
        'semestre_delete'   => semestre_delete(),
        'semestres_avanzar' => semestres_avanzar(),

        // ── Registros / Escaneo ────────────────────────────────
        'escanear'       => escanear_credencial(),
        'sms_procesar'   => sms_procesar(),
        'registros_list' => registros_list(),
        'grupos_list'      => grupos_list(),
        'asistencia_grupo' => asistencia_grupo(),

        // ── Salida masiva ──────────────────────────────────────
        'salida_masiva_preview' => salida_masiva_preview(),
        'salida_masiva'         => salida_masiva(),

        // ── Tutores ────────────────────────────────────────────
        'tutores_list'   => tutores_list(),
        'tutor_save'     => tutor_save(),
        'tutor_delete'   => tutor_delete(),
        'tutor_sms'      => tutor_sms(),

        // ── Tutores académicos (uno por grupo) ─────────────────
        'tutores_academicos_list' => tutores_academicos_list(),
        'tutor_academico_save'    => tutor_academico_save(),
        'tutor_academico_delete'  => tutor_academico_delete(),
        'tutor_academico_sms'     => tutor_academico_sms(),

        // ── SMS ────────────────────────────────────────────────
        'sms_enviar'     => sms_enviar_manual(),
        'sms_logs'       => sms_logs_list(),
        'gateway_status' => gateway_status(),
        'gateway_apagar' => json_response(apagar_gateway_raspberry()),
        'gateway_reiniciar' => json_response(reiniciar_gateway_raspberry()),
        'sms_reportes'   => json_response(sms_sincronizar_reportes()),

        // ── Usuarios de sistema (solo admin) ───────────────────
        'usuarios_list'  => usuarios_list(),
        'usuario_save'   => usuario_save(),
        'usuario_delete' => usuario_delete(),

        // ── Ajustes ────────────────────────────────────────────
        'ajustes_get'    => ajustes_get(),
        'ajustes_save'   => ajustes_save(),

        // ── Actualizaciones (solo admin, ver includes/actualizador.php) ──
        'act_estado', 'act_buscar', 'act_progreso', 'act_instalar', 'act_regresar' => act_atender($action),

        // ── Dashboard ─────────────────────────────────────────
        'dashboard'      => dashboard_stats(),

        // ── Sesión: el navegador avisa que la persona sigue usando el sistema ──
        // (require_login ya renovó la última actividad; aquí solo se responde)
        'sesion_ping'    => json_response(['ok' => true]),

        default          => json_response(['error' => 'Acción desconocida'], 400),
    };
} catch (PDOException $e) {
    error_log('[SECURITY] ' . $action . ': ' . $e->getMessage());
    // 23000 = valor repetido o llave foránea: se explica en lugar de mostrar el SQL
    if ($e->getCode() === '23000') {
        $m = $e->getMessage();
        if (stripos($m, 'codigo_barras') !== false)       $txt = 'Ya existe un alumno con ese código de barras.';
        elseif (stripos($m, 'numero_control') !== false)  $txt = 'Ya existe un alumno con ese número de control.';
        elseif (stripos($m, 'email') !== false)           $txt = 'Ya existe un registro con ese correo.';
        else                                              $txt = 'No se pudo guardar: el dato ya existe o está en uso.';
        json_response(['error' => $txt], 409);
    }
    json_response(['error' => DEBUG ? $e->getMessage() : 'Error en la base de datos. Revisa el log de PHP o avisa al administrador.'], 500);
} catch (Throwable $e) {
    error_log('[SECURITY] ' . $action . ': ' . $e->getMessage() . ' en ' . $e->getFile() . ':' . $e->getLine());
    json_response(['error' => DEBUG ? $e->getMessage() : 'Ocurrió un error inesperado. Intenta de nuevo.'], 500);
}

// ============================================================
// ALUMNOS
// ============================================================

function alumnos_list(): void {
    $pdo = db();
    $buscar = '%' . ($_GET['q'] ?? '') . '%';
    $params = [$buscar, $buscar, $buscar, $buscar];
    // Filtro por semestre (lista "Semestre" de la página Alumnos, sale del catálogo de semestres)
    $sem = (int)($_GET['semestre'] ?? 0);
    $filtro_sem = '';
    if ($sem > 0) { $filtro_sem = ' AND a.semestre = ?'; $params[] = $sem; }
    $stmt = $pdo->prepare(
        "SELECT a.id_alumno, a.nombre, a.apellido_paterno, a.apellido_materno,
                a.codigo_barras, a.numero_control, a.grupo, a.semestre, a.turno,
                a.activo, a.foto, a.id_especialidad,
                e.nombre AS especialidad,
                CONCAT(t.nombre,' ',t.apellido_paterno) AS tutor_nombre,
                t.telefono AS tutor_telefono
           FROM alumnos a
           JOIN especialidades e ON e.id_especialidad = a.id_especialidad
           LEFT JOIN tutores t ON t.id_tutor = a.id_tutor
          WHERE a.activo = 1
            AND (a.nombre LIKE ? OR a.apellido_paterno LIKE ?
                 OR a.numero_control LIKE ? OR a.grupo LIKE ?){$filtro_sem}
          ORDER BY a.apellido_paterno, a.nombre"
    );
    $stmt->execute($params);
    $rows  = $stmt->fetchAll();
    $mapa  = mapa_tutores_academicos();
    foreach ($rows as &$r) {
        $ta = $mapa[clave_grupo($r['id_especialidad'], $r['semestre'], (string)$r['grupo'])] ?? null;
        $r['tutor_academico']     = $ta['nombre']   ?? null;
        $r['tutor_academico_tel'] = $ta['telefono'] ?? null;
    }
    unset($r);
    json_response($rows);
}

/**
 * Exportar alumnos (Alumnos → Exportar). Solo admin/directivo: incluye teléfonos de los tutores.
 *   GET ?action=alumnos_exportar&semestre=6&grupo=AV&id_especialidad=1&estado=todos
 *   semestre 0 = todos · grupo "" = todos · id_especialidad 0 = todas
 *   estado: activos (inscritos) · baja (egresados o dados de baja) · todos
 * El archivo (JSON, CSV o Excel) se arma en el navegador con estos datos.
 */
function alumnos_exportar(): void {
    $pdo    = db();
    $sem    = (int)($_GET['semestre'] ?? 0);
    $grupo  = mb_strtoupper(trim((string)($_GET['grupo'] ?? '')), 'UTF-8');
    $id_esp = (int)($_GET['id_especialidad'] ?? 0);
    $estado = (string)($_GET['estado'] ?? 'todos');

    $where = []; $params = [];
    if ($estado === 'activos')   $where[] = 'a.activo = 1';
    elseif ($estado === 'baja')  $where[] = 'a.activo = 0';
    if ($sem > 0)    { $where[] = 'a.semestre = ?';        $params[] = $sem; }
    if ($id_esp > 0) { $where[] = 'a.id_especialidad = ?'; $params[] = $id_esp; }
    if ($grupo !== '') {
        if (!preg_match('/^[A-Z0-9Ñ]{1,6}$/u', $grupo)) json_response(['error' => 'Grupo no válido.'], 422);
        // "AV" también encuentra a los guardados como "6AV"
        $where[] = '(UPPER(a.grupo) = ? OR UPPER(a.grupo) = CONCAT(a.semestre, ?))';
        $params[] = $grupo; $params[] = $grupo;
    }
    $sql = "SELECT a.numero_control, a.apellido_paterno, a.apellido_materno, a.nombre,
                   a.grupo, a.semestre, a.turno, a.codigo_barras, a.activo, a.id_especialidad,
                   TRIM(e.nombre) AS especialidad,
                   TRIM(CONCAT_WS(' ', t.nombre, t.apellido_paterno, t.apellido_materno)) AS tutor,
                   t.parentesco, t.telefono AS tutor_telefono, t.email AS tutor_email
              FROM alumnos a
              JOIN especialidades e ON e.id_especialidad = a.id_especialidad
              LEFT JOIN tutores t ON t.id_tutor = a.id_tutor"
         . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY a.semestre, e.nombre, a.grupo, a.apellido_paterno, a.apellido_materno, a.nombre";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $mapa = mapa_tutores_academicos(false);
    foreach ($rows as &$r) {
        $ta = $mapa[clave_grupo($r['id_especialidad'], $r['semestre'], (string)$r['grupo'])] ?? null;
        $r['tutor_academico'] = $ta['nombre'] ?? null;
        $r['semestre'] = (int)$r['semestre'];
        $r['estado']   = (int)$r['activo'] ? 'Activo' : 'Baja';
        unset($r['activo'], $r['id_especialidad']);
    }
    unset($r);
    json_response(['ok' => true, 'total' => count($rows), 'alumnos' => $rows]);
}

function alumno_get(): void {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'Falta el alumno'], 422);
    $pdo = db();
    $stmt = $pdo->prepare(
        "SELECT a.*, e.nombre AS especialidad_nombre,
                t.nombre AS tutor_nombre, t.apellido_paterno AS tutor_ap,
                t.telefono AS tutor_tel, t.email AS tutor_email, t.parentesco
           FROM alumnos a
           JOIN especialidades e ON e.id_especialidad = a.id_especialidad
           LEFT JOIN tutores t ON t.id_tutor = a.id_tutor
          WHERE a.id_alumno = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) json_response(['error' => 'Alumno no encontrado'], 404);
    json_response($row);
}

/**
 * Turno que indica la LETRA FINAL del grupo (convención del plantel): AV, BV → Vespertino · AM, BM → Matutino.
 * Devuelve null si el grupo no termina en V ni M.
 */
function inferir_turno(string $grupo): ?string {
    $u = substr(strtoupper(trim($grupo)), -1);
    return $u === 'V' ? 'Vespertino' : ($u === 'M' ? 'Matutino' : null);
}

/** Turno a guardar: manda la letra del grupo; si no la hay, la tabla `grupos`; si no, lo que eligió la persona. */
function turno_para_grupo(string $grupo, ?string $elegido): string {
    $t = inferir_turno($grupo);
    if ($t) return $t;
    try {
        $q = db()->prepare('SELECT turno FROM grupos WHERE grupo = ?');
        $q->execute([$grupo]);
        if ($v = $q->fetchColumn()) return $v;
    } catch (PDOException $e) { /* la tabla grupos no existe: se ignora */ }
    return in_array($elegido, ['Matutino', 'Vespertino'], true) ? $elegido : 'Matutino';
}

/**
 * Regla del plantel: el grupo BM solo existe para la especialidad de Administración de Recursos Humanos (clave ARH).
 * Devuelve el mensaje de error, o null si la combinación grupo + especialidad es válida.
 * Ojo: que ARH pueda estar en BM no la limita a BM; ARH también puede tener otros grupos (AM, AV...).
 */
function error_grupo_especialidad(string $grupo, array $especialidad): ?string {
    if (!preg_match('/^\d*BM$/', $grupo)) return null;                       // BM, 5BM...
    $nombre = mb_strtolower((string)($especialidad['nombre'] ?? ''), 'UTF-8');
    $es_rh  = strtoupper(trim((string)($especialidad['clave'] ?? ''))) === 'ARH'
           || str_contains($nombre, 'recursos humanos');
    if ($es_rh) return null;
    return 'El grupo BM es solo de Administración de Recursos Humanos. '
         . '"' . trim((string)($especialidad['nombre'] ?? '')) . '" no puede estar en BM: cambia el grupo o la especialidad.';
}

/**
 * Regla del plantel: Componente básico (clave CB) solo existe en primer semestre.
 * Devuelve el mensaje de error, o null si la combinación semestre + especialidad es válida.
 */
function error_semestre_especialidad(int $semestre, array $especialidad): ?string {
    $nombre = mb_strtolower((string)($especialidad['nombre'] ?? ''), 'UTF-8');
    $es_cb  = strtoupper(trim((string)($especialidad['clave'] ?? ''))) === 'CB'
           || preg_match('/componente\s+b[aá]sico/u', $nombre);
    if (!$es_cb || $semestre === 1) return null;
    return 'Componente básico solo es de primer semestre. Cambia el semestre a 1 o elige otra especialidad.';
}

/**
 * Grupos permitidos: los de la tabla `grupos` (AM, AV, BM…). Si la tabla no existe o está vacía,
 * se usan los de siempre. Para agregar un grupo nuevo basta con darlo de alta en esa tabla.
 */
function grupos_validos(): array {
    static $lista = null;
    if ($lista !== null) return $lista;
    try {
        $lista = array_map(fn($g) => mb_strtoupper(trim($g), 'UTF-8'),
                           db()->query("SELECT grupo FROM grupos ORDER BY grupo")->fetchAll(PDO::FETCH_COLUMN));
    } catch (PDOException $e) {
        $lista = [];
    }
    if (!$lista) $lista = ['AM', 'AV', 'BM'];
    return $lista;
}

/** Error si el grupo no está en el catálogo. Acepta el semestre delante ("5AV" se revisa como "AV"). */
function error_grupo_valido(string $grupo): ?string {
    $base = preg_replace('/^\d+/', '', mb_strtoupper(trim($grupo), 'UTF-8'));
    if (in_array($base, grupos_validos(), true)) return null;
    return "El grupo \"{$grupo}\" no existe. Grupos válidos: " . implode(', ', grupos_validos()) . '.';
}

/** Lista de grupos válidos para el formulario de alumnos (cualquier usuario con sesión). */
function grupos_catalogo(): void {
    json_response(grupos_validos());
}

function alumno_save(): void {
    $pdo  = db();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    // Validaciones básicas
    $required = ['nombre','apellido_paterno','apellido_materno','codigo_barras',
                 'numero_control','grupo','id_especialidad','semestre'];
    foreach ($required as $field) {
        if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
            json_response(['error' => "Campo requerido: {$field}"], 422);
        }
    }
    $semestre = (int)$data['semestre'];
    if (!semestre_existe($semestre)) json_response(['error' => 'El semestre elegido no existe. Revísalo en Gestión de semestres.'], 422);

    $esp = $pdo->prepare('SELECT nombre, clave FROM especialidades WHERE id_especialidad = ?');
    $esp->execute([(int)$data['id_especialidad']]);
    $especialidad = $esp->fetch();
    if (!$especialidad) json_response(['error' => 'La especialidad elegida no existe.'], 422);

    $grupo = mb_strtoupper(trim($data['grupo']), 'UTF-8');
    if (!preg_match('/^[A-Z0-9Ñ]{1,6}$/u', $grupo)) json_response(['error' => 'Grupo no válido (ej. AV, AM, BM).'], 422);
    if ($e = error_grupo_valido($grupo)) json_response(['error' => $e], 422);

    // El grupo BM es exclusivo de Administración de Recursos Humanos
    $error_grupo = error_grupo_especialidad($grupo, $especialidad);
    if ($error_grupo) json_response(['error' => $error_grupo], 422);

    // Componente básico solo en primer semestre
    if ($e = error_semestre_especialidad($semestre, $especialidad)) json_response(['error' => $e], 422);

    foreach (['nombre' => 100, 'apellido_paterno' => 100, 'apellido_materno' => 100,
              'codigo_barras' => 50, 'numero_control' => 50] as $campo => $max) {
        if (mb_strlen(trim($data[$campo])) > $max) json_response(['error' => "'{$campo}' es demasiado largo (máx. {$max})."], 422);
    }

    $id_tutor = !empty($data['id_tutor']) ? (int)$data['id_tutor'] : null;
    if ($id_tutor) {
        $tq = $pdo->prepare('SELECT COUNT(*) FROM tutores WHERE id_tutor = ?');
        $tq->execute([$id_tutor]);
        if (!$tq->fetchColumn()) json_response(['error' => 'El tutor elegido no existe.'], 422);
    }

    $id = (int)($data['id_alumno'] ?? 0);

    // Foto: SOLO se toca si llega una nueva. Si no llega, la que ya tiene se conserva.
    $foto_nueva = null;
    $foto_anterior = null;
    if (!empty($data['foto_base64'])) {
        if ($id > 0) {
            $q = $pdo->prepare("SELECT foto FROM alumnos WHERE id_alumno = ?");
            $q->execute([$id]);
            $foto_anterior = $q->fetchColumn() ?: null;
        }
        try {
            $foto_nueva = guardar_foto_base64($data['foto_base64'], $data['numero_control']);
        } catch (RuntimeException $e) {
            json_response(['error' => $e->getMessage()], 422);
        }
    }

    $campos = [
        // mb_strtoupper (no strtoupper): así la Ñ y las vocales acentuadas se conservan bien
        mb_strtoupper(trim($data['nombre']), 'UTF-8'),
        mb_strtoupper(trim($data['apellido_paterno']), 'UTF-8'),
        mb_strtoupper(trim($data['apellido_materno']), 'UTF-8'),
        trim($data['codigo_barras']),
        trim($data['numero_control']),
        $grupo,
        (int)$data['id_especialidad'],
        $semestre,
        turno_para_grupo($grupo, $data['turno'] ?? null),
        $id_tutor,
    ];

    if ($id > 0) {
        // Actualizar (la columna foto solo entra en el UPDATE si hay foto nueva)
        $sql = "UPDATE alumnos
                   SET nombre=?, apellido_paterno=?, apellido_materno=?,
                       codigo_barras=?, numero_control=?, grupo=?,
                       id_especialidad=?, semestre=?, turno=?,
                       id_tutor=?" . ($foto_nueva !== null ? ", foto=?" : "") . "
                 WHERE id_alumno=?";
        $params = $campos;
        if ($foto_nueva !== null) $params[] = $foto_nueva;
        $params[] = $id;
        $pdo->prepare($sql)->execute($params);

        if ($foto_nueva !== null) borrar_foto_anterior($foto_anterior, $foto_nueva);
        json_response(['ok' => true, 'id' => $id, 'msg' => 'Alumno actualizado', 'foto' => $foto_nueva]);
    }

    // Insertar
    $stmt = $pdo->prepare(
        "INSERT INTO alumnos
           (nombre, apellido_paterno, apellido_materno, codigo_barras,
            numero_control, grupo, id_especialidad, semestre, turno, id_tutor, foto)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)"
    );
    $stmt->execute(array_merge($campos, [$foto_nueva]));
    json_response(['ok' => true, 'id' => $pdo->lastInsertId(), 'msg' => 'Alumno registrado', 'foto' => $foto_nueva]);
}
function alumno_delete(): void {
    $id  = (int)(json_decode(file_get_contents('php://input'), true)['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'Falta el alumno.'], 422);
    $pdo = db();
    $stmt = $pdo->prepare("UPDATE alumnos SET activo=0 WHERE id_alumno=?");
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) json_response(['error' => 'Alumno no encontrado o ya estaba dado de baja.'], 404);
    json_response(['ok' => true, 'msg' => 'Alumno eliminado (baja lógica)']);
}

/**
 * Importación masiva (Alumnos → "Importar"). El navegador lee el Excel/CSV y manda las filas ya
 * separadas por columna; aquí se validan una por una y TODAS quedan en la especialidad elegida.
 *   POST { id_especialidad, actualizar: bool, semestre_def, grupo_def,
 *          filas: [{ fila, nombre, apellido_paterno, apellido_materno, numero_control,
 *                    codigo_barras, grupo, semestre, turno }] }
 * Una fila con error no detiene a las demás: se devuelve en 'errores' con su número de fila.
 */
function alumnos_importar(): void {
    $pdo  = db();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $filas = is_array($data['filas'] ?? null) ? $data['filas'] : [];
    if (!$filas)              json_response(['error' => 'El archivo no tiene alumnos para importar.'], 422);
    if (count($filas) > 5000) json_response(['error' => 'Máximo 5000 alumnos por archivo. Divídelo en partes.'], 422);

    $id_esp = (int)($data['id_especialidad'] ?? 0);
    $esp = $pdo->prepare('SELECT nombre, clave FROM especialidades WHERE id_especialidad = ?');
    $esp->execute([$id_esp]);
    $especialidad = $esp->fetch();
    if (!$especialidad) json_response(['error' => 'Elige la especialidad en la que se cargarán los alumnos.'], 422);
    $nombre_esp = trim($especialidad['nombre']);

    $actualizar   = !empty($data['actualizar']);
    $semestre_def = (int)($data['semestre_def'] ?? 0);
    $grupo_def    = mb_strtoupper(trim((string)($data['grupo_def'] ?? '')), 'UTF-8');

    $limpiar = fn($v) => trim(preg_replace('/\s+/u', ' ', (string)($v ?? '')));
    $mayus   = fn($v) => mb_strtoupper($limpiar($v), 'UTF-8');

    $buscar = $pdo->prepare('SELECT id_alumno FROM alumnos WHERE numero_control = ?');
    $insert = $pdo->prepare(
        "INSERT INTO alumnos (nombre, apellido_paterno, apellido_materno, codigo_barras,
                              numero_control, grupo, id_especialidad, semestre, turno)
         VALUES (?,?,?,?,?,?,?,?,?)"
    );
    $update = $pdo->prepare(
        "UPDATE alumnos SET nombre=?, apellido_paterno=?, apellido_materno=?, codigo_barras=?,
                            grupo=?, id_especialidad=?, semestre=?, turno=?, activo=1
          WHERE id_alumno=?"
    );

    $res   = ['insertados' => 0, 'actualizados' => 0, 'omitidos' => 0, 'errores' => []];
    $vistos = [];
    $error = function (int $fila, string $motivo) use (&$res) {
        if (count($res['errores']) < 300) $res['errores'][] = ['fila' => $fila, 'motivo' => $motivo];
        else $res['errores_extra'] = ($res['errores_extra'] ?? 0) + 1;
    };

    foreach ($filas as $i => $f) {
        $n = (int)($f['fila'] ?? $i + 1);   // número de fila en el archivo, para que la persona lo encuentre
        if (!is_array($f)) { $error($n, 'Fila no válida.'); continue; }

        $nombre  = $mayus($f['nombre'] ?? '');
        $ap      = $mayus($f['apellido_paterno'] ?? '');
        $am      = $mayus($f['apellido_materno'] ?? '');
        $control = preg_replace('/\s+/', '', $limpiar($f['numero_control'] ?? ''));
        $codigo  = preg_replace('/\s+/', '', $limpiar($f['codigo_barras'] ?? '')) ?: $control;
        $grupo   = preg_replace('/\s+/', '', $mayus($f['grupo'] ?? '')) ?: $grupo_def;
        $sem     = (int)($f['semestre'] ?? 0) ?: $semestre_def;

        // "5AV" en la columna grupo: el número es el semestre (si no venía en otra columna)
        if (preg_match('/^([1-9]|1[0-2])([A-ZÑ]{1,4})$/u', $grupo, $m)) {
            if (!$sem) $sem = (int)$m[1];
            if ((int)$m[1] === $sem) $grupo = $m[2];
        }

        if ($nombre === '' || $ap === '') { $error($n, 'Falta el nombre o el apellido paterno.'); continue; }
        if ($control === '')              { $error($n, 'Falta el número de control.'); continue; }
        if (mb_strlen($nombre) > 100 || mb_strlen($ap) > 100 || mb_strlen($am) > 100) { $error($n, 'Nombre demasiado largo.'); continue; }
        if (strlen($control) > 50 || strlen($codigo) > 50) { $error($n, 'Número de control o código demasiado largo.'); continue; }
        if (!semestre_existe($sem))       { $error($n, $sem ? "El semestre {$sem} no existe en Gestión de semestres." : 'Falta el semestre.'); continue; }
        if (!preg_match('/^[A-Z0-9Ñ]{1,6}$/u', $grupo)) { $error($n, $grupo === '' ? 'Falta el grupo.' : "Grupo no válido: {$grupo}."); continue; }
        if ($msg = error_grupo_valido($grupo)) { $error($n, $msg); continue; }
        // Misma regla que el formulario: el grupo BM es solo de Administración de Recursos Humanos
        if ($msg = error_grupo_especialidad($grupo, $especialidad)) { $error($n, $msg); continue; }
        if ($msg = error_semestre_especialidad($sem, $especialidad)) { $error($n, $msg); continue; }
        if (isset($vistos[$control]))     { $error($n, "Número de control repetido en el archivo (también en la fila {$vistos[$control]})."); continue; }
        $vistos[$control] = $n;

        // Turno: manda la letra del grupo; si no la hay, lo del archivo ("M", "Mat", "Vespertino"…)
        $t_arch = strtoupper(substr($limpiar($f['turno'] ?? ''), 0, 1));
        $turno  = turno_para_grupo($grupo, $t_arch === 'V' ? 'Vespertino' : ($t_arch === 'M' ? 'Matutino' : null));

        try {
            $buscar->execute([$control]);
            $id = (int)$buscar->fetchColumn();
            if ($id) {
                if (!$actualizar) { $res['omitidos']++; continue; }
                $update->execute([$nombre, $ap, $am, $codigo, $grupo, $id_esp, $sem, $turno, $id]);
                $res['actualizados']++;
            } else {
                $insert->execute([$nombre, $ap, $am, $codigo, $control, $grupo, $id_esp, $sem, $turno]);
                $res['insertados']++;
            }
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                $error($n, stripos($e->getMessage(), 'codigo_barras') !== false
                    ? "El código de barras {$codigo} ya lo tiene otro alumno."
                    : 'Dato repetido: ya existe otro alumno con ese número de control o código.');
            } else {
                error_log('[SECURITY] alumnos_importar fila ' . $n . ': ' . $e->getMessage());
                $error($n, 'Error de base de datos al guardar esta fila.');
            }
        }
    }

    $res['ok'] = true;
    $res['especialidad'] = $nombre_esp;
    json_response($res);
}

// ============================================================
// ESCANEO DE CREDENCIAL
// ============================================================

function escanear_credencial(): void {
    $data   = json_decode(file_get_contents('php://input'), true) ?? [];
    $codigo = trim($data['codigo'] ?? '');

    if (empty($codigo)) json_response(['error' => 'Código vacío'], 422);

    $pdo  = db();
    $stmt = $pdo->prepare(
        "SELECT a.*, e.nombre AS especialidad
           FROM alumnos a
           JOIN especialidades e ON e.id_especialidad = a.id_especialidad
          WHERE (a.codigo_barras = ? OR a.numero_control = ?) AND a.activo = 1"
    );
    $stmt->execute([$codigo, $codigo]);
    $alumno = $stmt->fetch();

    if (!$alumno) json_response(['error' => 'Credencial no encontrada o alumno inactivo'], 404);

    $hoy  = date('Y-m-d');
    $hora = date('H:i:s');

    // Transacción + bloqueo de la fila del alumno: si llegan dos lecturas a la vez del mismo
    // alumno, la segunda espera a que termine la primera y ya ve su registro (no se duplica).
    $pdo->beginTransaction();
    try {
        $pdo->prepare("SELECT id_alumno FROM alumnos WHERE id_alumno = ? FOR UPDATE")
            ->execute([$alumno['id_alumno']]);

        $check = $pdo->prepare(
            "SELECT id, hora_entrada, hora_salida FROM registros
              WHERE id_alumno = ? AND fecha = ? ORDER BY id DESC LIMIT 1"
        );
        $check->execute([$alumno['id_alumno'], $hoy]);
        $reg = $check->fetch();

        // ANTIREBOTE: si el último movimiento de este alumno fue hace pocos segundos,
        // no se registra otro (evita entrada y salida "a la misma hora" por Enter doble).
        if ($reg) {
            $ultima_hora = $reg['hora_salida'] ?: $reg['hora_entrada'];
            $seg = $ultima_hora ? time() - strtotime("$hoy $ultima_hora") : null;
            if ($seg !== null && $seg >= 0 && $seg < ESCANEO_ANTIREBOTE_SEG) {
                $pdo->commit();
                json_response([
                    'ok'       => true,
                    'repetido' => true,
                    'tipo'     => $reg['hora_salida'] ? 'salida' : 'entrada',
                    'hora'     => substr($ultima_hora, 0, 5),
                    'alumno'   => $alumno,
                    'sms_id'   => null,
                ]);
            }
        }

        if (!$reg || $reg['hora_salida']) {
            // Primera lectura del día (o ya tenía entrada y salida) → entrada nueva
            $pdo->prepare(
                "INSERT INTO registros (id_alumno, fecha, hora_entrada, tipo_evento) VALUES (?, ?, ?, 'entrada')"
            )->execute([$alumno['id_alumno'], $hoy, $hora]);
            $id_registro = (int)$pdo->lastInsertId();
            $tipo = 'entrada';
        } else {
            // Ya tiene entrada sin salida → salida
            $pdo->prepare("UPDATE registros SET hora_salida = ?, tipo_evento = 'salida' WHERE id = ?")
                ->execute([$hora, $reg['id']]);
            $id_registro = (int)$reg['id'];
            $tipo = 'salida';
        }

        // El SMS solo se deja en cola (instantáneo); el navegador pide su envío aparte (sms_procesar)
        $sms_id = null;
        if ($alumno['id_tutor']) {
            $sms_id = sms_encolar(
                (int)$alumno['id_alumno'], $id_registro, $tipo,
                construir_mensaje($alumno, $tipo, substr($hora, 0, 5))
            );
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    json_response([
        'ok'     => true,
        'tipo'   => $tipo,
        'hora'   => substr($hora, 0, 5),
        'alumno' => $alumno,
        'sms_id' => $sms_id,
    ]);
}

/** Envía un SMS que quedó en cola al escanear. Lo llama el navegador justo después de mostrar el resultado. */
function sms_procesar(): void {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($data['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'Falta el id del SMS'], 422);
    json_response(sms_despachar($id));
}

// ============================================================
// REGISTROS / HISTORIAL
// ============================================================

function registros_list(): void {
    $pdo    = db();
    $fecha  = $_GET['fecha']  ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) json_response(['error' => 'Fecha inválida'], 422);
    $alumno = (int)($_GET['id_alumno'] ?? 0);

    $where = 'WHERE r.fecha = ?';
    $params = [$fecha];
    if ($alumno > 0) {
        $where  .= ' AND r.id_alumno = ?';
        $params[] = $alumno;
    }

    $stmt = $pdo->prepare(
        "SELECT r.*, CONCAT(a.nombre,' ',a.apellido_paterno) AS alumno_nombre,
                a.grupo, a.foto
           FROM registros r
           JOIN alumnos a ON a.id_alumno = r.id_alumno
          {$where}
          ORDER BY r.hora_entrada DESC, r.id DESC"
    );
    $stmt->execute($params);
    json_response($stmt->fetchAll());
}

// ------------------------------------------------------------
// ASISTENCIA POR GRUPO  (Registros → "Asistencia por grupo")
// ------------------------------------------------------------

/** Pasa a MAYÚSCULAS y quita acentos (la Ñ se conserva) para comparar texto sin importar cómo se escribió. */
function normalizar_texto(string $s): string {
    $s = mb_strtoupper(trim($s), 'UTF-8');
    return strtr($s, ['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U']);
}

/** Grupos que existen (especialidad + semestre + grupo + turno): alimentan las listas desplegables. */
function grupos_list(): void {
    $stmt = db()->query(
        "SELECT a.semestre, a.grupo, a.turno, e.id_especialidad, e.nombre AS especialidad, e.clave,
                COUNT(*) AS total
           FROM alumnos a
           JOIN especialidades e ON e.id_especialidad = a.id_especialidad
          WHERE a.activo = 1
          GROUP BY a.semestre, a.grupo, a.turno, e.id_especialidad, e.nombre, e.clave
          ORDER BY e.nombre, a.semestre, a.grupo, a.turno"
    );
    // El grupo puede venir guardado como "AV" o como "5AV": se unifica a "AV"
    $unido = [];
    foreach ($stmt->fetchAll() as $r) {
        $g = normalizar_texto((string)$r['grupo']);
        if (str_starts_with($g, (string)$r['semestre'])) $g = substr($g, strlen((string)$r['semestre']));
        $r['grupo'] = $g;
        $k = implode('|', [$r['id_especialidad'], $r['semestre'], $g, $r['turno']]);
        if (isset($unido[$k])) $unido[$k]['total'] += $r['total'];
        else                   $unido[$k] = $r;
    }
    json_response(array_values($unido));
}

/**
 * Lista a los alumnos de un grupo y dice, para la fecha elegida, si están
 * dentro de la escuela, ya salieron o faltaron.
 *   GET ?action=asistencia_grupo&id_especialidad=1&semestre=5&grupo=AV&turno=Vespertino&fecha=2026-10-27
 */
function asistencia_grupo(): void {
    if (!puede_acceder('registros')) {
        json_response(['error' => 'No tienes permiso para ver los registros.'], 403);
    }
    $pdo   = db();
    $fecha = $_GET['fecha'] ?? date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
        json_response(['error' => 'Fecha inválida'], 422);
    }

    $esps = $pdo->query("SELECT id_especialidad, nombre FROM especialidades")->fetchAll();

    // Filtros de las listas desplegables
    $f = ['semestre' => null, 'grupo' => null, 'id_especialidad' => null,
          'especialidad' => null, 'turno' => null];
    $sem = (int)($_GET['semestre'] ?? 0);
    if ($sem >= 1 && $sem <= SEMESTRE_MAX) $f['semestre'] = $sem;
    $g = normalizar_texto((string)($_GET['grupo'] ?? ''));
    if ($g !== '' && preg_match('/^[A-Z0-9Ñ]{1,6}$/u', $g)) $f['grupo'] = $g;
    $t = trim((string)($_GET['turno'] ?? ''));
    if ($t !== '') $f['turno'] = $t;
    $ide = (int)($_GET['id_especialidad'] ?? 0);
    foreach ($esps as $e) {
        if ((int)$e['id_especialidad'] === $ide) {
            $f['id_especialidad'] = $ide;
            $f['especialidad']    = $e['nombre'];
        }
    }

    if ($f['semestre'] === null && $f['grupo'] === null && $f['id_especialidad'] === null && $f['turno'] === null) {
        json_response(['error' => 'Elige al menos un filtro: especialidad, semestre, grupo o turno.'], 422);
    }

    $where  = 'a.activo = 1';
    $params = [];
    if ($f['semestre'] !== null) { $where .= ' AND a.semestre = ?'; $params[] = $f['semestre']; }
    if ($f['grupo'] !== null) {
        // El grupo puede estar guardado como "AV" (lo normal) o como "5AV"
        $where .= ' AND (UPPER(a.grupo) = ? OR UPPER(a.grupo) = CONCAT(a.semestre, ?))';
        $params[] = $f['grupo']; $params[] = $f['grupo'];
    }
    if ($f['id_especialidad'] !== null) { $where .= ' AND a.id_especialidad = ?'; $params[] = $f['id_especialidad']; }
    if ($f['turno'] !== null)           { $where .= ' AND a.turno = ?';           $params[] = $f['turno']; }

    $stmt = $pdo->prepare(
        "SELECT a.id_alumno, a.nombre, a.apellido_paterno, a.apellido_materno,
                a.numero_control, a.grupo, a.semestre, a.turno, a.foto, a.id_especialidad,
                e.nombre AS especialidad
           FROM alumnos a
           JOIN especialidades e ON e.id_especialidad = a.id_especialidad
          WHERE {$where}
          ORDER BY a.apellido_paterno, a.apellido_materno, a.nombre"
    );
    $stmt->execute($params);
    $alumnos = $stmt->fetchAll();

    // Movimientos del día de todos los alumnos encontrados, en una sola consulta
    $movs = [];
    if ($alumnos) {
        $ids = array_column($alumnos, 'id_alumno');
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $rs  = $pdo->prepare(
            "SELECT id_alumno, hora_entrada, hora_salida
               FROM registros
              WHERE fecha = ? AND id_alumno IN ({$in})
              ORDER BY id"
        );
        $rs->execute(array_merge([$fecha], $ids));
        foreach ($rs->fetchAll() as $r) $movs[$r['id_alumno']][] = $r;
    }

    $resumen = ['total' => count($alumnos), 'dentro' => 0, 'salio' => 0, 'falto' => 0];
    foreach ($alumnos as &$a) {
        $m = $movs[$a['id_alumno']] ?? [];
        if (!$m) {
            $a['estado'] = 'falto';
            $a['primera_entrada'] = $a['ultima_salida'] = null;
        } else {
            $ultimo = end($m);
            // Última lectura sin hora de salida = sigue dentro del plantel
            $a['estado']          = $ultimo['hora_salida'] ? 'salio' : 'dentro';
            $a['primera_entrada'] = $m[0]['hora_entrada'];
            $a['ultima_salida']   = $ultimo['hora_salida'];
        }
        $a['movimientos'] = count($m);
        $resumen[$a['estado']]++;
    }
    unset($a);

    // Tutor académico de cada grupo que aparece en el resultado
    $mapaTut = mapa_tutores_academicos();
    $nomEsp  = $pdo->query("SELECT id_especialidad, nombre FROM especialidades")->fetchAll(PDO::FETCH_KEY_PAIR);
    $gruposTut = [];
    foreach ($alumnos as $a) {
        $k = clave_grupo($a['id_especialidad'], $a['semestre'], (string)$a['grupo']);
        if (isset($gruposTut[$k])) continue;
        [$ie, $sem, $gr] = explode('|', $k, 3);
        $gruposTut[$k] = [
            'etiqueta' => $sem . $gr . ' ' . ($nomEsp[$ie] ?? ''),
            'tutor'    => $mapaTut[$k] ?? null,
        ];
    }
    ksort($gruposTut);

    json_response([
        'fecha'   => $fecha,
        'filtros' => $f,
        'resumen' => $resumen,
        'alumnos' => $alumnos,
        'tutores_academicos' => array_values($gruposTut),
    ]);
}

// ============================================================
// SALIDA MASIVA  (Principal → "Salida masiva")
// Registra la salida de todos los alumnos que siguen dentro y
// deja en cola un SMS a su tutor con el motivo escrito.
// ============================================================

/** Arma el WHERE de alumnos a partir de los filtros (especialidad, semestre, grupo A/B, turno). */
function filtros_salida_masiva(array $src): array {
    $where = 'a.activo = 1'; $params = [];

    $esp = (int)($src['id_especialidad'] ?? 0);
    if ($esp > 0) { $where .= ' AND a.id_especialidad = ?'; $params[] = $esp; }

    $sem = (int)($src['semestre'] ?? 0);
    if ($sem >= 1 && $sem <= SEMESTRE_MAX) { $where .= ' AND a.semestre = ?'; $params[] = $sem; }

    // Grupo A o B: el grupo se guarda como "AV", "BM"… así que se compara por la primera letra
    $grupo = strtoupper(trim((string)($src['grupo'] ?? '')));
    if (in_array($grupo, ['A','B'], true)) {
        $where .= ' AND UPPER(a.grupo) LIKE ?'; $params[] = $grupo . '%';
    }

    $turno = (string)($src['turno'] ?? '');
    if (in_array($turno, ['Matutino','Vespertino'], true)) {
        $where .= ' AND a.turno = ?'; $params[] = $turno;
    }
    return [$where, $params];
}

/** Alumnos que cumplen los filtros, con su estado de hoy (dentro / salió / faltó). */
function salida_masiva_preview(): void {
    $pdo = db();
    [$where, $params] = filtros_salida_masiva($_GET);
    $hoy = date('Y-m-d');

    $stmt = $pdo->prepare(
        "SELECT a.id_alumno, a.nombre, a.apellido_paterno, a.apellido_materno, a.numero_control,
                a.grupo, a.semestre, a.turno, a.foto, e.nombre AS especialidad,
                (t.telefono IS NOT NULL AND t.telefono <> '') AS tiene_tutor
           FROM alumnos a
           JOIN especialidades e ON e.id_especialidad = a.id_especialidad
           LEFT JOIN tutores t   ON t.id_tutor = a.id_tutor
          WHERE {$where}
          ORDER BY a.semestre, a.grupo, a.apellido_paterno, a.apellido_materno, a.nombre"
    );
    $stmt->execute($params);
    $alumnos = $stmt->fetchAll();

    $movs = [];
    if ($alumnos) {
        $ids = array_column($alumnos, 'id_alumno');
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $rs  = $pdo->prepare("SELECT id_alumno, hora_salida FROM registros WHERE fecha = ? AND id_alumno IN ({$in}) ORDER BY id");
        $rs->execute(array_merge([$hoy], $ids));
        foreach ($rs->fetchAll() as $r) $movs[$r['id_alumno']][] = $r;
    }

    $res = ['total' => count($alumnos), 'dentro' => 0, 'salio' => 0, 'falto' => 0, 'sin_tutor' => 0];
    foreach ($alumnos as &$a) {
        $m = $movs[$a['id_alumno']] ?? [];
        $a['estado'] = !$m ? 'falto' : (end($m)['hora_salida'] ? 'salio' : 'dentro');
        $a['tiene_tutor'] = (bool)$a['tiene_tutor'];
        $res[$a['estado']]++;
        if ($a['estado'] === 'dentro' && !$a['tiene_tutor']) $res['sin_tutor']++;
    }
    unset($a);

    json_response(['fecha' => $hoy, 'resumen' => $res, 'alumnos' => $alumnos]);
}

/**
 * Registra la salida de los alumnos que siguen dentro y encola un SMS por cada uno.
 * El envío real lo hace el navegador después, uno por uno, con la acción sms_procesar.
 *   POST { id_especialidad, semestre, grupo, turno, motivo, ids: [..] (opcional) }
 */
function salida_masiva(): void {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];

    $motivo = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($data['motivo'] ?? '')));
    if (mb_strlen($motivo) < 5) {
        json_response(['error' => 'Escribe el motivo de la salida (mínimo 5 caracteres).'], 422);
    }
    $motivo = mb_substr($motivo, 0, 120);

    $pdo = db();
    [$where, $params] = filtros_salida_masiva($data);

    // Si el navegador mandó una selección, solo se tocan esos alumnos (y solo si siguen dentro)
    $ids = array_values(array_filter(array_map('intval', (array)($data['ids'] ?? []))));
    if (array_key_exists('ids', $data)) {
        if (!$ids) json_response(['error' => 'No hay alumnos seleccionados.'], 422);
        $where .= ' AND a.id_alumno IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        $params = array_merge($params, $ids);
    }

    $hoy  = date('Y-m-d');
    $hora = date('H:i:s');

    // Registros de hoy abiertos (entrada sin salida) = alumnos que siguen dentro
    $stmt = $pdo->prepare(
        "SELECT r.id AS id_registro, a.id_alumno, a.nombre, a.apellido_paterno, a.apellido_materno,
                a.id_especialidad, a.semestre, a.grupo
           FROM registros r
           JOIN alumnos a ON a.id_alumno = r.id_alumno
          WHERE r.fecha = ? AND r.hora_salida IS NULL AND {$where}"
    );
    $stmt->execute(array_merge([$hoy], $params));
    $dentro = $stmt->fetchAll();

    if (!$dentro) {
        json_response(['error' => 'Ningún alumno de la selección sigue dentro de la escuela.'], 404);
    }

    // Tutores académicos de los grupos (antes de la transacción: puede crear tablas/columnas)
    $mapa_ta = mapa_tutores_academicos();
    if ($mapa_ta) asegurar_sms_destinatario();
    $por_grupo = [];   // clave_grupo => alumnos que salieron

    $registrados = 0; $sin_tutor = 0; $sms_ids = [];
    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare(
            "UPDATE registros SET hora_salida = ?, tipo_evento = 'salida'
              WHERE id = ? AND hora_salida IS NULL"
        );
        foreach ($dentro as $al) {
            $upd->execute([$hora, $al['id_registro']]);
            if ($upd->rowCount() !== 1) continue;   // otro lector ya le dio salida
            $registrados++;

            $mensaje = construir_mensaje($al, 'salida', substr($hora, 0, 5)) . ' Motivo: ' . $motivo;
            $sms_id  = sms_encolar((int)$al['id_alumno'], (int)$al['id_registro'], 'salida', $mensaje);
            if ($sms_id) $sms_ids[] = $sms_id; else $sin_tutor++;

            $clave = clave_grupo($al['id_especialidad'], $al['semestre'], (string)$al['grupo']);
            $por_grupo[$clave] = ($por_grupo[$clave] ?? 0) + 1;
        }

        // Un SMS por tutor académico (si tiene varios grupos en la salida, van en el mismo mensaje)
        $por_tutor = [];
        foreach ($por_grupo as $clave => $n) {
            $ta = $mapa_ta[$clave] ?? null;
            if (!$ta || empty($ta['telefono'])) continue;
            [, $sem, $g] = explode('|', $clave);
            $por_tutor[$ta['id']]['ta'] = $ta;
            $por_tutor[$ta['id']]['grupos'][] = $sem . $g . " ({$n} alumno" . ($n === 1 ? '' : 's') . ')';
        }
        $tutores_avisados = []; $sms_tutores_ids = [];
        foreach ($por_tutor as $info) {
            $grupos = $info['grupos'];
            $lista  = count($grupos) > 1
                ? implode(', ', array_slice($grupos, 0, -1)) . ' y ' . end($grupos)
                : $grupos[0];
            $mensaje = 'CBTIS 187: Aviso de salida masiva. ' . (count($grupos) > 1 ? 'Sus grupos ' : 'Su grupo ')
                     . $lista . (count($grupos) > 1 ? ' salieron' : ' salió')
                     . ' de la escuela el ' . date('d/m/Y') . ' a las ' . substr($hora, 0, 5) . '. Motivo: ' . $motivo;
            $id_sms = sms_encolar_directo((string)$info['ta']['telefono'], $mensaje,
                                          'Tutor académico: ' . $info['ta']['nombre']);
            if ($id_sms) { $sms_tutores_ids[] = $id_sms; $tutores_avisados[] = $info['ta']['nombre']; }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }

    json_response([
        'ok'          => true,
        'registrados' => $registrados,
        'sin_tutor'   => $sin_tutor,
        'sms_ids'     => $sms_ids,
        'sms_tutores_ids'  => $sms_tutores_ids,    // avisos a tutores académicos (se mandan después de los de papás)
        'tutores_avisados' => $tutores_avisados,
        'hora'        => substr($hora, 0, 5),
    ]);
}

// ============================================================
// TUTORES
// ============================================================

/** Especialidades tal como están en la tabla `especialidades` (la usa el formulario de alumnos). */
function especialidades_list(): void {
    $stmt = db()->query("SELECT id_especialidad, nombre, clave FROM especialidades ORDER BY nombre");
    json_response($stmt->fetchAll());
}

/**
 * Tutores con los alumnos que tienen a su cargo.
 * Filtros opcionales (página Tutores): id_especialidad, grupo, turno → solo salen los tutores
 * que tienen al menos un alumno activo de ese grupo / especialidad / turno.
 * Sin filtros devuelve TODOS (el formulario de alumnos usa esta misma lista).
 */
function tutores_list(): void {
    $cond = []; $params = [];
    $esp = (int)($_GET['id_especialidad'] ?? 0);
    if ($esp > 0) { $cond[] = 'a.id_especialidad = ?'; $params[] = $esp; }
    $grupo = normalizar_texto((string)($_GET['grupo'] ?? ''));
    if ($grupo !== '' && preg_match('/^[A-Z0-9Ñ]{1,6}$/u', $grupo)) {
        // El grupo puede estar guardado como "AV" (lo normal) o como "5AV"
        $cond[] = '(UPPER(a.grupo) = ? OR UPPER(a.grupo) = CONCAT(a.semestre, ?))';
        $params[] = $grupo; $params[] = $grupo;
    }
    $turno = (string)($_GET['turno'] ?? '');
    if (in_array($turno, ['Matutino', 'Vespertino'], true)) { $cond[] = 'a.turno = ?'; $params[] = $turno; }
    $filtrado = (bool)$cond;

    // Con filtros: JOIN (solo tutores con alumnos que cumplen). Sin filtros: LEFT JOIN (todos).
    $stmt = db()->prepare(
        "SELECT t.*,
                GROUP_CONCAT(DISTINCT CONCAT(
                    CASE WHEN a.grupo LIKE CONCAT(a.semestre, '%') THEN a.grupo ELSE CONCAT(a.semestre, a.grupo) END,
                    ' ', TRIM(e.nombre), ' · ', a.turno, ' — ', a.nombre, ' ', a.apellido_paterno)
                    ORDER BY a.semestre, a.grupo, a.apellido_paterno SEPARATOR '||') AS alumnos_txt
           FROM tutores t
           " . ($filtrado ? 'JOIN' : 'LEFT JOIN') . " alumnos a
                ON a.id_tutor = t.id_tutor AND a.activo = 1" . ($filtrado ? ' AND ' . implode(' AND ', $cond) : '') . "
           LEFT JOIN especialidades e ON e.id_especialidad = a.id_especialidad
          GROUP BY t.id_tutor
          ORDER BY t.apellido_paterno, t.apellido_materno, t.nombre"
    );
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['alumnos'] = $r['alumnos_txt'] ? explode('||', $r['alumnos_txt']) : [];
        unset($r['alumnos_txt']);
    }
    unset($r);
    json_response($rows);
}

function tutor_save(): void {
    $pdo  = db();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($data['id_tutor'] ?? 0);

    // Nombres siempre en MAYÚSCULAS (también si llegan de otro lado), con un solo espacio entre palabras
    $may    = fn($v) => mb_strtoupper(preg_replace('/\s+/u', ' ', trim((string)$v)), 'UTF-8');
    $nombre = $may($data['nombre'] ?? '');
    $ap     = $may($data['apellido_paterno'] ?? '');
    $am     = $may($data['apellido_materno'] ?? '');
    $tel    = preg_replace('/[\s().-]+/', '', trim((string)($data['telefono'] ?? '')));
    $email  = mb_strtolower(trim((string)($data['email'] ?? '')));
    $paren  = (string)($data['parentesco'] ?? 'Tutor');

    if ($nombre === '' || $ap === '')   json_response(['error' => 'Nombre y apellido paterno son obligatorios.'], 422);
    // 10 dígitos (lada + número) o con código de país: lo que el gateway SMS puede usar
    if (!preg_match('/^\+?\d{10,15}$/', $tel)) json_response(['error' => 'Escribe un teléfono válido de 10 dígitos (con lada).'], 422);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Escribe un correo válido.'], 422);
    if (!in_array($paren, ['Padre', 'Madre', 'Tutor', 'Otro'], true)) $paren = 'Tutor';

    $vals = [$nombre, $ap, $am !== '' ? $am : null, $tel, $email !== '' ? $email : null, $paren];
    if ($id > 0) {
        $stmt = $pdo->prepare(
            "UPDATE tutores SET nombre=?, apellido_paterno=?, apellido_materno=?,
             telefono=?, email=?, parentesco=? WHERE id_tutor=?"
        );
        $stmt->execute([...$vals, $id]);
        json_response(['ok' => true, 'id' => $id]);
    }
    $stmt = $pdo->prepare(
        "INSERT INTO tutores (nombre, apellido_paterno, apellido_materno, telefono, email, parentesco)
         VALUES (?,?,?,?,?,?)"
    );
    $stmt->execute($vals);
    json_response(['ok' => true, 'id' => $pdo->lastInsertId()]);
}

/**
 * Borra un tutor. No se permite si todavía tiene alumnos activos: se quedarían sin aviso por SMS.
 * Los alumnos dados de baja que lo tenían quedan sin tutor (la llave foránea lo pone en NULL).
 */
function tutor_delete(): void {
    $pdo  = db();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($data['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'Falta el tutor.'], 422);

    $q = $pdo->prepare("SELECT CONCAT(nombre, ' ', apellido_paterno) FROM alumnos WHERE id_tutor = ? AND activo = 1 ORDER BY apellido_paterno LIMIT 6");
    $q->execute([$id]);
    $activos = $q->fetchAll(PDO::FETCH_COLUMN);
    if ($activos) {
        $lista = implode(', ', array_slice($activos, 0, 5)) . (count($activos) > 5 ? '…' : '');
        json_response(['error' => "No se puede borrar: es el tutor de alumnos activos ($lista). Primero asígnales otro tutor en Alumnos."], 409);
    }
    $del = $pdo->prepare("DELETE FROM tutores WHERE id_tutor = ?");
    $del->execute([$id]);
    if ($del->rowCount() === 0) json_response(['error' => 'Ese tutor ya no existe.'], 404);
    json_response(['ok' => true, 'msg' => 'Tutor eliminado']);
}

/** Texto de un SMS escrito a mano: obligatorio y de máximo 459 caracteres (3 partes de SMS). */
function mensaje_sms_valido(array $data): string {
    $msg = trim((string)($data['mensaje'] ?? ''));
    if ($msg === '') json_response(['error' => 'Escribe el mensaje.'], 422);
    if (mb_strlen($msg) > 459) json_response(['error' => 'El mensaje es demasiado largo (máx. 459 caracteres).'], 422);
    return $msg;
}

/** SMS escrito a mano a un tutor / padre de familia. */
function tutor_sms(): void {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $msg  = mensaje_sms_valido($data);
    $q = db()->prepare("SELECT nombre, apellido_paterno, telefono FROM tutores WHERE id_tutor = ?");
    $q->execute([(int)($data['id'] ?? 0)]);
    $t = $q->fetch();
    if (!$t) json_response(['error' => 'Ese tutor ya no existe.'], 404);
    json_response(enviar_sms_directo((string)$t['telefono'], $msg, "Tutor: {$t['nombre']} {$t['apellido_paterno']}"));
}

/** SMS escrito a mano a un tutor académico (maestro). */
function tutor_academico_sms(): void {
    asegurar_tablas_tutores_academicos();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $msg  = mensaje_sms_valido($data);
    $q = db()->prepare("SELECT nombre, apellido_paterno, telefono FROM tutores_academicos WHERE id_tutor_academico = ?");
    $q->execute([(int)($data['id'] ?? 0)]);
    $t = $q->fetch();
    if (!$t) json_response(['error' => 'Ese tutor académico ya no existe.'], 404);
    if (trim((string)$t['telefono']) === '') json_response(['error' => 'Este tutor académico no tiene teléfono. Agrégalo con el botón de editar.'], 422);
    json_response(enviar_sms_directo((string)$t['telefono'], $msg, "Tutor académico: {$t['nombre']} {$t['apellido_paterno']}"));
}

// ============================================================
// SMS MANUAL
// ============================================================

function sms_enviar_manual(): void {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($data['id_alumno'] ?? 0);
    $tipo = $data['tipo'] ?? 'alerta';
    $msg  = trim($data['mensaje'] ?? '');

    if (!$id || !$msg) json_response(['error' => 'Faltan datos'], 422);
    if (!in_array($tipo, SMS_TIPOS_VALIDOS, true)) json_response(['error' => 'Tipo de mensaje no válido.'], 422);
    if (mb_strlen($msg) > 459) json_response(['error' => 'El mensaje es demasiado largo (máx. 459 caracteres).'], 422);

    $resultado = enviar_sms($id, null, $tipo, $msg);
    json_response($resultado);
}

function sms_logs_list(): void {
    $pdo  = db();
    asegurar_sms_destinatario();
    // Los mensajes a tutores y tutores académicos no tienen alumno: se muestra a quién se mandaron
    $stmt = $pdo->prepare(
        "SELECT sl.*, COALESCE(CONCAT(a.nombre,' ',a.apellido_paterno), sl.destinatario, '—') AS alumno_nombre
           FROM sms_logs sl
           LEFT JOIN alumnos a ON a.id_alumno = sl.id_alumno
          ORDER BY sl.enviado_en DESC
          LIMIT 100"
    );
    $stmt->execute();
    json_response($stmt->fetchAll());
}

/**
 * Devuelve el estado actual del gateway Raspberry Pi: si está en
 * línea, si el módem detecta señal celular y si la SIM responde.
 * El panel usa esto para mostrar un indicador visual de estado.
 */
function gateway_status(): void {
    json_response(verificar_gateway_raspberry());
}

// ============================================================
// DASHBOARD
// ============================================================

function dashboard_stats(): void {
    $pdo  = db();
    $hoy  = date('Y-m-d');

    $stats = [];
    $stats['total_alumnos'] = (int)$pdo->query("SELECT COUNT(*) FROM alumnos WHERE activo=1")->fetchColumn();

    // Cada fila de `registros` es UNA visita (entrada y, si ya salió, su salida).
    // Antes "entradas_hoy" contaba tipo_evento='entrada', pero al registrar la salida esa misma fila
    // cambia a 'salida': las entradas de quienes ya se fueron desaparecían del conteo.
    $q = $pdo->prepare("SELECT COUNT(*) AS total, COUNT(hora_entrada) AS entradas, COUNT(hora_salida) AS salidas
                          FROM registros WHERE fecha = ?");
    $q->execute([$hoy]);
    $r = $q->fetch();
    $stats['registros_hoy'] = (int)$r['total'];
    $stats['entradas_hoy']  = (int)$r['entradas'];
    $stats['salidas_hoy']   = (int)$r['salidas'];

    // Enviados = aceptados por la red (incluye los que ya tienen reporte de entrega)
    $q2 = $pdo->prepare("SELECT COUNT(*) FROM sms_logs WHERE DATE(enviado_en)=? AND estado IN ('enviado','entregado','no_entregado')");
    $q2->execute([$hoy]);
    $stats['sms_enviados_hoy'] = (int)$q2->fetchColumn();

    // Últimos 7 días (mini gráfica): una sola consulta
    $desde = date('Y-m-d', strtotime('-6 days'));
    $q3 = $pdo->prepare("SELECT fecha, COUNT(*) FROM registros WHERE fecha BETWEEN ? AND ? GROUP BY fecha");
    $q3->execute([$desde, $hoy]);
    $por_dia = $q3->fetchAll(PDO::FETCH_KEY_PAIR);
    $semana = [];
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $semana[] = ['fecha' => $d, 'total' => (int)($por_dia[$d] ?? 0)];
    }
    $stats['semana'] = $semana;

    // Alumnos dentro de la escuela AHORA (tabla alumnos cruzada con registros de hoy).
    // Misma regla que "Asistencia por grupo": la última lectura de hoy sin hora de salida = sigue dentro.
    // Los alumnos sin registro hoy cuentan como "no están dentro".
    // Se parte del catálogo `grupos` para que aparezcan todos (aunque no tengan alumnos, p. ej. AM),
    // más cualquier grupo que tenga alumnos y no esté en el catálogo.
    $q4 = $pdo->prepare(
        "SELECT gs.grupo,
                COUNT(a.id_alumno) AS total,
                SUM(CASE WHEN r.id IS NOT NULL AND r.hora_salida IS NULL THEN 1 ELSE 0 END) AS dentro
           FROM (SELECT grupo FROM grupos UNION SELECT grupo FROM alumnos WHERE activo = 1) gs
           LEFT JOIN alumnos a ON a.grupo = gs.grupo AND a.activo = 1
           LEFT JOIN (SELECT id_alumno, MAX(id) AS ultimo FROM registros WHERE fecha = ? GROUP BY id_alumno) u
                  ON u.id_alumno = a.id_alumno
           LEFT JOIN registros r ON r.id = u.ultimo
          GROUP BY gs.grupo
          ORDER BY gs.grupo"
    );
    $q4->execute([$hoy]);
    $grupos = []; $suma_total = 0; $suma_dentro = 0;
    foreach ($q4->fetchAll() as $g) {
        $t = (int)$g['total']; $d = (int)($g['dentro'] ?? 0);
        $suma_total += $t; $suma_dentro += $d;
        $grupos[] = ['grupo' => $g['grupo'], 'total' => $t, 'dentro' => $d,
                     'porcentaje' => $t > 0 ? round($d * 100 / $t, 1) : 0];
    }
    $stats['dentro'] = [
        'total'      => $suma_total,
        'dentro'     => $suma_dentro,
        'porcentaje' => $suma_total > 0 ? round($suma_dentro * 100 / $suma_total, 1) : 0,
        'grupos'     => $grupos,
    ];

    json_response($stats);
}

// ============================================================
// SEMESTRES  (Gestión → "Gestión de semestres")
// Catálogo que alimenta TODAS las listas de "Semestre": formulario
// y búsqueda de alumnos, asistencia por grupo, salida masiva y
// tutores académicos. La tabla se crea sola (del 1 al 6) la primera
// vez que se usa. También permite pasar a los alumnos al siguiente
// semestre al cambiar de periodo.
// ============================================================

function nombre_semestre_defecto(int $n): string {
    $ord = [1 => 'Primer', 2 => 'Segundo', 3 => 'Tercer', 4 => 'Cuarto', 5 => 'Quinto', 6 => 'Sexto',
            7 => 'Séptimo', 8 => 'Octavo', 9 => 'Noveno', 10 => 'Décimo', 11 => 'Undécimo', 12 => 'Duodécimo'];
    return ($ord[$n] ?? "{$n}º") . ' semestre';
}

function asegurar_tabla_semestres(): void {
    static $hecho = false;
    if ($hecho) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS semestres (
        numero    TINYINT UNSIGNED NOT NULL PRIMARY KEY,
        nombre    VARCHAR(40) NOT NULL,
        activo    TINYINT(1)  NOT NULL DEFAULT 1,
        creado_en TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Primera vez: del 1 al 6, más cualquier semestre que ya tengan alumnos guardados
    if (!(int)$pdo->query("SELECT COUNT(*) FROM semestres")->fetchColumn()) {
        $nums = range(1, 6);
        foreach ($pdo->query("SELECT DISTINCT semestre FROM alumnos")->fetchAll(PDO::FETCH_COLUMN) as $s) {
            if ((int)$s >= 1 && (int)$s <= SEMESTRE_MAX) $nums[] = (int)$s;
        }
        $ins = $pdo->prepare("INSERT IGNORE INTO semestres (numero, nombre) VALUES (?, ?)");
        foreach (array_unique($nums) as $n) $ins->execute([$n, nombre_semestre_defecto($n)]);
    }
    $hecho = true;
}

/** ¿Está el semestre dado de alta en el catálogo? */
function semestre_existe(int $n): bool {
    if ($n < 1 || $n > SEMESTRE_MAX) return false;
    try {
        asegurar_tabla_semestres();
        $q = db()->prepare("SELECT COUNT(*) FROM semestres WHERE numero = ?");
        $q->execute([$n]);
        return (bool)$q->fetchColumn();
    } catch (PDOException $e) {
        return $n <= 6;   // si la tabla no se pudo crear, se usa el rango de siempre
    }
}

/** Catálogo con cuántos alumnos activos hay en cada semestre. Lo usan todas las listas de semestre. */
/** Subconsulta con los id de la especialidad Componente básico (clave CB o ese nombre, con o sin acento). */
function sql_ids_componente_basico(): string {
    return "SELECT id_especialidad FROM especialidades
             WHERE UPPER(TRIM(clave)) = 'CB' OR LOWER(nombre) LIKE '%componente b%sico%'";
}

function semestres_list(): void {
    asegurar_tabla_semestres();
    $pdo    = db();
    $rows   = $pdo->query("SELECT numero, nombre, activo FROM semestres ORDER BY numero")->fetchAll();
    $cuenta = $pdo->query("SELECT semestre, COUNT(*) FROM alumnos WHERE activo = 1 GROUP BY semestre")
                  ->fetchAll(PDO::FETCH_KEY_PAIR);
    // Alumnos de Componente básico por semestre: no avanzan en el cambio de periodo
    $cuenta_cb = $pdo->query("SELECT semestre, COUNT(*) FROM alumnos
                               WHERE activo = 1 AND id_especialidad IN (" . sql_ids_componente_basico() . ")
                               GROUP BY semestre")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($rows as &$r) {
        $r['numero']  = (int)$r['numero'];
        $r['activo']  = (int)$r['activo'];
        $r['alumnos'] = (int)($cuenta[$r['numero']] ?? 0);
        $r['cb']      = (int)($cuenta_cb[$r['numero']] ?? 0);
        unset($cuenta[$r['numero']]);
    }
    unset($r);

    // Alumnos guardados con un semestre que no está en el catálogo (para avisar en la pantalla)
    $sin_catalogo = [];
    foreach ($cuenta as $s => $n) $sin_catalogo[] = ['semestre' => (int)$s, 'alumnos' => (int)$n];

    json_response(['semestres' => $rows, 'sin_catalogo' => $sin_catalogo]);
}

/** Agrega (nuevo = true) o edita el nombre / estado de un semestre. */
function semestre_save(): void {
    asegurar_tabla_semestres();
    $pdo    = db();
    $d      = json_decode(file_get_contents('php://input'), true) ?? [];
    $numero = (int)($d['numero'] ?? 0);
    $nuevo  = !empty($d['nuevo']);
    $nombre = trim(preg_replace('/\s+/u', ' ', (string)($d['nombre'] ?? '')));
    $activo = !empty($d['activo']) ? 1 : 0;

    if ($numero < 1 || $numero > SEMESTRE_MAX) {
        json_response(['error' => 'El número de semestre debe ser del 1 al ' . SEMESTRE_MAX . '.'], 422);
    }
    if ($nombre === '') $nombre = nombre_semestre_defecto($numero);
    if (mb_strlen($nombre) > 40) json_response(['error' => 'El nombre es demasiado largo (máx. 40 caracteres).'], 422);

    $q = $pdo->prepare("SELECT COUNT(*) FROM semestres WHERE numero = ?");
    $q->execute([$numero]);
    $existe = (bool)$q->fetchColumn();

    if ($nuevo) {
        if ($existe) json_response(['error' => "El semestre {$numero} ya existe."], 409);
        $pdo->prepare("INSERT INTO semestres (numero, nombre, activo) VALUES (?, ?, ?)")
            ->execute([$numero, $nombre, $activo]);
        json_response(['ok' => true, 'msg' => 'Semestre agregado']);
    }

    if (!$existe) json_response(['error' => 'Semestre no encontrado.'], 404);
    $pdo->prepare("UPDATE semestres SET nombre = ?, activo = ? WHERE numero = ?")
        ->execute([$nombre, $activo, $numero]);
    json_response(['ok' => true, 'msg' => 'Semestre actualizado']);
}

/** Quita un semestre del catálogo, solo si ningún alumno activo ni tutor académico lo usa. */
function semestre_delete(): void {
    asegurar_tabla_semestres();
    $pdo    = db();
    $numero = (int)(json_decode(file_get_contents('php://input'), true)['numero'] ?? 0);
    if ($numero <= 0) json_response(['error' => 'Falta el semestre.'], 422);

    $q = $pdo->prepare("SELECT COUNT(*) FROM alumnos WHERE activo = 1 AND semestre = ?");
    $q->execute([$numero]);
    if ($n = (int)$q->fetchColumn()) {
        json_response(['error' => "No se puede eliminar: {$n} alumno(s) están en el semestre {$numero}. Cámbialos de semestre o desactívalo."], 409);
    }
    try {
        $g = $pdo->prepare("SELECT COUNT(*) FROM grupos_tutor_academico WHERE semestre = ?");
        $g->execute([$numero]);
        if ($n = (int)$g->fetchColumn()) {
            json_response(['error' => "No se puede eliminar: hay {$n} grupo(s) de tutores académicos en el semestre {$numero}."], 409);
        }
    } catch (PDOException $e) { /* la tabla de tutores académicos aún no existe */ }

    $del = $pdo->prepare("DELETE FROM semestres WHERE numero = ?");
    $del->execute([$numero]);
    if (!$del->rowCount()) json_response(['error' => 'Semestre no encontrado.'], 404);
    json_response(['ok' => true, 'msg' => 'Semestre eliminado']);
}

/**
 * Cambio de periodo: pasa a los alumnos activos al SIGUIENTE semestre activo del catálogo.
 *   POST { desde: 0 | n, egresar: bool }
 *   desde = 0  → todos los semestres (se procesan de mayor a menor para no subir a nadie dos veces)
 *   desde = n  → solo los alumnos de ese semestre
 *   egresar    → los del último semestre se dan de baja (baja lógica, como "Eliminar" en Alumnos);
 *                si es false se quedan donde están.
 */
function semestres_avanzar(): void {
    asegurar_tabla_semestres();
    $pdo     = db();
    $d       = json_decode(file_get_contents('php://input'), true) ?? [];
    $desde   = (int)($d['desde'] ?? 0);
    $egresar = !empty($d['egresar']);

    $nums = array_map('intval', $pdo->query("SELECT numero FROM semestres WHERE activo = 1 ORDER BY numero")
                                    ->fetchAll(PDO::FETCH_COLUMN));
    if (count($nums) < 1) json_response(['error' => 'No hay semestres activos en el catálogo.'], 422);
    if ($desde > 0 && !in_array($desde, $nums, true)) {
        json_response(['error' => "El semestre {$desde} no está activo en el catálogo."], 422);
    }

    $ultimo  = end($nums);
    if ($desde > 0 && $desde === $ultimo && !$egresar) {
        json_response(['error' => "El {$desde}º es el último semestre activo: no hay a cuál pasarlos. Marca \"dar de baja a los egresados\" o agrega otro semestre."], 422);
    }
    $origen  = $desde > 0 ? [$desde] : array_reverse($nums);   // de mayor a menor
    $res     = ['movidos' => 0, 'egresados' => 0, 'sin_mover' => 0, 'cb_se_quedan' => 0, 'detalle' => []];

    // Componente básico solo existe en primer semestre: esos alumnos NO avanzan
    // (se quedan en su semestre hasta que se les asigne una especialidad).
    $ids_cb = sql_ids_componente_basico();
    $mover = $pdo->prepare("UPDATE alumnos SET semestre = ? WHERE activo = 1 AND semestre = ?
                             AND (id_especialidad IS NULL OR id_especialidad NOT IN ({$ids_cb}))");
    $cnt_cb = $pdo->prepare("SELECT COUNT(*) FROM alumnos WHERE activo = 1 AND semestre = ?
                              AND id_especialidad IN ({$ids_cb})");
    $baja  = $pdo->prepare("UPDATE alumnos SET activo = 0 WHERE activo = 1 AND semestre = ?");
    $cnt   = $pdo->prepare("SELECT COUNT(*) FROM alumnos WHERE activo = 1 AND semestre = ?");

    $pdo->beginTransaction();
    try {
        foreach ($origen as $s) {
            if ($s === $ultimo) {
                if ($egresar) {
                    $baja->execute([$s]);
                    $res['egresados'] += $baja->rowCount();
                    if ($baja->rowCount()) $res['detalle'][] = "{$s}º → egresados: " . $baja->rowCount();
                } else {
                    $cnt->execute([$s]);
                    $res['sin_mover'] += (int)$cnt->fetchColumn();
                }
                continue;
            }
            // Siguiente semestre activo del catálogo (ej. 3 → 4; si el 4 está desactivado, 3 → 5)
            $sig = null;
            foreach ($nums as $n) if ($n > $s) { $sig = $n; break; }
            $mover->execute([$sig, $s]);
            $res['movidos'] += $mover->rowCount();
            if ($mover->rowCount()) $res['detalle'][] = "{$s}º → {$sig}º: " . $mover->rowCount();
            $cnt_cb->execute([$s]);
            if ($quedan = (int)$cnt_cb->fetchColumn()) {
                $res['cb_se_quedan'] += $quedan;
                $res['detalle'][] = "{$s}º: {$quedan} de Componente básico se quedan";
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    json_response(['ok' => true] + $res);
}

// ============================================================
// TUTORES ACADÉMICOS  (Gestión → "Tutores Académicos")
// Cada grupo (especialidad + semestre + grupo, ej. 6AV Programación)
// tiene UN tutor académico; un tutor puede cuidar varios grupos.
// Las tablas se crean solas la primera vez que se abre el módulo.
// ============================================================

function asegurar_tablas_tutores_academicos(): void {
    static $hecho = false;
    if ($hecho) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS tutores_academicos (
        id_tutor_academico INT AUTO_INCREMENT PRIMARY KEY,
        nombre             VARCHAR(80)  NOT NULL,
        apellido_paterno   VARCHAR(80)  NOT NULL,
        apellido_materno   VARCHAR(80)  NOT NULL DEFAULT '',
        telefono           VARCHAR(20)  NULL,
        email              VARCHAR(120) NULL,
        activo             TINYINT(1)   NOT NULL DEFAULT 1,
        creado_en          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // La columna id_especialidad debe ser del MISMO tipo que la de la tabla especialidades
    $tipo = $pdo->query(
        "SELECT COLUMN_TYPE FROM information_schema.COLUMNS
          WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'especialidades' AND COLUMN_NAME = 'id_especialidad'"
    )->fetchColumn() ?: 'INT';
    $base = "CREATE TABLE IF NOT EXISTS grupos_tutor_academico (
        id                 INT AUTO_INCREMENT PRIMARY KEY,
        id_tutor_academico INT NOT NULL,
        id_especialidad    {$tipo} NOT NULL,
        semestre           TINYINT NOT NULL,
        grupo              VARCHAR(6) NOT NULL,
        UNIQUE KEY uq_grupo_tutor (id_especialidad, semestre, grupo),
        KEY idx_gta_tutor (id_tutor_academico),
        CONSTRAINT fk_gta_tutor FOREIGN KEY (id_tutor_academico)
            REFERENCES tutores_academicos(id_tutor_academico) ON DELETE CASCADE";
    try {
        $pdo->exec($base . ", CONSTRAINT fk_gta_esp FOREIGN KEY (id_especialidad)
            REFERENCES especialidades(id_especialidad) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        // Si la tabla de especialidades no admite llaves foráneas, se crea sin esa relación
        $pdo->exec($base . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }
    $hecho = true;
}

/** Clave única de un grupo: "idEspecialidad|semestre|GRUPO". El grupo puede venir como "AV" o "6AV". */
function clave_grupo($id_esp, $sem, string $grupo): string {
    $g = normalizar_texto($grupo);
    $s = (string)(int)$sem;
    if ($s !== '0' && strlen($g) > strlen($s) && str_starts_with($g, $s)) $g = substr($g, strlen($s));
    return (int)$id_esp . '|' . (int)$sem . '|' . $g;
}

function nombre_completo_ta(array $r): string {
    return trim(($r['nombre'] ?? '') . ' ' . ($r['apellido_paterno'] ?? '') . ' ' . ($r['apellido_materno'] ?? ''));
}

/**
 * Mapa clave_grupo → tutor académico. Si las tablas aún no existen devuelve [] (nada se rompe).
 * $solo_activos = true  → solo tutores activos (lo que ven alumnos y asistencia).
 */
function mapa_tutores_academicos(bool $solo_activos = true): array {
    try {
        $rows = db()->query(
            "SELECT g.id_especialidad, g.semestre, g.grupo,
                    t.id_tutor_academico, t.nombre, t.apellido_paterno, t.apellido_materno,
                    t.telefono, t.email, t.activo
               FROM grupos_tutor_academico g
               JOIN tutores_academicos t ON t.id_tutor_academico = g.id_tutor_academico"
              . ($solo_activos ? " WHERE t.activo = 1" : "")
        )->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
    $mapa = [];
    foreach ($rows as $r) {
        $mapa[clave_grupo($r['id_especialidad'], $r['semestre'], (string)$r['grupo'])] = [
            'id'       => (int)$r['id_tutor_academico'],
            'nombre'   => nombre_completo_ta($r),
            'telefono' => $r['telefono'],
            'email'    => $r['email'],
        ];
    }
    return $mapa;
}

function tutores_academicos_list(): void {
    if (!puede_acceder('tutores_academicos')) {
        json_response(['error' => 'No tienes permiso para ver los tutores académicos.'], 403);
    }
    asegurar_tablas_tutores_academicos();
    $pdo = db();

    $nomEsp = $pdo->query("SELECT id_especialidad, nombre FROM especialidades")->fetchAll(PDO::FETCH_KEY_PAIR);

    // Alumnos activos por grupo (se unifican "AV" y "6AV")
    $grupos = [];
    $rs = $pdo->query("SELECT id_especialidad, semestre, grupo, COUNT(*) AS total
                         FROM alumnos WHERE activo = 1 GROUP BY id_especialidad, semestre, grupo");
    foreach ($rs->fetchAll() as $r) {
        $k = clave_grupo($r['id_especialidad'], $r['semestre'], (string)$r['grupo']);
        [$ie, $sem, $gr] = explode('|', $k, 3);
        if (!isset($grupos[$k])) {
            $grupos[$k] = ['id_especialidad' => (int)$ie, 'especialidad' => $nomEsp[$ie] ?? '',
                           'semestre' => (int)$sem, 'grupo' => $gr, 'etiqueta' => $sem . $gr . ' ' . ($nomEsp[$ie] ?? ''),
                           'alumnos' => 0];
        }
        $grupos[$k]['alumnos'] += (int)$r['total'];
    }

    // Asignaciones actuales
    $porTutor = [];
    $usados   = [];
    $asig = $pdo->query("SELECT id_tutor_academico, id_especialidad, semestre, grupo
                           FROM grupos_tutor_academico ORDER BY id_especialidad, semestre, grupo")->fetchAll();
    foreach ($asig as $a) {
        $k = clave_grupo($a['id_especialidad'], $a['semestre'], (string)$a['grupo']);
        [$ie, $sem, $gr] = explode('|', $k, 3);
        $usados[$k] = true;
        $porTutor[$a['id_tutor_academico']][] = [
            'id_especialidad' => (int)$ie, 'especialidad' => $nomEsp[$ie] ?? '',
            'semestre' => (int)$sem, 'grupo' => $gr, 'etiqueta' => $sem . $gr . ' ' . ($nomEsp[$ie] ?? ''),
            'alumnos' => $grupos[$k]['alumnos'] ?? 0,
        ];
    }

    $tutores = $pdo->query(
        "SELECT id_tutor_academico, nombre, apellido_paterno, apellido_materno, telefono, email, activo
           FROM tutores_academicos ORDER BY apellido_paterno, apellido_materno, nombre"
    )->fetchAll();
    foreach ($tutores as &$t) {
        $t['id_tutor_academico'] = (int)$t['id_tutor_academico'];
        $t['activo']  = (int)$t['activo'];
        $t['nombre_completo'] = nombre_completo_ta($t);
        $t['grupos']  = $porTutor[$t['id_tutor_academico']] ?? [];
        $t['alumnos'] = array_sum(array_column($t['grupos'], 'alumnos'));
    }
    unset($t);

    // Grupos con alumnos que todavía no tienen tutor
    $sin = [];
    foreach ($grupos as $k => $g) if (!isset($usados[$k])) $sin[] = $g;
    usort($sin, fn($a, $b) => [$a['especialidad'], $a['semestre'], $a['grupo']] <=> [$b['especialidad'], $b['semestre'], $b['grupo']]);

    json_response(['tutores' => $tutores, 'sin_tutor' => $sin]);
}

function tutor_academico_save(): void {
    asegurar_tablas_tutores_academicos();
    $pdo  = db();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($data['id_tutor_academico'] ?? 0);

    $nombre = trim($data['nombre'] ?? '');
    $ap     = trim($data['apellido_paterno'] ?? '');
    $am     = trim($data['apellido_materno'] ?? '');
    $tel    = trim($data['telefono'] ?? '');
    $email  = mb_strtolower(trim($data['email'] ?? ''));
    $activo = !empty($data['activo']) ? 1 : 0;

    if ($nombre === '' || $ap === '')                       json_response(['error' => 'Nombre y apellido paterno son obligatorios.'], 422);
    if ($tel !== '' && !preg_match('/^[0-9+\s()\-]{7,20}$/', $tel)) json_response(['error' => 'Escribe un teléfono válido.'], 422);
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) json_response(['error' => 'Escribe un correo válido.'], 422);

    // Grupos asignados: se validan, se unifican y se quitan los repetidos
    $nomEsp = $pdo->query("SELECT id_especialidad, nombre FROM especialidades")->fetchAll(PDO::FETCH_KEY_PAIR);
    $nuevos = [];
    foreach ((array)($data['grupos'] ?? []) as $g) {
        $ie  = (int)($g['id_especialidad'] ?? 0);
        $sem = (int)($g['semestre'] ?? 0);
        if (!isset($nomEsp[$ie]))       json_response(['error' => 'Especialidad no válida en uno de los grupos.'], 422);
        if (!semestre_existe($sem))     json_response(['error' => "El semestre {$sem} no existe en Gestión de semestres."], 422);
        $k = clave_grupo($ie, $sem, (string)($g['grupo'] ?? ''));
        $gr = explode('|', $k, 3)[2];
        if (!preg_match('/^[A-Z0-9Ñ]{1,6}$/u', $gr)) json_response(['error' => 'Grupo no válido (ej. AV, AM, BM).'], 422);
        if ($e = error_grupo_valido($gr)) json_response(['error' => $e], 422);
        $nuevos[$k] = [$ie, $sem, $gr];
    }

    // Un grupo solo puede tener un tutor
    $ocupados = mapa_tutores_academicos(false);
    foreach ($nuevos as $k => [$ie, $sem, $gr]) {
        if (isset($ocupados[$k]) && $ocupados[$k]['id'] !== $id) {
            json_response(['error' => "El grupo {$sem}{$gr} {$nomEsp[$ie]} ya tiene como tutor a {$ocupados[$k]['nombre']}. Quítaselo primero."], 409);
        }
    }

    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            $ex = $pdo->prepare("SELECT COUNT(*) FROM tutores_academicos WHERE id_tutor_academico = ?");
            $ex->execute([$id]);
            if (!$ex->fetchColumn()) { $pdo->rollBack(); json_response(['error' => 'Tutor académico no encontrado.'], 404); }
            $pdo->prepare("UPDATE tutores_academicos SET nombre=?, apellido_paterno=?, apellido_materno=?, telefono=?, email=?, activo=?
                            WHERE id_tutor_academico=?")
                ->execute([$nombre, $ap, $am, $tel ?: null, $email ?: null, $activo, $id]);
            $pdo->prepare("DELETE FROM grupos_tutor_academico WHERE id_tutor_academico = ?")->execute([$id]);
        } else {
            $pdo->prepare("INSERT INTO tutores_academicos (nombre, apellido_paterno, apellido_materno, telefono, email, activo)
                           VALUES (?,?,?,?,?,?)")
                ->execute([$nombre, $ap, $am, $tel ?: null, $email ?: null, $activo]);
            $id = (int)$pdo->lastInsertId();
        }
        $ins = $pdo->prepare("INSERT INTO grupos_tutor_academico (id_tutor_academico, id_especialidad, semestre, grupo) VALUES (?,?,?,?)");
        foreach ($nuevos as [$ie, $sem, $gr]) $ins->execute([$id, $ie, $sem, $gr]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    json_response(['ok' => true, 'id' => $id, 'msg' => 'Tutor académico guardado']);
}

function tutor_academico_delete(): void {
    asegurar_tablas_tutores_academicos();
    $pdo = db();
    $id  = (int)(json_decode(file_get_contents('php://input'), true)['id'] ?? 0);
    if ($id <= 0) json_response(['error' => 'Falta el tutor académico.'], 422);
    $pdo->prepare("DELETE FROM grupos_tutor_academico WHERE id_tutor_academico = ?")->execute([$id]);
    $pdo->prepare("DELETE FROM tutores_academicos WHERE id_tutor_academico = ?")->execute([$id]);
    json_response(['ok' => true, 'msg' => 'Tutor académico eliminado; sus grupos quedaron sin tutor']);
}

// ============================================================
// USUARIOS DE SISTEMA (solo rol admin)
// ============================================================

/** Crea la columna usuarios_sistema.foto si todavía no existe (migración automática, una sola vez). */
function asegurar_columna_foto_usuarios(): void {
    static $listo = false;
    if ($listo) return;
    $pdo = db();
    if (!$pdo->query("SHOW COLUMNS FROM usuarios_sistema LIKE 'foto'")->fetch()) {
        $pdo->exec("ALTER TABLE usuarios_sistema ADD COLUMN foto varchar(255) DEFAULT NULL AFTER rol");
    }
    $listo = true;
}

function usuarios_list(): void {
    asegurar_columna_foto_usuarios();
    $stmt = db()->query(
        "SELECT id_usuario, nombre, email, rol, activo, foto, ultimo_acceso
           FROM usuarios_sistema
          ORDER BY nombre"
    );
    json_response($stmt->fetchAll());
}

/** Cuántos admins activos hay, sin contar al usuario $excluir_id. */
function admins_activos_restantes(int $excluir_id): int {
    $q = db()->prepare(
        "SELECT COUNT(*) FROM usuarios_sistema
          WHERE rol = 'admin' AND activo = 1 AND id_usuario <> ?"
    );
    $q->execute([$excluir_id]);
    return (int)$q->fetchColumn();
}

function usuario_save(): void {
    $pdo  = db();
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($data['id_usuario'] ?? 0);
    $yo   = (int)(usuario_sesion()['id'] ?? 0);

    $nombre = trim($data['nombre'] ?? '');
    $email  = mb_strtolower(trim($data['email'] ?? ''));
    $rol    = $data['rol'] ?? '';
    $activo = !empty($data['activo']) ? 1 : 0;
    $pass   = (string)($data['password'] ?? '');
    asegurar_columna_foto_usuarios();

    if ($nombre === '')                               json_response(['error' => 'El nombre es obligatorio.'], 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))   json_response(['error' => 'Escribe un correo válido.'], 422);
    if (!in_array($rol, ROLES_VALIDOS, true))         json_response(['error' => 'Rol no válido.'], 422);
    if ($id === 0 && strlen($pass) < 8)               json_response(['error' => 'La contraseña debe tener al menos 8 caracteres.'], 422);
    if ($id > 0 && $pass !== '' && strlen($pass) < 8) json_response(['error' => 'La contraseña debe tener al menos 8 caracteres.'], 422);

    // Correo único
    $dup = $pdo->prepare("SELECT COUNT(*) FROM usuarios_sistema WHERE email = ? AND id_usuario <> ?");
    $dup->execute([$email, $id]);
    if ($dup->fetchColumn() > 0) json_response(['error' => 'Ya existe un usuario con ese correo.'], 409);

    if ($id > 0) {
        $act = $pdo->prepare("SELECT rol, activo FROM usuarios_sistema WHERE id_usuario = ?");
        $act->execute([$id]);
        $actual = $act->fetch();
        if (!$actual) json_response(['error' => 'Usuario no encontrado.'], 404);

        // No puedes quitarte tu propio acceso de admin ni desactivarte
        if ($id === $yo && ($rol !== 'admin' || !$activo)) {
            json_response(['error' => 'No puedes cambiar tu propio rol ni desactivar tu propia cuenta.'], 422);
        }
        // Siempre debe quedar al menos un admin activo
        if ($actual['rol'] === 'admin' && $actual['activo'] && ($rol !== 'admin' || !$activo)
            && admins_activos_restantes($id) === 0) {
            json_response(['error' => 'Debe quedar al menos un administrador activo.'], 422);
        }

        // Foto: SOLO se toca si llega una nueva. Si no llega, la que ya tiene se conserva.
        $foto_nueva = null;
        if (!empty($data['foto_base64'])) {
            $fq = $pdo->prepare("SELECT foto FROM usuarios_sistema WHERE id_usuario = ?");
            $fq->execute([$id]);
            $foto_anterior = $fq->fetchColumn() ?: null;
            try {
                $foto_nueva = guardar_foto_base64($data['foto_base64'], (string)$id, 'usuario');
            } catch (RuntimeException $e) {
                json_response(['error' => $e->getMessage()], 422);
            }
        }

        $sql    = "UPDATE usuarios_sistema SET nombre=?, email=?, rol=?, activo=?";
        $params = [$nombre, $email, $rol, $activo];
        if ($pass !== '')          { $sql .= ", password=?"; $params[] = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 10]); }
        if ($foto_nueva !== null)  { $sql .= ", foto=?";     $params[] = $foto_nueva; }
        $sql .= " WHERE id_usuario=?";
        $params[] = $id;
        $pdo->prepare($sql)->execute($params);

        if ($foto_nueva !== null) borrar_foto_anterior($foto_anterior, $foto_nueva, 'usuario');
        json_response(['ok' => true, 'id' => $id, 'msg' => 'Usuario actualizado', 'foto' => $foto_nueva]);
    }

    $pdo->prepare("INSERT INTO usuarios_sistema (nombre, email, password, rol, activo) VALUES (?,?,?,?,?)")
        ->execute([$nombre, $email, password_hash($pass, PASSWORD_BCRYPT, ['cost' => 10]), $rol, $activo]);
    $nuevo_id = (int)$pdo->lastInsertId();

    // La foto de un usuario nuevo se guarda después de crearlo (el nombre del archivo lleva su id)
    $foto_nueva = null;
    if (!empty($data['foto_base64'])) {
        try {
            $foto_nueva = guardar_foto_base64($data['foto_base64'], (string)$nuevo_id, 'usuario');
            $pdo->prepare("UPDATE usuarios_sistema SET foto=? WHERE id_usuario=?")->execute([$foto_nueva, $nuevo_id]);
        } catch (RuntimeException $e) {
            json_response(['ok' => true, 'id' => $nuevo_id, 'msg' => 'Usuario creado, pero la foto no se guardó: ' . $e->getMessage()]);
        }
    }
    json_response(['ok' => true, 'id' => $nuevo_id, 'msg' => 'Usuario creado', 'foto' => $foto_nueva]);
}

function usuario_delete(): void {
    $pdo = db();
    $id  = (int)(json_decode(file_get_contents('php://input'), true)['id'] ?? 0);
    $yo  = (int)(usuario_sesion()['id'] ?? 0);

    if ($id <= 0)    json_response(['error' => 'Falta el usuario.'], 422);
    if ($id === $yo) json_response(['error' => 'No puedes eliminar tu propia cuenta.'], 422);

    asegurar_columna_foto_usuarios();
    $q = $pdo->prepare("SELECT rol, activo, foto FROM usuarios_sistema WHERE id_usuario = ?");
    $q->execute([$id]);
    $u = $q->fetch();
    if (!$u) json_response(['error' => 'Usuario no encontrado.'], 404);

    if ($u['rol'] === 'admin' && $u['activo'] && admins_activos_restantes($id) === 0) {
        json_response(['error' => 'Debe quedar al menos un administrador activo.'], 422);
    }

    try {
        $pdo->prepare("DELETE FROM usuarios_sistema WHERE id_usuario = ?")->execute([$id]);
        borrar_foto_anterior($u['foto'] ?? null, '', 'usuario');
        json_response(['ok' => true, 'msg' => 'Usuario eliminado']);
    } catch (PDOException $e) {
        // Tiene datos relacionados (llave foránea): se desactiva en lugar de borrarlo
        if ($e->getCode() === '23000') {
            $pdo->prepare("UPDATE usuarios_sistema SET activo = 0 WHERE id_usuario = ?")->execute([$id]);
            json_response(['ok' => true, 'desactivado' => true,
                           'msg' => 'El usuario tiene datos asociados, se desactivó en lugar de eliminarse.']);
        }
        throw $e;
    }
}

// ============================================================
// AJUSTES (idioma, tema, zona horaria, formatos de fecha y hora)
// ============================================================

function ajustes_get(): void {
    $id = (int)(usuario_sesion()['id'] ?? 0);
    json_response([
        'ajustes'     => ajustes_usuario($id),
        'zonas'       => ZONAS_HORARIAS,
        'puede_zona'  => puede_editar('ajustes'),
        'ahora'       => date('c'),   // hora actual del servidor con su zona
    ]);
}

function ajustes_save(): void {
    $id   = (int)(usuario_sesion()['id'] ?? 0);
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    try {
        $a = ajustes_guardar($id, $data, puede_editar('ajustes'));
    } catch (InvalidArgumentException $e) {
        json_response(['error' => $e->getMessage()], 422);
    } catch (RuntimeException $e) {
        json_response(['error' => $e->getMessage()], 403);
    }
    json_response(['ok' => true, 'ajustes' => $a]);
}

// ============================================================
// Helpers
// ============================================================

/**
 * Guarda la foto (data URL en base64) en /imagenes y devuelve su ruta.
 * - Verifica que sea una imagen real (JPG, PNG, WEBP o GIF), sin fiarse de lo que diga el navegador.
 * - Usa un nombre NUEVO en cada cambio: así el navegador no muestra la foto vieja guardada en caché.
 * - Si algo falla lanza RuntimeException con un mensaje para el usuario (antes fallaba en silencio).
 */
function guardar_foto_base64(string $base64, string $numero_control, string $prefijo = 'alumno'): string {
    if (!preg_match('/^data:image\/[\w.+-]+;base64,/', $base64)) {
        throw new RuntimeException('La foto no tiene un formato válido.');
    }
    $bin = base64_decode(preg_replace('/^data:image\/[\w.+-]+;base64,/', '', $base64), true);
    if ($bin === false || $bin === '') {
        throw new RuntimeException('No se pudo leer la foto. Intenta con otra imagen.');
    }
    if (strlen($bin) > MAX_FILE_SIZE) {
        throw new RuntimeException('La foto pesa más de ' . round(MAX_FILE_SIZE / 1048576) . ' MB. Elige una más pequeña.');
    }
    $info = @getimagesizefromstring($bin);
    $ext  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp', IMAGETYPE_GIF => 'gif'][$info[2] ?? 0] ?? null;
    if (!$ext) {
        throw new RuntimeException('El archivo no es una imagen válida (usa JPG, PNG o WEBP).');
    }

    if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0755, true)) {
        throw new RuntimeException('No se pudo crear la carpeta de imágenes en el servidor.');
    }
    $nombre = $prefijo . '_' . preg_replace('/[^a-z0-9]/i', '_', $numero_control) . '_' . time() . '.' . $ext;
    if (@file_put_contents(UPLOAD_DIR . $nombre, $bin) === false) {
        throw new RuntimeException('No se pudo guardar la foto: la carpeta imagenes/ no tiene permiso de escritura.');
    }
    return UPLOAD_URL . $nombre;
}

/** Borra el archivo de la foto anterior (solo los que el sistema creó: imagenes/alumno_* o imagenes/usuario_*). */
function borrar_foto_anterior(?string $anterior, string $nueva, string $prefijo = 'alumno'): void {
    if (!$anterior || $anterior === $nueva) return;
    $archivo = basename(parse_url($anterior, PHP_URL_PATH) ?: '');
    if (!preg_match('/^' . preg_quote($prefijo, '/') . '_[\w.-]+$/', $archivo)) return;
    $ruta = UPLOAD_DIR . $archivo;
    if (is_file($ruta)) @unlink($ruta);
}
