# Gateway SMS — Raspberry Pi

Este script convierte la Raspberry Pi en un servidor que recibe peticiones HTTP del sistema SECURITY y las traduce a comandos AT para el módulo celular SIM7600G-H, enviando el SMS por la red de Telcel/AT&T usando la tarjeta SIM física.

---

## Instalación en la Raspberry Pi

### 1. Copiar los archivos

Copia esta carpeta completa a la Raspberry Pi, por ejemplo a `/home/pi/security_gateway/`.

```bash
scp -r raspberry_gateway/ pi@raspberrypi.local:/home/pi/security_gateway
```

### 2. Instalar dependencias

Conéctate por SSH a la Pi y ejecuta:

```bash
ssh pi@raspberrypi.local
sudo apt update
sudo apt install python3-pip -y
pip3 install flask pyserial waitress   # waitress = servidor de producción (opcional pero recomendado)
```

### 3. Verificar el puerto serial del módem

El módulo SIM7600G-H normalmente aparece en uno de estos puertos:

```bash
ls /dev/ttyUSB*
```

Si ves `/dev/ttyUSB0`, `/dev/ttyUSB1`, `/dev/ttyUSB2`, el puerto de comandos AT suele ser el último (`ttyUSB2`). Si el script no logra conectarse, prueba cambiar `SERIAL_PORT` en `gateway_sms.py` a otro de estos valores.

### 4. Probar el gateway manualmente

```bash
cd /home/pi/security_gateway
python3 gateway_sms.py
```

Deberías ver:
```
Iniciando gateway SMS en 0.0.0.0:5000, puerto serial /dev/ttyUSB2
```

Desde otra terminal (o desde tu computadora en la misma red), prueba:

```bash
curl http://raspberrypi.local:5000/status
```

Si todo está bien conectado, deberías recibir algo como:
```json
{"en_linea": true, "sim_detectada": true, "señal": 78}
```

### 5. Configurar IP fija

Para que el sistema SECURITY siempre encuentre la Pi en la misma dirección, configura una IP estática. Edita:

```bash
sudo nano /etc/dhcpcd.conf
```

Y agrega al final (ajusta según tu red):
```
interface eth0
static ip_address=192.168.1.50/24
static routers=192.168.1.1
static domain_name_servers=192.168.1.1
```

Esta IP debe coincidir con la constante `RASPBERRY_GATEWAY_IP` en `includes/config.php` del sistema SECURITY.

### 6. Instalar como servicio automático (recomendado)

Para que el gateway inicie solo cada vez que la Pi se enciende:

```bash
sudo cp security-gateway.service /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable security-gateway
sudo systemctl start security-gateway
```

Verifica que esté corriendo:
```bash
sudo systemctl status security-gateway
```

Ver los logs en tiempo real:
```bash
sudo journalctl -u security-gateway -f
```

---

## Endpoints disponibles

| Ruta | Método | Descripción |
|---|---|---|
| `/sms` | POST | Envía un SMS. Body JSON: `{"numero": "+524441234567", "mensaje": "texto"}`. Responde también la `referencia` del mensaje (+CMGS: n) |
| `/status` | GET | Devuelve si el módem está en línea, si detecta SIM y la señal celular |
| `/reportes` | GET | Reportes de entrega recibidos. `?desde=<id>` devuelve solo los nuevos |
| `/` | GET | Información básica del servicio |

## Reportes de entrega (v3.3)

Cada SMS se manda pidiendo **reporte de entrega** (`AT+CSMP=49,167,0,0`). Cuando el mensaje llega al
celular del tutor, Telcel avisa al módem con una línea `+CDS: ...,<referencia>,"<numero>",...,<código>`.

- El gateway deja el puerto del módem **siempre abierto** y un hilo lo escucha todo el tiempo; así recibe
  esos avisos aunque lleguen minutos después. Los guarda en `reportes_entrega.json` (72 h).
- El panel (pantalla **SMS**) le pide al gateway los reportes nuevos con `/reportes` y cambia el estado del
  SMS: **Enviado** (Telcel lo recibió) → **Entregado ✓✓** (llegó al celular) o **No entregado**.
