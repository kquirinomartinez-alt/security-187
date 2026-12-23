<?php
// ============================================================
// SECURITY — Carga masiva de fotos de alumnos
//
// Permite subir muchas fotos de golpe, siempre y cuando cada
// archivo se llame EXACTAMENTE como el número de control del
// alumno. Por ejemplo:
//
//   24000000000000.jpg   →  se asigna al alumno con ese
//                            numero_control en la base de datos
//
// Uso:
//   1. Coloca todas las fotos en la carpeta "pendientes/"
//      (créala junto a este archivo si no existe)
//   2. Abre este archivo desde el navegador:
//      http://localhost/seguriti/herramientas/carga_masiva_fotos.php
//   3. Revisa el resultado: cuántas se asignaron y cuáles no
//      coincidieron con ningún alumno
// ============================================================

require_once __DIR__ . '/../includes/auth.php';
require_login(); // Solo usuarios logueados pueden usar esta herramienta

// Solo admin/directivo puede hacer carga masiva
if (!puede_editar('alumnos')) {
    die('No tienes permiso para usar esta herramienta.');
}

$pendientes_dir = __DIR__ . '/pendientes/';
if (!is_dir($pendientes_dir)) {
    mkdir($pendientes_dir, 0755, true);
}

// Crear la carpeta destino si no existe (evita el error "No such file or directory")
if (!is_dir(UPLOAD_DIR)) {
    mkdir(UPLOAD_DIR, 0755, true);
}

$resultados = [];
$procesado = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['procesar'])) {   // POST: abrir la página no modifica nada
    $procesado = true;
    $pdo = db();
    $archivos = glob($pendientes_dir . '*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE);

    foreach ($archivos as $ruta_archivo) {
        $nombre_archivo = basename($ruta_archivo);
        $numero_control = pathinfo($nombre_archivo, PATHINFO_FILENAME);
        $extension      = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));
        $extension      = $extension === 'jpeg' ? 'jpg' : $extension;

        // Buscar al alumno por su número de control
        $stmt = $pdo->prepare("SELECT id_alumno, nombre, apellido_paterno FROM alumnos WHERE numero_control = ?");
        $stmt->execute([$numero_control]);
        $alumno = $stmt->fetch();

        if (!$alumno) {
            $resultados[] = [
                'archivo' => $nombre_archivo,
                'estado'  => 'no_encontrado',
                'detalle' => "Ningún alumno tiene el número de control '{$numero_control}'",
            ];
            continue;
        }

        // Validar tamaño
        if (filesize($ruta_archivo) > MAX_FILE_SIZE) {
            $resultados[] = [
                'archivo' => $nombre_archivo,
                'estado'  => 'error',
                'detalle' => 'La imagen pesa más de 2 MB',
            ];
            continue;
        }

        // Validar que de verdad sea una imagen (no basta con que el nombre termine en .jpg)
        $info = @getimagesize($ruta_archivo);
        $ext  = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2] ?? 0] ?? null;
        if (!$ext) {
            $resultados[] = [
                'archivo' => $nombre_archivo,
                'estado'  => 'error',
                'detalle' => 'El archivo no es una imagen válida (JPG, PNG o WEBP)',
            ];
            continue;
        }

        // Mismo esquema de nombre que el formulario de alumnos (con marca de tiempo: el navegador no muestra la foto vieja)
        $nombre_final = 'alumno_' . preg_replace('/[^a-z0-9]/i', '_', $numero_control) . '_' . time() . '.' . $ext;
        $destino      = UPLOAD_DIR . $nombre_final;

        // Foto anterior del alumno, para borrarla si el cambio sale bien
        $ant = $pdo->prepare("SELECT foto FROM alumnos WHERE id_alumno = ?");
        $ant->execute([$alumno['id_alumno']]);
        $foto_anterior = $ant->fetchColumn() ?: null;

        if (@copy($ruta_archivo, $destino)) {
            $update = $pdo->prepare("UPDATE alumnos SET foto = ? WHERE id_alumno = ?");
            $update->execute([UPLOAD_URL . $nombre_final, $alumno['id_alumno']]);

            if ($foto_anterior) {
                $viejo = basename(parse_url($foto_anterior, PHP_URL_PATH) ?: '');
                if (preg_match('/^alumno_[\w.-]+$/', $viejo) && $viejo !== $nombre_final && is_file(UPLOAD_DIR . $viejo)) {
                    @unlink(UPLOAD_DIR . $viejo);
                }
            }

            $resultados[] = [
                'archivo' => $nombre_archivo,
                'estado'  => 'ok',
                'detalle' => "Asignada a {$alumno['nombre']} {$alumno['apellido_paterno']}",
            ];

            // Borrar el archivo ya procesado de "pendientes/"
            unlink($ruta_archivo);
        } else {
            $resultados[] = [
                'archivo' => $nombre_archivo,
                'estado'  => 'error',
                'detalle' => 'No se pudo copiar el archivo (revisa permisos de la carpeta imagenes/)',
            ];
        }
    }
}

