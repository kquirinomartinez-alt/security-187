<?php
// ============================================================
// SECURITY — Entrega las fotos de alumnos y usuarios SOLO con sesión iniciada.
// imagenes/.htaccess manda aquí cualquier petición a imagenes/<archivo>,
// así que las rutas guardadas en la base ("imagenes/alumno_...jpg") siguen igual.
// Antes cualquiera en la red podía ver la foto de un alumno sabiendo su número de control.
// ============================================================
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

ini_set('display_errors', '0');

/** Responde sin contenido y termina (una imagen rota en pantalla, sin pistas de qué existe). */
function foto_fin(int $codigo): void {
    http_response_code($codigo);
    header('Cache-Control: no-store');
    exit;
}

// Sesión válida y usuario activo (se revisa en la base, igual que en el resto del panel)
if (empty($_SESSION['usuario'])) foto_fin(403);
try {
    $q = db()->prepare('SELECT activo FROM usuarios_sistema WHERE id_usuario = ?');
    $q->execute([(int)($_SESSION['usuario']['id'] ?? 0)]);
    if (!(int)$q->fetchColumn()) foto_fin(403);
} catch (Throwable $e) {
    foto_fin(500);
}
// Ya no se necesita escribir en la sesión: se libera para que las fotos de una lista carguen en paralelo
session_write_close();

// Solo nombres simples de imagen: nada de carpetas, "..", ni otros tipos de archivo
$f = (string)($_GET['f'] ?? '');
if (!preg_match('/^[A-Za-z0-9_.-]{1,150}\.(jpe?g|png|webp|gif)$/i', $f, $m) || str_contains($f, '..')) {
    foto_fin(404);
}

$base = realpath(UPLOAD_DIR);
$ruta = realpath(UPLOAD_DIR . $f);
if ($base === false || $ruta === false || !is_file($ruta)
    || strncmp($ruta, $base . DIRECTORY_SEPARATOR, strlen($base) + 1) !== 0) {
    foto_fin(404);
}

$tipos = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'];
$mtime = filemtime($ruta);
$etag  = '"' . dechex($mtime) . '-' . dechex(filesize($ruta)) . '"';

header('Content-Type: ' . $tipos[strtolower($m[1])]);
header('X-Content-Type-Options: nosniff');
// "private": el navegador del usuario puede guardarla, pero no un proxy compartido.
// Cuando una foto cambia, el sistema le pone un nombre nuevo, así que se puede guardar un día.
header('Cache-Control: private, max-age=86400');
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
header('ETag: ' . $etag);

if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Length: ' . filesize($ruta));
readfile($ruta);
