"""Operaciones de gestión: crear y revocar tarjetas, pedir un desbloqueo y
confirmar alertas.

Todas siguen el mismo flujo, que controla app.py:
    iniciar (validar datos) -> reautenticación en Keycloak -> preparar y mostrar
    la confirmación -> ejecutar en MKD -> resultado y nueva consulta.

Cada operación es una subclase de Operacion que solo define lo que la hace
distinta. Así el flujo es único y no hay que repetir comprobaciones.
"""
import re
from abc import ABC, abstractmethod
from decimal import Decimal, InvalidOperation

from perfiles import Permiso


class DatosNoValidos(Exception):
    """El formulario no cumple las reglas (la app responde 400)."""


class OperacionNoPermitida(Exception):
    """El estado actual en MKD no permite la operación. Lleva el mensaje para el usuario."""


class MotivoNoValido(Exception):
    """Falta el motivo del desbloqueo o no tiene la longitud correcta."""


class Operacion(ABC):
    clave = ""            # identificador corto que se guarda en la sesión
    permiso = None        # Permiso necesario
    volver = "cards"      # vista a la que se vuelve al terminar
    titulo = ""           # título de la página de confirmación
    boton = ""            # texto del botón de confirmar
    peligrosa = False     # botón en rojo si no tiene vuelta atrás
    pide_motivo = False   # la confirmación pide un texto (solo el desbloqueo)

    _registro = {}

    def __init_subclass__(cls, **kwargs):
        """Cada subclase se registra sola por su clave."""
        super().__init_subclass__(**kwargs)
        if cls.clave:
            Operacion._registro[cls.clave] = cls

    def __init__(self, datos: dict):
        self.datos = datos
        self.objeto = None    # tarjeta o alerta que se muestra en la confirmación

    # Guardar y recuperar de la sesión ---------------------------------------
    def a_sesion(self) -> dict:
        return {"op": self.clave, "datos": self.datos}

    @classmethod
    def desde_sesion(cls, pendiente):
        if not isinstance(pendiente, dict):
            return None
        subclase = cls._registro.get(pendiente.get("op"))
        return subclase(pendiente.get("datos") or {}) if subclase else None

    # Lo que cada operación puede redefinir -----------------------------------
    def preparar(self, cliente) -> None:
        """Carga el elemento afectado con su estado actual y comprueba que se puede operar."""

    @property
    def objetivo(self) -> str:
        """Qué elemento se toca, para el registro de auditoría."""
        return self.datos.get("card_id") or self.datos.get("alert_id") or "-"

    @abstractmethod
    def ejecutar(self, cliente, formulario) -> str:
        """Llama a MKD y devuelve el mensaje de resultado para el usuario."""


class OperacionSobreTarjeta(Operacion, ABC):
    """Base común de las operaciones que actúan sobre una tarjeta existente."""
    permiso = Permiso.GESTIONAR_TARJETAS
    mensaje_no_permitida = ""

    @classmethod
    def para(cls, tarjeta_id: str) -> "OperacionSobreTarjeta":
        return cls({"card_id": str(tarjeta_id)})

    def preparar(self, cliente) -> None:
        self.objeto = cliente.tarjeta(self.datos["card_id"])
        if not self.permitida(self.objeto):
            raise OperacionNoPermitida(self.mensaje_no_permitida)

    @abstractmethod
    def permitida(self, tarjeta) -> bool:
        ...


class CrearTarjeta(Operacion):
    clave = "crear"
    permiso = Permiso.GESTIONAR_TARJETAS
    titulo = "Crear esta tarjeta virtual"
    boton = "Crear tarjeta"

    TIPOS = ("SINGLE_USE", "PERMANENT")
    LIMITE_MAXIMO = Decimal("5000")
    DIAS_MAXIMO = 1095

    @classmethod
    def desde_formulario(cls, formulario) -> "CrearTarjeta":
        tipo = formulario.get("usage_type", "")
        mcc = formulario.get("allowed_mcc", "").strip()
        try:
            limite = Decimal(formulario.get("limit", ""))
            dias = int(formulario.get("expires_in_days", "30"))
        except (InvalidOperation, ValueError):
            raise DatosNoValidos()
        if (tipo not in cls.TIPOS or not (0 < limite <= cls.LIMITE_MAXIMO)
                or not (1 <= dias <= cls.DIAS_MAXIMO) or (mcc and not re.fullmatch(r"\d{4}", mcc))):
            raise DatosNoValidos()
        limite = limite.quantize(Decimal("0.01"))   # normalizado a 2 decimales antes de enviar
        return cls({"usage_type": tipo, "limit": str(limite), "days": dias, "mcc": mcc})

    @property
    def un_solo_uso(self) -> bool:
        return self.datos.get("usage_type") == "SINGLE_USE"

    @property
    def objetivo(self) -> str:
        # Tras crearla, el identificador real; antes, una descripción.
        return self.datos.get("card_id") or f"virtual_{self.datos.get('usage_type')}_{self.datos.get('limit')}"

    def ejecutar(self, cliente, formulario) -> str:
        tarjeta = cliente.crear_tarjeta_virtual(
            self.datos["usage_type"], float(self.datos["limit"]), int(self.datos["days"]),
            mcc_permitido=self.datos["mcc"] or None)
        self.datos["card_id"] = tarjeta.id
        return f"Tarjeta virtual creada: {tarjeta.numero_enmascarado or 'número no disponible'}."


class RevocarTarjeta(OperacionSobreTarjeta):
    clave = "revocar"
    titulo = "Revocar esta tarjeta"
    boton = "Revocar tarjeta"
    peligrosa = True
    mensaje_no_permitida = "Solo se pueden revocar tarjetas virtuales activas."

    def permitida(self, tarjeta) -> bool:
        return tarjeta.revocable

    def ejecutar(self, cliente, formulario) -> str:
        tarjeta = cliente.revocar_tarjeta(self.datos["card_id"])
        return (f"Tarjeta {tarjeta.numero_enmascarado or ''} revocada. "
                f"Estado actual en MKD: {tarjeta.estado or 'no disponible'}.")


class SolicitarDesbloqueo(OperacionSobreTarjeta):
    clave = "desbloqueo"
    titulo = "Solicitar el desbloqueo de esta tarjeta"
    boton = "Enviar solicitud"
    pide_motivo = True
    mensaje_no_permitida = "Solo se puede solicitar el desbloqueo de la tarjeta principal cuando no está activa."

    def permitida(self, tarjeta) -> bool:
        return tarjeta.desbloqueable

    def ejecutar(self, cliente, formulario) -> str:
        motivo = formulario.get("reason", "").strip()
        if not 3 <= len(motivo) <= 280:
            raise MotivoNoValido()
        cliente.solicitar_desbloqueo(self.datos["card_id"], motivo)
        return "Solicitud de desbloqueo enviada. MKD Fintech la ha registrado como alerta para su revisión."


class ConfirmarAlerta(Operacion):
    clave = "alerta"
    permiso = Permiso.GESTIONAR_ALERTAS
    volver = "alerts"
    titulo = "Confirmar esta alerta"
    boton = "Confirmar alerta"

    @classmethod
    def para(cls, alerta_id: str) -> "ConfirmarAlerta":
        return cls({"alert_id": str(alerta_id)})

    def preparar(self, cliente) -> None:
        self.objeto = cliente.alerta(self.datos["alert_id"])

    def ejecutar(self, cliente, formulario) -> str:
        cliente.confirmar_alerta(self.datos["alert_id"])
        return "Alerta confirmada."
