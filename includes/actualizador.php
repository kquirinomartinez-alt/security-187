<?php
// ============================================================
// SECURITY — Actualizaciones (Ajustes → Actualizaciones, solo rol admin)
//
// Las versiones se publican como "Releases" en GitHub:
//   etiqueta  v3.3.0
//   adjunto   security187_3.3.0.zip   (lo arma herramientas/armar_version.php)
//
// Orden al instalar: descargar → comprobar SHA-256 → revisar cada archivo → respaldar
// archivos y base → modo mantenimiento → reemplazar → migraciones → probar que abre.
// Si algo falla después de empezar a reemplazar, se regresa todo a como estaba.
//
// NUNCA se tocan: includes/config.php, certificados y llaves, imagenes/ ni herramientas/pendientes/.
// ============================================================
require_once __DIR__ . '/version.php';

// Se pueden cambiar en config.php (por ejemplo, para probar sin GitHub)
defined('ACTUALIZADOR_REPO')      || define('ACTUALIZADOR_REPO', 'kquirinomartinez-alt/security-187');
defined('ACTUALIZADOR_API')       || define('ACTUALIZADOR_API', 'https://api.github.com/repos/');
defined('ACTUALIZADOR_DESCARGAS') || define('ACTUALIZADOR_DESCARGAS', 'https://github.com/' . ACTUALIZADOR_REPO . '/releases/download/');

const ACT_MAX_BYTES      = 50 * 1024 * 1024;
const ACT_CARPETAS       = ['assets', 'includes', 'herramientas', 'migraciones'];
const ACT_EXTENSIONES    = ['php', 'js', 'css', 'png', 'jpg', 'svg', 'ico', 'webp', 'woff2', 'json', 'sql', 'htaccess', 'gitkeep'];
const ACT_MANIFIESTO     = 'includes/manifiesto.json';
const ACT_MANTENIMIENTO  = __DIR__ . '/mantenimiento.flag';

/** Error con un mensaje que sí se le puede mostrar a la persona. */
class ActualizadorError extends RuntimeException {}

// ── Rutas ───────────────────────────────────────────────────────
function act_raiz(): string { return str_replace('\\', '/', dirname(__DIR__)); }

/** Carpeta de XAMPP (la que contiene htdocs, mysql y php). */
function act_xampp(): string {
    $r = act_raiz();
    $p = stripos($r, '/htdocs/');
    if ($p === false) throw new ActualizadorError('El sistema no está dentro de la carpeta htdocs de XAMPP.');
    return substr($r, 0, $p);
}

/** Carpeta de respaldos. Va FUERA de htdocs: el respaldo de la base trae datos de alumnos. */
function act_respaldos(): string {
    $dir = defined('ACTUALIZADOR_RESPALDOS') ? ACTUALIZADOR_RESPALDOS : act_xampp() . '/respaldos/actualizaciones';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        throw new ActualizadorError("No se pudo crear la carpeta de respaldos: $dir");
    }
    return $dir;
}

function act_protegida(string $ruta): bool {
    $r = strtolower($ruta);
    return $r === 'includes/config.php'
        || $r === 'includes/mantenimiento.flag'
        || (bool)preg_match('/\.(crt|key|pem)$/', $r)
        || str_starts_with($r, 'imagenes/')
        || str_starts_with($r, 'herramientas/pendientes/');
}

/** Solo se aceptan rutas simples, dentro de las carpetas del programa y que no estén protegidas. */
function act_ruta_valida(string $ruta): bool {
    if (!preg_match('#^[A-Za-z0-9_.\-]+(/[A-Za-z0-9_.\-]+)*$#D', $ruta) || act_protegida($ruta)) return false;
    $partes = explode('/', $ruta);
    foreach ($partes as $p) {
        if (str_ends_with($p, '.') || preg_match('/^(con|prn|aux|nul|com\d|lpt\d)(\.|$)/i', $p)) return false;
    }
    if (count($partes) > 1 && !in_array($partes[0], ACT_CARPETAS, true)) return false;
    return in_array(strtolower(pathinfo($ruta, PATHINFO_EXTENSION)), ACT_EXTENSIONES, true);
}

