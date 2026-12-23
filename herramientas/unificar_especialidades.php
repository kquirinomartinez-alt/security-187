<?php
/**
 * Seguriti - Unificar especialidades repetidas por grupo (con vista previa)
 *
 * Si el catálogo tiene entradas como «Programación 5AM» y «Programación 5AV» (la especialidad
 * mezclada con semestre y grupo), esta herramienta las deja como una sola: «Programación»,
 * y reasigna a los alumnos. El semestre y el grupo ya se guardan aparte en cada alumno.
 *
 * 1) Abre la página: solo MUESTRA lo que haría (no cambia nada).
 * 2) Si estás de acuerdo, marca la casilla y presiona «Aplicar».
 *
 * SEGURIDAD: solo funciona desde localhost Y con sesión de administrador
 * (modifica y borra datos reales). BORRA este archivo cuando termines.
 */
if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Acceso denegado: esta herramienta solo funciona en localhost.');
}
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/auth.php';
require_login();
if (!es_admin_sistema()) {
    http_response_code(403);
    exit('Acceso denegado: solo el administrador puede usar esta herramienta.');
}

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** «Programación 5AM» → «Programación» (quita al final un semestre 1-6 seguido de 1-2 letras). */
function nombre_base(string $n): string {
    return trim(preg_replace('/\s+[1-6]\s*[A-Za-zÑñ]{1,2}$/u', '', trim($n)));
}

$pdo = db();
$rows = $pdo->query(
    "SELECT e.id_especialidad AS id, e.nombre, e.clave, COUNT(a.id_alumno) AS alumnos
       FROM especialidades e LEFT JOIN alumnos a ON a.id_especialidad = e.id_especialidad
      WHERE e.clave <> 'CB'
      GROUP BY e.id_especialidad, e.nombre, e.clave ORDER BY e.id_especialidad"
)->fetchAll();

// Agrupa por nombre base (sin distinguir mayúsculas)
$grupos = [];
foreach ($rows as $r) {
    $base = nombre_base($r['nombre']);
    $grupos[mb_strtolower($base)][] = $r + ['base' => $base];
}

// Plan: en cada grupo se conserva una entrada (la que ya se llama igual que el nombre base; si no, la de menor id)
$plan = [];
foreach ($grupos as $miembros) {
    $base = $miembros[0]['base'];
    $canon = null;
    foreach ($miembros as $m) if ($m['nombre'] === $base) { $canon = $m; break; }
    $canon ??= $miembros[0];
    $otros = array_values(array_filter($miembros, fn($m) => $m['id'] !== $canon['id']));
    if ($canon['nombre'] !== $base || $otros) $plan[] = ['base' => $base, 'canon' => $canon, 'otros' => $otros];
}

$resultado = null;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !empty($_POST['confirmar']) && $plan) {
    try {
        $pdo->beginTransaction();
        $mover = $pdo->prepare('UPDATE alumnos SET id_especialidad = ? WHERE id_especialidad = ?');
        $borrar = $pdo->prepare('DELETE FROM especialidades WHERE id_especialidad = ?');
        $renombrar = $pdo->prepare('UPDATE especialidades SET nombre = ? WHERE id_especialidad = ?');
        foreach ($plan as $p) {
            foreach ($p['otros'] as $o) { $mover->execute([$p['canon']['id'], $o['id']]); $borrar->execute([$o['id']]); }
            if ($p['canon']['nombre'] !== $p['base']) $renombrar->execute([$p['base'], $p['canon']['id']]);
        }
        $pdo->commit();
        $resultado = 'Listo: las especialidades quedaron unificadas.';
        $plan = [];
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $resultado = 'No se aplicó ningún cambio: ' . $ex->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Unificar especialidades - Seguriti</title>
<style>
 body{font-family:system-ui,sans-serif;max-width:860px;margin:32px auto;padding:0 16px;color:#222}
 table{border-collapse:collapse;width:100%;margin:8px 0 20px;font-size:14px}
 th,td{border:1px solid #ddd;padding:6px 10px;text-align:left} th{background:#f3f4f6}
 .warn{background:#fff4e5;border-left:4px solid #f59e0b;padding:8px 12px;margin:10px 0}
 .ok{background:#ecfdf5;border-left:4px solid #10b981;padding:8px 12px;margin:10px 0}
 button{padding:9px 18px;font-size:15px;cursor:pointer}
</style></head><body>
<h1>Unificar especialidades</h1>
<?php if ($resultado): ?><div class="<?= str_starts_with($resultado, 'Listo') ? 'ok' : 'warn' ?>"><?= e($resultado) ?></div><?php endif; ?>

<?php if (!$plan): ?>
  <div class="ok">No hay especialidades repetidas por semestre/grupo. No hay nada que unificar.</div>
<?php else: ?>
  <p>Esto es lo que se haría <b>si aplicas</b> (por ahora no se ha cambiado nada):</p>
  <table><tr><th>Quedará como</th><th>Entradas actuales que se unifican</th><th>Alumnos afectados</th></tr>
  <?php foreach ($plan as $p):
        $todas = array_merge([$p['canon']], $p['otros']);
        $n = array_sum(array_column($todas, 'alumnos')); ?>
    <tr><td><b><?= e($p['base']) ?></b></td>
        <td><?= e(implode(' · ', array_map(fn($m) => $m['nombre'] . " (id {$m['id']}, {$m['alumnos']} alumnos)", $todas))) ?></td>
        <td><?= e($n) ?></td></tr>
  <?php endforeach; ?></table>
  <div class="warn">Los alumnos pasan a la especialidad unificada; su semestre y su grupo no se tocan. Haz una copia de la base de datos antes (phpMyAdmin → Exportar).</div>
  <form method="post">
    <label><input type="checkbox" name="confirmar" value="1" required> Revisé la lista y quiero aplicar los cambios</label><br><br>
    <button type="submit">Aplicar</button>
  </form>
<?php endif; ?>
</body></html>
