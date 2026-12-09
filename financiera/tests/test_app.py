"""Pruebas de la app web: acceso, perfiles, CSRF, flujo de operaciones y errores."""
import logging
import time

import app as aplicacion
from conftest import ALERTA, CSRF, PRINCIPAL, VIRTUAL, iniciar_sesion


class KeycloakSimulado:
    def __init__(self, claims):
        self.claims = claims

    def authorize_access_token(self):
        return {"userinfo": self.claims, "id_token": "id-token-nuevo"}

    def authorize_redirect(self, url, **kwargs):
        from flask import redirect
        return redirect("https://keycloak.prueba/auth?prompt=" + kwargs.get("prompt", ""))

    def load_server_metadata(self):
        return {"end_session_endpoint": "https://keycloak.prueba/logout"}


def usar_keycloak(monkeypatch, claims):
    monkeypatch.setattr(aplicacion.oauth, "keycloak", KeycloakSimulado(claims), raising=False)


# --- Acceso y perfiles ---------------------------------------------------------
def test_sin_sesion_redirige_al_login(cliente):
    r = cliente.get("/cards")
    assert r.status_code == 302 and r.headers["Location"].endswith("/login")


def test_login_crea_la_sesion_con_el_perfil(cliente, monkeypatch):
    usar_keycloak(monkeypatch, {"sub": "s1", "preferred_username": "aperez", "name": "Alvise Perez",
                                "roles": ["consulta", "cards:read", "transactions:read", "alerts:read"]})
    assert cliente.get("/callback").status_code == 302
    r = cliente.get("/")
    assert r.status_code == 200 and "Alvise Perez" in r.text and "Consulta" in r.text


def test_usuario_sin_perfil_recibe_403_y_queda_registrado(cliente, monkeypatch, caplog):
    usar_keycloak(monkeypatch, {"sub": "s2", "preferred_username": "bndongo", "roles": ["usuario"]})
    with caplog.at_level(logging.WARNING, logger="audit"):
        cliente.get("/callback")
    assert "DENEGADO user=bndongo motivo=sin_perfil" in caplog.text
    r = cliente.get("/")
    assert r.status_code == 403 and "No tienes acceso" in r.text


def test_consulta_ve_tarjetas_sin_botones_de_gestion(cliente):
    iniciar_sesion(cliente, "consulta")
    r = cliente.get("/cards")
    assert r.status_code == 200 and "**** 4821" in r.text
    assert "Revocar" not in r.text and "Nueva tarjeta virtual" not in r.text


def test_numero_completo_y_cvv_nunca_llegan_a_la_pagina(cliente):
    iniciar_sesion(cliente)
    r = cliente.get("/cards")
    assert "4000123412344821" not in r.text and "123</" not in r.text


def test_consulta_no_puede_forzar_una_operacion(cliente, caplog):
    iniciar_sesion(cliente, "consulta")
    with caplog.at_level(logging.WARNING, logger="audit"):
        r = cliente.post(f"/operacion/revocar/{VIRTUAL}", data=CSRF)
    assert r.status_code == 403 and "motivo=falta_cards:write" in caplog.text


def test_post_sin_csrf_se_rechaza(cliente):
    iniciar_sesion(cliente)
    assert cliente.post(f"/operacion/revocar/{VIRTUAL}").status_code == 400
    assert cliente.post(f"/operacion/revocar/{VIRTUAL}", data={"csrf_token": "falso"}).status_code == 400


def test_filtro_de_movimientos_valida_la_entrada(cliente):
    iniciar_sesion(cliente)
    assert cliente.get("/transactions?status=SETTLED").status_code == 200
    assert cliente.get("/transactions?status=<script>").status_code == 400


def test_inicio_muestra_saldo_alertas_y_movimientos(cliente):
    iniciar_sesion(cliente)
    r = cliente.get("/")
    assert "2.450,50" in r.text and "1 pendiente" in r.text and "Papelería" in r.text


# --- Flujo de operaciones ------------------------------------------------------
def test_operacion_sin_reautenticacion_pide_la_contrasena(cliente, monkeypatch):
    usar_keycloak(monkeypatch, {})
    iniciar_sesion(cliente)
    r = cliente.post(f"/operacion/revocar/{VIRTUAL}", data=CSRF)
    assert r.status_code == 302 and r.headers["Location"].endswith("/reautenticar")
    r = cliente.get("/reautenticar")
    assert "prompt=login" in r.headers["Location"]


