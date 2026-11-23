"""App de gestión financiera de Villacorrupta (Reto 3 · DEE-AED).

- Login: OpenID Connect contra Keycloak (Authorization Code + PKCE).
  La app nunca ve la contraseña del usuario.
- Perfiles y permisos (Keycloak):
    * Consulta: cards:read, transactions:read, alerts:read
    * Gestión: permisos de consulta + cards:write, alerts:write
- Datos: se obtienen en tiempo real desde MKD Fintech (mkd.py) usando
  exclusivamente las credenciales de servidor asignadas al grupo.
"""
from datetime import datetime, timezone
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

logging.basicConfig(
    level=logging.INFO,
    format="%(asctime)s %(levelname)s %(name)s %(message)s",
)
audit = logging.getLogger("audit")

app = Flask(__name__)
app.wsgi_app = ProxyFix(app.wsgi_app, x_proto=1, x_host=1)
app.secret_key = os.environ["FLASK_SECRET_KEY"]

# HTTPS obligatorio según especificaciones técnicas (poner COOKIE_SECURE=false
# únicamente si se prueba localmente sin TLS).
COOKIE_SECURE = os.environ.get("COOKIE_SECURE", "true").lower() == "true"

app.config.update(
    SESSION_COOKIE_HTTPONLY=True,
    SESSION_COOKIE_SAMESITE="Lax",
    SESSION_COOKIE_SECURE=COOKIE_SECURE,
    PERMANENT_SESSION_LIFETIME=1800,
)

OIDC_ISSUER = os.environ["OIDC_ISSUER"].rstrip("/")
OIDC_CLIENT_ID = os.environ["OIDC_CLIENT_ID"]

oauth = OAuth(app)
oauth.register(
    name="keycloak",
    client_id=OIDC_CLIENT_ID,
    client_secret=os.environ["OIDC_CLIENT_SECRET"],
    server_metadata_url=f"{OIDC_ISSUER}/.well-known/openid-configuration",
    client_kwargs={
        "scope": "openid profile email",
        "code_challenge_method": "S256",
    },
)

READ_ROLES = ["cards:read", "transactions:read", "alerts:read"]
WRITE_ROLES = ["cards:write", "alerts:write"]
ALL_ROLES = READ_ROLES + WRITE_ROLES


# --- Sesión, perfiles/roles y CSRF -------------------------------------------
def roles_from_claims(claims):
    """Extrae los roles válidos asignados al usuario en Keycloak para esta app."""
    roles = claims.get("roles")
    if not isinstance(roles, list):
        roles = (
            claims.get("resource_access", {})
            .get(OIDC_CLIENT_ID, {})
            .get("roles", [])
        )
    valid = [r for r in roles if r in ALL_ROLES]
    # El perfil de gestión incluye las capacidades de consulta.
    if "cards:write" in valid and "cards:read" not in valid:
        valid.append("cards:read")
    if "alerts:write" in valid and "alerts:read" not in valid:
        valid.append("alerts:read")
    return valid


def get_profile_name(roles):
    """Determina el perfil funcional (Gestión / Consulta / Sin perfil)."""
    if any(r in WRITE_ROLES for r in roles):
        return "Gestión"
    if any(r in READ_ROLES for r in roles):
        return "Consulta"
    return "Sin permisos"


def mask_card_number(number):
    """Enmascara el número de tarjeta por defecto dejando solo los 4 últimos dígitos."""
    if not number:
        return "**** **** **** ****"
    digits = re.sub(r"\D", "", str(number))
    if len(digits) >= 4:
        return f"**** **** **** {digits[-4:]}"
    return "**** **** **** ****"


def now_utc_str():
    """Marca temporal legible para indicar cuándo se recuperaron los datos."""
    return datetime.now(timezone.utc).strftime("%Y-%m-%d %H:%M:%S UTC")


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
                audit.warning(
                    "DENEGADO user=%s rol=%s ruta=%s ip=%s",
                    user["username"],
                    role,
                    request.path,
                    request.remote_addr,
                )
                abort(403)
            return view(*args, **kwargs)
        return wrapper
    return decorator


def csrf_token():
    if "csrf" not in session:
        session["csrf"] = secrets.token_urlsafe(32)
    return session["csrf"]


app.jinja_env.globals["csrf_token"] = csrf_token
app.jinja_env.globals["mask_card_number"] = mask_card_number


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
        "default-src 'self'; style-src 'self' 'unsafe-inline'; "
        "frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
    )
    resp.headers["Cache-Control"] = "no-store"
    if COOKIE_SECURE:
        resp.headers["Strict-Transport-Security"] = "max-age=31536000; includeSubDomains"
    return resp


def log_action(action, result="OK", **extra):
    """Registra operaciones de gestión y accesos sin incluir datos sensibles."""
    detail = " ".join(f"{k}={v}" for k, v in extra.items())
    audit.info(
        "ACCION user=%s accion=%s resultado=%s ip=%s %s",
        session["user"]["username"],
        action,
        result,
        request.remote_addr,
        detail,
    )


# --- Login / Logout (OIDC + SSO Keycloak) ------------------------------------
@app.route("/login")
def login():
    return oauth.keycloak.authorize_redirect(url_for("callback", _external=True))


@app.route("/callback")
def callback():
    try:
        token = oauth.keycloak.authorize_access_token()  # valida state, PKCE, firma, exp, aud, iss
    except Exception:
        audit.warning("LOGIN_FALLIDO ip=%s", request.remote_addr)
        abort(401)
    claims = token.get("userinfo") or {}
    roles = roles_from_claims(claims)
    session.clear()  # evita fijación de sesión
    session.permanent = True
    session["user"] = {
        "username": claims.get("preferred_username", claims.get("sub")),
        "name": claims.get("name", ""),
        "roles": roles,
        "profile": get_profile_name(roles),
    }
    if "id_token" in token:
        session["id_token"] = token["id_token"]
    audit.info(
        "LOGIN user=%s perfil=%s roles=%s ip=%s",
        session["user"]["username"],
        session["user"]["profile"],
        ",".join(roles) or "-",
        request.remote_addr,
    )
    return redirect(url_for("index"))


