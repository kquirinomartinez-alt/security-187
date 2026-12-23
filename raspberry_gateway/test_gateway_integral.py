#!/usr/bin/env python3
# ============================================================
# SECURITY — Prueba integral del Gateway SMS
#
# Este script levanta el gateway simulado en un hilo y, en el
# mismo proceso, ejecuta peticiones HTTP idénticas a las que
# hace includes/sms.php (_llamar_gateway_raspberry y
# verificar_gateway_raspberry), para validar toda la cadena
# de comunicación sin necesitar la Raspberry Pi física.
# ============================================================

import threading
import time
import json
import urllib.request
import urllib.error
from flask import Flask, request, jsonify
import re
import random
import logging

logging.getLogger('werkzeug').setLevel(logging.ERROR)  # silenciar logs HTTP de Flask

# ────────────────────────────────────────────────────────────
# GATEWAY SIMULADO (idéntico en comportamiento a mock_gateway.py)
# ────────────────────────────────────────────────────────────
app = Flask(__name__)

ESCENARIO = {"sin_sim": False, "sin_señal": False, "fallo_envio": False, "latencia": 0.3}


def numero_valido(numero):
    return bool(re.match(r"^\+\d{10,15}$", numero))


@app.route("/sms", methods=["POST"])
def ruta_sms():
    data = request.get_json(silent=True) or {}
    numero  = (data.get("numero")  or "").strip()
    mensaje = (data.get("mensaje") or "").strip()

    if not numero or not mensaje:
        return jsonify({"ok": False, "detalle": "Faltan 'numero' o 'mensaje'"}), 400
    if not numero_valido(numero):
        return jsonify({"ok": False, "detalle": "Formato de número inválido"}), 400

    time.sleep(ESCENARIO["latencia"])

    if ESCENARIO["fallo_envio"]:
        return jsonify({"ok": False, "detalle": "ERROR simulado: +CMS ERROR: 500"}), 502

    return jsonify({"ok": True, "detalle": f"+CMGS: {random.randint(1,999)}\r\nOK"}), 200


@app.route("/status", methods=["GET"])
def ruta_status():
    if ESCENARIO["sin_sim"]:
        return jsonify({"en_linea": True, "sim_detectada": False, "señal": None}), 200
    señal = None if ESCENARIO["sin_señal"] else random.randint(60, 95)
    return jsonify({"en_linea": True, "sim_detectada": True, "señal": señal}), 200


def levantar_servidor():
    app.run(host="127.0.0.1", port=5050, debug=False, use_reloader=False)


# ────────────────────────────────────────────────────────────
# CLIENTE DE PRUEBA — replica la lógica EXACTA de includes/sms.php
# ────────────────────────────────────────────────────────────

GATEWAY_URL = "http://127.0.0.1:5050"


def llamar_gateway_raspberry(numero, mensaje, max_intentos=2):
    """
    Réplica de _llamar_gateway_raspberry() en includes/sms.php:
    - hace POST a /sms con JSON {numero, mensaje}
    - timeout de conexión corto, reintenta una vez si falla
    """
    payload = json.dumps({"numero": numero, "mensaje": mensaje}).encode("utf-8")

    intentos = 0
    ultimo_error = None

    while intentos < max_intentos:
        intentos += 1
        try:
            req = urllib.request.Request(
                f"{GATEWAY_URL}/sms",
                data=payload,
                headers={"Content-Type": "application/json"},
                method="POST",
            )
            with urllib.request.urlopen(req, timeout=10) as resp:
                body = json.loads(resp.read().decode())
                return {"ok": body.get("ok", False), "response": body, "intentos": intentos}

        except urllib.error.HTTPError as e:
            # El gateway respondió pero con código de error (ej. 502, 400)
            body = json.loads(e.read().decode())
            ultimo_error = f"El gateway respondió con código HTTP {e.code}: {body.get('detalle')}"
            return {"ok": False, "error": ultimo_error, "intentos": intentos}

        except (urllib.error.URLError, TimeoutError) as e:
            ultimo_error = f"No se pudo conectar al gateway ({e})"
            if intentos < max_intentos:
                time.sleep(0.8)

    return {"ok": False, "error": ultimo_error, "intentos": intentos}


def verificar_gateway_raspberry():
    """Réplica de verificar_gateway_raspberry() en includes/sms.php"""
    try:
        req = urllib.request.Request(f"{GATEWAY_URL}/status", method="GET")
        with urllib.request.urlopen(req, timeout=5) as resp:
            body = json.loads(resp.read().decode())
            return {
                "en_linea": True,
                "señal": body.get("señal"),
                "sim": body.get("sim_detectada"),
                "error": None,
            }
    except Exception as e:
        return {"en_linea": False, "error": f"No se pudo contactar al gateway ({e})"}


def construir_mensaje(nombre, tipo, hora):
    """Réplica de construir_mensaje() en includes/sms.php"""
    fecha = time.strftime("%d/%m/%Y")
    plantillas = {
        "entrada":  f"CBTIS 187: {nombre} ingresó a la escuela el {fecha} a las {hora}.",
        "salida":   f"CBTIS 187: {nombre} salió de la escuela el {fecha} a las {hora}.",
        "ausencia": f"CBTIS 187: {nombre} no asistió a clases el {fecha}. Comuníquese con la institución.",
        "alerta":   f"CBTIS 187 ALERTA: Se requiere su presencia para {nombre}. Contacte a la dirección.",
    }
    return plantillas.get(tipo, f"CBTIS 187: Notificación sobre {nombre} el {fecha}.")


