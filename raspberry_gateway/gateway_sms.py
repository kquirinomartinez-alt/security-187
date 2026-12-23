#!/usr/bin/env python3
# ============================================================
# SECURITY — Gateway SMS para Raspberry Pi
# Recibe peticiones HTTP del servidor PHP y las traduce a
# comandos AT para el módulo celular SIM7600G-H.
#
# Ejecutar con: GATEWAY_TOKEN=tu_clave python3 gateway_sms.py
# Recomendado: configurarlo como servicio systemd (ver security-gateway.service).
#
# Variables de entorno (todas opcionales):
#   GATEWAY_TOKEN  clave compartida con el servidor PHP (RASPBERRY_GATEWAY_TOKEN en config.php).
#                  Si está vacía, cualquiera en la red local puede mandar SMS: ponla siempre.
#   SERIAL_PORT    puerto AT del módem (por defecto /dev/ttyUSB2)
#
# Versión 3.3 — reportes de entrega:
#   * El puerto del módem se abre UNA vez y se configura al arrancar (antes se abría y
#     reconfiguraba en cada SMS).
#   * Un hilo "lector" escucha todo lo que dice el módem. Así puede recibir, en cualquier
#     momento, los avisos +CDS que manda Telcel cuando el SMS LLEGA al celular del tutor.
#   * Cada SMS pide reporte de entrega (AT+CSMP=49,...). La respuesta de /sms incluye la
#     "referencia" del mensaje (+CMGS: n) y /reportes devuelve los reportes recibidos,
#     que el servidor PHP consulta para marcar cada SMS como "entregado" o "no entregado".
#   * Un SMS no tiene confirmación de LECTURA: eso no existe en la red celular.
# ============================================================

import csv
import hmac
import json
import logging
import os
import queue
import re
import threading
import time
import unicodedata
from datetime import datetime, timedelta

import serial
from flask import Flask, jsonify, request

# ── Configuración ────────────────────────────────────────────
SERIAL_PORT    = os.environ.get("SERIAL_PORT", "/dev/ttyUSB2")   # Puerto AT del SIM7600G-H (puede variar)
BAUD_RATE      = 115200
HOST = os.environ.get("GATEWAY_HOST", "0.0.0.0")   # 127.0.0.1 si nginx pone el HTTPS delante
PORT = 5000
GATEWAY_TOKEN  = os.environ.get("GATEWAY_TOKEN", "")
ESPERA_ENVIO   = 40            # segundos máximos esperando que la red confirme el envío (+CMGS)
HORAS_REPORTES = 72            # cuánto tiempo se guardan los reportes de entrega
ARCHIVO_REPORTES = os.path.join(os.path.dirname(os.path.abspath(__file__)), "reportes_entrega.json")

# Configuración que se manda al módem al abrir el puerto (una sola vez):
CONFIG_MODEM = [
    "ATE0",                    # sin eco: el texto del SMS no vuelve a leerse como respuesta
    "AT+CMGF=1",               # SMS en modo texto (no PDU)
    'AT+CSCS="GSM"',           # alfabeto GSM (por eso se quitan los acentos)
    "AT+CSMP=49,167,0,0",      # 49 = pedir REPORTE DE ENTREGA · 167 = el SMS vive 24 h en la red si el celular está apagado
    # Los reportes de entrega (+CDS) llegan en cuanto la red los manda. Probado con el SIM7600G-H real:
    # rechaza el modo 2 junto con +CDS directo ("Operation not supported"), el modo 1 sí lo acepta.
    "AT+CNMI=1,0,0,1,0",
]

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(message)s")
log = logging.getLogger("gateway_sms")

app = Flask(__name__)


# ── Seguridad ─────────────────────────────────────────────────

@app.before_request
def verificar_token():
    """Exige el header X-Gateway-Token en /sms, /status, /reportes, /apagar y /reiniciar (si GATEWAY_TOKEN está configurado)."""
    if request.path not in ("/sms", "/status", "/reportes", "/apagar", "/reiniciar") or not GATEWAY_TOKEN:
        return None
    recibido = request.headers.get("X-Gateway-Token", "")
    if not hmac.compare_digest(recibido.encode(), GATEWAY_TOKEN.encode()):
        log.warning(f"Petición rechazada (token incorrecto) desde {request.remote_addr}")
        return jsonify({"ok": False, "detalle": "No autorizado"}), 401
    return None


