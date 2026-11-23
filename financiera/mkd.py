"""Cliente de la API MKD Fintech.

Todo el acceso a la API pasa por aquí y SOLO desde el servidor. El navegador
nunca ve ni la URL de la API ni las credenciales del grupo.

La API ya limita los datos al grupo dueño de las credenciales (Villacorrupta):
no existe ningún parámetro "grupo" o "empresa" que se pueda manipular.
"""
import logging
import os
import threading
import time

import requests

log = logging.getLogger("mkd")

BASE_URL = os.environ.get("MKD_BASE_URL", "https://banco.passerlabs.com").rstrip("/")
CLIENT_ID = os.environ["MKD_CLIENT_ID"]
CLIENT_SECRET = os.environ["MKD_CLIENT_SECRET"]
TIMEOUT = 10  # segundos


class MKDError(Exception):
    """Error al hablar con MKD. `status` es el código HTTP (0 = sin respuesta)."""

    def __init__(self, status):
        super().__init__(f"MKD respondió {status}")
        self.status = status


_lock = threading.Lock()
_token = {"value": None, "expires": 0.0, "scopes": []}


def _get_token(force=False):
    """Token bearer del grupo, cacheado en memoria hasta poco antes de caducar."""
    with _lock:
        if not force and _token["value"] and time.time() < _token["expires"] - 30:
            return _token["value"]
        try:
            r = requests.post(
                f"{BASE_URL}/api/v1/auth/token",
                json={"client_id": CLIENT_ID, "client_secret": CLIENT_SECRET},
                timeout=TIMEOUT,
            )
        except requests.RequestException:
            log.error("MKD no responde al pedir token")
            raise MKDError(0)
        if r.status_code != 200:
            log.error("MKD rechazó las credenciales del grupo (%s)", r.status_code)
            raise MKDError(r.status_code)
        data = r.json()
        _token.update(
            value=data["access_token"],
            expires=time.time() + int(data["expires_in"]),
            scopes=data.get("scopes", []),
        )
        return _token["value"]


def _request(method, path, params=None, body=None):
    for attempt in (1, 2):
        token = _get_token(force=(attempt == 2))
        try:
            r = requests.request(
                method,
                f"{BASE_URL}{path}",
                headers={"Authorization": f"Bearer {token}"},
                params={k: v for k, v in (params or {}).items() if v not in (None, "")},
                json=body,
                timeout=TIMEOUT,
            )
        except requests.RequestException:
            log.error("MKD no responde en %s %s", method, path)
            raise MKDError(0)
        if r.status_code == 401 and attempt == 1:
            continue  # token caducado o revocado: se pide otro y se reintenta una vez
        if r.status_code >= 400:
            # El detalle se queda en el log del servidor, nunca se enseña al usuario.
            log.warning("MKD %s %s -> %s %s", method, path, r.status_code, r.text[:300])
            raise MKDError(r.status_code)
        return r.json()


# --- Identidad del grupo -----------------------------------------------------
def me():
    return _request("GET", "/api/v1/auth/me")


# --- Tarjetas ----------------------------------------------------------------
def list_cards():
    return _request("GET", "/api/v1/cards")


def get_card(card_id):
    return _request("GET", f"/api/v1/cards/{card_id}")


def create_virtual_card(usage_type, limit, expires_in_days=30,
                        allowed_mcc=None, merchant_restriction=None):
    body = {"usage_type": usage_type, "limit": limit, "expires_in_days": expires_in_days}
    if allowed_mcc:
        body["allowed_mcc"] = allowed_mcc
    if merchant_restriction:
        body["merchant_restriction"] = merchant_restriction
    return _request("POST", "/api/v1/cards/virtual", body=body)


def revoke_card(card_id):
    return _request("POST", f"/api/v1/cards/{card_id}/revoke")


def request_unblock(card_id, reason):
    """Crea en MKD una alerta que solicita revisar y desbloquear una tarjeta bloqueada."""
    return _request("POST", f"/api/v1/cards/{card_id}/unblock-requests", body={"reason": reason})


# --- Transacciones -----------------------------------------------------------
def list_transactions(status=None, risk_level=None, limit=100, offset=0):
    return _request("GET", "/api/v1/transactions", params={
        "status": status, "risk_level": risk_level, "limit": limit, "offset": offset,
    })


# --- Alertas -----------------------------------------------------------------
def list_alerts(status=None, severity=None, limit=100, offset=0):
    return _request("GET", "/api/v1/alerts", params={
        "status": status, "severity": severity, "limit": limit, "offset": offset,
    })


def get_alert(alert_id):
    return _request("GET", f"/api/v1/alerts/{alert_id}")


def acknowledge_alert(alert_id):
    return _request("POST", f"/api/v1/alerts/{alert_id}/acknowledge")