- Código del reporte: 0–31 entregado · 32–63 la red sigue intentando · 64 o más no se pudo entregar.
- El SMS **no tiene confirmación de lectura**: no existe un estado "leído".
- Hay que comprobar con el chip real que Telcel sí regrese los reportes (casi siempre lo hace).

Para probarlo sin el módem: `mock_gateway.py` también da referencias y simula los reportes
(`SIMULAR_ENTREGA_SEG`, `SIMULAR_NO_ENTREGADO`).

---

## Solución de problemas

| Síntoma | Posible causa |
|---|---|
| `Error de puerto serial` | El HAT no está bien asentado en el GPIO, o el puerto cambió. Revisa con `ls /dev/ttyUSB*` |
| `/status` responde `en_linea: false` | El módem no recibe comandos AT — revisa la conexión física del HAT |
| `sim_detectada: false` | La tarjeta SIM no está bien insertada o no tiene plan activo |
| `señal: null` o muy bajo | Las antenas no están bien enroscadas, o no hay buena cobertura en esa ubicación |
| El servicio no inicia solo al reiniciar | Verifica con `sudo systemctl status security-gateway` y revisa los logs con `journalctl` |

---

## Notas de seguridad

Este gateway no tiene autenticación porque está diseñado para operar exclusivamente dentro de la red local de la escuela, nunca expuesto a internet. No abras el puerto 5000 en el router hacia el exterior.

---

## Probar sin hardware (antes de tener la Raspberry Pi armada)

Este proyecto incluye dos herramientas de prueba que **no requieren** Raspberry Pi, módem SIM7600G-H ni tarjeta SIM física:

### `mock_gateway.py` — Gateway simulado standalone

Levanta un servidor Flask en el puerto 5000 que responde exactamente igual que el gateway real, pero sin enviar SMS de verdad. Útil para probar el sistema SECURITY completo (PHP + interfaz web) de punta a punta antes de tener el hardware listo.

```bash
pip3 install flask
python3 mock_gateway.py
```

Luego, en `includes/config.php` del proyecto SECURITY, apunta temporalmente a `127.0.0.1` en vez de la IP de la Pi:
```php
define('RASPBERRY_GATEWAY_IP', '127.0.0.1');
```

Puedes editar las variables al inicio del archivo (`SIMULAR_SIN_SIM`, `SIMULAR_SIN_SEÑAL`, `SIMULAR_FALLO_ENVIO`) para forzar distintos escenarios de error y ver cómo reacciona la interfaz.

### `test_gateway_integral.py` — Suite de pruebas automatizada

Ejecuta 8 pruebas automáticas que validan toda la lógica de comunicación (la misma que usa `includes/sms.php`), sin necesidad de tener PHP instalado ni levantar servidores por separado:

```bash
pip3 install flask
python3 test_gateway_integral.py
```

Cubre: estado normal del gateway, envío exitoso de SMS de entrada/salida, rechazo de números mal formados, manejo de fallos del módem, SIM no detectada, señal nula, y gateway completamente apagado.


---

## Clave de seguridad (GATEWAY_TOKEN)

Sin clave, **cualquier equipo de la red de la escuela** podría mandar SMS por tu SIM. Para evitarlo:

1. Genera una clave: `python3 -c "import secrets;print(secrets.token_hex(24))"`
2. En la Raspberry, ponla en `Environment=GATEWAY_TOKEN=...` del archivo `.service` y reinicia el servicio
   (o para una prueba manual: `GATEWAY_TOKEN=tuclave python3 gateway_sms.py`).
3. En el servidor web, pon **la misma clave** en `includes/config.php`: `define('RASPBERRY_GATEWAY_TOKEN', 'tuclave');`

Si las dos no coinciden, el panel mostrará "Gateway sin conexión" y los SMS fallarán con "No autorizado".

## Cambios de comportamiento (v3.2)

- El SMS solo se marca como enviado si el módem confirma con `+CMGS` (antes bastaba con que apareciera "OK").
- Se espera el símbolo `>` del módem antes de escribir el mensaje y la confirmación de la red después (hasta 40 s).
- Los acentos se quitan automáticamente (`salió` → `salio`) porque el módem en modo texto los mostraba como símbolos raros.
- Un candado evita que dos peticiones usen el módem al mismo tiempo.
- Un mensaje de más de 160 caracteres puede enviarse como varios SMS; **pruébalo con el módem real**.