# ── Utilidades ────────────────────────────────────────────────

def a_ascii(texto: str) -> str:
    """
    El módem en modo texto usa el alfabeto GSM, que no maneja bien acentos ni ñ
    (llegaban como símbolos raros). Se quitan los acentos: "salió" -> "salio", "Peña" -> "Pena".
    """
    sin_acentos = unicodedata.normalize("NFKD", texto)
    sin_acentos = "".join(c for c in sin_acentos if not unicodedata.combining(c))
    ascii_txt = sin_acentos.encode("ascii", errors="ignore").decode("ascii")
    # Caracteres de control fuera: un Ctrl+Z (0x1A) dentro del texto mandaría el SMS a medias
    # y un ESC (0x1B) lo cancelaría. Solo se conservan los saltos de línea.
    return re.sub(r"[\x00-\x09\x0B-\x1F\x7F]", "", ascii_txt)


def numero_valido(numero: str) -> bool:
    """Acepta solo números en formato +52XXXXXXXXXX (10-15 dígitos tras el +)."""
    return bool(re.match(r"^\+\d{10,15}$", numero))


def estado_de_reporte(st: int) -> str:
    """
    Código <st> del reporte de entrega (3GPP TS 23.040):
      0-31   la red terminó con éxito  -> "entregado" (0 = el celular lo recibió)
      32-63  error temporal, la red SIGUE intentando -> "en_proceso"
      64+    error permanente o se venció el tiempo  -> "no_entregado"
    """
    if st <= 31:
        return "entregado"
    if st <= 63:
        return "en_proceso"
    return "no_entregado"


def parsear_cds(linea: str):
    """
    Lee un aviso de entrega en modo texto:
      +CDS: <fo>,<mr>,"<numero>",<tipo>,"<hora_envio>","<hora_entrega>",<st>
    Devuelve un dict o None si la línea no se entiende.
    """
    try:
        campos = next(csv.reader([linea.split(":", 1)[1].strip()]))
        campos = [c.strip() for c in campos]
        if len(campos) < 7:
            return None
        return {
            "referencia":  int(campos[1]),
            "numero":      campos[2],
            "hora_red":    campos[5],          # hora en que la red registra la entrega
            "codigo":      int(campos[6]),
            "estado":      estado_de_reporte(int(campos[6])),
        }
    except (IndexError, ValueError, StopIteration):
        return None


# ── Reportes de entrega (memoria + archivo) ──────────────────

class Reportes:
    """Guarda los reportes de entrega recibidos. Cada uno tiene un id creciente para que el
    servidor PHP pida solo los nuevos (/reportes?desde=<id>). Se guardan en un archivo para
    no perderlos si la Pi se reinicia antes de que PHP los lea."""

    def __init__(self, archivo):
        self._archivo = archivo
        self._lock = threading.Lock()
        self._lista = []
        self._sig_id = 1
        try:
            with open(archivo, encoding="utf-8") as f:
                datos = json.load(f)
            self._lista = datos.get("reportes", [])
            self._sig_id = int(datos.get("sig_id", 1))
        except (OSError, ValueError):
            pass

    def agregar(self, rep: dict):
        with self._lock:
            rep = dict(rep, id=self._sig_id, recibido_en=datetime.now().isoformat(timespec="seconds"))
            self._sig_id += 1
            self._lista.append(rep)
            limite = (datetime.now() - timedelta(hours=HORAS_REPORTES)).isoformat(timespec="seconds")
            self._lista = [r for r in self._lista if r["recibido_en"] >= limite][-2000:]
            self._guardar()
        log.info(f"Reporte de entrega: ref {rep['referencia']} -> {rep['estado']} (código {rep['codigo']})")

    def desde(self, ultimo_id: int):
        with self._lock:
            return [r for r in self._lista if r["id"] > ultimo_id], self._sig_id - 1

    def _guardar(self):
        try:
            tmp = self._archivo + ".tmp"
            with open(tmp, "w", encoding="utf-8") as f:
                json.dump({"sig_id": self._sig_id, "reportes": self._lista}, f)
            os.replace(tmp, self._archivo)
        except OSError as e:
            log.warning(f"No se pudieron guardar los reportes en disco: {e}")


