# App Financiera · DEE-AED

App web en Flask para consultar y gestionar la información del grupo en MKD Fintech.

- **Login:** OpenID Connect contra Keycloak (realm `ldap`, cliente `financiera`) con PKCE. La app nunca ve contraseñas.
- **Perfiles** (roles compuestos del cliente `financiera`, asignados a grupos de LDAP en Keycloak):
  - `consulta` = `cards:read`, `transactions:read`, `alerts:read` (grupo `fin-consulta`)
  - `gestion` = `consulta` + `cards:write`, `alerts:write` (grupo `Financiera`)

  La app comprueba en el servidor el permiso de cada ruta y deniega por defecto a quien no tenga perfil.
- **Operaciones de gestión** (crear y revocar tarjeta virtual, solicitar desbloqueo de la tarjeta principal,
  confirmar alertas): se identifican y se confirman, y exigen volver a introducir la contraseña en Keycloak
  (`prompt=login`) en los últimos 5 minutos. Cada operación queda registrada con su resultado.
- **Datos:** se piden a MKD desde el servidor; las credenciales nunca llegan al navegador.
  Los números de tarjeta se muestran siempre enmascarados.
- **Sesión:** caduca tras 15 minutos sin actividad; el cierre de sesión cierra también la sesión SSO.

## Organización del código

| Archivo | Contenido |
|---|---|
| `config.py` | `Config`: configuración leída del `.env` (falla al arrancar si falta algo obligatorio) |
| `modelos.py` | `Tarjeta`, `Movimiento`, `Alerta`: convierten la respuesta de MKD en objetos. El número completo y el CVV no existen en `Tarjeta`, así que nunca llegan a las plantillas |
| `perfiles.py` | `Permiso` y `Perfil` (enumeraciones) y `Usuario` (perfil y permisos sacados del token) |
| `mkd.py` | `ClienteMKD` y la jerarquía de errores `ErrorMKD` (sin conexión, sin permiso, no encontrado, datos rechazados, demasiadas peticiones), cada uno con su mensaje |
| `operaciones.py` | Clase abstracta `Operacion` y sus subclases `CrearTarjeta`, `RevocarTarjeta`, `SolicitarDesbloqueo`, `ConfirmarAlerta`. El flujo de confirmación es único; cada subclase solo define lo que la diferencia |
| `app.py` | Rutas web, decoradores de acceso (`login_requerido`, `permiso_requerido`), `Auditoria` y cabeceras de seguridad |
| `tests/` | Pruebas automáticas con Keycloak y MKD simulados |

## Puesta en marcha (VM2)
```bash
cd /opt/dee-aed/financiera
cp .env.example .env && chmod 600 .env   # rellenar los valores reales
docker compose up -d --build
```
Accesible en `https://10.11.0.80:8082` (a través de nginx).

> El `.env` nunca se sube a Git y el `.dockerignore` impide que entre en la imagen, igual que las pruebas.

## Pruebas y análisis del código
```bash
pip install -r requirements.txt -r requirements-dev.txt
python -m pytest -q tests          # pruebas
python -m pyflakes *.py tests/*.py # errores de código
python -m bandit -q -r . -x ./tests  # análisis de seguridad
```
