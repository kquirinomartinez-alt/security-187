<?php
/**
 * Security - Generador de hash de contraseñas (bcrypt)
 *
 * Genera el mismo tipo de hash que usa auth_handler.php (password_verify).
 * Pega el resultado en la columna `password` de la tabla `usuarios_sistema`.
 *
 * USO:
 *   - Navegador: http://localhost/security/herramientas/generar_hash.php
 *   - Terminal:  php generar_hash.php "MiNuevaClave123!" correo@ejemplo.com
 *
 * SEGURIDAD: solo funciona desde localhost Y con sesión de administrador.
 * BORRA este archivo antes de subir el sistema a un servidor real.
 */

// Solo acceso local (CLI o localhost)
if (PHP_SAPI !== 'cli') {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($ip, ['127.0.0.1', '::1'], true)) {
        http_response_code(403);
        exit('Acceso denegado: esta herramienta solo funciona en localhost.');
    }
    // Además de ser localhost, debes haber iniciado sesión como admin.
    // (La IP sola no basta: un proxy mal configurado o algo corriendo en
    // la misma máquina también parece "localhost".)
    require_once __DIR__ . '/../includes/auth.php';
    require_login();
    if (!es_admin_sistema()) {
        http_response_code(403);
        exit('Acceso denegado: solo el administrador puede usar esta herramienta.');
    }
}

function generar(string $password): string
{
    return password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
}

function sqlUpdate(string $hash, string $email): string
{
    $h = str_replace("'", "''", $hash);
    $e = str_replace("'", "''", $email);
    return "UPDATE usuarios_sistema SET password = '$h' WHERE email = '$e';";
}

/* ---------- Modo terminal ---------- */
if (PHP_SAPI === 'cli') {
    $pass  = $argv[1] ?? '';
    $email = $argv[2] ?? 'correo@ejemplo.com';
    if ($pass === '') {
        fwrite(STDERR, "Uso: php generar_hash.php \"contraseña\" [correo]\n");
        exit(1);
    }
    $hash = generar($pass);
    echo "Hash:\n$hash\n\nSQL:\n" . sqlUpdate($hash, $email) . "\n";
    exit(0);
}

/* ---------- Modo navegador ---------- */
$hash = $sql = '';
$email = trim($_POST['email'] ?? '');
$pass  = $_POST['password'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pass !== '') {
    $hash = generar($pass);
    $sql  = sqlUpdate($hash, $email !== '' ? $email : 'correo@ejemplo.com');
}
function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Generador de hash - Security</title>
<style>
  body{font-family:system-ui,sans-serif;max-width:640px;margin:40px auto;padding:0 16px;color:#222}
  label{display:block;margin-top:14px;font-weight:600}
  input{width:100%;padding:10px;margin-top:4px;box-sizing:border-box;font-size:15px}
  button{margin-top:18px;padding:10px 18px;font-size:15px;cursor:pointer}
  textarea{width:100%;height:90px;font-family:monospace;font-size:13px;margin-top:4px;box-sizing:border-box}
  .warn{background:#fff4e5;border-left:4px solid #f59e0b;padding:10px 12px;margin:16px 0;font-size:14px}
</style>
</head>
<body>
<h1>Generador de hash (bcrypt)</h1>
<div class="warn">Herramienta solo para desarrollo. Elimina este archivo antes de publicar el sistema.</div>

<form method="post" autocomplete="off">
  <label>Correo del usuario (opcional, para armar el UPDATE)
    <input type="email" name="email" value="<?= e($email) ?>" placeholder="usuario@ejemplo.com">
  </label>
  <label>Nueva contraseña
    <input type="text" name="password" required placeholder="Escribe la contraseña">
  </label>
  <button type="submit">Generar hash</button>
</form>

<?php if ($hash): ?>
  <label>Hash (para la columna <code>password</code>)</label>
  <textarea readonly onclick="this.select()"><?= e($hash) ?></textarea>
  <label>Consulta SQL lista para phpMyAdmin</label>
  <textarea readonly onclick="this.select()"><?= e($sql) ?></textarea>
<?php endif; ?>
</body>
</html>