reportes = Reportes(ARCHIVO_REPORTES)


# ── Módem: puerto siempre abierto + hilo lector ──────────────

class Modem:
    """
    Dueño ÚNICO del puerto serial.
      * Un hilo lector lee todo lo que manda el módem: los avisos +CDS van a `reportes`
        y el resto (OK, ERROR, +CMGS, ">") a una cola que leen los comandos.
      * Un candado hace que los comandos se ejecuten de uno en uno (el módem es uno solo).
      * Si el puerto falla (cable suelto, módem reiniciado), se cierra y se vuelve a abrir
        y configurar en la siguiente petición.
    """

    def __init__(self, puerto, baud):
        self.puerto = puerto
        self.baud = baud
        self._ser = None
        self._lineas = queue.Queue()
        self._lock = threading.RLock()

    # -- conexión --
    def _abrir(self):
        if self._ser is not None and self._ser.is_open:
            return
        self._ser = serial.Serial(self.puerto, self.baud, timeout=0.2)
        self._lineas = queue.Queue()
        threading.Thread(target=self._lector, args=(self._ser, self._lineas), daemon=True).start()
        for cmd in CONFIG_MODEM:
            r = self._comando_sin_lock(cmd)
            if "OK" not in r and cmd.startswith("AT+CSMP="):
                # Con la SIM de Telcel responde "+CMS ERROR: 313" porque no puede guardarlo en la SIM,
                # pero el valor sí queda puesto en el módem: se confirma leyéndolo.
                actual = self._comando_sin_lock("AT+CSMP?")
                if cmd.split("=", 1)[1] in actual:
                    r = "OK"
            if "OK" not in r:
                log.warning(f"El módem no aceptó {cmd}: {r.strip() or 'sin respuesta'}")
        log.info(f"Módem listo en {self.puerto} (reportes de entrega activados)")

    def _cerrar(self):
        try:
            if self._ser is not None:
                self._ser.close()
        except Exception:
            pass
        self._ser = None

    def _lector(self, ser, lineas):
        """Hilo que lee el módem todo el tiempo. Separa los reportes de entrega del resto."""
        buf = ""
        while True:
            try:
                datos = ser.read(ser.in_waiting or 1)
            except Exception:
                lineas.put(None)          # avisa a quien espere que el puerto se cayó
                return
            if not datos:
                if not ser.is_open:
                    return
                continue
            buf += datos.decode(errors="ignore")
            while "\n" in buf or "\r" in buf:
                corte = min(i for i in (buf.find("\r"), buf.find("\n")) if i >= 0)
                linea, buf = buf[:corte].strip(), buf[corte + 1:]
                if not linea:
                    continue
                if linea.startswith("+CDS:"):
                    rep = parsear_cds(linea)
                    if rep:
                        reportes.agregar(rep)
                    else:
                        log.warning(f"Reporte de entrega que no se entendió: {linea}")
                else:
                    lineas.put(linea)
            if buf.strip() == ">":          # el módem pide el texto del SMS (sin salto de línea)
                lineas.put(">")
                buf = ""

    def _esperar(self, patrones, timeout):
        """Junta líneas del módem hasta que alguna contenga uno de los patrones o se acabe el tiempo."""
        fin, juntas = time.time() + timeout, []
        while time.time() < fin:
            try:
                linea = self._lineas.get(timeout=max(0.05, fin - time.time()))
            except queue.Empty:
                break
            if linea is None:
                raise serial.SerialException("Se perdió la conexión con el módem")
            juntas.append(linea)
            if any(p in linea for p in patrones):
                break
        return "\n".join(juntas)

    def _vaciar(self):
        while True:
            try:
                self._lineas.get_nowait()
            except queue.Empty:
                return

    def _comando_sin_lock(self, comando, esperar=("OK", "ERROR"), timeout=3.0):
        self._vaciar()
        self._ser.write((comando + "\r").encode())
        return self._esperar(esperar, timeout)

    # -- uso público --
    def comando(self, comando, esperar=("OK", "ERROR"), timeout=3.0):
        with self._lock:
            try:
                self._abrir()
                return self._comando_sin_lock(comando, esperar, timeout)
            except serial.SerialException:
                self._cerrar()
                raise

    def enviar_sms(self, numero: str, mensaje: str) -> dict:
        """
        Envía un SMS y devuelve {'ok', 'detalle', 'referencia'}.
        Solo es "enviado" si la red responde +CMGS: <referencia>. La entrega al celular
        se confirma después, con el reporte +CDS de esa misma referencia.
        """
        mensaje = a_ascii(mensaje)
        with self._lock:
            try:
                self._abrir()
                self._vaciar()
                self._ser.write(f'AT+CMGS="{numero}"\r'.encode())
                r = self._esperar([">", "ERROR"], 8)
                if ">" not in r:
                    self._ser.write(b"\x1B")                 # ESC: cancela cualquier envío a medias
                    return {"ok": False, "detalle": f"El módem no quedó listo para el mensaje: {r.strip() or 'sin respuesta'}"}

                self._ser.write(mensaje.encode("ascii") + b"\x1A")   # texto + Ctrl+Z
                respuesta = self._esperar(["+CMGS:", "ERROR"], ESPERA_ENVIO)
                m = re.search(r"\+CMGS:\s*(\d+)", respuesta)
                if m:
                    self._esperar(["OK"], 1)                 # el OK que sigue al +CMGS
                    log.info(f"SMS enviado a {numero} (referencia {m.group(1)})")
                    return {"ok": True, "detalle": respuesta.strip(), "referencia": int(m.group(1))}
                log.warning(f"Fallo al enviar SMS a {numero}: {respuesta.strip()}")
                return {"ok": False, "detalle": respuesta.strip() or "Sin confirmación del módem (tiempo agotado)"}
            except serial.SerialException as e:
                self._cerrar()
                log.error(f"Error de puerto serial: {e}")
                return {"ok": False, "detalle": f"Error de puerto serial: {e}"}
            except Exception as e:
                log.error(f"Error inesperado: {e}")
                return {"ok": False, "detalle": f"Error inesperado: {e}"}


