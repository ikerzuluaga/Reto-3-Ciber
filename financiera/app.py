"""App de gestión financiera de Villacorrupta (Reto 3 · DEE-AED).

- Login: OpenID Connect contra Keycloak (Authorization Code + PKCE).
  La app nunca ve la contraseña del usuario.
- Perfiles: roles compuestos del cliente `financiera` en Keycloak.
    consulta = cards:read, transactions:read, alerts:read
    gestion  = consulta + cards:write, alerts:write
  La app comprueba en el servidor el permiso concreto de cada ruta y deniega
  por defecto si el usuario no tiene ningún perfil.
- Operaciones de gestión: se identifican, se confirman y exigen haber vuelto
  a introducir la contraseña en Keycloak en los últimos minutos.
- Datos: se piden a MKD Fintech desde el servidor (mkd.py).
"""
import logging
import os
import re
import secrets
import time
from datetime import datetime, timezone
from decimal import Decimal, InvalidOperation
from functools import wraps
from urllib.parse import urlencode, urlsplit
from zoneinfo import ZoneInfo

from authlib.integrations.flask_client import OAuth
from flask import (Flask, abort, flash, redirect, render_template, request,
                   session, url_for)
from werkzeug.middleware.proxy_fix import ProxyFix

import mkd

logging.basicConfig(level=logging.INFO,
                    format="%(asctime)s %(levelname)s %(name)s %(message)s")
audit = logging.getLogger("audit")

app = Flask(__name__)
app.wsgi_app = ProxyFix(app.wsgi_app, x_proto=1, x_host=1)
app.secret_key = os.environ["FLASK_SECRET_KEY"]

# HTTPS obligatorio según las especificaciones técnicas (poner COOKIE_SECURE=false
# únicamente mientras se prueba sin TLS).
COOKIE_SECURE = os.environ.get("COOKIE_SECURE", "true").lower() == "true"

app.config.update(
    SESSION_COOKIE_HTTPONLY=True,
    SESSION_COOKIE_SAMESITE="Lax",
    SESSION_COOKIE_SECURE=COOKIE_SECURE,
    PERMANENT_SESSION_LIFETIME=1800,
)

OIDC_ISSUER = os.environ["OIDC_ISSUER"].rstrip("/")   # http://10.11.0.79:8081/realms/ldap
OIDC_CLIENT_ID = os.environ["OIDC_CLIENT_ID"]
_kc = urlsplit(OIDC_ISSUER)
KEYCLOAK_ORIGIN = f"{_kc.scheme}://{_kc.netloc}"   # los formularios de login/logout redirigen a Keycloak

oauth = OAuth(app)
oauth.register(
    name="keycloak",
    client_id=OIDC_CLIENT_ID,
    client_secret=os.environ["OIDC_CLIENT_SECRET"],
    server_metadata_url=f"{OIDC_ISSUER}/.well-known/openid-configuration",
    client_kwargs={"scope": "openid profile email", "code_challenge_method": "S256"},
)

ALL_ROLES = ["cards:read", "cards:write", "transactions:read", "alerts:read", "alerts:write"]
PERFILES = {"gestion": "Gestión", "consulta": "Consulta"}

INACTIVIDAD_MAX = 15 * 60      # segundos sin actividad antes de dar la sesión por caducada
REAUTH_VALIDEZ = 5 * 60        # segundos que vale la contraseña reintroducida para operar
ZONA = ZoneInfo("Europe/Madrid")
TIPOS_PRINCIPAL = ("MAIN", "PRIMARY")


# --- Formato para las plantillas ----------------------------------------------
@app.template_filter("euros")
def euros(valor):
    """1234567.8 -> '1.234.567,80'. Si no hay dato, 'No disponible'."""
    try:
        n = Decimal(str(valor))
    except (InvalidOperation, TypeError, ValueError):
        return "No disponible"
    return f"{n:,.2f}".replace(",", "#").replace(".", ",").replace("#", ".")