/** Archivos del programa que hay ahora en disco (sin los protegidos). */
function act_archivos_programa(): array {
    $raiz = act_raiz(); $lista = [];
    foreach (scandir($raiz) as $f) if (is_file("$raiz/$f") && act_ruta_valida($f)) $lista[] = $f;
    foreach (ACT_CARPETAS as $c) {
        if (!is_dir("$raiz/$c")) continue;
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$raiz/$c", FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $r = substr(str_replace('\\', '/', $f->getPathname()), strlen($raiz) + 1);
            if ($f->isFile() && act_ruta_valida($r)) $lista[] = $r;
        }
    }
    sort($lista);
    return $lista;
}

function act_leer_json(string $archivo): ?array {
    $t = @file_get_contents($archivo);
    $d = $t === false ? null : json_decode($t, true);
    return is_array($d) ? $d : null;
}
function act_guardar_json(string $archivo, array $d): void {
    file_put_contents($archivo, json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
}

/** Copia sin dejar nunca un archivo a medias: escribe aparte y luego lo cambia de nombre. */
function act_copiar(string $de, string $a): void {
    $dir = dirname($a);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) throw new RuntimeException("No se pudo crear $dir");
    $tmp = "$a.nuevo";
    if (!@copy($de, $tmp)) throw new RuntimeException("No se pudo escribir $a");
    for ($i = 0; $i < 10; $i++) {               // Windows lo niega si alguien está leyendo el archivo en ese instante
        if (@rename($tmp, $a)) return;
        // PHP mantiene abierto el archivo que está ejecutando (api.php durante la instalación): ese no se
        // puede cambiar de nombre, pero sí escribirle encima. Se hace en mantenimiento, con nadie usándolo.
        if (is_file($a) && @copy($tmp, $a) && hash_file('sha256', $a) === hash_file('sha256', $tmp)) { @unlink($tmp); return; }
        usleep(100000);
    }
    @unlink($tmp);
    throw new RuntimeException("No se pudo reemplazar $a (¿está abierto en otro programa?)");
}

function act_borrar_carpeta(string $dir): void {
    if (!is_dir($dir) || !str_contains(str_replace('\\', '/', $dir), '/tmp_')) return;   // solo carpetas temporales propias
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    @rmdir($dir);
}

// ── GitHub ──────────────────────────────────────────────────────
/** GET con hasta 3 intentos si se corta la conexión. Devuelve [código HTTP, cuerpo]. Con $archivo lo guarda en disco. */
function act_http(string $url, ?string $archivo = null, int $espera = 20): array {
    $solo = str_starts_with($url, 'http://localhost/') ? CURLPROTO_HTTP : CURLPROTO_HTTPS;
    for ($i = 1; ; $i++) {
        $ch = curl_init($url);
        $op = [
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => $solo, CURLOPT_REDIR_PROTOCOLS => $solo,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $espera,
            CURLOPT_USERAGENT => 'SECURITY187-Actualizador',
            CURLOPT_NOPROGRESS => false,
            CURLOPT_PROGRESSFUNCTION => fn($c, $total, $van) => $van > ACT_MAX_BYTES ? 1 : 0,
        ];
        $f = null;
        if ($archivo !== null) { $f = fopen($archivo, 'wb'); $op[CURLOPT_FILE] = $f; }
        else { $op[CURLOPT_RETURNTRANSFER] = true; $op[CURLOPT_HTTPHEADER] = ['Accept: application/vnd.github+json']; }
        curl_setopt_array($ch, $op);
        $cuerpo = curl_exec($ch);
        $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error  = curl_error($ch);
        curl_close($ch);
        if ($f) fclose($f);
        if ($cuerpo !== false && $codigo < 500) return [$codigo, is_string($cuerpo) ? $cuerpo : ''];
        if ($i >= 3) {
            error_log("[SECURITY] actualizador: $url → HTTP $codigo $error");
            throw new ActualizadorError('No se pudo conectar con GitHub. Revisa la conexión a internet e inténtalo de nuevo.');
        }
        sleep($i);
    }
}

