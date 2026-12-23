<?php
// ============================================================
// SECURITY — Procesador de login/logout (peticiones POST)
// ============================================================
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');   // un aviso de PHP no debe romper la respuesta JSON

// ── Bloqueo progresivo por intentos fallidos ─────────────────
// Se cuentan los fallos por correo + IP (así un atacante no puede bloquear al admin desde otra IP).
// Al llegar al límite la cuenta se bloquea; cada bloqueo seguido dura el doble que el anterior.
const LOGIN_MAX_INTENTOS     = 3;       // intentos permitidos antes de bloquear
const LOGIN_BLOQUEO_BASE_SEG = 300;     // 1.er bloqueo: 5 minutos (luego 10, 20, 40, ...)
const LOGIN_BLOQUEO_MAX_SEG  = 3600;    // tope del bloqueo: 1 hora
const LOGIN_OLVIDO_SEG       = 86400;   // tras 24 h sin fallos se borra el historial de bloqueos
// Tope general por IP (sin importar el correo): frena a quien prueba muchos correos distintos
const LOGIN_MAX_POR_IP       = 20;
const LOGIN_VENTANA_SEG      = 900;

function login_json(array $d, int $codigo = 200): void {
    http_response_code($codigo);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

/** Crea las tablas de intentos y bloqueos la primera vez (no hace falta migración). */
function login_asegurar_tabla(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS intentos_login (
        id        INT AUTO_INCREMENT PRIMARY KEY,
        email     VARCHAR(150) NOT NULL,
        ip        VARCHAR(45)  NOT NULL,
        creado_en DATETIME     NOT NULL,
        KEY idx_ip (ip, creado_en),
        KEY idx_email_ip (email, ip, creado_en)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Estado del bloqueo de cada correo + IP: fallos seguidos, nivel de castigo y hasta cuándo dura
    $pdo->exec("CREATE TABLE IF NOT EXISTS bloqueos_login (
        email           VARCHAR(150) NOT NULL,
        ip              VARCHAR(45)  NOT NULL,
        intentos        TINYINT UNSIGNED NOT NULL DEFAULT 0,
        nivel           TINYINT UNSIGNED NOT NULL DEFAULT 0,
        bloqueado_hasta DATETIME NULL,
        ultimo_fallo    DATETIME NULL,
        PRIMARY KEY (email, ip)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Responde "bloqueado" con los segundos que faltan; la pantalla de login usa ese dato para la cuenta regresiva. */
function login_bloqueado_json(int $segundos): void {
    login_json([
        'ok'         => false,
        'bloqueado'  => true,
        'espera_seg' => max(1, $segundos),
        'error'      => 'Demasiados intentos fallidos.',
    ], 429);
}

/**
 * Anota un intento fallido. Si se llega al límite, bloquea la cuenta y sube el nivel:
 * nivel 1 = 5 min, nivel 2 = 10 min, nivel 3 = 20 min... hasta el tope.
 * Devuelve ['bloqueado' => bool, 'espera' => segundos, 'restantes' => intentos que quedan|null].
 */
function login_registrar_fallo(PDO $pdo, string $email, string $ip): array {
    try {
        $pdo->prepare('INSERT INTO intentos_login (email, ip, creado_en) VALUES (?,?,?)')
            ->execute([$email, $ip, date('Y-m-d H:i:s')]);

        $pdo->beginTransaction();
        $pdo->prepare('INSERT IGNORE INTO bloqueos_login (email, ip) VALUES (?,?)')->execute([$email, $ip]);
        $s = $pdo->prepare('SELECT intentos, nivel, bloqueado_hasta, ultimo_fallo
                              FROM bloqueos_login WHERE email = ? AND ip = ? FOR UPDATE');
        $s->execute([$email, $ip]);
        $f = $s->fetch();
        $ahora = time();

        // Dos peticiones a la vez: si la otra ya bloqueó la cuenta, no se vuelve a contar
        if ($f['bloqueado_hasta'] && strtotime($f['bloqueado_hasta']) > $ahora) {
            $pdo->commit();
            return ['bloqueado' => true, 'espera' => strtotime($f['bloqueado_hasta']) - $ahora, 'restantes' => 0];
        }

        $intentos = (int)$f['intentos'];
        $nivel    = (int)$f['nivel'];
        // Si hace mucho que no falla, se olvida el castigo anterior
        if ($f['ultimo_fallo'] && strtotime($f['ultimo_fallo']) < $ahora - LOGIN_OLVIDO_SEG) {
            $intentos = 0;
            $nivel    = 0;
        }

        $intentos++;
        if ($intentos >= LOGIN_MAX_INTENTOS) {
            $nivel  = min($nivel + 1, 20);
            $espera = (int)min(LOGIN_BLOQUEO_MAX_SEG, LOGIN_BLOQUEO_BASE_SEG * (2 ** ($nivel - 1)));
            $pdo->prepare('UPDATE bloqueos_login SET intentos = 0, nivel = ?, bloqueado_hasta = ?, ultimo_fallo = ?
                            WHERE email = ? AND ip = ?')
                ->execute([$nivel, date('Y-m-d H:i:s', $ahora + $espera), date('Y-m-d H:i:s', $ahora), $email, $ip]);
            $pdo->commit();
            return ['bloqueado' => true, 'espera' => $espera, 'restantes' => 0];
        }

        $pdo->prepare('UPDATE bloqueos_login SET intentos = ?, nivel = ?, ultimo_fallo = ? WHERE email = ? AND ip = ?')
            ->execute([$intentos, $nivel, date('Y-m-d H:i:s', $ahora), $email, $ip]);
        $pdo->commit();
        return ['bloqueado' => false, 'espera' => 0, 'restantes' => LOGIN_MAX_INTENTOS - $intentos];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('[SECURITY] bloqueos_login: ' . $e->getMessage());   // si falla la tabla, el login sigue funcionando
        return ['bloqueado' => false, 'espera' => 0, 'restantes' => null];
    }
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

// ── Logout ───────────────────────────────────────────────────
// Solo por POST: un GET (ej. un <img> o un enlace puesto por un tercero)
// ya no puede cerrarte la sesión. Un GET aquí simplemente te manda al
// login SIN tocar la sesión.
if ($action === 'logout') {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Location: ' . app_url('login.php'));
        exit;
    }
    logout(); // redirige internamente
}

// ── Login ─────────────────────────────────────────────────────
if ($action === 'login') {
    $email    = mb_strtolower(trim($_POST['email'] ?? ''));
    $password =      $_POST['password'] ?? '';

    if (!$email || !$password) {
        login_json(['ok' => false, 'error' => 'Completa todos los campos.']);
    }

    $pdo = db();
    $ip  = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ahora  = date('Y-m-d H:i:s');
    $desde  = date('Y-m-d H:i:s', time() - LOGIN_VENTANA_SEG);

    // ── ¿La cuenta o la IP están bloqueadas? (se revisa ANTES de mirar la contraseña:
    //    durante el bloqueo ni la contraseña correcta sirve) ──
    try {
        login_asegurar_tabla($pdo);
        $pdo->prepare('DELETE FROM intentos_login WHERE creado_en < ?')->execute([$desde]);   // limpieza
        $pdo->prepare('DELETE FROM bloqueos_login WHERE ultimo_fallo < ? AND (bloqueado_hasta IS NULL OR bloqueado_hasta < ?)')
            ->execute([date('Y-m-d H:i:s', time() - LOGIN_OLVIDO_SEG), $ahora]);

        $b = $pdo->prepare('SELECT bloqueado_hasta FROM bloqueos_login WHERE email = ? AND ip = ?');
        $b->execute([$email, $ip]);
        $hasta = $b->fetchColumn();
        if ($hasta && strtotime($hasta) > time()) {
            login_bloqueado_json(strtotime($hasta) - time());
        }

        $c2 = $pdo->prepare('SELECT COUNT(*) FROM intentos_login WHERE ip = ? AND creado_en >= ?');
        $c2->execute([$ip, $desde]);
        $n_ip = (int)$c2->fetchColumn();
        if ($n_ip >= LOGIN_MAX_POR_IP) {
            // Se desbloquea cuando el intento que pasó el límite salga de la ventana de 15 minutos
            $o = $pdo->prepare('SELECT creado_en FROM intentos_login WHERE ip = ? AND creado_en >= ?
                                 ORDER BY creado_en ASC LIMIT 1 OFFSET ' . ($n_ip - LOGIN_MAX_POR_IP));
            $o->execute([$ip, $desde]);
            $primero = $o->fetchColumn();
            login_bloqueado_json($primero ? strtotime($primero) + LOGIN_VENTANA_SEG - time() : LOGIN_VENTANA_SEG);
        }
    } catch (PDOException $e) {
        error_log('[SECURITY] intentos_login: ' . $e->getMessage());   // si falla la tabla, el login sigue funcionando
    }

    $stmt = $pdo->prepare(
        "SELECT id_usuario, nombre, email, password, rol, activo
           FROM usuarios_sistema
          WHERE email = ? LIMIT 1"
    );
    $stmt->execute([$email]);
    $usuario = $stmt->fetch();

    // Si el correo no existe se verifica contra un hash falso: así tarda lo mismo y no se
    // puede descubrir qué correos están registrados midiendo el tiempo de respuesta.
    $hash_falso = '$2y$10$S79dlXInRLkT6RC.ZR2QYOQwIv8QyA5eY3cmfvCV3BTfYvpiWowlC';
    $correcto   = password_verify($password, $usuario['password'] ?? $hash_falso) && $usuario;

    if (!$correcto) {
        $r = login_registrar_fallo($pdo, $email, $ip);
        if ($r['bloqueado']) {
            login_bloqueado_json($r['espera']);
        }
        $msg = 'Correo o contraseña incorrectos.';
        if ($r['restantes'] !== null) {
            $msg .= $r['restantes'] === 1
                ? ' Te queda 1 intento antes del bloqueo.'
                : ' Te quedan ' . $r['restantes'] . ' intentos antes del bloqueo.';
        }
        login_json(['ok' => false, 'error' => $msg, 'intentos_restantes' => $r['restantes']]);
    }

    if (!$usuario['activo']) {
        login_json(['ok' => false, 'error' => 'Tu cuenta está desactivada. Contacta al administrador.']);
    }

    // Acceso correcto: se borran sus intentos fallidos
    try {
        $pdo->prepare('DELETE FROM intentos_login WHERE email = ? AND ip = ?')->execute([$email, $ip]);
        $pdo->prepare('DELETE FROM bloqueos_login WHERE email = ? AND ip = ?')->execute([$email, $ip]);
    } catch (PDOException $e) {}

    // Si el hash es antiguo (otro costo), se actualiza al estándar actual
    if (password_needs_rehash($usuario['password'], PASSWORD_BCRYPT, ['cost' => 10])) {
        $pdo->prepare('UPDATE usuarios_sistema SET password = ? WHERE id_usuario = ?')
            ->execute([password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]), $usuario['id_usuario']]);
    }

    // Actualizar último acceso
    $pdo->prepare("UPDATE usuarios_sistema SET ultimo_acceso = NOW() WHERE id_usuario = ?")
        ->execute([$usuario['id_usuario']]);

    // Sesión NUEVA al iniciar: evita que alguien que conozca el id de sesión anterior lo reutilice
    session_regenerate_id(true);

    // Guardar en sesión (sin guardar el hash de contraseña)
    $_SESSION['usuario'] = [
        'id'     => (int)$usuario['id_usuario'],
        'nombre' => $usuario['nombre'],
        'email'  => $usuario['email'],
        'rol'    => $usuario['rol'],
    ];
    $_SESSION['ultima_actividad'] = time();   // desde aquí cuentan los minutos de inactividad (ver require_login)

    login_json([
        'ok'  => true,
        'rol' => $usuario['rol'],
        'nombre' => $usuario['nombre'],
    ]);
}

login_json(['ok' => false, 'error' => 'Acción no reconocida.']);
