"""App de gestión financiera de Villacorrupta (Reto 3 · DEE-AED).

- Login: OpenID Connect contra Keycloak (Authorization Code + PKCE).
  La app nunca ve la contraseña del usuario.
- Perfiles: roles compuestos del cliente `financiera` en Keycloak (perfiles.py).
  La app comprueba en el servidor el permiso concreto de cada ruta y deniega
  por defecto si el usuario no tiene ningún perfil.
- Operaciones de gestión (operaciones.py): se identifican, se confirman y exigen
  haber vuelto a introducir la contraseña en Keycloak en los últimos minutos.
- Datos: se piden a MKD Fintech desde el servidor (mkd.py).

Organización del código:
    config.py       Configuración leída del entorno
    modelos.py      Tarjeta, Movimiento y Alerta
    perfiles.py     Permiso, Perfil y Usuario
    mkd.py          ClienteMKD y sus errores
    operaciones.py  Operacion y sus subclases
    app.py          Rutas web (este archivo)
"""
import logging
import re
import secrets
import time
from datetime import datetime, timezone
from decimal import Decimal, InvalidOperation
from functools import wraps
from urllib.parse import urlencode

from authlib.integrations.flask_client import OAuth
from flask import (Flask, abort, flash, g, redirect, render_template, request,
                   session, url_for)
from werkzeug.middleware.proxy_fix import ProxyFix

from config import Config
from mkd import ClienteMKD, ErrorMKD, MKDDatosRechazados, MKDNoEncontrado
from operaciones import (ConfirmarAlerta, CrearTarjeta, DatosNoValidos, MotivoNoValido,
                         Operacion, OperacionNoPermitida, RevocarTarjeta, SolicitarDesbloqueo)
from perfiles import Permiso, Usuario

logging.basicConfig(level=logging.INFO,
                    format="%(asctime)s %(levelname)s %(name)s %(message)s")


# --- Registro de auditoría -----------------------------------------------------
class Auditoria:
    """Mensajes de auditoría con un formato fijo: quién, qué, desde dónde."""

    def __init__(self):
        self.log = logging.getLogger("audit")

    @staticmethod
    def _ip():
        return request.remote_addr

    def login(self, usuario):
        self.log.info("LOGIN user=%s perfil=%s ip=%s", usuario.nombre_usuario,
                      usuario.perfil.clave if usuario.perfil else "-", self._ip())

    def denegado(self, usuario_nombre, motivo):
        self.log.warning("DENEGADO user=%s motivo=%s ruta=%s ip=%s",
                         usuario_nombre, motivo, request.path, self._ip())

    def accion(self, usuario, accion, **extra):
        detalle = " ".join(f"{k}={v}" for k, v in extra.items())
        self.log.info("ACCION user=%s accion=%s ip=%s %s",
                      usuario.nombre_usuario, accion, self._ip(), detalle)

    def operacion(self, usuario, operacion, resultado):
        self.log.info("OPERACION user=%s perfil=%s operacion=%s objetivo=%s resultado=%s ip=%s",
                      usuario.nombre_usuario, usuario.perfil.clave if usuario.perfil else "-",
                      operacion.clave, operacion.objetivo, resultado, self._ip())

    def evento(self, texto, *args, aviso=False):
        (self.log.warning if aviso else self.log.info)(texto, *args)


auditoria = Auditoria()


# --- Aplicación ------------------------------------------------------------------
config = Config.desde_entorno()

app = Flask(__name__)
app.wsgi_app = ProxyFix(app.wsgi_app, x_proto=1, x_host=1)
app.secret_key = config.clave_secreta
app.config.update(
    SESSION_COOKIE_HTTPONLY=True,
    SESSION_COOKIE_SAMESITE="Lax",
    SESSION_COOKIE_SECURE=config.cookie_segura,
    PERMANENT_SESSION_LIFETIME=1800,
)
app.extensions["mkd"] = ClienteMKD(config.mkd_url, config.mkd_client_id, config.mkd_client_secret)

