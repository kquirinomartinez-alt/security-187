<?php
// ============================================================
// SECURITY — Ajustes (idioma, tema, zona horaria, formatos)
//   · Zona horaria  → GLOBAL (tabla configuracion). Solo admin/directivo.
//   · Idioma, tema, formato de hora y fecha → POR USUARIO (preferencias_usuario).
// ============================================================
require_once __DIR__ . '/config.php';

const IDIOMAS_VALIDOS  = ['es', 'en'];
const TEMAS_VALIDOS    = ['oscuro', 'claro', 'auto'];
const FORMATOS_HORA    = ['12', '24'];
const FORMATOS_FECHA   = ['dmy', 'mdy', 'ymd'];
const ZONAS_HORARIAS   = [
    'America/Mexico_City', 'America/Cancun', 'America/Chihuahua',
    'America/Hermosillo',  'America/Mazatlan', 'America/Tijuana',
    'America/Bogota', 'America/New_York', 'America/Los_Angeles',
    'Europe/Madrid', 'UTC',
];

function ajustes_por_defecto(): array {
    return [
        'idioma'        => 'es',
        'tema'          => 'oscuro',
        'formato_hora'  => '24',
        'formato_fecha' => 'dmy',
        'zona_horaria'  => 'America/Mexico_City',
    ];
}

/** Zona horaria global guardada en BD (o la de config.php si aún no hay migración). */
function zona_horaria_global(): string {
    try {
        $tz = db()->query("SELECT valor FROM configuracion WHERE clave = 'zona_horaria'")->fetchColumn();
        if ($tz && in_array($tz, ZONAS_HORARIAS, true)) return $tz;
    } catch (Throwable $e) { /* tabla aún no creada */ }
    return date_default_timezone_get();
}

/** Ajustes efectivos de un usuario (BD + valores por defecto). Nunca lanza excepción. */
function ajustes_usuario(int $id_usuario): array {
    $a = ajustes_por_defecto();
    try {
        $st = db()->prepare(
            'SELECT idioma, tema, formato_hora, formato_fecha FROM preferencias_usuario WHERE id_usuario = ?'
        );
        $st->execute([$id_usuario]);
        if ($row = $st->fetch()) {
            if (in_array($row['idioma'], IDIOMAS_VALIDOS, true))        $a['idioma'] = $row['idioma'];
            if (in_array($row['tema'], TEMAS_VALIDOS, true))            $a['tema'] = $row['tema'];
            if (in_array($row['formato_hora'], FORMATOS_HORA, true))    $a['formato_hora'] = $row['formato_hora'];
            if (in_array($row['formato_fecha'], FORMATOS_FECHA, true))  $a['formato_fecha'] = $row['formato_fecha'];
        }
    } catch (Throwable $e) { /* tabla aún no creada: se usan valores por defecto */ }
    $a['zona_horaria'] = zona_horaria_global();
    return $a;
}

/**
 * Valida y guarda ajustes. Devuelve los ajustes efectivos.
 * La zona horaria solo se guarda si $puede_zona es true.
 * Lanza InvalidArgumentException si algún valor no es válido.
 */
function ajustes_guardar(int $id_usuario, array $d, bool $puede_zona): array {
    $actual = ajustes_usuario($id_usuario);

    $idioma = $d['idioma']        ?? $actual['idioma'];
    $tema   = $d['tema']          ?? $actual['tema'];
    $fhora  = (string)($d['formato_hora']  ?? $actual['formato_hora']);
    $ffecha = $d['formato_fecha'] ?? $actual['formato_fecha'];
    $zona   = $d['zona_horaria']  ?? $actual['zona_horaria'];

    if (!in_array($idioma, IDIOMAS_VALIDOS, true))  throw new InvalidArgumentException('Idioma no válido');
    if (!in_array($tema, TEMAS_VALIDOS, true))      throw new InvalidArgumentException('Tema no válido');
    if (!in_array($fhora, FORMATOS_HORA, true))     throw new InvalidArgumentException('Formato de hora no válido');
    if (!in_array($ffecha, FORMATOS_FECHA, true))   throw new InvalidArgumentException('Formato de fecha no válido');
    if (!in_array($zona, ZONAS_HORARIAS, true))     throw new InvalidArgumentException('Zona horaria no válida');

    // Se comprueba el permiso ANTES de guardar: antes se guardaban las preferencias y luego se rechazaba la zona
    if ($zona !== $actual['zona_horaria'] && !$puede_zona) {
        throw new RuntimeException('Solo un administrador puede cambiar la zona horaria del sistema.');
    }

    $pdo = db();
    $pdo->prepare(
        'INSERT INTO preferencias_usuario (id_usuario, idioma, tema, formato_hora, formato_fecha)
         VALUES (?,?,?,?,?)
         ON DUPLICATE KEY UPDATE idioma=VALUES(idioma), tema=VALUES(tema),
                                 formato_hora=VALUES(formato_hora), formato_fecha=VALUES(formato_fecha)'
    )->execute([$id_usuario, $idioma, $tema, $fhora, $ffecha]);

    if ($zona !== $actual['zona_horaria']) {
        $pdo->prepare(
            "INSERT INTO configuracion (clave, valor) VALUES ('zona_horaria', ?)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)"
        )->execute([$zona]);
    }
    return ajustes_usuario($id_usuario);
}
