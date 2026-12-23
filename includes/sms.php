<?php
require_once __DIR__ . '/config.php';

// ============================================================
// Servicio SMS
// ============================================================

/**
 * Envía un SMS al tutor del alumno y registra el intento en sms_logs.
 *
 * @param int    $id_alumno   ID del alumno
 * @param int|null $id_registro ID del registro de acceso (puede ser null)
 * @param string $tipo        'entrada' | 'salida' | 'ausencia' | 'alerta'
 * @param string $mensaje     Texto del mensaje
 * @return array ['ok' => bool, 'error' => string|null]
 */
function enviar_sms(int $id_alumno, ?int $id_registro, string $tipo, string $mensaje): array {
    $pdo = db();

    // El tipo debe ser uno de los de la tabla (si no, MySQL rechaza el registro después de enviar el SMS)
    if (!in_array($tipo, SMS_TIPOS_VALIDOS, true)) $tipo = 'alerta';

    // Obtener teléfono del tutor
    $stmt = $pdo->prepare(
        'SELECT t.telefono
           FROM alumnos a
           JOIN tutores t ON t.id_tutor = a.id_tutor
          WHERE a.id_alumno = ?'
    );
    $stmt->execute([$id_alumno]);
    $fila = $stmt->fetch();

    if (!$fila) {
        return ['ok' => false, 'error' => 'El alumno no tiene tutor registrado.'];
    }

    $telefono = normalizar_telefono($fila['telefono']);
    if (!telefono_valido($telefono)) {
        return ['ok' => false, 'error' => 'El teléfono del tutor no es válido (' . $fila['telefono'] . '). Corrígelo en Tutores.'];
    }
    $estado   = 'pendiente';
    $respuesta = null;

    // Intentar envío
    try {
        $resultado = _llamar_api_sms($telefono, $mensaje);
        $estado    = $resultado['ok'] ? 'enviado' : 'fallido';
        $respuesta = json_encode($resultado);
    } catch (Throwable $e) {
        $estado    = 'fallido';
        $respuesta = json_encode(['exception' => $e->getMessage()]);
    }

    // Registrar en sms_logs (con la referencia del módem, para ligarlo después con su reporte de entrega)
    asegurar_columnas_entrega_sms();
    $insert = $pdo->prepare(
        'INSERT INTO sms_logs (id_alumno, id_registro, telefono, mensaje, tipo, estado, respuesta_api, referencia)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute([$id_alumno, $id_registro, $telefono, $mensaje, $tipo, $estado, $respuesta,
                      $estado === 'enviado' ? _referencia_sms($resultado ?? []) : null]);

    return ['ok' => ($estado === 'enviado'), 'error' => ($estado !== 'enviado' ? $respuesta : null)];
}

/**
 * Deja el SMS en la cola (sms_logs con estado 'pendiente') SIN enviarlo.
 * Es instantáneo: el escáner no espera al módem. El envío real lo hace sms_despachar().
 * Devuelve el id del log, o null si el alumno no tiene tutor con teléfono.
 */
function sms_encolar(int $id_alumno, ?int $id_registro, string $tipo, string $mensaje): ?int {
    $pdo  = db();
    $stmt = $pdo->prepare(
        'SELECT t.telefono FROM alumnos a JOIN tutores t ON t.id_tutor = a.id_tutor WHERE a.id_alumno = ?'
    );
    $stmt->execute([$id_alumno]);
    $fila = $stmt->fetch();
    if (!$fila || !telefono_valido(normalizar_telefono((string)$fila['telefono']))) return null;   // sin tutor o con teléfono inválido
    if (!in_array($tipo, SMS_TIPOS_VALIDOS, true)) $tipo = 'alerta';

    $pdo->prepare(
        "INSERT INTO sms_logs (id_alumno, id_registro, telefono, mensaje, tipo, estado)
         VALUES (?, ?, ?, ?, ?, 'pendiente')"
    )->execute([$id_alumno, $id_registro, normalizar_telefono($fila['telefono']), $mensaje, $tipo]);
    return (int)$pdo->lastInsertId();
}

/**
 * Envía de verdad un SMS que está en cola. Se llama desde api.php (acción sms_procesar),
 * en una petición aparte, para que el escáner no se quede esperando al módem.
 * "Reclama" el SMS con un UPDATE atómico: si se llama dos veces, solo una lo envía.
 */