@app.template_filter("fecha")
def fecha(valor, solo_dia=False):
    """Fecha ISO de MKD (UTC) -> hora de Madrid: '23/11/2026 10:12'."""
    if not valor:
        return "No disponible"
    try:
        d = datetime.fromisoformat(str(valor).replace("Z", "+00:00"))
    except ValueError:
        return "No disponible"
    if d.tzinfo is None:
        d = d.replace(tzinfo=timezone.utc)
    d = d.astimezone(ZONA)
    return d.strftime("%d/%m/%Y") if solo_dia else d.strftime("%d/%m/%Y %H:%M")


def ahora_texto():
    return datetime.now(ZONA).strftime("%H:%M:%S")


def es_principal(card):
    return str(card.get("type", "")).upper() in TIPOS_PRINCIPAL


def activa(card):
    return str(card.get("status", "")).upper() == "ACTIVE"


app.jinja_env.globals.update(es_principal=es_principal, activa=activa)


# --- Sesión, perfiles y CSRF --------------------------------------------------
def roles_from_claims(claims):
    """Roles del token para ESTA app (claim `roles` o resource_access.<cliente>)."""
    roles = claims.get("roles")
    if not isinstance(roles, list):
        roles = (claims.get("resource_access", {})
                       .get(OIDC_CLIENT_ID, {}).get("roles", []))
    permisos = [r for r in roles if r in ALL_ROLES]
    # El perfil de gestión incluye siempre las capacidades de consulta.
    for escritura, lectura in (("cards:write", "cards:read"), ("alerts:write", "alerts:read")):
        if escritura in permisos and lectura not in permisos:
            permisos.append(lectura)
    perfil = "gestion" if "gestion" in roles else "consulta" if "consulta" in roles else None
    return permisos, perfil


def login_required(view):
    @wraps(view)
    def wrapper(*args, **kwargs):
        if "user" not in session:
            return redirect(url_for("login"))
        return view(*args, **kwargs)
    return wrapper


def denegar(motivo):
    user = session.get("user", {})
    audit.warning("DENEGADO user=%s motivo=%s ruta=%s ip=%s",
                  user.get("username", "-"), motivo, request.path, request.remote_addr)
    abort(403)


def role_required(role):
    def decorator(view):
        @wraps(view)
        @login_required
        def wrapper(*args, **kwargs):
            if role not in session["user"]["roles"]:
                denegar(f"falta_{role}")
            return view(*args, **kwargs)
        return wrapper
    return decorator


def csrf_token():
    if "csrf" not in session:
        session["csrf"] = secrets.token_urlsafe(32)
    return session["csrf"]


app.jinja_env.globals["csrf_token"] = csrf_token


@app.before_request
def sesion_activa():
    """Caducidad por inactividad: se informa y se ofrece volver a iniciar sesión."""
    if request.endpoint in ("login", "callback", "static") or "user" not in session:
        return None
    if time.time() - session.get("visto", 0) > INACTIVIDAD_MAX:
        audit.info("SESION_CADUCADA user=%s", session["user"]["username"])
        session.clear()
        return render_template("aviso.html", titulo="Tu sesión ha caducado",
                               texto="Por seguridad, la sesión se cierra tras 15 minutos sin actividad.",
                               accion=url_for("login"), accion_texto="Volver a iniciar sesión"), 401
    session["visto"] = time.time()
    return None


@app.before_request
def csrf_protect():
    if request.method == "POST":
        sent = request.form.get("csrf_token", "")
        if not sent or not secrets.compare_digest(sent, session.get("csrf", "")):
            abort(400)


@app.after_request
def security_headers(resp):
    resp.headers["X-Content-Type-Options"] = "nosniff"
    resp.headers["X-Frame-Options"] = "DENY"
    resp.headers["Referrer-Policy"] = "no-referrer"
    resp.headers["Content-Security-Policy"] = (
        "default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; "
        f"base-uri 'self'; form-action 'self' {KEYCLOAK_ORIGIN}")
    resp.headers["Cache-Control"] = "no-store"
    if COOKIE_SECURE:
        resp.headers["Strict-Transport-Security"] = "max-age=31536000; includeSubDomains"
    return resp


