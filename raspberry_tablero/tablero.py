#!/usr/bin/env python3
# ============================================================
# SECURITY 187 — Tablero de dirección (corre en la Raspberry Pi)
#
# Página de SOLO CONSULTA para la directora: por grupo, quién está dentro,
# quién ya salió, quién aún no entra, quién faltó y quién no registró su salida.
# Se actualiza sola cada 30 segundos.
#
# - Lee la base de datos de la laptop (MariaDB de XAMPP) con un usuario de SOLO LECTURA.
# - Se entra con el mismo correo y contraseña de SECURITY (solo Administrador y Directivo).
# - Funciona dentro de la red de la escuela. NO publicarlo en internet: son datos de menores.
#
# Ejecutar:  python3 tablero.py   (configuración con variables de entorno, ver tablero.service)
# ============================================================

import hmac
import logging
import os
import secrets
import threading
import time
from datetime import date, datetime, timedelta
from functools import wraps

import bcrypt
import pymysql
from flask import Flask, jsonify, redirect, render_template, request, session, url_for

# ── Configuración (variables de entorno) ─────────────────────
DB = {
    "host":     os.environ.get("DB_HOST", "192.168.1.10"),     # IP de la laptop del escáner
    "port":     int(os.environ.get("DB_PORT", "3306")),
    "user":     os.environ.get("DB_USER", "tablero"),          # usuario de SOLO LECTURA
    "password": os.environ.get("DB_PASS", ""),
    "database": os.environ.get("DB_NAME", "cbtis187"),
}
PUERTO       = int(os.environ.get("PUERTO", "8080"))
# Con nginx delante (HTTPS) el tablero escucha solo en 127.0.0.1 y confía en la IP que le pasa nginx
HOST         = os.environ.get("HOST", "0.0.0.0")
DETRAS_DE_PROXY = os.environ.get("DETRAS_DE_PROXY", "0") == "1"
TOLERANCIA   = int(os.environ.get("TOLERANCIA_MIN", "20"))    # minutos después de la entrada para marcar "Faltó"
DIAS_CLASE   = {int(d) for d in os.environ.get("DIAS_CLASE", "1,2,3,4,5").split(",") if d.strip()}  # 1 = lunes


def _horario(texto, defecto):
    """'07:00-13:20' -> (time(7,0), time(13,20))"""
    try:
        ini, fin = (texto or defecto).split("-")
        return (datetime.strptime(ini.strip(), "%H:%M").time(), datetime.strptime(fin.strip(), "%H:%M").time())
    except ValueError:
        return _horario(defecto, defecto)


HORARIOS = {
    "Matutino":   _horario(os.environ.get("MATUTINO"),   "07:00-13:20"),
    "Vespertino": _horario(os.environ.get("VESPERTINO"), "13:30-19:40"),
}
ROLES_PERMITIDOS = ("admin", "directivo")
MAX_FALLOS, BLOQUEO_SEG = 5, 300            # 5 contraseñas mal = 5 minutos sin poder intentar

logging.basicConfig(level=logging.INFO, format="%(asctime)s [%(levelname)s] %(message)s")
log = logging.getLogger("tablero")

app = Flask(__name__)
if DETRAS_DE_PROXY:
    # Sin esto todas las visitas parecerían venir de 127.0.0.1 y el bloqueo por intentos castigaría a todos
    from werkzeug.middleware.proxy_fix import ProxyFix
    app.wsgi_app = ProxyFix(app.wsgi_app, x_for=1, x_proto=1)


def _clave_secreta():
    """Clave para firmar la sesión. Se crea una vez y se guarda junto al programa."""
    if os.environ.get("TABLERO_SECRET"):
        return os.environ["TABLERO_SECRET"]
    ruta = os.path.join(os.path.dirname(os.path.abspath(__file__)), "secreto.key")
    try:
        with open(ruta, encoding="ascii") as f:
            return f.read().strip()
    except OSError:
        clave = secrets.token_hex(32)
        with open(ruta, "w", encoding="ascii") as f:
            f.write(clave)
        os.chmod(ruta, 0o600)
        return clave


app.config.update(
    SECRET_KEY=_clave_secreta(),
    SESSION_COOKIE_HTTPONLY=True,
    SESSION_COOKIE_SAMESITE="Strict",
    SESSION_COOKIE_SECURE=DETRAS_DE_PROXY,     # con HTTPS la cookie nunca viaja sin cifrar
    PERMANENT_SESSION_LIFETIME=timedelta(hours=8),
)


# ── Base de datos ─────────────────────────────────────────────

def consulta(sql, params=()):
    con = pymysql.connect(**DB, charset="utf8mb4", cursorclass=pymysql.cursors.DictCursor,
                          connect_timeout=4, read_timeout=8)
    try:
        with con.cursor() as cur:
            cur.execute(sql, params)
            return cur.fetchall()
    finally:
        con.close()


def _a_hora(valor):
    """MariaDB devuelve las columnas TIME como timedelta: se pasan a 'HH:MM'."""
    if valor is None:
        return None
    if isinstance(valor, timedelta):
        s = int(valor.total_seconds())
        return f"{s // 3600:02d}:{s % 3600 // 60:02d}"
    return str(valor)[:5]