/** Última versión publicada, o null si todavía no hay ninguna. */
function act_ultima_publicada(): ?array {
    [$codigo, $cuerpo] = act_http(ACTUALIZADOR_API . ACTUALIZADOR_REPO . '/releases/latest');
    if ($codigo === 404) return null;
    if ($codigo === 403 || $codigo === 429) throw new ActualizadorError('GitHub recibió demasiadas consultas desde esta red. Espera una hora e inténtalo de nuevo.');
    $r = json_decode($cuerpo, true);
    if ($codigo !== 200 || !is_array($r)) throw new ActualizadorError("GitHub respondió algo inesperado (HTTP $codigo).");

    $version = ltrim((string)($r['tag_name'] ?? ''), 'vV');
    if (!preg_match('/^\d+\.\d+(\.\d+)?$/D', $version)) throw new ActualizadorError('La última versión publicada no tiene un número válido (debe ser como v3.3.0).');
    $nombre = "security187_$version.zip";
    foreach ($r['assets'] ?? [] as $a) {
        if (($a['name'] ?? '') !== $nombre) continue;
        $sha = str_starts_with((string)($a['digest'] ?? ''), 'sha256:') ? strtolower(substr($a['digest'], 7)) : '';
        $url = (string)($a['browser_download_url'] ?? '');
        if (!preg_match('/^[0-9a-f]{64}$/D', $sha) || !str_starts_with($url, ACTUALIZADOR_DESCARGAS)) break;
        return [
            'version' => $version, 'notas' => mb_substr((string)($r['body'] ?? ''), 0, 6000),
            'fecha' => (string)($r['published_at'] ?? ''), 'tamano' => (int)($a['size'] ?? 0), 'url' => $url, 'sha256' => $sha,
        ];
    }
    throw new ActualizadorError("La versión $version está publicada, pero le falta el archivo $nombre.");
}

/** Busca y guarda el resultado. En la revisión automática se reutiliza el de la última hora. */
function act_buscar(bool $automatico): array {
    $cache = act_respaldos() . '/ultima_busqueda.json';
    $c = act_leer_json($cache);
    if (!$automatico || !$c || time() - ($c['hora'] ?? 0) > 3600) {
        $c = ['hora' => time(), 'publicada' => act_ultima_publicada()];
        act_guardar_json($cache, $c);
    }
    $p = $c['publicada'];
    return [
        'hora' => $c['hora'],
        'publicada' => $p ? array_intersect_key($p, array_flip(['version', 'notas', 'fecha', 'tamano'])) : null,
        'hay_nueva' => $p !== null && version_compare($p['version'], SECURITY_VERSION, '>'),
        'modificados' => act_modificados(),
    ];
}

/** Archivos cambiados a mano desde que se instaló la versión actual (se perderían al actualizar, quedan en el respaldo). */
function act_modificados(): array {
    $m = act_leer_json(act_raiz() . '/' . ACT_MANIFIESTO);
    $r = [];
    foreach ($m['archivos'] ?? [] as $ruta => $sha) {
        $f = act_raiz() . '/' . $ruta;
        if (is_file($f) && hash_file('sha256', $f) !== $sha) $r[] = $ruta;
    }
    return $r;
}

