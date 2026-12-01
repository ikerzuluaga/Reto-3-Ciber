"""Cliente de la API MKD Fintech.

Todo el acceso a la API pasa por la clase ClienteMKD y SOLO desde el servidor.
El navegador nunca ve ni la URL de la API ni las credenciales del grupo.

La API ya limita los datos al grupo dueño de las credenciales (Villacorrupta):
no existe ningún parámetro "grupo" o "empresa" que se pueda manipular.
"""
import logging
import threading
import time

import requests

from modelos import Alerta, Movimiento, Tarjeta

log = logging.getLogger("mkd")


# --- Errores -------------------------------------------------------------------
class ErrorMKD(Exception):
    """Error al hablar con MKD. `status` es el código HTTP (0 = sin respuesta)."""

    mensaje = "MKD Fintech ha rechazado la operación. No se ha realizado."

    def __init__(self, status: int):
        super().__init__(f"MKD respondió {status}")
        self.status = status

    @staticmethod
    def desde_estado(status: int) -> "ErrorMKD":
        """Devuelve la subclase que corresponde al código de respuesta."""
        if status == 0 or status >= 500:
            return MKDSinConexion(status)
        if status in (401, 403):
            return MKDSinPermiso(status)
        if status == 404:
            return MKDNoEncontrado(status)
        if status in (409, 422):
            return MKDDatosRechazados(status)
        if status == 429:
            return MKDDemasiadasPeticiones(status)
        return ErrorMKD(status)


class MKDSinConexion(ErrorMKD):
    mensaje = "No se ha podido conectar con MKD Fintech. La operación no se ha realizado; inténtalo de nuevo."


class MKDSinPermiso(ErrorMKD):
    mensaje = "MKD Fintech ha rechazado la operación por permisos. No se ha realizado."


class MKDNoEncontrado(ErrorMKD):
    mensaje = "MKD Fintech no encuentra el elemento indicado. No se ha realizado ningún cambio."


class MKDDatosRechazados(ErrorMKD):
    @property
    def mensaje(self):
        if self.status == 409:
            return "MKD Fintech no permite la operación en el estado actual. No se ha realizado."
        return "MKD Fintech ha rechazado los datos de la operación (estado o límites no válidos). No se ha realizado."


class MKDDemasiadasPeticiones(ErrorMKD):
    mensaje = "MKD Fintech ha alcanzado su límite de peticiones. Inténtalo de nuevo en unos minutos."


# Nombre anterior, por compatibilidad con scripts de comprobación.
MKDError = ErrorMKD


# --- Cliente -------------------------------------------------------------------
class ClienteMKD:
    TIEMPO_MAXIMO = 10  # segundos por petición

    def __init__(self, url_base: str, client_id: str, client_secret: str):
        self.url_base = url_base.rstrip("/")
        self._client_id = client_id
        self._client_secret = client_secret
        self._bloqueo = threading.Lock()
        self._token = None
        self._caduca = 0.0
        self.scopes = []

    # Autenticación del grupo ------------------------------------------------
    def _obtener_token(self, renovar: bool = False) -> str:
        """Token del grupo, guardado en memoria hasta poco antes de caducar."""
        with self._bloqueo:
            if not renovar and self._token and time.time() < self._caduca - 30:
                return self._token
            try:
                r = requests.post(
                    f"{self.url_base}/api/v1/auth/token",
                    json={"client_id": self._client_id, "client_secret": self._client_secret},
                    timeout=self.TIEMPO_MAXIMO,
                )
            except requests.RequestException:
                log.error("MKD no responde al pedir token")
                raise ErrorMKD.desde_estado(0)
            if r.status_code != 200:
                log.error("MKD rechazó las credenciales del grupo (%s)", r.status_code)
                raise ErrorMKD.desde_estado(r.status_code)
            datos = r.json()
            self._token = datos["access_token"]
            self._caduca = time.time() + int(datos["expires_in"])
            self.scopes = datos.get("scopes", [])
            return self._token

    def _peticion(self, metodo: str, ruta: str, parametros=None, cuerpo=None):
        for intento in (1, 2):
            token = self._obtener_token(renovar=(intento == 2))
            try:
                r = requests.request(
                    metodo,
                    f"{self.url_base}{ruta}",
                    headers={"Authorization": f"Bearer {token}"},
                    params={k: v for k, v in (parametros or {}).items() if v not in (None, "")},
                    json=cuerpo,
                    timeout=self.TIEMPO_MAXIMO,
                )
            except requests.RequestException:
                log.error("MKD no responde en %s %s", metodo, ruta)
                raise ErrorMKD.desde_estado(0)
            if r.status_code == 401 and intento == 1:
                continue  # token caducado o revocado: se pide otro y se reintenta una vez
            if r.status_code >= 400:
                # El detalle se queda en el log del servidor, nunca se enseña al usuario.
                log.warning("MKD %s %s -> %s %s", metodo, ruta, r.status_code, r.text[:300])
                raise ErrorMKD.desde_estado(r.status_code)
            return r.json()

    # Identidad del grupo ------------------------------------------------------
    def identidad(self) -> dict:
        return self._peticion("GET", "/api/v1/auth/me")

    # Tarjetas -----------------------------------------------------------------
    def tarjetas(self) -> list:
        return [Tarjeta.desde_api(t) for t in self._peticion("GET", "/api/v1/cards")]

    def tarjeta(self, tarjeta_id: str) -> Tarjeta:
        return Tarjeta.desde_api(self._peticion("GET", f"/api/v1/cards/{tarjeta_id}"))

    def crear_tarjeta_virtual(self, tipo_uso: str, limite: float, dias: int = 30,
                              mcc_permitido: str = None) -> Tarjeta:
        cuerpo = {"usage_type": tipo_uso, "limit": limite, "expires_in_days": dias}
        if mcc_permitido:
            cuerpo["allowed_mcc"] = mcc_permitido
        return Tarjeta.desde_api(self._peticion("POST", "/api/v1/cards/virtual", cuerpo=cuerpo))

    def revocar_tarjeta(self, tarjeta_id: str) -> Tarjeta:
        return Tarjeta.desde_api(self._peticion("POST", f"/api/v1/cards/{tarjeta_id}/revoke"))

    def solicitar_desbloqueo(self, tarjeta_id: str, motivo: str) -> dict:
        """Crea en MKD una alerta que solicita revisar y desbloquear la tarjeta."""
        return self._peticion("POST", f"/api/v1/cards/{tarjeta_id}/unblock-requests",
                              cuerpo={"reason": motivo})

    # Movimientos --------------------------------------------------------------
    def movimientos(self, estado: str = None, riesgo: str = None, limite: int = 100) -> list:
        datos = self._peticion("GET", "/api/v1/transactions", parametros={
            "status": estado, "risk_level": riesgo, "limit": limite, "offset": 0})
        return [Movimiento.desde_api(m) for m in datos]

    # Alertas ------------------------------------------------------------------
    def alertas(self) -> list:
        datos = self._peticion("GET", "/api/v1/alerts", parametros={"limit": 100, "offset": 0})
        return [Alerta.desde_api(a) for a in datos]

    def alerta(self, alerta_id: str) -> Alerta:
        return Alerta.desde_api(self._peticion("GET", f"/api/v1/alerts/{alerta_id}"))

    def confirmar_alerta(self, alerta_id: str) -> dict:
        return self._peticion("POST", f"/api/v1/alerts/{alerta_id}/acknowledge")
