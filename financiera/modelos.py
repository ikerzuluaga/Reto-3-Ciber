"""Modelos de datos de la app: tarjetas, movimientos y alertas de MKD Fintech.

Cada clase convierte la respuesta de la API (un diccionario) en un objeto con
los campos que usa la app. Lo que no se declara aquí no existe para la app:
por eso el número completo de tarjeta y el CVV nunca llegan a las plantillas.
"""
from dataclasses import dataclass
from typing import Optional


def _texto(valor) -> str:
    """Texto en mayúsculas para comparar estados ('active' == 'ACTIVE')."""
    return str(valor or "").upper()


@dataclass(frozen=True)
class Tarjeta:
    id: str
    numero_enmascarado: Optional[str]
    tipo: Optional[str]
    estado: Optional[str]
    limite: Optional[float]
    disponible: Optional[float]
    caduca: Optional[str]
    un_uso: bool = False

    TIPOS_PRINCIPAL = ("MAIN", "PRIMARY")

    @classmethod
    def desde_api(cls, datos: dict) -> "Tarjeta":
        return cls(
            id=str(datos.get("id", "")),
            numero_enmascarado=datos.get("masked_pan"),
            tipo=datos.get("type"),
            estado=datos.get("status"),
            limite=datos.get("credit_limit"),
            disponible=datos.get("available_limit"),
            caduca=datos.get("expires_at"),
            un_uso=bool(datos.get("is_single_use")),
        )

    @property
    def es_principal(self) -> bool:
        return _texto(self.tipo) in self.TIPOS_PRINCIPAL

    @property
    def activa(self) -> bool:
        return _texto(self.estado) == "ACTIVE"

    @property
    def revocable(self) -> bool:
        """Solo las tarjetas virtuales activas se pueden revocar."""
        return self.activa and not self.es_principal

    @property
    def desbloqueable(self) -> bool:
        """Solo se pide el desbloqueo de la principal cuando no está activa."""
        return self.es_principal and not self.activa

    @property
    def tipo_texto(self) -> str:
        if self.es_principal:
            texto = "Principal"
        elif _texto(self.tipo) == "VIRTUAL":
            texto = "Virtual"
        else:
            texto = self.tipo or "No disponible"
        return texto + (" · un uso" if self.un_uso else "")


@dataclass(frozen=True)
class Movimiento:
    id: str
    fecha: Optional[str]
    comercio: Optional[str]
    pais: Optional[str]
    mcc: Optional[str]
    importe: Optional[float]
    moneda: Optional[str]
    estado: Optional[str]
    riesgo: Optional[str]
    puntuacion_riesgo: Optional[float]

    @classmethod
    def desde_api(cls, datos: dict) -> "Movimiento":
        return cls(
            id=str(datos.get("id", "")),
            fecha=datos.get("created_at"),
            comercio=datos.get("merchant_name"),
            pais=datos.get("merchant_country"),
            mcc=datos.get("mcc"),
            importe=datos.get("amount"),
            moneda=datos.get("currency"),
            estado=datos.get("status"),
            riesgo=datos.get("risk_level"),
            puntuacion_riesgo=datos.get("risk_score"),
        )


@dataclass(frozen=True)
class Alerta:
    id: str
    fecha: Optional[str]
    severidad: Optional[str]
    titulo: Optional[str]
    descripcion: Optional[str]
    estado: Optional[str]
    resuelta: Optional[str]

    @classmethod
    def desde_api(cls, datos: dict) -> "Alerta":
        return cls(
            id=str(datos.get("id", "")),
            fecha=datos.get("created_at"),
            severidad=datos.get("severity"),
            titulo=datos.get("title"),
            descripcion=datos.get("description"),
            estado=datos.get("status"),
            resuelta=datos.get("resolved_at"),
        )

    @property
    def pendiente(self) -> bool:
        return not self.resuelta

    @property
    def grave(self) -> bool:
        return _texto(self.severidad) in ("HIGH", "CRITICAL")