def test_reautenticacion_con_otro_usuario_cierra_la_sesion(cliente, monkeypatch):
    iniciar_sesion(cliente)
    with cliente.session_transaction() as s:
        s["reauth_pedida"] = int(time.time())
    usar_keycloak(monkeypatch, {"sub": "otro", "auth_time": int(time.time()), "roles": ["gestion"]})
    assert cliente.get("/callback").status_code == 403
    with cliente.session_transaction() as s:
        assert "user" not in s


def test_reautenticacion_sin_contrasena_reciente_no_vale(cliente, monkeypatch):
    iniciar_sesion(cliente)
    with cliente.session_transaction() as s:
        s["reauth_pedida"] = int(time.time())
    usar_keycloak(monkeypatch, {"sub": "sub-psaez", "auth_time": int(time.time()) - 3600, "roles": ["gestion"]})
    cliente.get("/callback")
    with cliente.session_transaction() as s:
        assert "reauth_at" not in s


def test_flujo_completo_revocar_tarjeta(cliente, mkd, monkeypatch, caplog):
    iniciar_sesion(cliente)
    cliente.post(f"/operacion/revocar/{VIRTUAL}", data=CSRF)
    with cliente.session_transaction() as s:
        s["reauth_pedida"] = int(time.time())
    usar_keycloak(monkeypatch, {"sub": "sub-psaez", "auth_time": int(time.time()), "roles":
                                ["gestion", "cards:write", "alerts:write", "transactions:read"]})
    assert cliente.get("/callback").headers["Location"].endswith("/operacion/confirmar")
    r = cliente.get("/operacion/confirmar")
    assert "Revocar esta tarjeta" in r.text and "**** 1307" in r.text and "btn-rojo" in r.text
    with caplog.at_level(logging.INFO, logger="audit"):
        r = cliente.post("/operacion/ejecutar", data=CSRF, follow_redirects=True)
    assert mkd.llamadas == [("revocar", VIRTUAL)] and "revocada" in r.text and "REVOKED" in r.text
    assert f"operacion=revocar objetivo={VIRTUAL} resultado=OK" in caplog.text


def test_no_se_puede_revocar_la_principal(cliente, mkd):
    iniciar_sesion(cliente, reauth=True)
    cliente.post(f"/operacion/revocar/{PRINCIPAL}", data=CSRF)
    r = cliente.get("/operacion/confirmar", follow_redirects=True)
    assert "Solo se pueden revocar tarjetas virtuales activas" in r.text and mkd.llamadas == []


def test_crear_tarjeta_con_confirmacion(cliente, mkd):
    iniciar_sesion(cliente, reauth=True)
    cliente.post("/operacion/crear", data={**CSRF, "usage_type": "SINGLE_USE", "limit": "25",
                                           "expires_in_days": "7", "allowed_mcc": ""})
    assert "Crear esta tarjeta virtual" in cliente.get("/operacion/confirmar").text
    r = cliente.post("/operacion/ejecutar", data=CSRF, follow_redirects=True)
    assert mkd.llamadas == [("crear", "SINGLE_USE", 25.0, 7, None)] and "**** 9999" in r.text


def test_crear_tarjeta_con_datos_no_validos(cliente):
    iniciar_sesion(cliente, reauth=True)
    r = cliente.post("/operacion/crear", data={**CSRF, "usage_type": "SINGLE_USE", "limit": "9999"})
    assert r.status_code == 400


def test_desbloqueo_exige_motivo(cliente, mkd):
    mkd.estado_principal = "BLOCKED"
    iniciar_sesion(cliente, reauth=True)
    cliente.post(f"/operacion/desbloqueo/{PRINCIPAL}", data=CSRF)
    assert "Motivo de la solicitud" in cliente.get("/operacion/confirmar").text
    r = cliente.post("/operacion/ejecutar", data={**CSRF, "reason": "no"}, follow_redirects=True)
    assert "entre 3 y 280" in r.text and mkd.llamadas == []
    r = cliente.post("/operacion/ejecutar", data={**CSRF, "reason": "Tarjeta recuperada"}, follow_redirects=True)
    assert mkd.llamadas == [("desbloqueo", PRINCIPAL, "Tarjeta recuperada")]