modem = Modem(SERIAL_PORT, BAUD_RATE)


def enviar_sms(numero: str, mensaje: str) -> dict:
    return modem.enviar_sms(numero, mensaje)


def consultar_estado() -> dict:
    """
    Consulta si el módem responde, si tiene SIM detectada y
    la intensidad de señal celular (0-100%).
    """
    try:
        resp_at = modem.comando("AT", timeout=2)
        if "OK" not in resp_at:
            return {"en_linea": False, "error": "El módem no respondió a AT"}

        resp_sim = modem.comando("AT+CPIN?", timeout=2)
        sim_detectada = "READY" in resp_sim

        # CSQ devuelve 0-31, "99" = desconocido
        resp_csq = modem.comando("AT+CSQ", timeout=2)
        match = re.search(r"\+CSQ:\s*(\d+)", resp_csq)
        señal_pct = None
        if match:
            valor = int(match.group(1))
            if valor != 99:
                señal_pct = round((valor / 31) * 100)

        return {"en_linea": True, "sim_detectada": sim_detectada, "señal": señal_pct}

    except serial.SerialException as e:
        return {"en_linea": False, "error": f"Error de puerto serial: {e}"}
    except Exception as e:
        return {"en_linea": False, "error": f"Error inesperado: {e}"}


# ── Rutas HTTP ────────────────────────────────────────────────

