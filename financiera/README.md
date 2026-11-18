# App Financiera · DEE-AED

App web en Flask que muestra y gestiona las tarjetas del grupo en MKD Fintech.

- **Login:** OpenID Connect contra Keycloak (realm `ldap`, cliente `financiera`). La app nunca ve contraseñas.
- **Permisos:** roles del cliente `financiera` con el mismo nombre que los scopes de MKD:
  `cards:read`, `cards:write`, `transactions:read`, `alerts:read`, `alerts:write`.
  Llegan en el claim `roles` (mapper *User Client Role*).
- **Datos:** se piden a MKD desde el servidor (`mkd.py`); las credenciales nunca llegan al navegador.

## Puesta en marcha (VM2)
```bash
cd /opt/dee-aed/financiera
cp .env.example .env && chmod 600 .env   # rellenar los valores reales
docker compose up -d --build
```
Accesible en `http://10.11.0.80:8082`.

> El `.env` nunca se sube a Git y el `.dockerignore` impide que entre en la imagen.