// ── Base de datos ───────────────────────────────────────────────
/** Ejecuta un programa de MySQL. La contraseña va por variable de entorno, no a la vista en la línea de comandos. */
function act_mysql(string $programa, array $args, ?string $entrada = null): void {
    $exe = act_xampp() . "/mysql/bin/$programa.exe";
    if (!is_file($exe)) throw new RuntimeException("No se encontró $exe");
    $cmd = array_merge([$exe, '--host=' . DB_HOST, '--user=' . DB_USER, '--default-character-set=utf8mb4'], $args);
    $p = proc_open($cmd, [0 => $entrada !== null ? ['file', $entrada, 'r'] : ['pipe', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['pipe', 'w']],
                   $tubos, null, array_merge(getenv(), ['MYSQL_PWD' => DB_PASS]), ['bypass_shell' => true]);
    if (!is_resource($p)) throw new RuntimeException("No se pudo ejecutar $programa");
    if (isset($tubos[0])) fclose($tubos[0]);
    $error = trim((string)stream_get_contents($tubos[2]));
    fclose($tubos[2]);
    if (proc_close($p) !== 0) throw new RuntimeException("$programa: " . ($error ?: 'terminó con error'));
}

function act_respaldar_base(string $archivo): void {
    act_mysql('mysqldump', ['--single-transaction', '--routines', '--triggers', "--result-file=$archivo", DB_NAME]);
    $f = @fopen($archivo, 'rb');
    if (!$f) throw new RuntimeException('El respaldo de la base no se creó');
    fseek($f, -200, SEEK_END); $fin = (string)fread($f, 200); fclose($f);
    if (!str_contains($fin, 'Dump completed')) throw new RuntimeException('El respaldo de la base quedó incompleto');
}

function act_tablas(): array { return db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); }

/** Deja la base como en el respaldo. Solo se usa en modo mantenimiento, cuando nadie más está escribiendo. */
function act_restaurar_base(string $archivo, array $tablas_antes): void {
    act_mysql('mysql', [DB_NAME], $archivo);
    foreach (array_diff(act_tablas(), $tablas_antes) as $t) {
        db()->exec('SET FOREIGN_KEY_CHECKS=0');
        db()->exec('DROP TABLE `' . str_replace('`', '``', $t) . '`');
        db()->exec('SET FOREIGN_KEY_CHECKS=1');
    }
}

/** Migraciones de la versión nueva que esta base todavía no tiene. */
function act_migraciones_pendientes(array $archivos): array {
    $m = array_values(array_filter($archivos, fn($r) => preg_match('#^migraciones/\d{3}_[a-z0-9_]+\.sql$#D', $r)));
    if (!$m) return [];
    sort($m);
    $hechas = in_array('migraciones_aplicadas', act_tablas(), true)
        ? db()->query('SELECT archivo FROM migraciones_aplicadas')->fetchAll(PDO::FETCH_COLUMN) : [];
    return array_values(array_diff($m, $hechas));
}