@app.route("/sms", methods=["POST"])
def ruta_enviar_sms():
    data = request.get_json(silent=True) or {}
    numero  = (data.get("numero")  or "").strip()
    mensaje = (data.get("mensaje") or "").strip()

    if not numero or not mensaje:
        return jsonify({"ok": False, "detalle": "Faltan 'numero' o 'mensaje'"}), 400

    if not numero_valido(numero):
        return jsonify({"ok": False, "detalle": "Formato de número inválido, usa +52XXXXXXXXXX"}), 400

    if len(mensaje) > 459:  # límite de 3 SMS concatenados aprox.
        return jsonify({"ok": False, "detalle": "Mensaje demasiado largo"}), 400

    resultado = enviar_sms(numero, mensaje)
    codigo_http = 200 if resultado["ok"] else 502
    return jsonify(resultado), codigo_http


@app.route("/reportes", methods=["GET"])
def ruta_reportes():
    """Reportes de entrega recibidos después de ?desde=<id> (0 = todos los guardados)."""
    try:
        desde = int(request.args.get("desde", "0"))
    except ValueError:
        desde = 0
    lista, ultimo = reportes.desde(desde)
    return jsonify({"ok": True, "ultimo_id": ultimo, "reportes": lista})


@app.route("/status", methods=["GET"])
def ruta_status():
    resultado = consultar_estado()
    codigo_http = 200 if resultado.get("en_linea") else 503
    return jsonify(resultado), codigo_http


@app.route("/apagar", methods=["POST"])
def ruta_apagar():
    """Apaga la Raspberry desde el panel (botón en la pantalla SMS, solo administrador).
    Sin token configurado NO se permite: cualquiera en la red podría apagarla."""
    if not GATEWAY_TOKEN:
        return jsonify({"ok": False, "detalle": "Apagado desactivado: el gateway no tiene GATEWAY_TOKEN."}), 403
    log.warning("Apagado de la Raspberry pedido desde SECURITY 187")
    # Se espera 3 s para que esta respuesta alcance a llegar al panel antes de apagar.
    # El usuario pi puede usar sudo sin contraseña; -n hace que falle en vez de quedarse esperando una.
    threading.Timer(3, lambda: os.system("sudo -n /sbin/shutdown -h now")).start()
    return jsonify({"ok": True, "detalle": "La Raspberry se apagará en unos segundos."})


@app.route("/reiniciar", methods=["POST"])
def ruta_reiniciar():
    """Reinicia la Raspberry desde el panel (botón en la pantalla SMS, solo administrador).
    Útil si el módem se traba. Igual que /apagar: sin token configurado NO se permite."""
    if not GATEWAY_TOKEN:
        return jsonify({"ok": False, "detalle": "Reinicio desactivado: el gateway no tiene GATEWAY_TOKEN."}), 403
    log.warning("Reinicio de la Raspberry pedido desde SECURITY 187")
    threading.Timer(3, lambda: os.system("sudo -n /sbin/shutdown -r now")).start()
    return jsonify({"ok": True, "detalle": "La Raspberry se reiniciará en unos segundos."})


@app.route("/", methods=["GET"])
def ruta_raiz():
    return jsonify({
        "servicio": "SECURITY Gateway SMS",
        "endpoints": ["/sms (POST)", "/status (GET)", "/reportes (GET)", "/apagar (POST)", "/reiniciar (POST)"],
    })


if __name__ == "__main__":
    if not GATEWAY_TOKEN:
        log.warning("GATEWAY_TOKEN vacío: cualquiera en la red puede enviar SMS. Configúralo (ver README).")
    log.info(f"Iniciando gateway SMS en {HOST}:{PORT}, puerto serial {SERIAL_PORT}")
    try:
        modem.comando("AT", timeout=2)      # abre y configura el módem desde el arranque
    except Exception as e:
        log.warning(f"El módem no respondió al arrancar ({e}); se reintentará con la primera petición.")
    try:
        from waitress import serve          # servidor de producción (pip install waitress), si está instalado
        serve(app, host=HOST, port=PORT, threads=4)
    except ImportError:
        app.run(host=HOST, port=PORT, threaded=True)   # servidor de desarrollo de Flask