def log_action(action, **extra):
    detail = " ".join(f"{k}={v}" for k, v in extra.items())
    audit.info("ACCION user=%s accion=%s ip=%s %s",
               session["user"]["username"], action, request.remote_addr, detail)


def log_operacion(op, objetivo, resultado):
    audit.info("OPERACION user=%s perfil=%s operacion=%s objetivo=%s resultado=%s ip=%s",
               session["user"]["username"], session["user"].get("perfil") or "-",
               op, objetivo, resultado, request.remote_addr)


# --- Login / reautenticación / logout -----------------------------------------
@app.route("/login")
def login():
    return oauth.keycloak.authorize_redirect(url_for("callback", _external=True))


@app.route("/reautenticar")
@login_required
def reautenticar():
    """Pide a Keycloak que vuelva a solicitar la contraseña (prompt=login)."""
    session["reauth_pedida"] = int(time.time())
    return oauth.keycloak.authorize_redirect(url_for("callback", _external=True), prompt="login")


@app.route("/callback")
def callback():
    try:
        token = oauth.keycloak.authorize_access_token()  # valida state, PKCE, firma, emisor, audiencia y caducidad
    except Exception:
        audit.warning("LOGIN_FALLIDO ip=%s", request.remote_addr)
        abort(401)
    claims = token.get("userinfo") or {}
    permisos, perfil = roles_from_claims(claims)

    # Vuelta de una reautenticación para operar
    pedida = session.pop("reauth_pedida", None)
    if pedida and "user" in session:
        if claims.get("sub") != session["user"].get("sub"):
            audit.warning("REAUTH_USUARIO_DISTINTO user=%s ip=%s",
                          session["user"]["username"], request.remote_addr)
            session.clear()
            abort(403)
        if int(claims.get("auth_time", 0)) < pedida - 5:
            audit.warning("REAUTH_SIN_CONTRASENA user=%s", session["user"]["username"])
            flash("No se ha podido confirmar tu identidad. Vuelve a intentarlo.", "error")
            return redirect(url_for("index"))
        session["user"].update(roles=permisos, perfil=perfil)   # los permisos se vuelven a leer
        if "id_token" in token:
            session["id_token"] = token["id_token"]
        session["reauth_at"] = int(time.time())
        session.modified = True
        audit.info("REAUTH user=%s", session["user"]["username"])
        return redirect(url_for("operacion_confirmar"))

    session.clear()  # evita fijación de sesión
    session.permanent = True
    session["user"] = {
        "sub": claims.get("sub"),
        "username": claims.get("preferred_username", claims.get("sub")),
        "name": claims.get("name", ""),
        "roles": permisos,
        "perfil": perfil,
    }
    if "id_token" in token:
        session["id_token"] = token["id_token"]   # para cerrar la sesión SSO con id_token_hint
    session["visto"] = time.time()
    audit.info("LOGIN user=%s perfil=%s ip=%s", session["user"]["username"],
               perfil or "-", request.remote_addr)
    if not perfil:
        audit.warning("DENEGADO user=%s motivo=sin_perfil ruta=/callback ip=%s",
                      session["user"]["username"], request.remote_addr)
    return redirect(url_for("index"))


@app.route("/logout", methods=["POST"])
@login_required
def logout():
    audit.info("LOGOUT user=%s", session["user"]["username"])
    id_token = session.pop("id_token", None)
    session.clear()
    # Cierra también la sesión SSO en Keycloak de forma segura.
    end = oauth.keycloak.load_server_metadata().get("end_session_endpoint")
    if end:
        params = {
            "client_id": OIDC_CLIENT_ID,
            "post_logout_redirect_uri": url_for("index", _external=True),
        }
        if id_token:
            params["id_token_hint"] = id_token
        return redirect(end + "?" + urlencode(params))
    return redirect(url_for("index"))