function sms_despachar(int $id_log): array {
    $pdo = db();
    $claim = $pdo->prepare(
        "UPDATE sms_logs SET respuesta_api = '{\"estado\":\"enviando\"}'
          WHERE id = ? AND estado = 'pendiente' AND respuesta_api IS NULL"
    );
    $claim->execute([$id_log]);
    if ($claim->rowCount() !== 1) return ['ok' => false, 'error' => 'El SMS ya se procesó o no existe.'];

    $stmt = $pdo->prepare('SELECT telefono, mensaje FROM sms_logs WHERE id = ?');
    $stmt->execute([$id_log]);
    $sms = $stmt->fetch();

    $resultado = [];
    try {
        $resultado = _llamar_api_sms($sms['telefono'], $sms['mensaje']);
        $estado    = $resultado['ok'] ? 'enviado' : 'fallido';
        $respuesta = json_encode($resultado);
    } catch (Throwable $e) {
        $estado    = 'fallido';
        $respuesta = json_encode(['exception' => $e->getMessage()]);
    }
    // La referencia (+CMGS: n) liga este SMS con el reporte de entrega que mande la red después
    asegurar_columnas_entrega_sms();
    $pdo->prepare('UPDATE sms_logs SET estado = ?, respuesta_api = ?, referencia = ? WHERE id = ?')
        ->execute([$estado, $respuesta, $estado === 'enviado' ? _referencia_sms($resultado) : null, $id_log]);

    return ['ok' => $estado === 'enviado', 'error' => $estado === 'enviado' ? null : $respuesta];
}

/**
 * Permite guardar en sms_logs mensajes que no son de un alumno (a un tutor o a un tutor académico):
 * id_alumno pasa a aceptar NULL, se agrega la columna `destinatario` y el tipo 'aviso'.
 * Migración automática, una sola vez.
 */