# ────────────────────────────────────────────────────────────
# SUITE DE PRUEBAS
# ────────────────────────────────────────────────────────────

def linea(): print("─" * 64)

def resultado(ok, texto):
    icono = "✅" if ok else "❌"
    print(f"  {icono} {texto}")

def main():
    print()
    linea()
    print("  PRUEBA INTEGRAL — Gateway SMS (Raspberry Pi simulada)")
    linea()
    print()

    total = 0
    pasaron = 0

    # ── Test 1: Gateway en línea con señal y SIM normales ──────
    print("TEST 1 — Verificación de estado del gateway (escenario normal)")
    ESCENARIO.update(sin_sim=False, sin_señal=False, fallo_envio=False)
    status = verificar_gateway_raspberry()
    total += 1
    ok = status["en_linea"] and status["sim"] and status["señal"] is not None
    if ok: pasaron += 1
    resultado(ok, f"en_linea={status['en_linea']}, sim={status['sim']}, señal={status['señal']}%")
    print()

    # ── Test 2: Envío exitoso de SMS de entrada ─────────────────
    print("TEST 2 — Envío de SMS automático al escanear credencial (entrada)")
    mensaje = construir_mensaje("ANA SOFÍA SALAZAR MEDINA", "entrada", "10:45")
    print(f"  Mensaje construido: {mensaje!r}")
    inicio = time.time()
    res = llamar_gateway_raspberry("+524440000001", mensaje)
    duracion = time.time() - inicio
    total += 1
    if res["ok"]: pasaron += 1
    resultado(res["ok"], f"ok={res['ok']}, intentos={res['intentos']}, tiempo={duracion:.2f}s")
    print()

    # ── Test 3: Envío exitoso de SMS de salida ──────────────────
    print("TEST 3 — Envío de SMS automático al escanear credencial (salida)")
    mensaje = construir_mensaje("LUIS ÁNGEL NAVARRO PONCE", "salida", "14:20")
    print(f"  Mensaje construido: {mensaje!r}")
    res = llamar_gateway_raspberry("+524440000002", mensaje)
    total += 1
    if res["ok"]: pasaron += 1
    resultado(res["ok"], f"ok={res['ok']}, intentos={res['intentos']}")
    print()

    # ── Test 4: Validación de número de teléfono mal formado ───
    print("TEST 4 — Rechazo de número de teléfono inválido")
    res = llamar_gateway_raspberry("4440000001", "Mensaje de prueba")  # sin +52
    total += 1
    ok = not res["ok"]  # esperamos que falle
    if ok: pasaron += 1
    resultado(ok, f"El gateway rechazó correctamente el número sin formato: {res.get('error')}")
    print()

    # ── Test 5: Gateway falla al enviar (simula error del módem) ─
    print("TEST 5 — Manejo de fallo en el envío (módem reporta error)")
    ESCENARIO.update(fallo_envio=True)
    res = llamar_gateway_raspberry("+524440000001", "Mensaje que va a fallar")
    total += 1
    ok = not res["ok"] and res["intentos"] == 1  # falla pero sin reintentar innecesariamente (HTTPError es definitivo)
    if ok: pasaron += 1
    resultado(ok, f"ok={res['ok']}, error capturado correctamente: {res.get('error')}")
    ESCENARIO.update(fallo_envio=False)
    print()

    # ── Test 6: SIM no detectada ─────────────────────────────────
    print("TEST 6 — Detección de SIM no insertada")
    ESCENARIO.update(sin_sim=True)
    status = verificar_gateway_raspberry()
    total += 1
    ok = status["en_linea"] and not status["sim"]
    if ok: pasaron += 1
    resultado(ok, f"en_linea={status['en_linea']}, sim={status['sim']} (correctamente detectado como ausente)")
    ESCENARIO.update(sin_sim=False)
    print()

    # ── Test 7: Sin señal celular ────────────────────────────────
    print("TEST 7 — Detección de señal celular nula (fuera de cobertura)")
    ESCENARIO.update(sin_señal=True)
    status = verificar_gateway_raspberry()
    total += 1
    ok = status["en_linea"] and status["señal"] is None
    if ok: pasaron += 1
    resultado(ok, f"señal={status['señal']} (correctamente detectado como sin cobertura)")
    ESCENARIO.update(sin_señal=False)
    print()

    # ── Test 8: Gateway completamente apagado/inaccesible ────────
    print("TEST 8 — Gateway apagado o fuera de red (timeout de conexión)")
    GATEWAY_URL_ORIGINAL = GATEWAY_URL
    # Apuntamos a un puerto que nadie escucha, simulando Pi apagada
    import builtins
    def verificar_gateway_apagado():
        try:
            req = urllib.request.Request("http://127.0.0.1:5051/status", method="GET")
            with urllib.request.urlopen(req, timeout=2) as resp:
                return {"en_linea": True}
        except Exception as e:
            return {"en_linea": False, "error": f"No se pudo contactar al gateway ({e})"}
    status = verificar_gateway_apagado()
    total += 1
    ok = not status["en_linea"]
    if ok: pasaron += 1
    resultado(ok, f"Detectado correctamente: {status.get('error')}")
    print()

    # ── Resumen ──────────────────────────────────────────────────
    linea()
    print(f"  RESULTADO FINAL: {pasaron}/{total} pruebas pasaron")
    linea()
    print()

    return pasaron == total


if __name__ == "__main__":
    # Levantar el gateway simulado en un hilo en segundo plano
    hilo = threading.Thread(target=levantar_servidor, daemon=True)
    hilo.start()
    time.sleep(1.0)  # darle tiempo a Flask para arrancar

    exito = main()
    exit(0 if exito else 1)