oauth = OAuth(app)
oauth.register(
    name="keycloak",
    client_id=config.oidc_client_id,
    client_secret=config.oidc_client_secret,
    server_metadata_url=f"{config.oidc_issuer}/.well-known/openid-configuration",
    client_kwargs={"scope": "openid profile email", "code_challenge_method": "S256"},
)


def mkd() -> ClienteMKD:
    return app.extensions["mkd"]


def usuario_actual() -> Usuario:
    """Usuario de la sesión como objeto (se crea una vez por petición)."""
    if "usuario" not in g:
        g.usuario = Usuario.desde_sesion(session["user"]) if "user" in session else None
    return g.usuario


def guardar_usuario(usuario: Usuario) -> None:
    session["user"] = usuario.a_sesion()
    g.usuario = usuario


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
    d = d.astimezone(config.zona)
    return d.strftime("%d/%m/%Y") if solo_dia else d.strftime("%d/%m/%Y %H:%M")


def ahora_texto():
    return datetime.now(config.zona).strftime("%H:%M:%S")


def csrf_token():
    if "csrf" not in session:
        session["csrf"] = secrets.token_urlsafe(32)
    return session["csrf"]


app.jinja_env.globals.update(csrf_token=csrf_token, usuario_actual=usuario_actual, Permiso=Permiso)


# --- Control de acceso -----------------------------------------------------------
def login_requerido(vista):
    @wraps(vista)
    def envoltura(*args, **kwargs):
        if usuario_actual() is None:
            return redirect(url_for("login"))
        return vista(*args, **kwargs)
    return envoltura


def denegar(motivo):
    usuario = usuario_actual()
    auditoria.denegado(usuario.nombre_usuario if usuario else "-", motivo)
    abort(403)


def permiso_requerido(permiso: Permiso):
    """Decorador: la ruta solo se ejecuta si el usuario tiene ese permiso."""
    def decorador(vista):
        @wraps(vista)
        @login_requerido
        def envoltura(*args, **kwargs):
            if not usuario_actual().puede(permiso):
                denegar(f"falta_{permiso.value}")
            return vista(*args, **kwargs)
        return envoltura
    return decorador


@app.before_request
def sesion_activa():
    """Caducidad por inactividad: se informa y se ofrece volver a iniciar sesión."""
    if request.endpoint in ("login", "callback", "static") or "user" not in session:
        return None
    if time.time() - session.get("visto", 0) > config.inactividad_max:
        auditoria.evento("SESION_CADUCADA user=%s", session["user"].get("username"))
        session.clear()
        return render_template("aviso.html", titulo="Tu sesión ha caducado",
                               texto=f"Por seguridad, la sesión se cierra tras {config.inactividad_max // 60} minutos sin actividad.",
                               accion=url_for("login", motivo="caducada"), accion_texto="Volver a iniciar sesión"), 401
    session["visto"] = time.time()
    return None


@app.before_request
def proteger_csrf():
    if request.method == "POST":
        enviado = request.form.get("csrf_token", "")
        if not enviado or not secrets.compare_digest(enviado, session.get("csrf", "")):
            abort(400)


@app.after_request
def cabeceras_seguridad(resp):
    resp.headers["X-Content-Type-Options"] = "nosniff"
    resp.headers["X-Frame-Options"] = "DENY"
    resp.headers["Referrer-Policy"] = "no-referrer"
    resp.headers["Content-Security-Policy"] = (
        "default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; "
        f"base-uri 'self'; form-action 'self' {config.origen_keycloak}")
    resp.headers["Cache-Control"] = "no-store"
    if config.cookie_segura:
        resp.headers["Strict-Transport-Security"] = "max-age=31536000; includeSubDomains"
    return resp