// Contar archivos pendientes actuales
$pendientes_actuales = glob($pendientes_dir . '*.{jpg,jpeg,png,JPG,JPEG,PNG}', GLOB_BRACE);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Carga masiva de fotos — SECURITY</title>
<style>
  body { font-family: Arial, sans-serif; background: #f4f5f7; padding: 2rem; color: #222; }
  .card { background: white; border-radius: 10px; padding: 1.5rem 2rem; max-width: 800px; margin: 0 auto 1.5rem; box-shadow: 0 1px 4px rgba(0,0,0,.08); }
  h1 { font-size: 1.4rem; margin-bottom: .25rem; }
  .sub { color: #666; font-size: .9rem; margin-bottom: 1.5rem; }
  table { width: 100%; border-collapse: collapse; font-size: .85rem; }
  th { text-align: left; padding: .5rem; background: #f0f0f0; font-size: .75rem; text-transform: uppercase; }
  td { padding: .5rem; border-bottom: 1px solid #eee; }
  .badge { padding: .2rem .6rem; border-radius: 99px; font-size: .75rem; font-weight: 600; }
  .ok { background: #dcfce7; color: #15803d; }
  .error, .no_encontrado { background: #fee2e2; color: #b91c1c; }
  .btn { display: inline-block; background: #1d4ed8; color: white; padding: .6rem 1.2rem; border-radius: 8px; text-decoration: none; font-weight: 600; }
  .btn:hover { background: #1e40af; }
  code { background: #f0f0f0; padding: .1rem .4rem; border-radius: 4px; }
  ol { padding-left: 1.3rem; line-height: 1.6; }
</style>
</head>
<body>

<div class="card">
  <h1>📤 Carga masiva de fotos de alumnos</h1>
  <p class="sub">Asigna fotos a muchos alumnos de golpe usando el número de control como nombre de archivo.</p>

  <ol>
    <li>Sube tus fotos a la carpeta <code>herramientas/pendientes/</code> por FTP, SCP, o copiándolas directo en el servidor.</li>
    <li>Cada foto debe llamarse exactamente como el número de control, por ejemplo: <code>24000000000000.jpg</code></li>
    <li>Da clic en el botón de abajo para procesarlas todas.</li>
  </ol>

  <p><strong><?= count($pendientes_actuales) ?></strong> foto(s) esperando en la carpeta <code>pendientes/</code></p>

  <form method="post"><input type="hidden" name="procesar" value="1">
    <button class="btn" type="submit" style="border:0;cursor:pointer;font-size:1rem">Procesar fotos pendientes</button></form>
</div>

<?php if ($procesado): ?>
<div class="card">
  <h1>Resultado del procesamiento</h1>
  <p class="sub"><?= count($resultados) ?> archivo(s) procesados</p>

  <?php if (empty($resultados)): ?>
    <p>No había fotos pendientes para procesar.</p>
  <?php else: ?>
  <table>
    <thead>
      <tr><th>Archivo</th><th>Estado</th><th>Detalle</th></tr>
    </thead>
    <tbody>
      <?php foreach ($resultados as $r): ?>
      <tr>
        <td><?= htmlspecialchars($r['archivo']) ?></td>
        <td><span class="badge <?= $r['estado'] ?>"><?= strtoupper($r['estado']) ?></span></td>
        <td><?= htmlspecialchars($r['detalle']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php endif; ?>

</body>
</html>
