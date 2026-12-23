<?php
// ============================================================
// SECURITY — Regresar a la versión anterior SIN entrar al panel.
// Úsalo solo si una actualización dejó el sistema sin abrir:
//   C:\xampp\php\php.exe C:\xampp\htdocs\PROTOTIPO\seguriti\herramientas\regresar_version.php
// Regresa los archivos. La base de datos no se toca.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/actualizador.php';
if (is_file(dirname(__DIR__) . '/includes/config.php')) {
    // De config.php solo interesa la carpeta de respaldos, si está cambiada (no se carga por si MySQL está apagado)
    if (!defined('ACTUALIZADOR_RESPALDOS') &&
        preg_match("/define\('ACTUALIZADOR_RESPALDOS',\s*'([^']+)'/", (string)file_get_contents(dirname(__DIR__) . '/includes/config.php'), $m)) {
        define('ACTUALIZADOR_RESPALDOS', $m[1]);
    }
}
try {
    $r = act_regresar();
    echo "Listo: se regresó a la versión {$r['version']}.\n";
} catch (Throwable $e) {
    echo 'No se pudo: ' . $e->getMessage() . "\n";
    exit(1);
}
