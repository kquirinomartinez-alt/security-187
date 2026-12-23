# Tablero de dirección — Raspberry Pi

Página de **solo consulta** para la directora. Por cada grupo muestra quién está **dentro**, quién
**ya salió**, quién **aún no entra**, quién **faltó** y quién **no registró su salida**. Se actualiza
sola cada 30 segundos.

- Corre en la Raspberry Pi (junto al gateway de SMS). El programa escucha solo dentro de la Pi
  (127.0.0.1:8080) y desde la red se entra **con HTTPS** por nginx: `https://192.168.1.50`.
  El gateway de SMS queda igual detrás de nginx en `https://192.168.1.50:5443` (config.php).
- Lee la base de datos de la laptop con un usuario de **solo lectura**: no puede cambiar nada.
- Se entra con el **mismo correo y contraseña de SECURITY**. Solo cuentas **Administrador** y **Directivo**.
- Se abre desde cualquier celular o computadora **conectados a la red de la escuela**:
  `https://192.168.1.50`. No necesita monitor ni HDMI. La primera vez el navegador avisa que el
  certificado "no es de confianza" porque lo hicimos nosotros: se acepta una vez en cada equipo.
- **No publicarlo en internet**: son datos de alumnos menores.

## Cómo decide cada estado

| Estado | Regla |
|---|---|
| Dentro | Su última lectura de hoy tiene entrada y no tiene salida |
| Ya salió | Su última lectura de hoy tiene entrada y salida |
| Aún no entra | No ha escaneado hoy y todavía no pasa la hora de entrada + tolerancia |
| Faltó | No ha escaneado hoy y ya pasó la hora de entrada + tolerancia |
| No registró salida | Entró, no escaneó al salir y su turno ya terminó |
| Sin clases | Hoy no es día de clases (fin de semana): no se marcan faltas |

Horarios configurados (se cambian en `tablero.service`):
Matutino 07:00–13:20 · Vespertino 13:30–19:40 · tolerancia 20 minutos.

## Instalación

### 1. En la laptop (una sola vez)

1. **Usuario de solo lectura.** Abre `crear_usuario_lectura.sql`, cambia la clave `CAMBIA_ESTA_CLAVE`
   (y la IP si la Pi no es 192.168.1.50) y ejecútalo en phpMyAdmin → pestaña **SQL**.
2. **Firewall de Windows**: MariaDB solo debe aceptar a la Pi. XAMPP crea reglas "mysqld" abiertas a
   toda la red; en PowerShell como administrador se limitan así:
   ```powershell
   Get-NetFirewallRule -DisplayName mysqld | Disable-NetFirewallRule; New-NetFirewallRule -DisplayName "MariaDB solo para la Raspberry" -Direction Inbound -Program "C:\xampp\mysql\bin\mysqld.exe" -Protocol TCP -LocalPort 3306 -RemoteAddress 192.168.1.50 -Action Allow -Profile Any
   ```
3. La laptop debe tener **IP fija** (por ejemplo 192.168.1.10); es la que va en `DB_HOST`.

### 2. En la Raspberry Pi

```bash
scp -r raspberry_tablero pi@raspberrypi.local:/home/pi/security_tablero     # desde la laptop
ssh pi@raspberrypi.local
sudo apt install python3-flask python3-pymysql python3-bcrypt python3-waitress -y
cd /home/pi/security_tablero
nano tablero.service          # poner DB_PASS (la misma clave del paso 1) y revisar DB_HOST
sudo cp tablero.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now tablero
sudo systemctl status tablero          # debe decir active (running)
```

### 3. HTTPS con nginx (en la Raspberry)

```bash
sudo apt install nginx-light -y
sudo mkdir -p /etc/ssl/security187 && cd /etc/ssl/security187
sudo openssl req -x509 -newkey rsa:2048 -sha256 -days 3650 -nodes -keyout security187.key -out security187.crt \
     -subj '/CN=SECURITY187/O=CBTIS 187' -addext 'subjectAltName=IP:192.168.1.50,DNS:security187.local'
sudo chmod 600 security187.key
sudo cp /home/pi/security_tablero/nginx_security187.conf /etc/nginx/sites-available/security187
sudo ln -sf /etc/nginx/sites-available/security187 /etc/nginx/sites-enabled/security187
sudo rm -f /etc/nginx/sites-enabled/default && sudo nginx -t && sudo systemctl reload nginx
```

Copiar `/etc/ssl/security187/security187.crt` a la laptop como `includes/raspberry_security187.crt`
(con él el panel comprueba que habla con nuestra Pi). Si se crea otro certificado, hay que volver a copiarlo.

El certificado solo sirve para `192.168.1.50` y `security187.local` (lleva "name constraints"): aunque se
instale como de confianza, no puede usarse para hacerse pasar por otras páginas.

**Quitar el aviso "No seguro"** (una vez por equipo). El certificado se descarga en `http://192.168.1.50/certificado.crt`.
- Laptop con Windows (PowerShell normal, aceptar la ventana de Windows y reiniciar Chrome):
  `Import-Certificate -FilePath includes\raspberry_security187.crt -CertStoreLocation Cert:\CurrentUser\Root`
- Android: Ajustes → Seguridad → Más ajustes → Cifrado y credenciales → Instalar un certificado → Certificado de CA.
- iPhone: abrir el enlace en Safari → Ajustes → Perfil descargado → Instalar; luego General → Información →
  Confianza de certificados → activar SECURITY187.

Abrir desde el celular de la directora (conectado a la red de la escuela): `https://192.168.1.50`

### Si algo falla

| Qué pasa | Qué revisar |
|---|---|
| "No hay conexión con la base de datos de la laptop" | Que la laptop esté encendida con MySQL corriendo, `DB_HOST`, la regla del firewall y la clave del usuario `tablero` |
| "Correo o contraseña incorrectos" | Mismo correo y contraseña de SECURITY; la cuenta debe estar activa |
| "Tu cuenta no tiene acceso" | Solo Administrador y Directivo pueden ver el tablero |
| Las horas no cuadran | La zona horaria de la Pi: `sudo timedatectl set-timezone America/Mexico_City` |
| Ver qué está pasando | `sudo journalctl -u tablero -f` |

## Seguridad

- Usuario de base de datos de solo lectura, con acceso solo a las tablas que necesita.
- Contraseñas verificadas con bcrypt (las mismas de SECURITY); 5 intentos fallidos = 5 minutos de espera.
- Sesión de 8 horas, cookie protegida; botón **Salir**.
- La clave de la sesión se crea sola la primera vez en `secreto.key` (no compartir ese archivo).
