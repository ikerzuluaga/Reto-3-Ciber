"""Configuración de la app, leída de las variables de entorno (.env).

Las variables obligatorias que falten hacen que la app no arranque, en lugar
de arrancar con valores inseguros.
"""
import os
from dataclasses import dataclass
from urllib.parse import urlsplit
from zoneinfo import ZoneInfo


@dataclass(frozen=True)
class Config:
    clave_secreta: str
    oidc_issuer: str
    oidc_client_id: str
    oidc_client_secret: str
    mkd_url: str
    mkd_client_id: str
    mkd_client_secret: str
    cookie_segura: bool = True
    inactividad_max: int = 15 * 60     # segundos sin actividad antes de cerrar la sesión
    reauth_validez: int = 5 * 60       # segundos que vale la contraseña reintroducida para operar
    zona: ZoneInfo = ZoneInfo("Europe/Madrid")

    @classmethod
    def desde_entorno(cls) -> "Config":
        e = os.environ
        return cls(
            clave_secreta=e["FLASK_SECRET_KEY"],
            oidc_issuer=e["OIDC_ISSUER"].rstrip("/"),
            oidc_client_id=e["OIDC_CLIENT_ID"],
            oidc_client_secret=e["OIDC_CLIENT_SECRET"],
            mkd_url=e.get("MKD_BASE_URL", "https://banco.passerlabs.com"),
            mkd_client_id=e["MKD_CLIENT_ID"],
            mkd_client_secret=e["MKD_CLIENT_SECRET"],
            # HTTPS obligatorio: false solo mientras se prueba sin TLS.
            cookie_segura=e.get("COOKIE_SECURE", "true").lower() == "true",
        )

    @property
    def origen_keycloak(self) -> str:
        """https://servidor:puerto de Keycloak (los formularios de login y logout van allí)."""
        partes = urlsplit(self.oidc_issuer)
        return f"{partes.scheme}://{partes.netloc}"
