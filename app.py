"""App de gestión financiera de Villacorrupta (Reto 3 · DEE-AED).

- Login: OpenID Connect contra Keycloak (Authorization Code + PKCE).
  La app nunca ve la contraseña del usuario.
- Permisos: roles de cliente de Keycloak con el mismo nombre que los scopes
  de MKD (cards:read, cards:write, transactions:read, alerts:read, alerts:write).
- Datos: se piden a MKD Fintech desde el servidor (mkd.py).
"""
import logging
import os
import re
import secrets
from decimal import Decimal, InvalidOperation
from functools import wraps
from urllib.parse import urlencode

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
app.config.update(
    SESSION_COOKIE_HTTPONLY=True,
    SESSION_COOKIE_SAMESITE="Lax",
    # Poner COOKIE_SECURE=true en cuanto la app vaya por HTTPS.
    SESSION_COOKIE_SECURE=os.environ.get("COOKIE_SECURE", "false").lower() == "true",
    PERMANENT_SESSION_LIFETIME=1800,
)

OIDC_ISSUER = os.environ["OIDC_ISSUER"].rstrip("/")   # http://10.11.0.79:8081/realms/ldap
OIDC_CLIENT_ID = os.environ["OIDC_CLIENT_ID"]

oauth = OAuth(app)
oauth.register(
    name="keycloak",
    client_id=OIDC_CLIENT_ID,
    client_secret=os.environ["OIDC_CLIENT_SECRET"],
    server_metadata_url=f"{OIDC_ISSUER}/.well-known/openid-configuration",
    client_kwargs={"scope": "openid profile email", "code_challenge_method": "S256"},
)

ALL_ROLES = ["cards:read", "cards:write", "transactions:read", "alerts:read", "alerts:write"]


# --- Sesión, roles y CSRF ----------------------------------------------------
def roles_from_claims(claims):
    """Roles del usuario para ESTA app.

    Se leen del claim `roles` (mapper "User Client Role" del cliente) y, si no
    existe, de resource_access.<cliente>.roles. Solo se aceptan los conocidos.
    """
    roles = claims.get("roles")
    if not isinstance(roles, list):
        roles = (claims.get("resource_access", {})
                       .get(OIDC_CLIENT_ID, {}).get("roles", []))
    return [r for r in roles if r in ALL_ROLES]


def login_required(view):
    @wraps(view)
    def wrapper(*args, **kwargs):
        if "user" not in session:
            return redirect(url_for("login"))
        return view(*args, **kwargs)
    return wrapper


def role_required(role):
    def decorator(view):
        @wraps(view)
        @login_required
        def wrapper(*args, **kwargs):
            user = session["user"]
            if role not in user["roles"]:
                audit.warning("DENEGADO user=%s rol=%s ruta=%s ip=%s",
                              user["username"], role, request.path, request.remote_addr)
                abort(403)
            return view(*args, **kwargs)
        return wrapper
    return decorator


def csrf_token():
    if "csrf" not in session:
        session["csrf"] = secrets.token_urlsafe(32)
    return session["csrf"]


app.jinja_env.globals["csrf_token"] = csrf_token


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
        "default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'")
    resp.headers["Cache-Control"] = "no-store"
    if os.environ.get("COOKIE_SECURE", "false").lower() == "true":
        resp.headers["Strict-Transport-Security"] = "max-age=31536000; includeSubDomains"
    return resp


def log_action(action, **extra):
    detail = " ".join(f"{k}={v}" for k, v in extra.items())
    audit.info("ACCION user=%s accion=%s ip=%s %s",
               session["user"]["username"], action, request.remote_addr, detail)


# --- Login / logout ----------------------------------------------------------
@app.route("/login")
def login():
    return oauth.keycloak.authorize_redirect(url_for("callback", _external=True))


@app.route("/callback")
def callback():
    try:
        token = oauth.keycloak.authorize_access_token()  # valida state, PKCE y firma
    except Exception:
        audit.warning("LOGIN_FALLIDO ip=%s", request.remote_addr)
        abort(401)
    claims = token.get("userinfo") or {}
    session.clear()  # evita fijación de sesión
    session.permanent = True
    session["user"] = {
        "username": claims.get("preferred_username", claims.get("sub")),
        "name": claims.get("name", ""),
        "roles": roles_from_claims(claims),
    }
    if "id_token" in token:
        session["id_token"] = token["id_token"]
    audit.info("LOGIN user=%s roles=%s ip=%s", session["user"]["username"],
               ",".join(session["user"]["roles"]) or "-", request.remote_addr)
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


# --- Páginas -----------------------------------------------------------------
@app.route("/")
@login_required
def index():
    return render_template("index.html", all_roles=ALL_ROLES)


@app.route("/cards")
@role_required("cards:read")
def cards():
    log_action("listar_tarjetas")
    return render_template("cards.html", cards=mkd.list_cards())


@app.route("/cards/virtual", methods=["POST"])
@role_required("cards:write")
def cards_create():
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
    # Normalizamos a 2 decimales antes de enviar
    limit_clean = round(float(limit), 2)
    card = mkd.create_virtual_card(usage_type, limit_clean, days, allowed_mcc=mcc or None)
    log_action("crear_tarjeta_virtual", card=card["id"], tipo=usage_type, limite=f"{limit:.2f}")
    flash("Tarjeta virtual creada.")
    return redirect(url_for("cards"))


@app.route("/cards/<uuid:card_id>/revoke", methods=["POST"])
@role_required("cards:write")
def cards_revoke(card_id):
    mkd.revoke_card(card_id)
    log_action("revocar_tarjeta", card=card_id)
    flash("Tarjeta revocada.")
    return redirect(url_for("cards"))


@app.route("/transactions")
@role_required("transactions:read")
def transactions():
    status = request.args.get("status", "").strip()
    risk = request.args.get("risk_level", "").strip()
    for value in (status, risk):
        if value and not re.fullmatch(r"[A-Za-z_]{1,30}", value):
            abort(400)
    log_action("listar_transacciones", status=status or "-", riesgo=risk or "-")
    return render_template("transactions.html", status=status, risk=risk,
                           txs=mkd.list_transactions(status, risk))


@app.route("/alerts")
@role_required("alerts:read")
def alerts():
    log_action("listar_alertas")
    return render_template("alerts.html", alerts=mkd.list_alerts())


@app.route("/alerts/<uuid:alert_id>/acknowledge", methods=["POST"])
@role_required("alerts:write")
def alerts_ack(alert_id):
    mkd.acknowledge_alert(alert_id)
    log_action("confirmar_alerta", alerta=alert_id)
    flash("Alerta confirmada.")
    return redirect(url_for("alerts"))


# --- Errores: mensajes genéricos, sin detalles internos ----------------------
MESSAGES = {
    400: "La petición no es válida.",
    401: "No se ha podido iniciar sesión.",
    403: "No tienes permiso para hacer esto.",
    404: "No encontrado.",
    502: "El servicio bancario no está disponible. Inténtalo más tarde.",
}


@app.errorhandler(mkd.MKDError)
def mkd_error(err):
    code = 404 if err.status == 404 else 400 if err.status == 422 else 502
    return render_template("error.html", code=code, message=MESSAGES[code]), code


@app.errorhandler(400)
@app.errorhandler(401)