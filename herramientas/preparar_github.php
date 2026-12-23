<?php
// ============================================================
// SECURITY — Arma la carpeta limpia que se sube al repositorio de GitHub.
//   C:\xampp\php\php.exe herramientas\preparar_github.php "C:\ruta\de\la\carpeta"
//
// Copia solo el código. Quita la clave del gateway, crea config.ejemplo.php sin claves y la
// estructura de la base SIN datos de personas. Revisa todo antes de escribir; si encuentra algo privado, no copia nada.
// NO sube nada a internet.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/config.php';
require_once dirname(__DIR__) . '/includes/actualizador.php';
require_once __DIR__ . '/privacidad.php';

function salir(string $m): never { fwrite(STDERR, "\nNO se preparó la carpeta: $m\n"); exit(1); }

const MARCA = '# Carpeta generada por herramientas/preparar_github.php';
$destino = rtrim(str_replace('\\', '/', $argv[1] ?? ''), '/');
if ($destino === '') salir('escribe la carpeta de destino.');
$raiz = act_raiz();
if (stripos("$destino/", "$raiz/") === 0) salir('la carpeta no puede estar dentro del sistema.');
if (is_dir($destino) && count(scandir($destino)) > 2 && !str_starts_with((string)@file_get_contents("$destino/.gitignore"), MARCA)) {
    salir('esa carpeta ya tiene otros archivos. Usa una vacía.');
}

/** Todos los archivos de una carpeta, con ruta relativa. */
function archivos_de(string $base, string $carpeta): array {
    $l = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$base/$carpeta", FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile()) $l[] = ltrim(substr(str_replace('\\', '/', $f->getPathname()), strlen($base)), '/');
    }
    return $l;
}

// 1. Qué se copia: el programa, la parte de la Raspberry y la instalación
$lista = array_diff(act_archivos_programa(), [ACT_MANIFIESTO]);
foreach (['raspberry_gateway', 'raspberry_tablero', 'instalacion'] as $c) $lista = [...$lista, ...archivos_de($raiz, $c)];
$lista = array_filter($lista, fn($r) => !str_contains($r, '__pycache__'));
$lista = [...$lista, 'imagenes/.htaccess', 'herramientas/pendientes/.htaccess'];

// 2. Contenido de cada archivo
$sal = [];
foreach ($lista as $r) if (is_file("$raiz/$r")) $sal[$r] = file_get_contents("$raiz/$r");
$sal['raspberry_gateway/security-gateway.service'] =
    preg_replace('/^(Environment=GATEWAY_TOKEN=).*$/m', '${1}CAMBIA_ESTA_CLAVE', $sal['raspberry_gateway/security-gateway.service']);

$c = file_get_contents("$raiz/includes/config.php");
$c = preg_replace("/^define\('VERSION',.*\R\R?/m", '', $c);          // la versión está en includes/version.php
$c = preg_replace("/(define\('RASPBERRY_GATEWAY_IP',\s*)'[^']*'\);.*$/m", "$1'192.168.1.50');", $c);
foreach (['DB_PASS' => '', 'RASPBERRY_GATEWAY_TOKEN' => '', 'SMS_ACCOUNT_SID' => 'ACxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
          'SMS_AUTH_TOKEN' => 'xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'SMS_FROM_NUMBER' => '+521XXXXXXXXXX'] as $k => $v) {
    $c = preg_replace("/(define\('$k',\s*)'[^']*'/", "$1'$v'", $c);
}
$c = preg_replace("/(define\('SMS_PROVIDER',\s*)'[^']*'/", "$1'dummy'", $c);     // sin Raspberry configurada no manda nada
$sal['includes/config.ejemplo.php'] = preg_replace('/(Configuración global)/u', '$1 (EJEMPLO: cópialo como config.php y pon tus datos)', $c, 1);

foreach (['README.md' => 'README.md', 'gitignore.txt' => '.gitignore'] as $de => $a) $sal[$a] = file_get_contents("$raiz/instalacion/github/$de");
if (!str_starts_with($sal['.gitignore'], MARCA)) salir('a gitignore.txt le falta su primera línea.');

// 3. Estructura de la base, sin alumnos, registros ni usuarios. Solo los catálogos del plantel.
$tmp = sys_get_temp_dir() . '/security_estructura.sql';
$sql = "-- SECURITY 187 — Estructura de la base de datos (sin datos de personas)\n-- Se importa en una base vacía llamada cbtis187 con cotejamiento utf8mb4_unicode_ci\n\n";
act_mysql('mysqldump', ['--no-data', '--skip-comments', '--skip-add-drop-table', "--result-file=$tmp", DB_NAME]);
$sql .= preg_replace('/ AUTO_INCREMENT=\d+/', '', file_get_contents($tmp));
act_mysql('mysqldump', ['--no-create-info', '--skip-comments', '--complete-insert', "--result-file=$tmp", DB_NAME, 'especialidades', 'grupos', 'semestres']);
$sql .= "\n-- Catálogos\n" . file_get_contents($tmp);
unlink($tmp);
$sal['base_de_datos/estructura.sql'] = str_replace("\r\n", "\n", $sql);

// 4. Revisar ANTES de escribir: si algo privado se coló, no llega a salir de aquí
$mal = buscar_privados($sal);
if ($mal) salir("hay datos privados\n  - " . implode("\n  - ", $mal));

// 5. Escribir y quitar lo que ya no exista en el sistema (sin tocar .git)
foreach ($sal as $r => $t) {
    if (!is_dir(dirname("$destino/$r"))) mkdir(dirname("$destino/$r"), 0775, true);
    file_put_contents("$destino/$r", $t);
}
foreach (archivos_de($destino, '') as $r) if (!str_starts_with($r, '.git/') && !isset($sal[$r])) unlink("$destino/$r");

ksort($sal);
echo "Carpeta lista: $destino\n", count($sal), " archivos, ", round(array_sum(array_map('strlen', $sal)) / 1024), " KB\nSin claves ni datos de personas (", count(privados_reales()), " valores revisados)\n\n";
foreach (array_keys($sal) as $r) echo "  $r\n";