# --- Login / reautenticación / logout -----------------------------------------
@app.route("/login")
def login():
    # Tras una sesión caducada se vuelve a pedir la contraseña aunque la sesión de Keycloak siga activa.
    if request.args.get("motivo") == "caducada":
        return oauth.keycloak.authorize_redirect(url_for("callback", _external=True), prompt="login")
    return oauth.keycloak.authorize_redirect(url_for("callback", _external=True))

@app.route("/reautenticar")
@login_requerido
def reautenticar():
    """Pide a Keycloak que vuelva a solicitar la contraseña (prompt=login)."""
    session["reauth_pedida"] = int(time.time())
    return oauth.keycloak.authorize_redirect(url_for("callback", _external=True), prompt="login")


@app.route("/callback")
def callback():
    try:
        token = oauth.keycloak.authorize_access_token()  # valida state, PKCE, firma, emisor, audiencia y caducidad
    except Exception:
        auditoria.evento("LOGIN_FALLIDO ip=%s", request.remote_addr, aviso=True)
        abort(401)
    claims = token.get("userinfo") or {}
    nuevo = Usuario.desde_claims(claims, config.oidc_client_id)

    # Vuelta de una reautenticación para operar
    pedida = session.pop("reauth_pedida", None)
    actual = usuario_actual()
    if pedida and actual:
        if nuevo.sub != actual.sub:
            auditoria.evento("REAUTH_USUARIO_DISTINTO user=%s ip=%s", actual.nombre_usuario,
                             request.remote_addr, aviso=True)
            session.clear()
            abort(403)
        if int(claims.get("auth_time", 0)) < pedida - 5:
            auditoria.evento("REAUTH_SIN_CONTRASENA user=%s", actual.nombre_usuario, aviso=True)
            flash("No se ha podido confirmar tu identidad. Vuelve a intentarlo.", "error")
            return redirect(url_for("index"))
        actual.perfil, actual.permisos = nuevo.perfil, nuevo.permisos   # los permisos se vuelven a leer
        guardar_usuario(actual)
        if "id_token" in token:
            session["id_token"] = token["id_token"]
        session["reauth_at"] = int(time.time())
        auditoria.evento("REAUTH user=%s", actual.nombre_usuario)
        return redirect(url_for("operacion_confirmar"))

    session.clear()  # evita fijación de sesión
    session.permanent = True
    guardar_usuario(nuevo)
    if "id_token" in token:
        session["id_token"] = token["id_token"]   # para cerrar la sesión SSO con id_token_hint
    session["visto"] = time.time()
    auditoria.login(nuevo)
    if not nuevo.perfil:
        auditoria.denegado(nuevo.nombre_usuario, "sin_perfil")
    return redirect(url_for("index"))


@app.route("/logout", methods=["POST"])
@login_requerido
def logout():
    auditoria.evento("LOGOUT user=%s", usuario_actual().nombre_usuario)
    id_token = session.pop("id_token", None)
    session.clear()
    # Cierra también la sesión SSO en Keycloak de forma segura.
    fin = oauth.keycloak.load_server_metadata().get("end_session_endpoint")
    if fin:
        parametros = {
            "client_id": config.oidc_client_id,
            "post_logout_redirect_uri": url_for("index", _external=True),
        }
        if id_token:
            parametros["id_token_hint"] = id_token
        return redirect(fin + "?" + urlencode(parametros))
    return redirect(url_for("index"))


# --- Páginas de consulta --------------------------------------------------------
def consultar(funcion):
    """Ejecuta una consulta a MKD; si falla, devuelve None (la página muestra «No disponible»)."""
    try:
        return funcion()
    except ErrorMKD:
        return None


