<?php
// ============================================================
// SECURITY — Sistema de autenticación y control de roles
// ============================================================
require_once __DIR__ . '/config.php';

// Modo mantenimiento: mientras se instala una actualización nadie más usa el sistema (dura segundos).
// Si el archivo se quedó olvidado más de 10 minutos, se ignora. Lo crea y lo borra includes/actualizador.php.
(function (): void {
    $f = __DIR__ . '/mantenimiento.flag';
    clearstatcache(true, $f);
    if (PHP_SAPI === 'cli' || !is_file($f) || time() - (int)@filemtime($f) > 600) return;
    if (($_GET['action'] ?? '') === 'act_progreso') return;                         // la barra de avance
    $clave = (string)@file_get_contents($f);
    if ($clave !== '' && hash_equals($clave, (string)($_SERVER['HTTP_X_ACTUALIZADOR'] ?? ''))) return;   // la prueba del propio actualizador
    http_response_code(503);
    header('Retry-After: 15');
    if (preg_match('/(api|auth_handler)\.php/', $_SERVER['SCRIPT_NAME'] ?? '')) {
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode(['error' => 'El sistema se está actualizando. Inténtalo de nuevo en unos segundos.'], JSON_UNESCAPED_UNICODE));
    }
    header('Content-Type: text/html; charset=utf-8');
    die('<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="refresh" content="10"><title>SECURITY 187</title>'
      . '<p style="font:18px sans-serif;text-align:center;margin-top:20vh">SECURITY 187 se está actualizando. Esta página se abrirá sola en unos segundos.</p>');
})();

// Cabeceras básicas contra clickjacking y adivinación de tipo de archivo
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header_remove('X-Powered-By');   // no anunciar la versión de PHP
}

// Inicia sesión si no está activa
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,           // Sesión dura hasta cerrar el navegador
        'path'     => '/',
        'httponly' => true,        // No accesible desde JS
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',  // solo por HTTPS cuando se use
        'samesite' => 'Strict',
    ]);
    session_start();
}

// ── Definición de permisos por rol ───────────────────────────
//   directivo  → acceso total (equivale al antiguo admin)
//   empleado   → dashboard, scanner, ver alumnos (solo lectura)
//   admin      → acceso total (alias legacy)
const ROL_PERMISOS = [
    'admin'      => ['dashboard','scanner','alumnos','registros','tutores','tutores_academicos','semestres','sms','usuarios'],
    'directivo'  => ['dashboard','scanner','alumnos','registros','tutores','tutores_academicos','semestres','sms'],
    'empleado'   => ['dashboard','scanner','alumnos_readonly'],
];

/**
 * Devuelve la URL (desde la raíz del sitio) de un archivo de la raíz del proyecto.
 * Ej.: app_url('login.php') → "/PROTOTIPO/seguriti/login.php"
 * Sirve para redirigir bien desde CUALQUIER carpeta (herramientas/, includes/...).
 * Con una ruta relativa ('login.php'), el navegador buscaría herramientas/login.php → "Not Found".
 */
function app_url(string $ruta): string {
    $raiz = str_replace('\\', '/', dirname(__DIR__));                       // carpeta del proyecto en disco
    $doc  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($doc !== '' && stripos($raiz, $doc) === 0) {
        $base = substr($raiz, strlen($doc));                                 // "/PROTOTIPO/seguriti"
    } else {
        // Plan B: quitar de la URL actual la carpeta de la herramienta
        $base = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '/x/x')), '/');
    }
    return $base . '/' . ltrim($ruta, '/');
}

// Minutos sin usar el sistema tras los que se cierra la sesión (el navegador usa el mismo valor, ver app.js)
const SESION_INACTIVIDAD_SEG = 15 * 60;

/**
 * Verifica que el usuario esté logueado.
 * Si no, redirige al login (o devuelve 401 en peticiones API).
 * Tras SESION_INACTIVIDAD_SEG sin actividad la sesión se cierra. Las peticiones automáticas del
 * panel (las que mandan la cabecera X-Automatico, ej. el Dashboard que se actualiza solo) no
 * cuentan como actividad: si no, una pantalla abierta mantendría la sesión viva para siempre.
 */
function require_login(): void {
    $es_api = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || str_contains($_SERVER['REQUEST_URI'] ?? '', 'api.php');

    $valido   = !empty($_SESSION['usuario']);
    $expirada = false;
    if ($valido) {
        $ultima = (int)($_SESSION['ultima_actividad'] ?? time());
        if (time() - $ultima > SESION_INACTIVIDAD_SEG) {
            $valido   = false;
            $expirada = true;
            $_SESSION = [];
        } elseif (empty($_SERVER['HTTP_X_AUTOMATICO'])) {
            $_SESSION['ultima_actividad'] = time();
        }
    }
    if ($valido) {
        // Se comprueba en la base de datos en CADA petición: si el usuario fue desactivado,
        // borrado o cambiado de rol, la sesión abierta deja de servir (antes seguía funcionando).
        try {
            $q = db()->prepare('SELECT rol, activo FROM usuarios_sistema WHERE id_usuario = ?');
            $q->execute([(int)($_SESSION['usuario']['id'] ?? 0)]);
            $u = $q->fetch();
            if (!$u || !(int)$u['activo']) {
                $valido = false;
                $_SESSION = [];
            } elseif ($u['rol'] !== ($_SESSION['usuario']['rol'] ?? '')) {
                $_SESSION['usuario']['rol'] = $u['rol'];   // el rol cambió: se aplica ya
            }
        } catch (Throwable $e) {
            error_log('[SECURITY] No se pudo verificar la sesión: ' . $e->getMessage());
        }
    }

    if (!$valido) {
        $login = app_url('login.php') . ($expirada ? '?expirada=1' : '');
        if ($es_api) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Sesión expirada. Inicia sesión de nuevo.', 'expirada' => $expirada, 'redirect' => $login]);
            exit;
        }
        header('Location: ' . $login);
        exit;
    }
}

/**
 * Devuelve el usuario en sesión.
 */
function usuario_sesion(): array {
    return $_SESSION['usuario'] ?? [];
}

/**
 * Comprueba si el usuario puede acceder a un módulo.
 */
function puede_acceder(string $modulo): bool {
    $rol      = $_SESSION['usuario']['rol'] ?? '';
    $permisos = ROL_PERMISOS[$rol] ?? [];
    // directivo/admin pueden todo
    if (in_array($modulo, $permisos, true)) return true;
    // empleado: alumnos_readonly cubre el módulo alumnos
    if ($rol === 'empleado' && $modulo === 'alumnos' && in_array('alumnos_readonly', $permisos)) return true;
    return false;
}

/**
 * Comprueba si el usuario puede EDITAR en un módulo (no solo ver).
 */
function puede_editar(string $modulo): bool {
    $rol = $_SESSION['usuario']['rol'] ?? '';
    if (in_array($rol, ['admin','directivo'])) return true;
    // empleado: no puede editar nada
    return false;
}

/**
 * Solo el rol "admin" administra los usuarios del sistema
 * (el directivo tiene acceso total al resto, pero NO a este módulo).
 */
function es_admin_sistema(): bool {
    return ($_SESSION['usuario']['rol'] ?? '') === 'admin';
}

/**
 * Termina la sesión y redirige al login.
 */
function logout(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'],
                  'httponly' => true, 'samesite' => 'Strict']);
    }
    session_destroy();
    header('Location: ' . app_url('login.php'));
    exit;
}