function act_migrar(array $pendientes): void {
    if (!$pendientes) return;
    db()->exec('CREATE TABLE IF NOT EXISTS migraciones_aplicadas (
        archivo VARCHAR(120) NOT NULL PRIMARY KEY, aplicada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach ($pendientes as $m) {
        act_mysql('mysql', [DB_NAME], act_raiz() . '/' . $m);
        db()->prepare('INSERT INTO migraciones_aplicadas (archivo) VALUES (?)')->execute([$m]);
    }
}

// ── Paquete ─────────────────────────────────────────────────────
/** Abre el .zip, revisa TODO antes de usarlo y lo deja en $destino. Devuelve la lista de archivos. */
function act_extraer(string $zip, string $destino, string $version): array {
    try { $phar = new PharData($zip); }
    catch (Throwable $e) { throw new ActualizadorError('El archivo de la actualización está dañado.'); }

    $base = 'phar://' . str_replace('\\', '/', $phar->getPath()) . '/';
    $rutas = []; $total = 0;
    foreach (new RecursiveIteratorIterator($phar) as $f) {
        $ruta = substr(str_replace('\\', '/', $f->getPathname()), strlen($base));
        if (!act_ruta_valida($ruta)) throw new ActualizadorError("La actualización trae un archivo que no está permitido: $ruta");
        $total += $f->getSize();
        if ($total > ACT_MAX_BYTES) throw new ActualizadorError('La actualización es demasiado grande.');
        $rutas[] = $ruta;
    }
    $m = json_decode((string)@file_get_contents($base . ACT_MANIFIESTO), true);
    if (!is_array($m) || !is_array($m['archivos'] ?? null)) throw new ActualizadorError('A la actualización le falta su lista de archivos.');
    if (($m['version'] ?? '') !== $version) throw new ActualizadorError('El contenido no corresponde a la versión publicada.');
    if (version_compare(PHP_VERSION, (string)($m['php'] ?? '8.0'), '<')) throw new ActualizadorError("Esta versión necesita PHP {$m['php']} o más nuevo.");
    if (array_diff($rutas, array_keys($m['archivos']), [ACT_MANIFIESTO]) || array_diff(array_keys($m['archivos']), $rutas)) {
        throw new ActualizadorError('El contenido de la actualización no coincide con su lista de archivos.');
    }
    foreach (['index.php', 'login.php', 'api.php', 'includes/auth.php', 'includes/version.php', 'includes/actualizador.php'] as $r) {
        if (!in_array($r, $rutas, true)) throw new ActualizadorError("A la actualización le falta $r.");
    }
    foreach ($rutas as $r) {
        $a = "$destino/$r";
        if (!is_dir(dirname($a))) mkdir(dirname($a), 0775, true);
        if (!copy($base . $r, $a)) throw new RuntimeException("No se pudo extraer $r");
        if ($r !== ACT_MANIFIESTO && hash_file('sha256', $a) !== $m['archivos'][$r]) throw new ActualizadorError("El archivo $r llegó dañado.");
    }
    if (!str_contains((string)file_get_contents("$destino/includes/version.php"), "SECURITY_VERSION = '$version'")) {
        throw new ActualizadorError('El número de versión del paquete no coincide.');
    }
    return $rutas;
}

/** Pide las páginas al propio servidor, ya con los archivos nuevos, para ver que abren. */
function act_probar(string $clave): void {
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $url = ($https ? 'https' : 'http') . '://127.0.0.1:' . (int)($_SERVER['SERVER_PORT'] ?? 80);
    foreach (['login.php', 'index.php', 'api.php?action=sesion_ping'] as $pag) {
        $ch = curl_init($url . app_url($pag));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ["X-Actualizador: $clave"],
                                CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0]);   // es este mismo equipo
        $t = curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); curl_close($ch);
        if (!in_array($c, [200, 302, 401], true) || preg_match('/(Fatal|Parse) error/', (string)$t)) {
            throw new RuntimeException("la página $pag no abre con la versión nueva (HTTP $c)");
        }
    }
}

// ── Instalar y regresar ─────────────────────────────────────────
function act_paso(string $clave, int $pct): void {
    act_guardar_json(act_respaldos() . '/progreso.json', ['paso' => $clave, 'pct' => $pct, 'hora' => time()]);
}

/** Un solo proceso a la vez. El candado se suelta solo si el proceso muere. */
function act_candado() {
    $f = fopen(act_respaldos() . '/actualizar.lock', 'c');
    if (!$f || !flock($f, LOCK_EX | LOCK_NB)) throw new ActualizadorError('Ya hay una actualización en curso.');
    return $f;
}

/** Regresa los archivos de un respaldo y quita los que agregó la versión nueva. */
function act_restaurar_archivos(string $dir, array $datos): void {
    $mal = [];
    foreach ($datos['respaldados'] as $r) {     // si uno falla se sigue con los demás: mejor uno pendiente que todos a medias
        try { act_copiar("$dir/archivos/$r", act_raiz() . "/$r"); }
        catch (Throwable $e) { $mal[] = $r; }
    }
    foreach ($datos['nuevos'] as $r) if (act_ruta_valida($r)) @unlink(act_raiz() . "/$r");
    if (function_exists('opcache_reset')) @opcache_reset();
    if ($mal) throw new ActualizadorError('No se pudieron regresar: ' . implode(', ', $mal) . ". Están en $dir/archivos");
}

