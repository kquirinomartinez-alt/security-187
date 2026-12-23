<?php
// ============================================================
// SECURITY — Prepara el .zip de una versión nueva para publicarla en GitHub.
//   C:\xampp\php\php.exe herramientas\armar_version.php 3.3.0
//
// 1. Revisa que los .php no tengan errores de sintaxis.
// 2. Revisa que no se vaya ninguna clave ni dato de alumnos, tutores o usuarios.
// 3. Escribe el número de versión y arma security187_X.Y.Z.zip
// NO publica nada: el .zip se sube a mano en Releases, con la etiqueta vX.Y.Z.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/actualizador.php';
require_once __DIR__ . '/privacidad.php';

function salir(string $m): never { fwrite(STDERR, "\nNO se armó la versión: $m\n"); exit(1); }

$version = $argv[1] ?? '';
if (!preg_match('/^\d+\.\d+\.\d+$/D', $version)) salir('escribe el número, por ejemplo: armar_version.php 3.3.0');
if (version_compare($version, SECURITY_VERSION, '<')) salir("la versión actual ya es " . SECURITY_VERSION);
$salida = rtrim(str_replace('\\', '/', $argv[2] ?? act_xampp() . '/respaldos/versiones'), '/');
$zip = "$salida/security187_$version.zip";
if (is_file($zip)) salir("ya existe $zip. Bórralo si quieres volver a armarla.");

$raiz = act_raiz();
$archivos = array_values(array_diff(act_archivos_programa(), [ACT_MANIFIESTO]));

// 1. Sintaxis
foreach ($archivos as $r) {
    if (!str_ends_with($r, '.php')) continue;
    exec('"' . PHP_BINARY . '" -l "' . "$raiz/$r" . '" 2>&1', $txt, $cod);
    if ($cod !== 0) salir("error de sintaxis en $r\n" . implode("\n", $txt));
    $txt = [];
}

// 2. Claves y datos personales
$fallas = buscar_privados(array_combine($archivos, array_map(fn($r) => file_get_contents("$raiz/$r"), $archivos)));
if ($fallas) salir("hay datos privados\n  - " . implode("\n  - ", $fallas));

// 3. Versión, lista de archivos y zip
$vf = "$raiz/includes/version.php";
file_put_contents($vf, preg_replace("/SECURITY_VERSION = '[^']*'/", "SECURITY_VERSION = '$version'", file_get_contents($vf)));
$lista = [];
foreach ($archivos as $r) $lista[$r] = hash_file('sha256', "$raiz/$r");
act_guardar_json("$raiz/" . ACT_MANIFIESTO, ['version' => $version, 'php' => '8.0', 'archivos' => $lista]);

if (!is_dir($salida)) mkdir($salida, 0775, true);
$p = new PharData($zip, 0, null, Phar::ZIP);
foreach ([...$archivos, ACT_MANIFIESTO] as $r) $p->addFile("$raiz/$r", $r);
$p->compressFiles(Phar::GZ);
unset($p);

echo "Versión $version lista: ", count($lista) + 1, " archivos, ", round(filesize($zip) / 1024), " KB\n$zip\nSHA-256: ", hash_file('sha256', $zip), "\n";
echo "\nPara publicarla: GitHub → Releases → Draft a new release, etiqueta v$version, adjunta ese .zip y escribe las notas.\n";