@app.route("/")
@login_requerido
def index():
    usuario = usuario_actual()
    if not usuario.perfil:
        return render_template("aviso.html", titulo="No tienes acceso a esta aplicación",
                               texto="Tu usuario no tiene asignado ningún perfil. "
                                     "Si lo necesitas, pídelo a la persona responsable de finanzas."), 403
    resumen = {}
    if usuario.puede(Permiso.LEER_TARJETAS):
        tarjetas = consultar(mkd().tarjetas)
        resumen["tarjetas"] = None if tarjetas is None else {
            "total": len(tarjetas),
            "activas": sum(1 for t in tarjetas if t.activa),
            "principal": next((t for t in tarjetas if t.es_principal), None),
        }
    if usuario.puede(Permiso.LEER_ALERTAS):
        alertas = consultar(mkd().alertas)
        pendientes = [a for a in alertas or [] if a.pendiente]
        resumen["alertas"] = None if alertas is None else {
            "pendientes": len(pendientes),
            "altas": sum(1 for a in pendientes if a.grave),
        }
    if usuario.puede(Permiso.LEER_MOVIMIENTOS):
        resumen["movimientos"] = consultar(lambda: mkd().movimientos(limite=5))
    return render_template("index.html", resumen=resumen, obtenido=ahora_texto())


@app.route("/cards")
@permiso_requerido(Permiso.LEER_TARJETAS)
def cards():
    tarjetas = mkd().tarjetas()     # objetos Tarjeta: sin número completo ni CVV
    auditoria.accion(usuario_actual(), "listar_tarjetas", total=len(tarjetas))
    return render_template("cards.html", tarjetas=tarjetas, obtenido=ahora_texto())


@app.route("/transactions")
@permiso_requerido(Permiso.LEER_MOVIMIENTOS)
def transactions():
    estado = request.args.get("status", "").strip()
    riesgo = request.args.get("risk_level", "").strip()
    for valor in (estado, riesgo):
        if valor and not re.fullmatch(r"[A-Za-z_]{1,30}", valor):
            abort(400)
    movimientos = mkd().movimientos(estado, riesgo)
    auditoria.accion(usuario_actual(), "listar_transacciones", status=estado or "-",
                     riesgo=riesgo or "-", total=len(movimientos))
    return render_template("transactions.html", status=estado, risk=riesgo,
                           movimientos=movimientos, obtenido=ahora_texto())


@app.route("/alerts")
@permiso_requerido(Permiso.LEER_ALERTAS)
def alerts():
    alertas = mkd().alertas()
    auditoria.accion(usuario_actual(), "listar_alertas", total=len(alertas))
    return render_template("alerts.html", alertas=alertas, obtenido=ahora_texto())


# --- Operaciones de gestión -----------------------------------------------------
def reauth_vigente():
    return time.time() - session.get("reauth_at", 0) < config.reauth_validez


def iniciar(operacion: Operacion):
    """Guarda la operación y pide la contraseña si hace falta antes de confirmar."""
    if not usuario_actual().puede(operacion.permiso):
        denegar(f"falta_{operacion.permiso.value}")
    session["pendiente"] = operacion.a_sesion()
    if not reauth_vigente():
        return redirect(url_for("reautenticar"))
    return redirect(url_for("operacion_confirmar"))


@app.route("/operacion/crear", methods=["POST"])
@permiso_requerido(Permiso.GESTIONAR_TARJETAS)
def op_crear():
    try:
        return iniciar(CrearTarjeta.desde_formulario(request.form))
    except DatosNoValidos:
        abort(400)


@app.route("/operacion/revocar/<uuid:card_id>", methods=["POST"])
@permiso_requerido(Permiso.GESTIONAR_TARJETAS)
def op_revocar(card_id):
    return iniciar(RevocarTarjeta.para(card_id))


@app.route("/operacion/desbloqueo/<uuid:card_id>", methods=["POST"])
@permiso_requerido(Permiso.GESTIONAR_TARJETAS)
def op_desbloqueo(card_id):
    return iniciar(SolicitarDesbloqueo.para(card_id))


@app.route("/operacion/alerta/<uuid:alert_id>", methods=["POST"])
@permiso_requerido(Permiso.GESTIONAR_ALERTAS)
def op_alerta(alert_id):
    return iniciar(ConfirmarAlerta.para(alert_id))


