"""Configuración de las pruebas: variables de entorno ficticias, MKD simulado
y sesión de usuario preparada. No se conecta ni a Keycloak ni a MKD."""
import os
import sys
import time

import pytest

os.environ.update({
    "FLASK_SECRET_KEY": "clave-de-pruebas",
    "OIDC_ISSUER": "https://keycloak.prueba:8081/realms/ldap",
    "OIDC_CLIENT_ID": "financiera",
    "OIDC_CLIENT_SECRET": "secreto-de-pruebas",
    "MKD_CLIENT_ID": "grupo-prueba",
    "MKD_CLIENT_SECRET": "secreto-mkd-prueba",
    "COOKIE_SECURE": "true",
})
sys.path.insert(0, os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

import app as aplicacion  # noqa: E402
from mkd import ErrorMKD  # noqa: E402
from modelos import Alerta, Movimiento, Tarjeta  # noqa: E402

PRINCIPAL = "11111111-1111-1111-1111-111111111111"
VIRTUAL = "22222222-2222-2222-2222-222222222222"
ALERTA = "33333333-3333-3333-3333-333333333333"


class MKDSimulado:
    """Imita a ClienteMKD con datos en memoria. `fallo` hace que todo devuelva ese código."""

    def __init__(self):
        self.fallo = None
        self.fallo_al_operar = None
        self.llamadas = []
        self.estado_principal = "ACTIVE"
        self.estado_virtual = "ACTIVE"

    def _comprobar(self, operar=False):
        codigo = self.fallo_al_operar if operar else self.fallo
        if codigo is not None:
            raise ErrorMKD.desde_estado(codigo)

    def _datos_tarjetas(self):
        return [
            {"id": PRINCIPAL, "masked_pan": "**** 4821", "type": "MAIN", "status": self.estado_principal,
             "credit_limit": 3000, "available_limit": 2450.5, "expires_at": "2028-01-31T00:00:00Z",
             "number": "4000123412344821", "cvv": "123"},
            {"id": VIRTUAL, "masked_pan": "**** 1307", "type": "VIRTUAL", "status": self.estado_virtual,
             "credit_limit": 50, "available_limit": 50, "expires_at": "2027-01-01T00:00:00Z",
             "is_single_use": True},
        ]

    def tarjetas(self):
        self._comprobar()
        return [Tarjeta.desde_api(t) for t in self._datos_tarjetas()]

    def tarjeta(self, tarjeta_id):
        self._comprobar()
        return next(t for t in self.tarjetas() if t.id == tarjeta_id)

    def crear_tarjeta_virtual(self, tipo_uso, limite, dias=30, mcc_permitido=None):
        self._comprobar(operar=True)
        self.llamadas.append(("crear", tipo_uso, limite, dias, mcc_permitido))
        return Tarjeta.desde_api({"id": "44444444-4444-4444-4444-444444444444", "masked_pan": "**** 9999",
                                  "type": "VIRTUAL", "status": "ACTIVE"})

    def revocar_tarjeta(self, tarjeta_id):
        self._comprobar(operar=True)
        self.llamadas.append(("revocar", tarjeta_id))
        return Tarjeta.desde_api({"id": tarjeta_id, "masked_pan": "**** 1307", "status": "REVOKED"})

    def solicitar_desbloqueo(self, tarjeta_id, motivo):
        self._comprobar(operar=True)
        self.llamadas.append(("desbloqueo", tarjeta_id, motivo))
        return {}

    def movimientos(self, estado=None, riesgo=None, limite=100):
        self._comprobar()
        return [Movimiento.desde_api({"id": "m1", "created_at": "2026-11-30T09:00:00Z", "merchant_name": "Papelería",
                                      "amount": 12.5, "currency": "EUR", "status": "SETTLED", "risk_level": "LOW"})]

    def alertas(self):
        self._comprobar()
        return [Alerta.desde_api({"id": ALERTA, "created_at": "2026-11-30T08:00:00Z", "severity": "HIGH",
                                  "title": "Gasto inusual", "status": "OPEN"})]

    def alerta(self, alerta_id):
        self._comprobar()
        return self.alertas()[0]

    def confirmar_alerta(self, alerta_id):
        self._comprobar(operar=True)
        self.llamadas.append(("alerta", alerta_id))
        return {}


@pytest.fixture
def mkd():
    simulado = MKDSimulado()
    aplicacion.app.extensions["mkd"] = simulado
    return simulado


@pytest.fixture
def cliente(mkd):
    aplicacion.app.config.update(TESTING=False, SERVER_NAME="finanzas.prueba")
    with aplicacion.app.test_client() as c:
        yield c


GESTION = ["cards:read", "cards:write", "transactions:read", "alerts:read", "alerts:write"]
CONSULTA = ["cards:read", "transactions:read", "alerts:read"]


def iniciar_sesion(cliente, perfil="gestion", reauth=False, sub="sub-psaez", usuario="psaez"):
    """Deja una sesión iniciada como si el usuario viniera de Keycloak."""
    roles = {"gestion": GESTION, "consulta": CONSULTA, None: []}[perfil]
    with cliente.session_transaction() as s:
        s["user"] = {"sub": sub, "username": usuario, "name": "Usuario Prueba", "perfil": perfil, "roles": roles}
        s["visto"] = time.time()
        s["csrf"] = "token-csrf"
        s["id_token"] = "id-token-prueba"
        if reauth:
            s["reauth_at"] = int(time.time())


CSRF = {"csrf_token": "token-csrf"}
