<?php
// ============================================================
// SECURITY — Crea el primer administrador en una instalación nueva.
//   C:\xampp\php\php.exe herramientas\crear_admin.php
// Los demás usuarios se agregan desde el panel, en Usuarios de sistema.
// ============================================================
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/includes/config.php';

if (db()->query("SELECT COUNT(*) FROM usuarios_sistema WHERE rol = 'admin' AND activo = 1")->fetchColumn() > 0) {
    exit("Ya hay un administrador. Agrega los demás desde el panel, en Usuarios de sistema.\n");
}
function preguntar(string $t): string { echo $t; return trim((string)fgets(STDIN)); }

$nombre = preguntar('Nombre completo: ');
$correo = preguntar('Correo: ');
$clave  = preguntar('Contraseña (mínimo 8 caracteres, se ve al escribirla): ');
if ($nombre === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL)) exit("Escribe un nombre y un correo válido.\n");
if (mb_strlen($clave) < 8) exit("La contraseña debe tener al menos 8 caracteres.\n");

db()->prepare("INSERT INTO usuarios_sistema (nombre, email, password, rol, activo) VALUES (?, ?, ?, 'admin', 1)")
    ->execute([$nombre, $correo, password_hash($clave, PASSWORD_BCRYPT)]);
echo "Listo. Ya puedes iniciar sesión con $correo\n";