def operacion_pendiente():
    """La operación guardada en la sesión, si existe y el usuario aún tiene permiso."""
    operacion = Operacion.desde_sesion(session.get("pendiente"))
    if operacion is None:
        flash("No hay ninguna operación pendiente de confirmar.", "error")
        return None
    if not usuario_actual().puede(operacion.permiso):
        session.pop("pendiente", None)
        denegar(f"falta_{operacion.permiso.value}")
    return operacion


@app.route("/operacion/confirmar")
@login_requerido
def operacion_confirmar():
    operacion = operacion_pendiente()
    if not operacion:
        return redirect(url_for("index"))
    if not reauth_vigente():
        return redirect(url_for("reautenticar"))
    try:
        operacion.preparar(mkd())          # se identifica con el estado actual en MKD
    except OperacionNoPermitida as aviso:
        session.pop("pendiente", None)
        flash(str(aviso), "error")
        return redirect(url_for(operacion.volver))
    return render_template("confirmar.html", op=operacion, volver=url_for(operacion.volver))


@app.route("/operacion/ejecutar", methods=["POST"])
@login_requerido
def operacion_ejecutar():
    operacion = operacion_pendiente()
    if not operacion:
        return redirect(url_for("index"))
    if not reauth_vigente():
        return redirect(url_for("reautenticar"))
    session.pop("pendiente", None)
    usuario = usuario_actual()
    try:
        mensaje = operacion.ejecutar(mkd(), request.form)
    except MotivoNoValido:
        session["pendiente"] = operacion.a_sesion()
        flash("Indica un motivo de entre 3 y 280 caracteres.", "error")
        return redirect(url_for("operacion_confirmar"))
    except ErrorMKD as error:
        auditoria.operacion(usuario, operacion, f"RECHAZADA_{error.status}")
        flash(error.mensaje, "error")
        return redirect(url_for(operacion.volver))
    auditoria.operacion(usuario, operacion, "OK")
    flash(mensaje, "ok")
    return redirect(url_for(operacion.volver))   # la lista vuelve a consultar el estado en MKD


@app.route("/operacion/cancelar", methods=["POST"])
@login_requerido
def operacion_cancelar():
    operacion = Operacion.desde_sesion(session.pop("pendiente", None))
    flash("Operación cancelada. No se ha realizado ningún cambio.", "ok")
    return redirect(url_for(operacion.volver if operacion else "index"))


# --- Errores: mensajes comprensibles, sin detalles internos ----------------------
MENSAJES = {
    400: "La petición no es válida.",
    401: "La sesión ha caducado o no se ha podido iniciar sesión. Vuelve a entrar.",
    403: "No tienes permiso para realizar esta operación.",
    404: "El recurso solicitado no existe.",
    502: "No se ha podido conectar con MKD Fintech. Inténtalo de nuevo más tarde.",
}


@app.errorhandler(ErrorMKD)
def error_mkd(error):
    auditoria.evento("ERROR_MKD status=%s ruta=%s", error.status, request.path, aviso=True)
    if isinstance(error, MKDNoEncontrado):
        codigo = 404
    elif isinstance(error, MKDDatosRechazados) and error.status == 422:
        codigo = 400
    else:
        codigo = 502
    reintentar = request.full_path if (codigo == 502 and request.method == "GET") else None
    return render_template("error.html", code=codigo, message=MENSAJES[codigo],
                           reintentar=reintentar), codigo


@app.errorhandler(400)
@app.errorhandler(401)
@app.errorhandler(403)
@app.errorhandler(404)
def error_http(error):
    return render_template("error.html", code=error.code, message=MENSAJES[error.code],
                           relogin=error.code == 401), error.code


@app.errorhandler(500)
def error_servidor(error):
    return render_template("error.html", code=500, message="Error interno."), 500
