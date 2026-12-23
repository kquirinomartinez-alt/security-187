# Pasar SECURITY 187 a otra computadora

La computadora "servidor" es la que tiene XAMPP, la base de datos y el lector de códigos.
La Raspberry Pi (gateway de SMS + tablero de dirección) **no se reinstala**: solo se le dice cuál es el nuevo servidor.

## Lo que hay que llevar

1. La carpeta completa del sistema (`seguriti`). Ya incluye `includes/config.php` (con el token del gateway)
   y `includes/raspberry_security187.crt` (certificado de la Raspberry).
2. Un respaldo de la base: phpMyAdmin → `cbtis187` → **Exportar** → SQL. Guárdalo como `cbtis187.sql`.

> El respaldo tiene datos de alumnos menores: llévalo en USB, no lo subas a internet ni lo mandes por chat.

## En la computadora nueva

1. Instala **XAMPP** en `C:\xampp` y arranca **Apache** y **MySQL** desde su panel.
2. Copia la carpeta del sistema a `C:\xampp\htdocs\PROTOTIPO\seguriti` (o donde estaba).
3. Conecta la computadora a la **misma red** que la Raspberry.
4. Abre **PowerShell como administrador** y corre:

   ```powershell
   cd C:\xampp\htdocs\PROTOTIPO\seguriti
   powershell -ExecutionPolicy Bypass -File .\instalacion\instalar_servidor.ps1 -RespaldoSql "D:\cbtis187.sql"
   ```

   La primera vez se va a detener pidiendo registrar la **llave SSH** (siguiente sección). Después se vuelve a correr
   el mismo comando y termina. Se puede correr las veces que se quiera.

5. Cuando Windows pregunte si instalas el certificado **SECURITY187**, responde **Sí** y reinicia Chrome
   (`chrome://restart`).
6. En el router, **reserva la IP** que el script dice que tiene este equipo (si no, el tablero pierde la base cuando cambie).
7. Conecta el lector de códigos por USB y prueba un escaneo.

## Llave SSH (solo la primera vez)

La Raspberry solo deja entrar a equipos con llave registrada (no acepta contraseña por red). El script muestra una línea
que empieza con `ssh-ed25519 ...`. Para registrarla, elige una:

- **Desde la computadora anterior** (si todavía funciona): guarda la línea en un archivo `llave_nueva.pub` y corre
  ```powershell
  Get-Content .\llave_nueva.pub | ssh pi@192.168.1.50 "cat >> ~/.ssh/authorized_keys"
  ```
- **En la Raspberry con teclado y monitor**: entra con el usuario `pi` y su contraseña, y escribe
  `nano ~/.ssh/authorized_keys`, pega la línea al final, guarda con Ctrl+O, Enter, Ctrl+X.

## Qué hace el script

| Paso | Qué hace |
|---|---|
| 1 | Revisa XAMPP, que MariaDB responda y que se pueda entrar a la Raspberry |
| 2 | Importa la base si no existe (nunca sobreescribe una que ya está) |
| 3 | Repara las tablas de permisos de MariaDB si están dañadas |
| 4 | Crea o renueva el usuario `tablero` (solo lectura) con una clave nueva al azar que nadie tiene que ver |
| 5 | Firewall: apaga las reglas abiertas de MariaDB y deja el 3306 solo para la Raspberry |
| 6 | Revisa que el certificado de `includes` sea el de la Raspberry y lo instala como de confianza |
| 7 | Le pone a la Raspberry la IP de este equipo y la clave nueva, y reinicia el tablero |
| 8 | Prueba que la Raspberry lea la base y que el panel vea el gateway de SMS |

Opciones: `-IpRaspberry 192.168.x.x` si la Pi tiene otra IP, `-OmitirRaspberry` si todavía no está conectada,
`-OmitirFirewall` si no se tiene administrador.

## Si la Raspberry cambia de IP (otra escuela, otro router)

El certificado solo sirve para `192.168.1.50`. Si la Pi va a tener otra IP hay que, en la Pi: cambiar la IP fija
(`nmcli`, ver README del gateway), **crear un certificado nuevo** con esa IP (README del tablero, sección HTTPS)
y en `includes/config.php` cambiar `RASPBERRY_GATEWAY_IP`. Luego correr el script con `-IpRaspberry` nueva.
