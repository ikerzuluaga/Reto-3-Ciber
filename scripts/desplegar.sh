#!/usr/bin/env bash
# Despliegue en la VM2 (villacorrupta-apps): baja los cambios de GitHub y actualiza las apps.
#
#   Uso:  cd /opt/dee-aed && ./scripts/desplegar.sh
#
# - Se para si hay cambios locales sin subir (para no perderlos ni mezclarlos).
# - Solo avanza si el pull es "fast-forward" (no crea merges en el servidor).
# - QualityHub se actualiza solo con el pull (WordPress lee los ficheros del repo).
# - La financiera se reconstruye y se comprueba que responde.
set -euo pipefail

REPO=/opt/dee-aed
cd "$REPO"

echo "== 1. Comprobando que no hay cambios locales"
if [ -n "$(git status --porcelain)" ]; then
  echo "ERROR: hay cambios sin subir en $REPO. Revisa 'git status' antes de desplegar." >&2
  exit 1
fi

echo "== 2. Bajando cambios de GitHub"
ANTES=$(git rev-parse --short HEAD)
git pull --ff-only
AHORA=$(git rev-parse --short HEAD)
if [ "$ANTES" = "$AHORA" ]; then
  echo "No hay cambios nuevos ($AHORA)."
else
  echo "Actualizado de $ANTES a $AHORA:"
  git log --oneline "$ANTES..$AHORA"
fi

echo "== 3. Reconstruyendo la app financiera"
(cd financiera && docker compose up -d --build)

echo "== 4. Comprobando que las apps responden"
comprobar() {  # nombre url
  for _ in $(seq 1 15); do
    codigo=$(curl -s -o /dev/null -w '%{http_code}' "$2" || true)
    case "$codigo" in
      200|301|302|303) echo "OK   $1 responde ($codigo)"; return 0 ;;
    esac
    sleep 2
  done
  echo "FALLO $1 no responde (último código: ${codigo:-ninguno})" >&2
  return 1
}
estado=0
comprobar "Financiera" "http://127.0.0.1:18082/" || estado=1
comprobar "QualityHub" "http://127.0.0.1:18080/" || estado=1

if [ "$estado" -ne 0 ]; then
  echo "Algo no responde. Revisa: (cd financiera && docker compose logs --tail=50)" >&2
  exit 1
fi
echo "== Despliegue terminado ($AHORA)"