function act_instalar(string $pedida, string $usuario): array {
    ignore_user_abort(true);          // aunque se cierre la ventana, termina
    set_time_limit(900);
    $candado = act_candado();
    act_paso('buscando', 3);
    $p = act_ultima_publicada();
    if (!$p || version_compare($p['version'], SECURITY_VERSION, '<=')) throw new ActualizadorError('Ya tienes la versión más reciente.');
    if ($p['version'] !== $pedida) throw new ActualizadorError("Se publicó otra versión ({$p['version']}). Vuelve a buscar actualizaciones.");

    $raiz = act_raiz(); $sello = date('Y-m-d_His');
    $tmp = act_respaldos() . "/tmp_$sello";
    mkdir("$tmp/paquete", 0775, true);
    $dir = null; $datos = null; $empezo = false; $migro = false; $tablas = [];
    try {
        act_paso('descargando', 10);
        $zip = "$tmp/paquete.zip";
        [$codigo] = act_http($p['url'], $zip, 600);
        if ($codigo !== 200) throw new ActualizadorError("No se pudo descargar la actualización (HTTP $codigo).");
        act_paso('comprobando', 40);
        if (!hash_equals($p['sha256'], hash_file('sha256', $zip))) throw new ActualizadorError('El archivo descargado no coincide con el publicado. Inténtalo de nuevo.');
        $rutas = act_extraer($zip, "$tmp/paquete", $p['version']);

        act_paso('respaldando', 55);
        $dir = act_respaldos() . "/{$sello}_v" . SECURITY_VERSION . "_a_v{$p['version']}";
        mkdir("$dir/archivos", 0775, true);
        $actuales = act_archivos_programa();
        foreach ($actuales as $r) act_copiar("$raiz/$r", "$dir/archivos/$r");
        act_respaldar_base("$dir/base.sql");
        $tablas = act_tablas();
        $viejo = act_leer_json("$raiz/" . ACT_MANIFIESTO);
        $datos = ['de' => SECURITY_VERSION, 'a' => $p['version'], 'fecha' => date('c'), 'usuario' => $usuario, 'resultado' => 'en_curso',
                  'respaldados' => $actuales, 'nuevos' => array_values(array_diff($rutas, $actuales)), 'migraciones' => act_migraciones_pendientes($rutas)];
        act_guardar_json("$dir/datos.json", $datos);

        act_paso('instalando', 75);
        $clave = bin2hex(random_bytes(16));
        file_put_contents(ACT_MANTENIMIENTO, $clave);
        $empezo = true;
        foreach ($rutas as $r) act_copiar("$tmp/paquete/$r", "$raiz/$r");
        // Archivos de la versión anterior que ya no existen en la nueva (los que no venían de una versión se dejan)
        foreach (array_diff(array_keys($viejo['archivos'] ?? []), $rutas) as $r) if (act_ruta_valida($r)) @unlink("$raiz/$r");
        if (function_exists('opcache_reset')) @opcache_reset();

        if ($datos['migraciones']) { act_paso('base', 85); $migro = true; act_migrar($datos['migraciones']); }
        act_paso('probando', 92);
        foreach ($rutas as $r) if (hash_file('sha256', "$raiz/$r") !== hash_file('sha256', "$tmp/paquete/$r")) throw new RuntimeException("$r no quedó bien copiado");
        act_probar($clave);

        $datos['resultado'] = 'instalada';
        act_guardar_json("$dir/datos.json", $datos);
        act_paso('listo', 100);
        return ['ok' => true, 'version' => $p['version'], 'respaldo' => $dir];
    } catch (Throwable $e) {
        error_log('[SECURITY] actualizador: ' . $e->getMessage());
        $texto = $e instanceof ActualizadorError ? $e->getMessage() : 'No se pudo instalar: ' . $e->getMessage() . '.';
        if ($empezo) {
            try {
                if ($migro) act_restaurar_base("$dir/base.sql", $tablas);
                act_restaurar_archivos($dir, $datos);
                $datos['resultado'] = 'fallida'; $datos['error'] = $e->getMessage();
                act_guardar_json("$dir/datos.json", $datos);
                $texto .= ' Se regresó todo a la versión ' . SECURITY_VERSION . '.';
            } catch (Throwable $e2) {
                error_log('[SECURITY] actualizador, al regresar: ' . $e2->getMessage());
                $texto .= " Tampoco se pudo regresar todo solo. El respaldo está en $dir";
            }
        } else {
            $texto .= ' No se cambió nada.';
            if ($datos) { $datos['resultado'] = 'fallida'; $datos['error'] = $e->getMessage(); act_guardar_json("$dir/datos.json", $datos); }
        }
        act_paso('error', 100);
        throw new ActualizadorError($texto);
    } finally {
        @unlink(ACT_MANTENIMIENTO);
        unset($phar); gc_collect_cycles();
        act_borrar_carpeta($tmp);
        flock($candado, LOCK_UN); fclose($candado);
    }
}

