<?php
// ============================================================
// SECURITY CBTIS 187 — Configuración global (EJEMPLO: cópialo como config.php y pon tus datos)
// ============================================================

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'cbtis187');
define('DB_CHARSET', 'utf8mb4');

// true = muestra el detalle técnico de los errores (solo mientras desarrollas).
// En la escuela déjalo en false: el detalle se guarda en el log de PHP, no en pantalla.
define('DEBUG', false);

// Proveedor SMS — 'raspberry' usa el gateway local con módem SIM7600G-H,
// 'twilio' usa la API externa de pago, 'dummy' simula el envío sin costo.
define('SMS_PROVIDER',  'dummy');   // 'raspberry' | 'twilio' | 'dummy'

// ── Gateway Raspberry Pi (módem celular local) ─────────────────
// IP fija de la Raspberry Pi dentro de la red de la escuela.
// Configúrala como IP estática en el router o en la propia Pi
// para que esta dirección nunca cambie.
define('RASPBERRY_GATEWAY_IP',      '192.168.1.50');
// Con HTTPS (nginx en la Pi) el gateway se usa en el puerto 5443; sin HTTPS sería el 5000.
define('RASPBERRY_GATEWAY_HTTPS',   true);
define('RASPBERRY_GATEWAY_PORT',    5443);
// Certificado propio de la Raspberry: con él se comprueba que se habla con NUESTRA Pi y no con otro equipo.
// Si se vuelve a crear el certificado en la Pi, hay que copiar el nuevo aquí (ver raspberry_tablero/README.md).
define('RASPBERRY_GATEWAY_CERT',    __DIR__ . '/raspberry_security187.crt');
define('RASPBERRY_GATEWAY_TIMEOUT', 45);  // segundos de espera por intento (un SMS tarda unos segundos en salir)
// Clave compartida con la Raspberry (la misma en la variable GATEWAY_TOKEN del gateway).
// Vacía = el gateway acepta a cualquiera de la red local. Si la cambias, cámbiala también en
// raspberry_gateway/security-gateway.service. Para generar otra:
//   php -r "echo bin2hex(random_bytes(24));"
define('RASPBERRY_GATEWAY_TOKEN',   '');

// ── Twilio (proveedor externo de respaldo, opcional) ────────────
define('SMS_ACCOUNT_SID', 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx');
define('SMS_AUTH_TOKEN',  'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx');
define('SMS_FROM_NUMBER', '+521XXXXXXXXXX');

// Zona horaria por defecto (se sobrescribe con la guardada en Ajustes, ver abajo)
date_default_timezone_set('America/Mexico_City');

// ============================================================
// Conexión PDO singleton
// ============================================================
function db(): PDO {
    static $pdo = null;
    if ($pdo !== null) return $pdo;

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    } catch (PDOException $e) {
        error_log('[SECURITY] No se pudo conectar a la base de datos: ' . $e->getMessage());
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        die(json_encode(['error' => DEBUG
            ? 'Error de base de datos: ' . $e->getMessage()
            : 'No se pudo conectar con la base de datos. Verifica que MySQL esté encendido.']));
    }
    return $pdo;
}

// Helper: respuesta JSON
function json_response(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    // INVALID_UTF8_SUBSTITUTE: un texto con caracteres raros ya no deja la respuesta en blanco
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Directorio de fotos
// __DIR__ aquí es includes/, por eso subimos un nivel (dirname) hasta la raíz del proyecto
define('UPLOAD_DIR',   dirname(__DIR__) . '/imagenes/');
define('UPLOAD_URL',   'imagenes/');
define('MAX_FILE_SIZE', 2 * 1024 * 1024); // 2 MB

// ============================================================
// Zona horaria global (Ajustes → Fecha y hora)
// Se lee de la tabla `configuracion`; si la tabla aún no existe
// se conserva America/Mexico_City. También se sincroniza la sesión
// de MySQL para que NOW()/CURRENT_TIMESTAMP coincidan con PHP.
// ============================================================
(function (): void {
    try {
        $tz = db()->query("SELECT valor FROM configuracion WHERE clave = 'zona_horaria'")->fetchColumn();
    } catch (Throwable $e) {
        return; // sin migración: se queda la zona por defecto
    }
    if (!$tz || !in_array($tz, timezone_identifiers_list(), true)) return;
    date_default_timezone_set($tz);
    $offset = (new DateTime('now', new DateTimeZone($tz)))->format('P'); // ej. -06:00
    db()->exec("SET time_zone = '{$offset}'");
})();
