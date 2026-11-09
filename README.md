# DEE-AED · Reto 3

Seguridad de aplicaciones e identidad digital centralizada.

## Estructura
- `calidad/` – Aplicación de Gestión de Calidad (WordPress)
- `financiera/` – Aplicación de Gestión Financiera (integración con MKD Fintech)
- `infra/` – Docker Compose y configuración de Keycloak, OpenLDAP y Nginx
- `docs/` – Documentación, decisiones y evidencias

## Puesta en marcha
1. Copiar `.env.example` como `.env` y poner los valores reales.
2. `docker compose up -d`

> Nunca subir el archivo `.env` al repositorio.