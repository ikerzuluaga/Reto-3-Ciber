"""Perfiles, permisos y usuario de la sesión.

Los permisos son roles del cliente `financiera` de Keycloak con el mismo nombre
que los scopes de MKD. Los perfiles son roles compuestos que los agrupan:
    consulta = cards:read, transactions:read, alerts:read
    gestion  = consulta + cards:write, alerts:write
Sin perfil no hay acceso (denegación por defecto).
"""
from dataclasses import dataclass, field
from enum import Enum
from typing import Optional


class Permiso(str, Enum):
    LEER_TARJETAS = "cards:read"
    GESTIONAR_TARJETAS = "cards:write"
    LEER_MOVIMIENTOS = "transactions:read"
    LEER_ALERTAS = "alerts:read"
    GESTIONAR_ALERTAS = "alerts:write"


# Quien puede modificar algo también puede verlo.
LECTURA_DE = {
    Permiso.GESTIONAR_TARJETAS: Permiso.LEER_TARJETAS,
    Permiso.GESTIONAR_ALERTAS: Permiso.LEER_ALERTAS,
}


class Perfil(Enum):
    GESTION = ("gestion", "Gestión")
    CONSULTA = ("consulta", "Consulta")

    def __init__(self, clave, etiqueta):
        self.clave = clave
        self.etiqueta = etiqueta

    @classmethod
    def desde_roles(cls, roles) -> Optional["Perfil"]:
        """El perfil más alto que aparezca en los roles del token."""
        for perfil in cls:          # GESTION va primero
            if perfil.clave in roles:
                return perfil
        return None

    @classmethod
    def desde_clave(cls, clave) -> Optional["Perfil"]:
        return next((p for p in cls if p.clave == clave), None)


@dataclass
class Usuario:
    sub: str
    nombre_usuario: str
    nombre: str = ""
    perfil: Optional[Perfil] = None
    permisos: set = field(default_factory=set)

    @classmethod
    def desde_claims(cls, claims: dict, client_id: str) -> "Usuario":
        """Crea el usuario a partir del token de Keycloak ya validado."""
        roles = claims.get("roles")
        if not isinstance(roles, list):
            roles = claims.get("resource_access", {}).get(client_id, {}).get("roles", [])
        usuario = cls(
            sub=claims.get("sub"),
            nombre_usuario=claims.get("preferred_username", claims.get("sub")),
            nombre=claims.get("name", ""),
        )
        usuario.actualizar_roles(roles)
        return usuario

    def actualizar_roles(self, roles) -> None:
        """Vuelve a calcular perfil y permisos (al entrar y al reautenticarse)."""
        validos = {p.value for p in Permiso}
        permisos = {Permiso(r) for r in roles if r in validos}
        for escritura, lectura in LECTURA_DE.items():
            if escritura in permisos:
                permisos.add(lectura)
        self.permisos = permisos
        self.perfil = Perfil.desde_roles(roles)

    def puede(self, permiso: Permiso) -> bool:
        return permiso in self.permisos

    @property
    def nombre_visible(self) -> str:
        return self.nombre or self.nombre_usuario

    # La cookie de sesión de Flask solo guarda tipos simples.
    def a_sesion(self) -> dict:
        return {
            "sub": self.sub,
            "username": self.nombre_usuario,
            "name": self.nombre,
            "perfil": self.perfil.clave if self.perfil else None,
            "roles": sorted(p.value for p in self.permisos),
        }

    @classmethod
    def desde_sesion(cls, datos: dict) -> "Usuario":
        return cls(
            sub=datos.get("sub"),
            nombre_usuario=datos.get("username", ""),
            nombre=datos.get("name", ""),
            perfil=Perfil.desde_clave(datos.get("perfil")),
            permisos={Permiso(r) for r in datos.get("roles", []) if r in {p.value for p in Permiso}},
        )