function asegurar_sms_destinatario(): void {
    static $hecho = false;
    if ($hecho) return;
    asegurar_columnas_entrega_sms();
    $pdo = db();
    if (!$pdo->query("SHOW COLUMNS FROM sms_logs LIKE 'destinatario'")->fetch()) {
        $pdo->exec("ALTER TABLE sms_logs
            MODIFY id_alumno INT(11) NULL,
            MODIFY tipo ENUM('entrada','salida','ausencia','alerta','aviso') NOT NULL DEFAULT 'entrada',
            ADD COLUMN destinatario VARCHAR(160) DEFAULT NULL COMMENT 'Mensajes que no son de un alumno: a quién se mandó' AFTER id_alumno");
    }
    $hecho = true;
}

/**
 * Envía un SMS escrito a mano a un número (tutor o tutor académico) y lo registra en sms_logs.
 * $destinatario es lo que se ve en el historial, por ejemplo "Tutor: Ana López".
 */
function enviar_sms_directo(string $telefono, string $mensaje, string $destinatario): array {
    $telefono = normalizar_telefono($telefono);
    if (!telefono_valido($telefono)) {
        return ['ok' => false, 'error' => 'El teléfono no es válido. Corrígelo antes de enviar.'];
    }
    asegurar_sms_destinatario();
    $resultado = [];
    try {
        $resultado = _llamar_api_sms($telefono, $mensaje);
        $estado    = $resultado['ok'] ? 'enviado' : 'fallido';
        $respuesta = json_encode($resultado);
    } catch (Throwable $e) {
        $estado    = 'fallido';
        $respuesta = json_encode(['exception' => $e->getMessage()]);
    }
    db()->prepare(
        "INSERT INTO sms_logs (id_alumno, destinatario, telefono, mensaje, tipo, estado, respuesta_api, referencia)
         VALUES (NULL, ?, ?, ?, 'aviso', ?, ?, ?)"
    )->execute([mb_substr($destinatario, 0, 160), $telefono, $mensaje, $estado, $respuesta,
                $estado === 'enviado' ? _referencia_sms($resultado) : null]);

    return $estado === 'enviado'
        ? ['ok' => true]
        : ['ok' => false, 'error' => 'No se pudo enviar: ' . ($resultado['error'] ?? $resultado['response']['detalle'] ?? 'el gateway no respondió')];
}

/**
 * Igual que sms_encolar(), pero para un número que no es de un alumno (por ejemplo el tutor académico).
 * Queda 'pendiente' y lo envía sms_despachar(). Devuelve el id del log, o null si el teléfono no es válido.
 * OJO: llamar antes a asegurar_sms_destinatario() FUERA de una transacción (el ALTER TABLE hace commit).
 */
function sms_encolar_directo(string $telefono, string $mensaje, string $destinatario): ?int {
    $telefono = normalizar_telefono($telefono);
    if (!telefono_valido($telefono)) return null;
    asegurar_sms_destinatario();
    $pdo = db();
    $pdo->prepare(
        "INSERT INTO sms_logs (id_alumno, destinatario, telefono, mensaje, tipo, estado)
         VALUES (NULL, ?, ?, ?, 'aviso', 'pendiente')"
    )->execute([mb_substr($destinatario, 0, 160), $telefono, $mensaje]);
    return (int)$pdo->lastInsertId();
}

/** Pide a la Raspberry que se apague (ruta /apagar del gateway, protegida con el token). */
function apagar_gateway_raspberry(): array {
    return energia_gateway_raspberry('/apagar', 'apagar');
}

/** Pide a la Raspberry que se reinicie (ruta /reiniciar del gateway, protegida con el token). */
function reiniciar_gateway_raspberry(): array {
    return energia_gateway_raspberry('/reiniciar', 'reiniciar');
}

function energia_gateway_raspberry(string $ruta, string $verbo): array {
    if (SMS_PROVIDER !== 'raspberry') return ['ok' => false, 'error' => 'El proveedor activo no es la Raspberry Pi.'];
    if (RASPBERRY_GATEWAY_TOKEN === '') return ['ok' => false, 'error' => "Configura RASPBERRY_GATEWAY_TOKEN para poder {$verbo} la Raspberry."];
    $ch = curl_init(gateway_url($ruta));
    curl_setopt_array($ch, gateway_curl_tls() + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => '',
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER     => ['X-Gateway-Token: ' . RASPBERRY_GATEWAY_TOKEN],
    ]);
    $resp   = curl_exec($ch);
    $errno  = curl_errno($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($errno !== 0) return ['ok' => false, 'error' => 'No se pudo contactar a la Raspberry.'];
    $json = json_decode((string)$resp, true);
    if ($status !== 200 || empty($json['ok'])) return ['ok' => false, 'error' => $json['detalle'] ?? "La Raspberry respondió con error ($status)."];
    return ['ok' => true];
}

/**
 * Construye el mensaje de texto para una entrada/salida.
 */
function construir_mensaje(array $alumno, string $tipo, string $hora): string {
    $nombre = trim("{$alumno['nombre']} {$alumno['apellido_paterno']} {$alumno['apellido_materno']}");
    $fecha  = date('d/m/Y');

    return match($tipo) {
        'entrada'  => "CBTIS 187: {$nombre} ingresó a la escuela el {$fecha} a las {$hora}.",
        'salida'   => "CBTIS 187: {$nombre} salió de la escuela el {$fecha} a las {$hora}.",
        'ausencia' => "CBTIS 187: {$nombre} no asistió a clases el {$fecha}. Comuníquese con la institución.",
        'alerta'   => "CBTIS 187 ALERTA: Se requiere su presencia para {$nombre}. Contacte a la dirección.",
        default    => "CBTIS 187: Notificación sobre {$nombre} el {$fecha}.",
    };
}

// ------------------------------------------------------------
// Diagnóstico del gateway
// ------------------------------------------------------------

/**
 * Verifica si el gateway de la Raspberry Pi está en línea y
 * el módem celular tiene señal. Útil para mostrar un indicador
 * de estado en el panel de administración.
 *
 * @return array ['en_linea' => bool, 'señal' => int|null, 'error' => string|null]
 */
/** URL del gateway: https si nginx está delante en la Pi (config.php), http si no. */
function gateway_url(string $ruta): string {
    $esquema = (defined('RASPBERRY_GATEWAY_HTTPS') && RASPBERRY_GATEWAY_HTTPS) ? 'https' : 'http';
    return $esquema . "://" . RASPBERRY_GATEWAY_IP . ":" . RASPBERRY_GATEWAY_PORT . $ruta;
}

/** Opciones de cURL para comprobar el certificado de la Pi (sin esto el cifrado no sirve de nada). */
function gateway_curl_tls(): array {
    if (!defined('RASPBERRY_GATEWAY_HTTPS') || !RASPBERRY_GATEWAY_HTTPS) return [];
    return [
        CURLOPT_CAINFO         => RASPBERRY_GATEWAY_CERT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];
}

function verificar_gateway_raspberry(): array {
    if (SMS_PROVIDER !== 'raspberry') {
        return ['en_linea' => false, 'error' => 'El proveedor activo no es la Raspberry Pi.'];
    }

    $ch = curl_init(gateway_url("/status"));
    curl_setopt_array($ch, gateway_curl_tls() + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_HTTPHEADER     => RASPBERRY_GATEWAY_TOKEN !== '' ? ['X-Gateway-Token: ' . RASPBERRY_GATEWAY_TOKEN] : [],
    ]);
    $resp       = curl_exec($ch);
    $curl_errno = curl_errno($ch);
    $status     = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curl_errno !== 0 || $status !== 200) {
        return [
            'en_linea' => false,
            'error'    => 'No se pudo contactar al gateway en ' . RASPBERRY_GATEWAY_IP,
        ];
    }

    $json = json_decode($resp, true);
    return [
        'en_linea'       => true,
        'señal'          => $json['señal'] ?? null,
        'sim'            => $json['sim_detectada'] ?? null,
        'error'          => null,
        // Visible en el panel de SMS: sin token, cualquiera en la red escolar
        // puede pedirle al gateway que mande SMS a nombre de la escuela.
        'aviso_seguridad' => RASPBERRY_GATEWAY_TOKEN === ''
            ? 'RASPBERRY_GATEWAY_TOKEN está vacío: cualquier dispositivo de la red puede usar el gateway. Configúralo en includes/config.php.'
            : null,
    ];
}