def test_confirmar_alerta(cliente, mkd):
    iniciar_sesion(cliente, reauth=True)
    cliente.post(f"/operacion/alerta/{ALERTA}", data=CSRF)
    assert "Gasto inusual" in cliente.get("/operacion/confirmar").text
    r = cliente.post("/operacion/ejecutar", data=CSRF, follow_redirects=True)
    assert mkd.llamadas == [("alerta", ALERTA)] and "Alerta confirmada" in r.text


def test_operacion_rechazada_por_mkd(cliente, mkd, caplog):
    mkd.fallo_al_operar = 422
    iniciar_sesion(cliente, reauth=True)
    cliente.post(f"/operacion/revocar/{VIRTUAL}", data=CSRF)
    cliente.get("/operacion/confirmar")
    with caplog.at_level(logging.INFO, logger="audit"):
        r = cliente.post("/operacion/ejecutar", data=CSRF, follow_redirects=True)
    assert "ha rechazado los datos" in r.text and "resultado=RECHAZADA_422" in caplog.text


def test_cancelar_operacion(cliente, mkd):
    iniciar_sesion(cliente, reauth=True)
    cliente.post(f"/operacion/alerta/{ALERTA}", data=CSRF)
    r = cliente.post("/operacion/cancelar", data=CSRF, follow_redirects=True)
    assert "Operación cancelada" in r.text and mkd.llamadas == []


def test_ejecutar_sin_operacion_pendiente(cliente):
    iniciar_sesion(cliente, reauth=True)
    r = cliente.post("/operacion/ejecutar", data=CSRF, follow_redirects=True)
    assert "No hay ninguna operación pendiente" in r.text


# --- Errores, sesión y cabeceras -----------------------------------------------
def test_mkd_sin_conexion_en_el_inicio_muestra_no_disponible(cliente, mkd):
    mkd.fallo = 0
    iniciar_sesion(cliente)
    r = cliente.get("/")
    assert r.status_code == 200 and "No disponible ahora mismo" in r.text


def test_mkd_sin_conexion_en_una_lista_ofrece_reintentar(cliente, mkd):
    mkd.fallo = 503
    iniciar_sesion(cliente)
    r = cliente.get("/cards")
    assert r.status_code == 502 and "Reintentar" in r.text


def test_sesion_caducada_por_inactividad(cliente):
    iniciar_sesion(cliente)
    with cliente.session_transaction() as s:
        s["visto"] = time.time() - 6 * 60
    r = cliente.get("/cards")
    assert r.status_code == 401 and "Volver a iniciar sesión" in r.text
    assert "5 minutos" in r.text and "motivo=caducada" in r.text


def test_tras_caducar_se_vuelve_a_pedir_la_contrasena(cliente, monkeypatch):
    usar_keycloak(monkeypatch, {})
    assert "prompt=login" in cliente.get("/login?motivo=caducada").headers["Location"]
    assert "prompt=login" not in cliente.get("/login").headers["Location"]


def test_sesion_activa_antes_de_5_minutos(cliente):
    iniciar_sesion(cliente)
    with cliente.session_transaction() as s:
        s["visto"] = time.time() - 4 * 60
    assert cliente.get("/cards").status_code == 200


def test_cerrar_sesion_cierra_tambien_keycloak(cliente, monkeypatch):
    usar_keycloak(monkeypatch, {})
    iniciar_sesion(cliente)
    r = cliente.post("/logout", data=CSRF)
    assert r.headers["Location"].startswith("https://keycloak.prueba/logout")
    assert "id_token_hint=id-token-prueba" in r.headers["Location"]


def test_cabeceras_de_seguridad(cliente):
    iniciar_sesion(cliente)
    h = cliente.get("/").headers
    assert h["X-Frame-Options"] == "DENY" and h["Cache-Control"] == "no-store"
    assert "form-action 'self' https://keycloak.prueba:8081" in h["Content-Security-Policy"]
    assert "max-age=31536000" in h["Strict-Transport-Security"]