# --- Páginas de consulta --------------------------------------------------------
@app.route("/")
@login_required
def index():
    user = session["user"]
    if not user.get("perfil"):
        return render_template("aviso.html", titulo="No tienes acceso a esta aplicación",
                               texto="Tu usuario no tiene asignado ningún perfil. "
                                     "Si lo necesitas, pídelo a la persona responsable de finanzas."), 403
    roles = user["roles"]
    resumen = {}
    if "cards:read" in roles:
        try:
            cards = mkd.list_cards()
            resumen["tarjetas"] = {
                "total": len(cards),
                "activas": sum(1 for c in cards if activa(c)),
                "principal": next((c for c in cards if es_principal(c)), None),
            }
        except mkd.MKDError:
            resumen["tarjetas"] = None
    if "alerts:read" in roles:
        try:
            pendientes = [a for a in mkd.list_alerts() if not a.get("resolved_at")]
            resumen["alertas"] = {
                "pendientes": len(pendientes),
                "altas": sum(1 for a in pendientes
                             if str(a.get("severity", "")).upper() in ("HIGH", "CRITICAL")),
            }
        except mkd.MKDError:
            resumen["alertas"] = None
    if "transactions:read" in roles:
        try:
            resumen["movimientos"] = mkd.list_transactions(limit=5)
        except mkd.MKDError:
            resumen["movimientos"] = None
    return render_template("index.html", resumen=resumen, obtenido=ahora_texto())


@app.route("/cards")
@role_required("cards:read")
def cards():
    safe_cards = []
    for c in mkd.list_cards():
        item = {k: v for k, v in c.items() if k not in ("number", "pan", "cvv")}  # nunca se exponen
        safe_cards.append(item)
    log_action("listar_tarjetas", total=len(safe_cards))
    return render_template("cards.html", cards=safe_cards, obtenido=ahora_texto())


@app.route("/transactions")
@role_required("transactions:read")
def transactions():
    status = request.args.get("status", "").strip()
    risk = request.args.get("risk_level", "").strip()
    for value in (status, risk):
        if value and not re.fullmatch(r"[A-Za-z_]{1,30}", value):
            abort(400)
    txs = mkd.list_transactions(status, risk)
    log_action("listar_transacciones", status=status or "-", riesgo=risk or "-", total=len(txs))
    return render_template("transactions.html", status=status, risk=risk,
                           txs=txs, obtenido=ahora_texto())


@app.route("/alerts")
@role_required("alerts:read")
def alerts():
    alerts_list = mkd.list_alerts()
    log_action("listar_alertas", total=len(alerts_list))
    return render_template("alerts.html", alerts=alerts_list, obtenido=ahora_texto())


# --- Operaciones de gestión -----------------------------------------------------
# Flujo: iniciar (POST, valida y guarda la operación en la sesión)
#        -> reautenticación en Keycloak si hace falta
#        -> confirmar (GET, identifica la tarjeta o alerta)
#        -> ejecutar (POST) -> resultado y nueva consulta del estado.
OPERACIONES = {
    "crear":      {"permiso": "cards:write",  "volver": "cards"},
    "revocar":    {"permiso": "cards:write",  "volver": "cards"},
    "desbloqueo": {"permiso": "cards:write",  "volver": "cards"},
    "alerta":     {"permiso": "alerts:write", "volver": "alerts"},
}


def reauth_vigente():
    return time.time() - session.get("reauth_at", 0) < REAUTH_VALIDEZ


def iniciar(op, datos):
    if OPERACIONES[op]["permiso"] not in session["user"]["roles"]:
        denegar(f"falta_{OPERACIONES[op]['permiso']}")
    session["pendiente"] = {"op": op, "datos": datos}
    if not reauth_vigente():
        return redirect(url_for("reautenticar"))
    return redirect(url_for("operacion_confirmar"))


