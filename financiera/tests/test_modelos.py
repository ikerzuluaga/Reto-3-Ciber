"""Pruebas de las clases sin la parte web: modelos, perfiles, errores y operaciones."""
import pytest

from mkd import (ErrorMKD, MKDDatosRechazados, MKDDemasiadasPeticiones, MKDNoEncontrado,
                 MKDSinConexion, MKDSinPermiso)
from modelos import Alerta, Tarjeta
from operaciones import (ConfirmarAlerta, CrearTarjeta, DatosNoValidos, Operacion,
                         RevocarTarjeta, SolicitarDesbloqueo)
from perfiles import Perfil, Permiso, Usuario


# --- Modelos -------------------------------------------------------------------
def test_tarjeta_no_guarda_numero_completo_ni_cvv():
    t = Tarjeta.desde_api({"id": "1", "masked_pan": "**** 1", "number": "4000", "pan": "4000", "cvv": "123"})
    assert not any(hasattr(t, campo) for campo in ("number", "pan", "cvv", "numero"))
    assert t.numero_enmascarado == "**** 1"


@pytest.mark.parametrize("tipo,estado,revocable,desbloqueable", [
    ("VIRTUAL", "ACTIVE", True, False),
    ("VIRTUAL", "REVOKED", False, False),
    ("MAIN", "ACTIVE", False, False),
    ("MAIN", "BLOCKED", False, True),
    ("primary", "frozen", False, True),
])
def test_reglas_de_tarjeta(tipo, estado, revocable, desbloqueable):
    t = Tarjeta.desde_api({"id": "1", "type": tipo, "status": estado})
    assert (t.revocable, t.desbloqueable) == (revocable, desbloqueable)


def test_texto_del_tipo_de_tarjeta():
    assert Tarjeta.desde_api({"type": "MAIN"}).tipo_texto == "Principal"
    assert Tarjeta.desde_api({"type": "VIRTUAL", "is_single_use": True}).tipo_texto == "Virtual · un uso"
    assert Tarjeta.desde_api({}).tipo_texto == "No disponible"


def test_alerta_pendiente_y_grave():
    a = Alerta.desde_api({"severity": "critical"})
    assert a.pendiente and a.grave
    assert not Alerta.desde_api({"resolved_at": "2026-11-30", "severity": "LOW"}).pendiente


# --- Perfiles ------------------------------------------------------------------
def test_usuario_de_gestion_tiene_tambien_lectura():
    u = Usuario.desde_claims({"sub": "s", "preferred_username": "psaez",
                              "roles": ["gestion", "cards:write", "alerts:write"]}, "financiera")
    assert u.perfil is Perfil.GESTION
    assert u.puede(Permiso.LEER_TARJETAS) and u.puede(Permiso.LEER_ALERTAS)
    assert not u.puede(Permiso.LEER_MOVIMIENTOS)


def test_roles_desde_resource_access_y_roles_desconocidos():
    claims = {"sub": "s", "resource_access": {"financiera": {"roles": ["consulta", "cards:read", "admin"]}}}
    u = Usuario.desde_claims(claims, "financiera")
    assert u.perfil is Perfil.CONSULTA
    assert u.permisos == {Permiso.LEER_TARJETAS}


def test_usuario_sin_perfil():
    assert Usuario.desde_claims({"sub": "s", "roles": ["usuario"]}, "financiera").perfil is None


def test_usuario_se_guarda_y_recupera_de_la_sesion():
    u = Usuario.desde_claims({"sub": "s", "preferred_username": "aperez", "name": "Alvise",
                              "roles": ["consulta", "cards:read", "alerts:read"]}, "financiera")
    copia = Usuario.desde_sesion(u.a_sesion())
    assert (copia.sub, copia.perfil, copia.permisos, copia.nombre_visible) == (u.sub, u.perfil, u.permisos, "Alvise")


# --- Errores de MKD ------------------------------------------------------------
@pytest.mark.parametrize("codigo,clase", [
    (0, MKDSinConexion), (503, MKDSinConexion), (401, MKDSinPermiso), (403, MKDSinPermiso),
    (404, MKDNoEncontrado), (409, MKDDatosRechazados), (422, MKDDatosRechazados),
    (429, MKDDemasiadasPeticiones), (418, ErrorMKD),
])
def test_cada_codigo_tiene_su_error(codigo, clase):
    error = ErrorMKD.desde_estado(codigo)
    assert type(error) is clase and error.status == codigo and error.mensaje.endswith(".")


# --- Operaciones ---------------------------------------------------------------
def test_crear_tarjeta_normaliza_el_limite():
    op = CrearTarjeta.desde_formulario({"usage_type": "PERMANENT", "limit": "12.346",
                                        "expires_in_days": "10", "allowed_mcc": "5411"})
    assert op.datos == {"usage_type": "PERMANENT", "limit": "12.35", "days": 10, "mcc": "5411"}


@pytest.mark.parametrize("cambio", [
    {"usage_type": "OTRO"}, {"limit": "0"}, {"limit": "5000.01"}, {"limit": "abc"},
    {"expires_in_days": "0"}, {"expires_in_days": "1096"}, {"allowed_mcc": "54a1"},
])
def test_crear_tarjeta_rechaza_datos_no_validos(cambio):
    formulario = {"usage_type": "SINGLE_USE", "limit": "10", "expires_in_days": "30", "allowed_mcc": ""}
    formulario.update(cambio)
    with pytest.raises(DatosNoValidos):
        CrearTarjeta.desde_formulario(formulario)


def test_operaciones_se_recuperan_de_la_sesion():
    for op in (RevocarTarjeta.para("c1"), SolicitarDesbloqueo.para("c1"), ConfirmarAlerta.para("a1")):
        copia = Operacion.desde_sesion(op.a_sesion())
        assert type(copia) is type(op) and copia.datos == op.datos
    assert Operacion.desde_sesion({"op": "borrar_todo"}) is None
    assert Operacion.desde_sesion("texto") is None