@app.route("/logout", methods=["POST"])
@login_required
def logout():
    audit.info("LOGOUT user=%s", session["user"]["username"])
    id_token = session.pop("id_token", None)
    session.clear()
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


# --- Páginas de consulta -----------------------------------------------------
@app.route("/")
@login_required
def index():
    return render_template("index.html", all_roles=ALL_ROLES)


@app.route("/cards")
@role_required("cards:read")
def cards():
    raw_cards = mkd.list_cards()
    safe_cards = []
    for c in raw_cards:
        item = dict(c)
        item["masked_number"] = mask_card_number(
            item.get("masked_number") or item.get("number") or item.get("pan")
        )
        # No exponemos el PAN completo ni el CVV en la vista.
        item.pop("number", None)
        item.pop("pan", None)
        item.pop("cvv", None)
        safe_cards.append(item)
    log_action("listar_tarjetas", total=len(safe_cards))
    return render_template("cards.html", cards=safe_cards, fetched_at=now_utc_str())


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
    return render_template(
        "transactions.html",
        status=status,
        risk=risk,
        txs=txs,
        fetched_at=now_utc_str(),
    )


@app.route("/alerts")
@role_required("alerts:read")
def alerts():
    alerts_list = mkd.list_alerts()
    log_action("listar_alertas", total=len(alerts_list))
    return render_template("alerts.html", alerts=alerts_list, fetched_at=now_utc_str())


# --- Operaciones de gestión (solo perfil Gestión / permisos write) -----------
@app.route("/cards/<uuid:card_id>/block", methods=["POST"])
@role_required("cards:write")
def cards_block(card_id):
    if request.form.get("confirm") != "yes":
        abort(400)
    if hasattr(mkd, "block_card"):
        mkd.block_card(card_id)
    else:
        mkd.update_card_status(card_id, "BLOCKED")
    log_action("bloquear_tarjeta_principal", card=card_id)
    flash("Tarjeta principal bloqueada. Estado actualizado.")
    return redirect(url_for("cards"))


@app.route("/cards/<uuid:card_id>/unblock", methods=["POST"])
@role_required("cards:write")
def cards_unblock(card_id):
    if request.form.get("confirm") != "yes":
        abort(400)
    if hasattr(mkd, "unblock_card"):
        mkd.unblock_card(card_id)
    else:
        mkd.update_card_status(card_id, "ACTIVE")
    log_action("desbloquear_tarjeta_principal", card=card_id)
    flash("Tarjeta principal desbloqueada. Estado actualizado.")
    return redirect(url_for("cards"))


@app.route("/cards/virtual", methods=["POST"])
@role_required("cards:write")
def cards_create():
    if request.form.get("confirm") != "yes":
        abort(400)
    usage_type = request.form.get("usage_type", "")
    mcc = request.form.get("allowed_mcc", "").strip()
    try:
        limit = Decimal(request.form.get("limit", ""))
        days = int(request.form.get("expires_in_days", "30"))
    except (InvalidOperation, ValueError):
        abort(400)
    if (
        usage_type not in ("SINGLE_USE", "PERMANENT")
        or not (0 < limit <= 5000)
        or not (1 <= days <= 1095)
        or (mcc and not re.fullmatch(r"\d{4}", mcc))
    ):
        abort(400)
    limit_clean = round(float(limit), 2)
    card = mkd.create_virtual_card(usage_type, limit_clean, days, allowed_mcc=mcc or None)
    log_action("crear_tarjeta_virtual", card=card["id"], tipo=usage_type, limite=f"{limit:.2f}")
    flash("Tarjeta virtual creada. Estado actualizado.")
    return redirect(url_for("cards"))


@app.route("/cards/<uuid:card_id>/revoke", methods=["POST"])
@role_required("cards:write")
def cards_revoke(card_id):
    if request.form.get("confirm") != "yes":
        abort(400)
    mkd.revoke_card(card_id)
    log_action("revocar_tarjeta_virtual", card=card_id)
    flash("Tarjeta virtual revocada. Estado actualizado.")
    return redirect(url_for("cards"))


@app.route("/alerts/<uuid:alert_id>/acknowledge", methods=["POST"])
@role_required("alerts:write")
def alerts_ack(alert_id):
    mkd.acknowledge_alert(alert_id)
    log_action("confirmar_alerta", alerta=alert_id)
    flash("Alerta confirmada.")
    return redirect(url_for("alerts"))


# --- Errores: mensajes genéricos, sin detalles internos ----------------------
MESSAGES = {
    400: "La petición no es válida o falta confirmación.",
    401: "La sesión ha caducado o no se ha podido iniciar sesión. Vuelve a entrar.",
    403: "No tienes permiso para realizar esta operación.",
    404: "El recurso solicitado no existe.",
    502: "No se ha podido conectar con MKD Fintech. Inténtalo de nuevo más tarde.",
}


@app.errorhandler(mkd.MKDError)
def mkd_error(err):
    audit.warning("ERROR_MKD status=%s", getattr(err, "status", "unknown"))
    code = 404 if err.status == 404 else 400 if err.status == 422 else 502
    return render_template("error.html", code=code, message=MESSAGES[code]), code


@app.errorhandler(400)
@app.errorhandler(401)
@app.errorhandler(403)
@app.errorhandler(404)
def http_error(err):
    return render_template("error.html", code=err.code, message=MESSAGES[err.code]), err.code