# ── Lógica: estado de cada alumno ─────────────────────────────

ESTADOS = ("dentro", "salio", "aun_no", "falto", "sin_salida", "sin_clases")


def estado_alumno(turno: str, registro: dict | None, ahora: datetime, dia_clase: bool) -> str:
    """
    registro = la ÚLTIMA lectura de hoy del alumno (o None si no ha escaneado).
      dentro      entró y no ha salido (y su turno no ha terminado)
      sin_salida  entró, no registró salida y su turno ya terminó
      salio       entró y salió
      aun_no      no ha escaneado, pero todavía está dentro de la tolerancia
      falto       no ha escaneado y ya pasó la tolerancia
      sin_clases  hoy no es día de clases (fin de semana)
    """
    inicio, fin = HORARIOS.get(turno, HORARIOS["Matutino"])
    hoy = ahora.date()
    if registro:
        if registro.get("hora_salida") is None:
            return "sin_salida" if ahora.time() > fin else "dentro"
        return "salio"
    if not dia_clase:
        return "sin_clases"
    limite = datetime.combine(hoy, inicio) + timedelta(minutes=TOLERANCIA)
    return "falto" if ahora >= limite else "aun_no"


def estado_escuela(ahora: datetime | None = None) -> dict:
    ahora = ahora or datetime.now()
    hoy = ahora.date()
    dia_clase = ahora.isoweekday() in DIAS_CLASE

    alumnos = consulta(
        """SELECT a.id_alumno, a.nombre, a.apellido_paterno, a.apellido_materno, a.numero_control,
                  a.grupo, a.semestre, a.turno, TRIM(e.nombre) AS especialidad
             FROM alumnos a
             JOIN especialidades e ON e.id_especialidad = a.id_especialidad
            WHERE a.activo = 1
            ORDER BY a.semestre, a.grupo, e.nombre, a.apellido_paterno, a.apellido_materno, a.nombre""")
    # Última lectura de hoy de cada alumno (la de id más alto)
    ultimas = consulta(
        """SELECT r.id_alumno, r.hora_entrada, r.hora_salida
             FROM registros r
             JOIN (SELECT id_alumno, MAX(id) AS id FROM registros WHERE fecha = %s GROUP BY id_alumno) u
               ON u.id = r.id""", (hoy,))
    por_alumno = {r["id_alumno"]: r for r in ultimas}

    resumen = {e: 0 for e in ESTADOS}
    grupos = {}
    for a in alumnos:
        reg = por_alumno.get(a["id_alumno"])
        est = estado_alumno(a["turno"], reg, ahora, dia_clase)
        resumen[est] += 1
        letras = str(a["grupo"]).lstrip("0123456789")
        clave = f"{a['semestre']}{letras} {a['especialidad']}"
        g = grupos.setdefault(clave, {
            "clave": clave, "semestre": a["semestre"], "grupo": letras, "especialidad": a["especialidad"],
            "turno": a["turno"], "conteo": {e: 0 for e in ESTADOS}, "alumnos": []})
        g["conteo"][est] += 1
        g["alumnos"].append({
            "nombre": f"{a['apellido_paterno']} {a['apellido_materno']} {a['nombre']}".strip(),
            "control": a["numero_control"],
            "estado": est,
            "entrada": _a_hora(reg["hora_entrada"]) if reg else None,
            "salida": _a_hora(reg["hora_salida"]) if reg else None,
        })
    return {
        "ok": True,
        "fecha": hoy.isoformat(),
        "hora": ahora.strftime("%H:%M:%S"),
        "dia_clase": dia_clase,
        "horarios": {t: f"{h[0]:%H:%M}–{h[1]:%H:%M}" for t, h in HORARIOS.items()},
        "tolerancia": TOLERANCIA,
        "total": len(alumnos),
        "resumen": resumen,
        "grupos": list(grupos.values()),
    }


# ── Inicio de sesión (cuentas de SECURITY) ───────────────────

_fallos, _fallos_lock = {}, threading.Lock()


def _espera_bloqueo(ip):
    """Segundos que faltan para que esta IP pueda volver a intentar (0 = no está bloqueada)."""
    with _fallos_lock:
        n, hasta = _fallos.get(ip, (0, 0))
        return max(0, int(hasta - time.time() + 0.999))


def _bloqueado(ip):
    return _espera_bloqueo(ip) > 0


def _registrar_fallo(ip):
    with _fallos_lock:
        n, hasta = _fallos.get(ip, (0, 0))
        n += 1
        _fallos[ip] = (0, time.time() + BLOQUEO_SEG) if n >= MAX_FALLOS else (n, 0)


