#!/usr/bin/env python3
# ============================================================
# SECURITY — Gateway SMS SIMULADO (para pruebas sin hardware)
#
# Imita el comportamiento de gateway_sms.py pero sin necesitar
# una Raspberry Pi, módem SIM7600G-H ni puerto serial real.
# Útil para probar la comunicación PHP <-> Gateway antes de
# tener el hardware armado físicamente.
#
# Ejecutar con: python3 mock_gateway.py
# ============================================================

from flask import Flask, request, jsonify
import re
import time
import random
import logging
import os
import hmac
import threading
from datetime import datetime

logging.basicConfig(level=logging.INFO, format="%(asctime)s [MOCK] %(message)s")
log = logging.getLogger("mock_gateway")

app = Flask(__name__)
GATEWAY_TOKEN = os.environ.get("GATEWAY_TOKEN", "")   # opcional: igual que el gateway real


@app.before_request
def verificar_token():
    if request.path in ("/sms", "/status", "/reportes") and GATEWAY_TOKEN:
        if not hmac.compare_digest(request.headers.get("X-Gateway-Token", "").encode(), GATEWAY_TOKEN.encode()):
            return jsonify({"ok": False, "detalle": "No autorizado"}), 401

# ── Configuración de simulación ──────────────────────────────
# Cambia estos valores para simular distintos escenarios
SIMULAR_SIN_SIM      = False   # True = la "SIM" no está detectada
SIMULAR_SIN_SEÑAL     = False  # True = señal nula (fuera de cobertura)
SIMULAR_FALLO_ENVIO   = False  # True = todos los envíos fallan
SIMULAR_LATENCIA_SEG  = 1.5    # segundos que tarda en "enviar" (como el módem real)
SIMULAR_ENTREGA_SEG   = (3, 8) # segundos después del envío en que "llega" el reporte de entrega
SIMULAR_NO_ENTREGADO  = 0.1    # fracción de SMS que la red reporta como NO entregados (celular apagado, número malo)

# Reportes de entrega simulados (igual formato que /reportes del gateway real)
_reportes, _rep_lock = [], threading.Lock()
_sig = {"ref": 0, "id": 1}


def _programar_reporte(referencia: int, numero: str):
    """Un rato después del envío, la "red" avisa si el SMS llegó al celular (como el +CDS real)."""
    def avisar():
        codigo = 70 if random.random() < SIMULAR_NO_ENTREGADO else 0
        with _rep_lock:
            _reportes.append({"id": _sig["id"], "referencia": referencia, "numero": numero, "codigo": codigo,
                              "estado": "entregado" if codigo == 0 else "no_entregado",
                              "hora_red": "", "recibido_en": datetime.now().isoformat(timespec="seconds")})
            _sig["id"] += 1
        log.info(f"Reporte simulado: ref {referencia} -> {'entregado' if codigo == 0 else 'NO entregado'}")
    threading.Timer(random.uniform(*SIMULAR_ENTREGA_SEG), avisar).start()


def numero_valido(numero: str) -> bool:
    return bool(re.match(r"^\+\d{10,15}$", numero))


@app.route("/sms", methods=["POST"])
def ruta_enviar_sms():
    data = request.get_json(silent=True) or {}
    numero  = (data.get("numero")  or "").strip()
    mensaje = (data.get("mensaje") or "").strip()

    log.info(f"Petición recibida -> numero={numero!r} mensaje={mensaje!r}")

    if not numero or not mensaje:
        return jsonify({"ok": False, "detalle": "Faltan 'numero' o 'mensaje'"}), 400

    if not numero_valido(numero):
        return jsonify({"ok": False, "detalle": "Formato de número inválido, usa +52XXXXXXXXXX"}), 400

    if len(mensaje) > 459:
        return jsonify({"ok": False, "detalle": "Mensaje demasiado largo"}), 400

    # Simula el tiempo real que tarda un módem en enviar por la red celular
    time.sleep(SIMULAR_LATENCIA_SEG)

    if SIMULAR_FALLO_ENVIO:
        log.warning(f"SMS simulado FALLIDO a {numero}")
        return jsonify({"ok": False, "detalle": "ERROR simulado: +CMS ERROR: 500"}), 502

    with _rep_lock:
        _sig["ref"] = (_sig["ref"] + 1) % 256       # como el módem real: 0-255 y vuelve a empezar
        referencia = _sig["ref"]
    _programar_reporte(referencia, numero)
    log.info(f"SMS simulado ENVIADO a {numero} (ref {referencia}): {mensaje[:50]}")
    return jsonify({"ok": True, "detalle": f"+CMGS: {referencia}", "referencia": referencia}), 200


@app.route("/reportes", methods=["GET"])
def ruta_reportes():
    try:
        desde = int(request.args.get("desde", "0"))
    except ValueError:
        desde = 0
    with _rep_lock:
        lista = [r for r in _reportes if r["id"] > desde]
        ultimo = _sig["id"] - 1
    return jsonify({"ok": True, "ultimo_id": ultimo, "reportes": lista})


@app.route("/status", methods=["GET"])
def ruta_status():
    if SIMULAR_SIN_SIM:
        return jsonify({"en_linea": True, "sim_detectada": False, "señal": None}), 200

    señal = None if SIMULAR_SIN_SEÑAL else random.randint(60, 95)

    return jsonify({
        "en_linea": True,
        "sim_detectada": True,
        "señal": señal,
    }), 200


@app.route("/", methods=["GET"])
def ruta_raiz():
    return jsonify({
        "servicio": "SECURITY Gateway SMS (SIMULADO — sin hardware real)",
        "endpoints": ["/sms (POST)", "/status (GET)", "/reportes (GET)"],
        "advertencia": "Este es un gateway de PRUEBA. No envía SMS reales.",
    })


if __name__ == "__main__":
    log.info("=" * 60)
    log.info("GATEWAY SIMULADO — no requiere Raspberry Pi ni módem real")
    log.info(f"SIMULAR_SIN_SIM={SIMULAR_SIN_SIM}  SIMULAR_SIN_SEÑAL={SIMULAR_SIN_SEÑAL}  SIMULAR_FALLO_ENVIO={SIMULAR_FALLO_ENVIO}")
    log.info("Escuchando en http://0.0.0.0:5000")
    log.info("=" * 60)
    app.run(host="0.0.0.0", port=5000)
