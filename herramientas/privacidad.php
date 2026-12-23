<?php
// ============================================================
// SECURITY — Busca claves y datos personales antes de publicar algo.
// La usan armar_version.php y preparar_github.php. Compara contra los valores REALES
// de config.php y de la base, y nunca escribe en pantalla el valor encontrado.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/** Valores reales que no deben salir de este equipo: [valor en mayúsculas => qué es]. */
function privados_reales(): array {
    $b = [];
    foreach (['DB_PASS', 'RASPBERRY_GATEWAY_TOKEN', 'SMS_AUTH_TOKEN', 'SMS_ACCOUNT_SID'] as $k) {
        $v = defined($k) ? (string)constant($k) : '';
        if (strlen($v) >= 4 && !preg_match('/^(AC)?x+$/i', $v)) $b[$v] = "la clave $k";
    }
    $q = [
        'numero_control FROM alumnos' => 'el número de control de un alumno', 'codigo_barras FROM alumnos' => 'el código de un alumno',
        "CONCAT(nombre,' ',apellido_paterno) FROM alumnos" => 'el nombre de un alumno',
        "CONCAT(apellido_paterno,' ',apellido_materno) FROM alumnos" => 'los apellidos de un alumno',
        'foto FROM alumnos' => 'la foto de un alumno',
        "CONCAT(nombre,' ',apellido_paterno) FROM tutores" => 'el nombre de un tutor', 'telefono FROM tutores' => 'el teléfono de un tutor', 'email FROM tutores' => 'el correo de un tutor',
        "CONCAT(nombre,' ',apellido_paterno) FROM tutores_academicos" => 'el nombre de un tutor académico',
        'telefono FROM tutores_academicos' => 'el teléfono de un tutor académico', 'email FROM tutores_academicos' => 'el correo de un tutor académico',
        'telefono FROM sms_logs' => 'un teléfono del historial de SMS',
        'email FROM usuarios_sistema' => 'el correo de un usuario', 'password FROM usuarios_sistema' => 'la contraseña cifrada de un usuario',
    ];
    foreach ($q as $sql => $que) {
        foreach (db()->query("SELECT DISTINCT $sql")->fetchAll(PDO::FETCH_COLUMN) as $v) {
            $v = trim((string)$v);
            if (preg_match('/^\+52(\d{10})$/', $v, $m)) $v = $m[1];
            if (strlen($v) >= 8) $b[$v] = $que;
        }
    }
    $r = [];
    foreach ($b as $v => $que) $r[mb_strtoupper((string)$v)] = $que;
    return $r;
}

/** Problemas encontrados en [ruta => contenido] (lista vacía = se puede publicar). */
function buscar_privados(array $archivos): array {
    $reales = privados_reales();
    $mal = [];
    foreach ($archivos as $r => $t) {
        $may = mb_strtoupper($t);
        foreach ($reales as $v => $que) if (str_contains($may, (string)$v)) $mal[] = "$r contiene $que";
        if (preg_match('/BEGIN [A-Z ]*PRIVATE KEY/', $t)) $mal[] = "$r contiene una llave privada";
        if (preg_match('/(TOKEN|PASS)=[0-9a-f]{20,}/i', $t))  $mal[] = "$r contiene la clave del gateway";
        if (preg_match('/[\\\\\/]Users[\\\\\/]\w+/i', $t))    $mal[] = "$r contiene la carpeta personal de alguien";
        if (preg_match('/\.(crt|key|pem|zip|rar|xlsx|csv)$/i', $r) || basename($r) === 'config.php') $mal[] = "$r no se debe publicar";
    }
    return array_values(array_unique($mal));
}
