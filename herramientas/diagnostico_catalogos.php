<?php
/**
 * Seguriti - Diagnóstico de especialidades, grupos y turnos (solo lectura)
 *
 * Muestra qué hay REALMENTE en la base de datos que usa el prototipo y señala
 * incoherencias (turno que no corresponde al grupo, especialidades sin alumnos, etc.).
 * No modifica nada.
 *
 * USO: http://localhost/seguriti/herramientas/diagnostico_catalogos.php
 * SEGURIDAD: solo funciona desde localhost Y con sesión de admin/directivo.
 * BORRA este archivo antes de publicar el sistema.
 */
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Acceso denegado: esta herramienta solo funciona en localhost.');
}
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_login();
if (!in_array(usuario_sesion()['rol'] ?? '', ['admin', 'directivo'], true)) {
    http_response_code(403);
    exit('Acceso denegado: solo admin/directivo puede ver este diagnóstico.');
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function turno_por_letra(string $g): ?string {
    $l = substr(strtoupper(trim($g)), -1);
    return $l === 'V' ? 'Vespertino' : ($l === 'M' ? 'Matutino' : null);
}

$pdo = db();
$esp = $pdo->query(
    "SELECT e.id_especialidad, e.nombre, e.clave, COUNT(a.id_alumno) AS alumnos
       FROM especialidades e LEFT JOIN alumnos a ON a.id_especialidad = e.id_especialidad AND a.activo = 1
      GROUP BY e.id_especialidad, e.nombre, e.clave ORDER BY e.nombre"
)->fetchAll();

$tieneGrupos = true;
try { $pdo->query('SELECT 1 FROM grupos LIMIT 1'); } catch (Throwable $x) { $tieneGrupos = false; }

$grupos = $pdo->query(
    $tieneGrupos
    ? "SELECT UPPER(TRIM(a.grupo)) AS grupo, g.turno AS turno_grupo,
              SUM(a.turno='Matutino') AS alumnos_mat, SUM(a.turno='Vespertino') AS alumnos_vesp, COUNT(*) AS total
         FROM alumnos a LEFT JOIN grupos g ON g.grupo = UPPER(TRIM(a.grupo))
        WHERE a.activo = 1 GROUP BY UPPER(TRIM(a.grupo)), g.turno ORDER BY 1"
    : "SELECT UPPER(TRIM(grupo)) AS grupo, NULL AS turno_grupo,
              SUM(turno='Matutino') AS alumnos_mat, SUM(turno='Vespertino') AS alumnos_vesp, COUNT(*) AS total
         FROM alumnos WHERE activo = 1 GROUP BY UPPER(TRIM(grupo)) ORDER BY 1"
)->fetchAll();

$huerfanos = (int)$pdo->query(
    "SELECT COUNT(*) FROM alumnos a LEFT JOIN especialidades e ON e.id_especialidad = a.id_especialidad
      WHERE e.id_especialidad IS NULL"
)->fetchColumn();

$avisos = [];
if (!$tieneGrupos) $avisos[] = 'Aún no existe la tabla «grupos». Se creará sola al abrir la sección Alumnos del panel (o ejecuta migracion_grupos.sql).';
if ($huerfanos)    $avisos[] = "$huerfanos alumno(s) apuntan a una especialidad que ya no existe en el catálogo.";
$nombres = array_map(fn($r) => mb_strtolower(trim($r['nombre'])), $esp);
if (count($nombres) !== count(array_unique($nombres))) $avisos[] = 'Hay especialidades repetidas en el catálogo (mismo nombre).';
foreach ($grupos as $g) {
    $sug = turno_por_letra($g['grupo']);
    $reg = $g['turno_grupo'];
    if ($reg && $sug && $reg !== $sug)
        $avisos[] = "El grupo {$g['grupo']} está registrado como $reg, pero su letra final sugiere $sug.";
    $desalineados = $reg === 'Vespertino' ? (int)$g['alumnos_mat'] : ($reg === 'Matutino' ? (int)$g['alumnos_vesp'] : 0);
    if ($desalineados > 0)
        $avisos[] = "$desalineados alumno(s) del grupo {$g['grupo']} tienen guardado un turno distinto al del grupo ($reg). "
                  . "El panel ya muestra el del grupo y lo alinea solo al abrir Alumnos.";
}
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Diagnóstico - Seguriti</title>
<style>
 body{font-family:system-ui,sans-serif;max-width:860px;margin:32px auto;padding:0 16px;color:#222}
 table{border-collapse:collapse;width:100%;margin:8px 0 24px;font-size:14px}
 th,td{border:1px solid #ddd;padding:6px 10px;text-align:left} th{background:#f3f4f6}
 .warn{background:#fff4e5;border-left:4px solid #f59e0b;padding:8px 12px;margin:6px 0}
 .ok{background:#ecfdf5;border-left:4px solid #10b981;padding:8px 12px}
 code{background:#f3f4f6;padding:1px 5px;border-radius:4px}
</style></head><body>
<h1>Diagnóstico de catálogos</h1>
<p>Base de datos que usa el prototipo: <code><?= e(DB_NAME) ?></code> en <code><?= e(DB_HOST) ?></code>
 (definida en <code>includes/config.php</code>). Si en phpMyAdmin editas otra base distinta, los cambios no se verán aquí.</p>

<h2>Avisos</h2>
<?php if ($avisos): foreach ($avisos as $a): ?><div class="warn"><?= e($a) ?></div><?php endforeach;
else: ?><div class="ok">Sin incoherencias detectadas.</div><?php endif; ?>

<h2>Especialidades (tabla <code>especialidades</code>)</h2>
<p>Estas son exactamente las opciones que muestra el formulario de alumnos.</p>
<table><tr><th>ID</th><th>Nombre</th><th>Clave</th><th>Alumnos activos</th></tr>
<?php foreach ($esp as $r): ?><tr><td><?= e($r['id_especialidad']) ?></td><td><?= e($r['nombre']) ?></td><td><?= e($r['clave']) ?></td><td><?= e($r['alumnos']) ?></td></tr><?php endforeach; ?>
</table>

<h2>Grupos y turnos</h2>
<table><tr><th>Grupo</th><th>Turno registrado del grupo</th><th>Alumnos</th><th>Turno en cada alumno (Mat. / Vesp.)</th><th>Sugerido por la letra</th></tr>
<?php foreach ($grupos as $g): ?><tr><td><?= e($g['grupo']) ?></td><td><?= e($g['turno_grupo'] ?? '— sin registrar —') ?></td><td><?= e($g['total']) ?></td><td><?= e($g['alumnos_mat']) ?> / <?= e($g['alumnos_vesp']) ?></td><td><?= e(turno_por_letra($g['grupo']) ?? '—') ?></td></tr><?php endforeach; ?>
</table>
</body></html>