@app.route("/operacion/crear", methods=["POST"])
@role_required("cards:write")
def op_crear():
    usage_type = request.form.get("usage_type", "")
    mcc = request.form.get("allowed_mcc", "").strip()
    try:
        limit = Decimal(request.form.get("limit", ""))
        days = int(request.form.get("expires_in_days", "30"))
    except (InvalidOperation, ValueError):
        abort(400)
    if (usage_type not in ("SINGLE_USE", "PERMANENT") or not (0 < limit <= 5000)
            or not (1 <= days <= 1095) or (mcc and not re.fullmatch(r"\d{4}", mcc))):
        abort(400)
    limit = limit.quantize(Decimal("0.01"))   # normalizado a 2 decimales antes de enviar
    return iniciar("crear", {"usage_type": usage_type, "limit": str(limit),
                             "days": days, "mcc": mcc})


@app.route("/operacion/revocar/<uuid:card_id>", methods=["POST"])
@role_required("cards:write")
def op_revocar(card_id):
    return iniciar("revocar", {"card_id": str(card_id)})


@app.route("/operacion/desbloqueo/<uuid:card_id>", methods=["POST"])
@role_required("cards:write")
def op_desbloqueo(card_id):
    return iniciar("desbloqueo", {"card_id": str(card_id)})


@app.route("/operacion/alerta/<uuid:alert_id>", methods=["POST"])
@role_required("alerts:write")
def op_alerta(alert_id):
    return iniciar("alerta", {"alert_id": str(alert_id)})


def pendiente_o_volver():
    p = session.get("pendiente")
    if not p or p.get("op") not in OPERACIONES:
        flash("No hay ninguna operación pendiente de confirmar.", "error")
        return None
    if OPERACIONES[p["op"]]["permiso"] not in session["user"]["roles"]:
        session.pop("pendiente", None)
        denegar(f"falta_{OPERACIONES[p['op']]['permiso']}")
    return p


@app.route("/operacion/confirmar")
@login_required
def operacion_confirmar():
    p = pendiente_o_volver()
    if not p:
        return redirect(url_for("index"))
    if not reauth_vigente():
        return redirect(url_for("reautenticar"))
    op, d = p["op"], p["datos"]
    objeto = None
    if op in ("revocar", "desbloqueo"):
        objeto = mkd.get_card(d["card_id"])          # se identifica con el estado actual en MKD
        if op == "revocar" and (es_principal(objeto) or not activa(objeto)):
            session.pop("pendiente", None)
            flash("Solo se pueden revocar tarjetas virtuales activas.", "error")
            return redirect(url_for("cards"))
        if op == "desbloqueo" and (not es_principal(objeto) or activa(objeto)):
            session.pop("pendiente", None)
            flash("Solo se puede solicitar el desbloqueo de la tarjeta principal cuando no está activa.", "error")
            return redirect(url_for("cards"))
    elif op == "alerta":
        objeto = mkd.get_alert(d["alert_id"])
    return render_template("confirmar.html", op=op, d=d, objeto=objeto,
                           volver=url_for(OPERACIONES[op]["volver"]))


MENSAJES_RECHAZO = {
    0:   "No se ha podido conectar con MKD Fintech. La operación no se ha realizado; inténtalo de nuevo.",
    401: "MKD Fintech ha rechazado la operación por permisos. No se ha realizado.",
    403: "MKD Fintech ha rechazado la operación por permisos. No se ha realizado.",
    404: "MKD Fintech no encuentra el elemento indicado. No se ha realizado ningún cambio.",
    409: "MKD Fintech no permite la operación en el estado actual. No se ha realizado.",
    422: "MKD Fintech ha rechazado los datos de la operación (estado o límites no válidos). No se ha realizado.",
    429: "MKD Fintech ha alcanzado su límite de peticiones. Inténtalo de nuevo en unos minutos.",
}