// ------------------------------------------------------------
// Reportes de entrega (¿el SMS llegó al celular del tutor?)
// ------------------------------------------------------------
// Estados de un SMS en sms_logs:
//   pendiente    → en la cola, todavía no se manda
//   fallido      → el módem o la red no lo aceptaron
//   enviado      → la red (Telcel) lo aceptó: +CMGS: <referencia>
//   entregado    → la red avisó que llegó al celular del tutor (reporte +CDS, código 0-31)
//   no_entregado → la red avisó que no se pudo entregar (código 64 o más)
// Un SMS NO tiene confirmación de lectura: no existe un estado "leído".

/** Crea las columnas de los reportes de entrega si todavía no existen (migración automática, una sola vez). */
function asegurar_columnas_entrega_sms(): void {
    static $hecho = false;
    if ($hecho) return;
    $pdo = db();
    if (!$pdo->query("SHOW COLUMNS FROM sms_logs LIKE 'referencia'")->fetch()) {
        $pdo->exec("ALTER TABLE sms_logs
            MODIFY estado ENUM('enviado','fallido','pendiente','entregado','no_entregado') NOT NULL DEFAULT 'pendiente',
            ADD COLUMN referencia SMALLINT UNSIGNED DEFAULT NULL COMMENT 'Número que da el módem al enviar (+CMGS: n)' AFTER estado,
            ADD COLUMN entregado_en DATETIME DEFAULT NULL COMMENT 'Cuándo llegó el reporte de entrega' AFTER referencia,
            ADD COLUMN reporte_codigo SMALLINT UNSIGNED DEFAULT NULL COMMENT 'Código <st> del reporte (0 = entregado)' AFTER entregado_en,
            ADD INDEX idx_sms_referencia (referencia)");
    }
    $hecho = true;
}

/** Saca la referencia del envío: el gateway la manda como 'referencia' o viene dentro de "+CMGS: n". */
function _referencia_sms(array $resultado): ?int {
    $r = $resultado['response']['referencia'] ?? null;
    if (is_numeric($r)) return (int)$r;
    $detalle = (string)($resultado['response']['detalle'] ?? '');
    return preg_match('/\+CMGS:\s*(\d+)/', $detalle, $m) ? (int)$m[1] : null;
}

/**
 * Pide al gateway los reportes de entrega nuevos y actualiza sms_logs.
 * La referencia del módem va de 0 a 255 y se repite, así que cada reporte se liga con el SMS
 * más reciente de los últimos 3 días que tenga esa referencia Y el mismo teléfono.
 * Devuelve ['ok', 'actualizados', 'entregados', 'no_entregados'] o ['ok'=>false, 'error'].
 */
function sms_sincronizar_reportes(): array {
    if (SMS_PROVIDER !== 'raspberry') return ['ok' => false, 'error' => 'El proveedor activo no es la Raspberry Pi.'];
    asegurar_columnas_entrega_sms();
    $pdo = db();

    $q = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = 'sms_ultimo_reporte'");
    $q->execute();
    $desde = (int)($q->fetchColumn() ?: 0);

    $ch = curl_init(gateway_url("/reportes?desde={$desde}"));
    curl_setopt_array($ch, gateway_curl_tls() + [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_HTTPHEADER     => RASPBERRY_GATEWAY_TOKEN !== '' ? ['X-Gateway-Token: ' . RASPBERRY_GATEWAY_TOKEN] : [],
    ]);
    $resp   = curl_exec($ch);
    $errno  = curl_errno($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($errno !== 0 || $status !== 200) return ['ok' => false, 'error' => 'No se pudo contactar al gateway para leer los reportes.'];

    $json = json_decode($resp, true);
    if (!is_array($json) || empty($json['ok'])) return ['ok' => false, 'error' => 'El gateway respondió algo inesperado.'];

    // Si la Pi borró sus reportes (archivo nuevo), su contador vuelve a empezar: se lee todo otra vez
    if (isset($json['ultimo_id']) && (int)$json['ultimo_id'] < $desde) {
        $desde = 0;
        $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES ('sms_ultimo_reporte', '0')
                       ON DUPLICATE KEY UPDATE valor = '0'")->execute();
        return sms_sincronizar_reportes();
    }

    $buscar = $pdo->prepare(
        "SELECT id FROM sms_logs
          WHERE referencia = ? AND RIGHT(telefono, 10) = ?
            AND estado IN ('enviado','entregado','no_entregado')
            AND enviado_en >= NOW() - INTERVAL 3 DAY
          ORDER BY id DESC LIMIT 1"
    );
    $marcar = $pdo->prepare("UPDATE sms_logs SET estado = ?, entregado_en = ?, reporte_codigo = ? WHERE id = ?");
    $solo_codigo = $pdo->prepare("UPDATE sms_logs SET reporte_codigo = ? WHERE id = ? AND estado = 'enviado'");

    $res = ['ok' => true, 'actualizados' => 0, 'entregados' => 0, 'no_entregados' => 0];
    $ultimo = $desde;
    foreach ($json['reportes'] ?? [] as $r) {
        $ultimo = max($ultimo, (int)($r['id'] ?? 0));
        $tel10  = substr(preg_replace('/\D/', '', (string)($r['numero'] ?? '')), -10);
        if (!isset($r['referencia']) || strlen($tel10) !== 10) continue;
        $buscar->execute([(int)$r['referencia'], $tel10]);
        $id = $buscar->fetchColumn();
        if (!$id) continue;                                     // reporte de un SMS que no está en la base
        $estado = $r['estado'] ?? '';
        if ($estado === 'en_proceso') {                         // la red sigue intentando: sigue "enviado"
            $solo_codigo->execute([(int)$r['codigo'], $id]);
            continue;
        }
        if (!in_array($estado, ['entregado', 'no_entregado'], true)) continue;
        $cuando = date('Y-m-d H:i:s', strtotime($r['recibido_en'] ?? 'now') ?: time());
        $marcar->execute([$estado, $cuando, (int)($r['codigo'] ?? 0), $id]);
        $res['actualizados']++;
        $res[$estado === 'entregado' ? 'entregados' : 'no_entregados']++;
    }
    $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES ('sms_ultimo_reporte', ?)
                   ON DUPLICATE KEY UPDATE valor = VALUES(valor)")->execute([(string)$ultimo]);
    return $res;
}

// ------------------------------------------------------------
// Internals
// ------------------------------------------------------------

const SMS_TIPOS_VALIDOS = ['entrada', 'salida', 'ausencia', 'alerta'];

/** ¿Tiene el formato +52XXXXXXXXXX (10 a 15 dígitos)? Es lo mismo que exige el gateway. */
function telefono_valido(string $tel): bool {
    return (bool)preg_match('/^\+\d{10,15}$/', $tel);
}

function normalizar_telefono(string $tel): string {
    $tel = preg_replace('/\D/', '', $tel);
    // Agregar +52 si no tiene código de país
    if (strlen($tel) === 10) $tel = '52' . $tel;
    return '+' . ltrim($tel, '+');
}

function _llamar_api_sms(string $to, string $body): array {
    $provider = SMS_PROVIDER;

    if ($provider === 'dummy') {
        // Modo prueba: simula éxito sin llamada real
        return ['ok' => true, 'sid' => 'DUMMY_' . uniqid(), 'to' => $to];
    }

    if ($provider === 'raspberry') {
        return _llamar_gateway_raspberry($to, $body);
    }

    if ($provider === 'twilio') {
        $url  = "https://api.twilio.com/2010-04-01/Accounts/" . SMS_ACCOUNT_SID . "/Messages.json";
        $data = http_build_query(['To' => $to, 'From' => SMS_FROM_NUMBER, 'Body' => $body]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $data,
            CURLOPT_USERPWD        => SMS_ACCOUNT_SID . ':' . SMS_AUTH_TOKEN,
            CURLOPT_TIMEOUT        => 10,
        ]);
        $resp   = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode($resp, true);
        return ['ok' => in_array($status, [200, 201]), 'response' => $json];
    }

    return ['ok' => false, 'error' => "Proveedor '{$provider}' no soportado."];
}

/**
 * Envía el SMS a través del gateway montado en la Raspberry Pi
 * (módulo SIM7600G-H + tarjeta SIM física, en la red local).
 *
 * Reintenta una vez SOLO si no logró conectarse con el gateway.
 */
function _llamar_gateway_raspberry(string $to, string $body): array {
    static $avisado = false;
    if (RASPBERRY_GATEWAY_TOKEN === '' && !$avisado) {
        error_log('[SECURITY] RASPBERRY_GATEWAY_TOKEN vacío: el gateway SMS no está protegido. Configúralo en includes/config.php.');
        $avisado = true; // una vez por ejecución del proceso PHP, no en cada SMS
    }
    $url     = gateway_url("/sms");
    $payload = json_encode(['numero' => $to, 'mensaje' => $body], JSON_UNESCAPED_UNICODE);

    $intentos = 0;
    $max_intentos = 2;
    $ultimo_error = null;

    while ($intentos < $max_intentos) {
        $intentos++;

        $ch = curl_init($url);
        curl_setopt_array($ch, gateway_curl_tls() + [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => array_filter([
                'Content-Type: application/json',
                RASPBERRY_GATEWAY_TOKEN !== '' ? 'X-Gateway-Token: ' . RASPBERRY_GATEWAY_TOKEN : null,
            ]),
            CURLOPT_TIMEOUT        => RASPBERRY_GATEWAY_TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $resp        = curl_exec($ch);
        $curl_errno  = curl_errno($ch);
        $curl_error  = curl_error($ch);
        $status      = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        // Conexión exitosa con el gateway
        if ($curl_errno === 0 && $status === 200) {
            $json = json_decode($resp, true);
            return [
                'ok'       => $json['ok'] ?? false,
                'response' => $json,
                'gateway'  => RASPBERRY_GATEWAY_IP,
                'intentos' => $intentos,
            ];
        }

        // Guardamos el motivo del fallo para el último intento
        $ultimo_error = $curl_errno !== 0
            ? "No se pudo conectar al gateway ({$curl_error})"
            : "El gateway respondió con código HTTP {$status}";

        // Solo se reintenta si NO se pudo conectar (errno 7). Si hubo timeout o el gateway respondió
        // con error, el SMS pudo haber salido ya: reintentar mandaría el mensaje DOS veces al tutor.
        if ($curl_errno !== 7) break;
        if ($intentos < $max_intentos) {
            usleep(800000); // 0.8 segundos
        }
    }

    return [
        'ok'       => false,
        'error'    => $ultimo_error,
        'gateway'  => RASPBERRY_GATEWAY_IP,
        'intentos' => $intentos,
    ];
}
