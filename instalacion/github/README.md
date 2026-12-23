# SECURITY 187

Control de entradas y salidas de alumnos del CBTIS No. 187. Se escanea la credencial en la entrada del plantel, queda el registro y el tutor recibe un SMS.

## Qué incluye

- **Panel web** (PHP y MariaDB, sobre XAMPP): escáner, alumnos, registros, asistencia por grupo, salida masiva, tutores, semestres, usuarios y SMS.
- **Gateway de SMS** (`raspberry_gateway`): una Raspberry Pi 4 con módem SIM7600G-H manda los mensajes sin pagar un servicio externo.
- **Tablero de dirección** (`raspberry_tablero`): consulta de solo lectura para ver quién está dentro.

## Instalar en una computadora nueva

Se necesita Windows con XAMPP (PHP 8.0 o más nuevo).

1. Copia el proyecto a `C:\xampp\htdocs\PROTOTIPO\seguriti`.
2. Enciende Apache y MySQL en XAMPP.
3. En phpMyAdmin crea la base `cbtis187` con cotejamiento `utf8mb4_unicode_ci` e importa `base_de_datos/estructura.sql`.
4. Copia `includes/config.ejemplo.php` como `includes/config.php` y revisa los datos de conexión.
5. Crea el primer administrador:

   ```
   cd C:\xampp\htdocs\PROTOTIPO\seguriti
   C:\xampp\php\php.exe herramientas\crear_admin.php
   ```

6. Abre `http://localhost/PROTOTIPO/seguriti/`.

Con `SMS_PROVIDER` en `dummy` los mensajes solo se simulan. Para mandarlos de verdad sigue `raspberry_gateway/README.md`. Para pasar un sistema que ya está en uso a otra computadora, sigue `instalacion/MIGRACION.md`.

## Publicar una versión

El panel busca las versiones nuevas en **Releases** (Ajustes → Actualizaciones, solo administrador).

1. Prueba los cambios en tu computadora.
2. Si la base de datos cambia, agrega un archivo `migraciones/001_nombre.sql` (el número sigue: 002, 003…). Solo debe **agregar** tablas o columnas, nunca borrar.
3. Arma el paquete, que también revisa que no lleve claves ni datos de alumnos:

   ```
   C:\xampp\php\php.exe herramientas\armar_version.php 3.3.0
   ```

4. En GitHub: Releases → Draft a new release. Etiqueta `v3.3.0`, adjunta el `security187_3.3.0.zip` que se creó y escribe qué cambió.

El nombre del .zip y la etiqueta deben llevar el mismo número. Si no, el panel no la ofrece.

Si una actualización deja el panel sin abrir, se regresa a la versión anterior con:

```
C:\xampp\php\php.exe herramientas\regresar_version.php
```

## Lo que nunca se sube

`includes/config.php`, certificados, fotos, respaldos de la base y listas de alumnos. Los datos son de menores de edad. El `.gitignore` los bloquea; no lo fuerces con `git add -f`.

Para actualizar este repositorio desde el sistema instalado:

```
C:\xampp\php\php.exe herramientas\preparar_github.php "C:\ruta\del\repositorio"
```