@app.route("/operacion/ejecutar", methods=["POST"])
@login_required
def operacion_ejecutar():
    p = pendiente_o_volver()
    if not p:
        return redirect(url_for("index"))
    if not reauth_vigente():
        return redirect(url_for("reautenticar"))
    op, d = p["op"], p["datos"]
    volver = OPERACIONES[op]["volver"]
    session.pop("pendiente", None)
    objetivo = d.get("card_id") or d.get("alert_id") or f"virtual_{d.get('usage_type')}_{d.get('limit')}"
    try:
        if op == "crear":
            card = mkd.create_virtual_card(d["usage_type"], float(d["limit"]), int(d["days"]),
                                           allowed_mcc=d["mcc"] or None)
            objetivo = card.get("id", objetivo)
            mensaje = f"Tarjeta virtual creada: {card.get('masked_pan') or 'número no disponible'}."
        elif op == "revocar":
            card = mkd.revoke_card(d["card_id"])
            mensaje = (f"Tarjeta {card.get('masked_pan') or ''} revocada. "
                       f"Estado actual en MKD: {card.get('status') or 'no disponible'}.")
        elif op == "desbloqueo":
            motivo = request.form.get("reason", "").strip()
            if not 3 <= len(motivo) <= 280:
                session["pendiente"] = p
                flash("Indica un motivo de entre 3 y 280 caracteres.", "error")
                return redirect(url_for("operacion_confirmar"))
            mkd.request_unblock(d["card_id"], motivo)
            mensaje = "Solicitud de desbloqueo enviada. MKD Fintech la ha registrado como alerta para su revisión."
        else:
            mkd.acknowledge_alert(d["alert_id"])
            mensaje = "Alerta confirmada."
    except mkd.MKDError as err:
        log_operacion(op, objetivo, f"RECHAZADA_{err.status}")
        flash(MENSAJES_RECHAZO.get(err.status, MENSAJES_RECHAZO[0] if err.status >= 500
                                   else "MKD Fintech ha rechazado la operación. No se ha realizado."), "error")
        return redirect(url_for(volver))
    log_operacion(op, objetivo, "OK")
    flash(mensaje, "ok")
    return redirect(url_for(volver))   # la lista vuelve a consultar el estado en MKD


@app.route("/operacion/cancelar", methods=["POST"])
@login_required
def operacion_cancelar():
    p = session.pop("pendiente", None)
    volver = OPERACIONES.get((p or {}).get("op"), {}).get("volver", "index")
    flash("Operación cancelada. No se ha realizado ningún cambio.", "ok")
    return redirect(url_for(volver))


# --- Errores: mensajes comprensibles, sin detalles internos ----------------------
MESSAGES = {
    400: "La petición no es válida.",
    401: "La sesión ha caducado o no se ha podido iniciar sesión. Vuelve a entrar.",
    403: "No tienes permiso para realizar esta operación.",
    404: "El recurso solicitado no existe.",
    502: "No se ha podido conectar con MKD Fintech. Inténtalo de nuevo más tarde.",
}


@app.errorhandler(mkd.MKDError)
def mkd_error(err):
    audit.warning("ERROR_MKD status=%s ruta=%s", getattr(err, "status", "desconocido"), request.path)
    code = 404 if err.status == 404 else 400 if err.status == 422 else 502
    reintentar = request.full_path if (code == 502 and request.method == "GET") else None
    return render_template("error.html", code=code, message=MESSAGES[code],
                           reintentar=reintentar), code


@app.errorhandler(400)
@app.errorhandler(401)
@app.errorhandler(403)
@app.errorhandler(404)
def http_error(err):
    return render_template("error.html", code=err.code, message=MESSAGES[err.code],
                           relogin=err.code == 401), err.code


@app.errorhandler(500)
def server_error(err):
    return render_template("error.html", code=500, message="Error interno."), 500
