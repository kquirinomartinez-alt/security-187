-- ============================================================
-- SECURITY 187 — Usuario de SOLO LECTURA para el tablero de dirección
-- Se ejecuta UNA vez en la laptop (phpMyAdmin → pestaña SQL).
--
-- Antes de ejecutarlo:
--   1. Cambia 192.168.1.50 si la Raspberry tiene otra IP.
--   2. Cambia CAMBIA_ESTA_CLAVE por una clave larga (la misma va en DB_PASS de tablero.service).
--
-- Este usuario SOLO puede leer: no puede cambiar, agregar ni borrar nada.
-- De usuarios_sistema solo ve lo necesario para revisar el inicio de sesión.
-- ============================================================

CREATE USER IF NOT EXISTS 'tablero'@'192.168.1.50' IDENTIFIED BY 'CAMBIA_ESTA_CLAVE';

GRANT SELECT ON cbtis187.alumnos        TO 'tablero'@'192.168.1.50';
GRANT SELECT ON cbtis187.registros      TO 'tablero'@'192.168.1.50';
GRANT SELECT ON cbtis187.especialidades TO 'tablero'@'192.168.1.50';
GRANT SELECT (id_usuario, nombre, email, password, rol, activo)
      ON cbtis187.usuarios_sistema      TO 'tablero'@'192.168.1.50';

FLUSH PRIVILEGES;

-- Para quitarle el acceso algún día:
--   DROP USER 'tablero'@'192.168.1.50';