def verificar_usuario(email, password):
    """Devuelve el usuario si el correo y la contraseña son correctos y su rol puede ver el tablero."""
    filas = consulta("SELECT id_usuario, nombre, password, rol FROM usuarios_sistema WHERE email = %s AND activo = 1 LIMIT 1",
                     (email,))
    hash_guardado = (filas[0]["password"] if filas else "$2y$10$" + "x" * 53).encode()
    # PHP guarda los hashes como $2y$; bcrypt de Python usa $2b$ (es el mismo algoritmo)
    if hash_guardado.startswith(b"$2y$"):
        hash_guardado = b"$2b$" + hash_guardado[4:]
    try:
        correcto = bcrypt.checkpw(password.encode(), hash_guardado)
    except ValueError:
        correcto = False
    if not filas or not correcto:
        return None, "Correo o contraseña incorrectos."
    if filas[0]["rol"] not in ROLES_PERMITIDOS:
        return None, "Tu cuenta no tiene acceso al tablero de dirección."
    return filas[0], None


REVISAR_CUENTA_SEG = 60     # cada cuánto se confirma que la cuenta sigue activa y con rol permitido


def cuenta_sigue_valida():
    """Si en SECURITY desactivan la cuenta o le cambian el rol, la sesión del tablero se cierra (máx. 1 min)."""
    u = session.get("usuario")
    if not u:
        return False
    if time.time() - session.get("revisado", 0) < REVISAR_CUENTA_SEG:
        return True
    try:
        filas = consulta("SELECT rol FROM usuarios_sistema WHERE id_usuario = %s AND activo = 1 LIMIT 1", (u["id"],))
    except pymysql.MySQLError:
        return True             # sin base de datos no se puede revisar; el tablero ya avisa que no hay conexión
    if not filas or filas[0]["rol"] not in ROLES_PERMITIDOS:
        log.info(f"Sesión cerrada: la cuenta {u['id']} ya no está activa o cambió de rol")
        session.clear()
        return False
    session["revisado"] = time.time()
    return True


def requiere_sesion(f):
    @wraps(f)
    def envoltura(*a, **k):
        if not cuenta_sigue_valida():
            if request.path.startswith("/api/"):
                return jsonify({"ok": False, "error": "Tu sesión terminó. Vuelve a entrar."}), 401
            return redirect(url_for("entrar"))
        return f(*a, **k)
    return envoltura


@app.after_request
def cabeceras_seguras(resp):
    resp.headers["X-Content-Type-Options"] = "nosniff"
    resp.headers["X-Frame-Options"] = "DENY"
    resp.headers["Referrer-Policy"] = "no-referrer"
    resp.headers["Cache-Control"] = "no-store"
    return resp


@app.route("/entrar", methods=["GET", "POST"])
def entrar():
    error = None
    email = ""
    ip = request.remote_addr or "?"
    if request.method == "POST":
        email = request.form.get("email", "").strip()
        # El bloqueo cuenta por IP y también por correo: cambiar de equipo no da más intentos sobre la misma cuenta
        cuenta = "correo:" + email.lower()
        if _bloqueado(ip) or _bloqueado(cuenta):
            error = "Demasiados intentos. Espera 5 minutos."
        elif not hmac.compare_digest(request.form.get("csrf", ""), session.get("csrf", "-")):
            error = "La página expiró. Vuelve a intentarlo."
        else:
            try:
                usuario, error = verificar_usuario(email, request.form.get("password", ""))
            except pymysql.MySQLError as e:
                log.error(f"Sin conexión con la base de datos: {e}")
                usuario, error = None, "No hay conexión con la base de datos de la laptop."
            if usuario:
                session.clear()
                session.permanent = True
                session["usuario"] = {"id": usuario["id_usuario"], "nombre": usuario["nombre"], "rol": usuario["rol"]}
                session["revisado"] = time.time()
                log.info(f"Entró al tablero: {email}")
                return redirect(url_for("tablero"))
            if error == "Correo o contraseña incorrectos.":
                _registrar_fallo(ip)
                _registrar_fallo(cuenta)
                if _bloqueado(ip) or _bloqueado(cuenta):   # este fue el 5.º intento: se avisa ya, como en SECURITY
                    error = "Demasiados intentos. Espera 5 minutos."
    session["csrf"] = secrets.token_hex(16)
    espera = _espera_bloqueo(ip)
    if request.method == "POST" and email:
        espera = max(espera, _espera_bloqueo("correo:" + email.lower()))
    # espera > 0: la pantalla bloquea los campos y muestra la cuenta regresiva
    return render_template("login.html", error=error, csrf=session["csrf"], email=email, espera=espera)


@app.route("/salir", methods=["POST"])
def salir():
    session.clear()
    return redirect(url_for("entrar"))


@app.route("/")
@requiere_sesion
def tablero():
    return render_template("tablero.html", usuario=session["usuario"])


@app.route("/api/estado")
@requiere_sesion
def api_estado():
    try:
        return jsonify(estado_escuela())
    except pymysql.MySQLError as e:
        log.error(f"Error al consultar la base: {e}")
        return jsonify({"ok": False, "error": "No hay conexión con la base de datos de la laptop."}), 503


if __name__ == "__main__":
    log.info(f"Tablero de dirección en {HOST}:{PUERTO} (base {DB['database']} en {DB['host']})")
    try:
        from waitress import serve
        serve(app, host=HOST, port=PUERTO, threads=4)
    except ImportError:
        app.run(host=HOST, port=PUERTO)