/** Respaldos hechos al actualizar, del más nuevo al más viejo. */
function act_historial(): array {
    $h = [];
    foreach (array_reverse(glob(act_respaldos() . '/*/datos.json') ?: []) as $f) {
        if ($d = act_leer_json($f)) $h[] = ['id' => basename(dirname($f))] + $d;
    }
    return $h;
}

/** Respaldo al que se puede volver: el de la actualización que dejó la versión actual, o uno que se quedó a medias. */
function act_respaldo_previo(): ?array {
    foreach (act_historial() as $h) {
        if ($h['resultado'] === 'en_curso') return $h;
        if ($h['resultado'] === 'instalada') return $h['a'] === SECURITY_VERSION ? $h : null;
    }
    return null;
}

/**
 * Vuelve a la versión anterior. Solo los ARCHIVOS: la base se deja como está para no perder
 * los registros guardados desde la actualización (por eso las migraciones solo deben AGREGAR).
 */
function act_regresar(): array {
    ignore_user_abort(true);
    set_time_limit(300);
    $candado = act_candado();
    try {
        $h = act_respaldo_previo();
        if (!$h) throw new ActualizadorError('No hay una versión anterior a la cual regresar.');
        $dir = act_respaldos() . '/' . $h['id'];
        file_put_contents(ACT_MANTENIMIENTO, bin2hex(random_bytes(16)));
        act_restaurar_archivos($dir, $h);
        $d = $h; unset($d['id']); $d['resultado'] = 'regresada';
        act_guardar_json("$dir/datos.json", $d);
        return ['ok' => true, 'version' => $h['de']];
    } finally {
        @unlink(ACT_MANTENIMIENTO);
        flock($candado, LOCK_UN); fclose($candado);
    }
}

function act_estado(): array {
    $previo = act_respaldo_previo();
    $medias = false;
    if ($previo && $previo['resultado'] === 'en_curso') {
        try { $c = act_candado(); flock($c, LOCK_UN); fclose($c); $medias = true; }   // candado libre = el proceso murió
        catch (ActualizadorError $e) { $previo = null; }                              // sigue trabajando
    }
    return [
        'version' => SECURITY_VERSION, 'interrumpida' => $medias,
        'anterior' => $previo ? ['version' => $previo['de'], 'fecha' => $previo['fecha']] : null,
        'repo' => 'https://github.com/' . ACTUALIZADOR_REPO . '/releases',
    ];
}

/** Punto de entrada desde api.php (ya se comprobó que es admin). */
function act_atender(string $accion): void {
    $usa_post = in_array($accion, ['act_instalar', 'act_regresar'], true);
    if ($usa_post && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') json_response(['error' => 'Método no permitido.'], 405);
    $d = $usa_post ? (json_decode((string)file_get_contents('php://input'), true) ?: []) : [];
    try {
        $r = match ($accion) {
            'act_estado'   => act_estado(),
            'act_buscar'   => act_buscar(!empty($_GET['auto'])),
            'act_progreso' => act_leer_json(act_respaldos() . '/progreso.json') ?? [],
            'act_instalar' => act_instalar((string)($d['version'] ?? ''), (string)(usuario_sesion()['nombre'] ?? '')),
            'act_regresar' => act_regresar(),
            default        => ['error' => 'Acción desconocida'],
        };
    } catch (ActualizadorError $e) {
        $r = ['error' => $e->getMessage()];
    }
    json_response($r);
}
