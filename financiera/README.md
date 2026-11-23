# App Financiera · DEE-AED

App web en Flask para consultar y gestionar la información del grupo en MKD Fintech.

- **Login:** OpenID Connect contra Keycloak (realm `ldap`, cliente `financiera`) con PKCE. La app nunca ve contraseñas.
- **Perfiles** (roles compuestos del cliente `financiera`, asignados a grupos en Keycloak):
  - `consulta` = `cards:read`, `transactions:read`, `alerts:read`
  - `gestion` = `consulta` + `cards:write`, `alerts:write`

  La app comprueba en el servidor el permiso de cada ruta y deniega por defecto a quien no tenga perfil.
- **Operaciones de gestión** (crear y revocar tarjeta virtual, solicitar desbloqueo de la tarjeta principal,
  confirmar alertas): se identifican y se confirman, y exigen volver a introducir la contraseña en Keycloak
  (`prompt=login`) en los últimos 5 minutos. Cada operación queda registrada con su resultado.
- **Datos:** se piden a MKD desde el servidor (`mkd.py`); las credenciales nunca llegan al navegador.
  Los números de tarjeta se muestran siempre enmascarados.
- **Sesión:** caduca tras 15 minutos sin actividad; el cierre de sesión cierra también la sesión SSO.

## Puesta en marcha (VM2)
```bash
cd /opt/dee-aed/financiera
cp .env.example .env && chmod 600 .env   # rellenar los valores reales
docker compose up -d --build
```
Accesible en `http://10.11.0.80:8082`.

> El `.env` nunca se sube a Git y el `.dockerignore` impide que entre en la imagen.
