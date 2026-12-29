#!/usr/bin/env bash
# E2E del servicio `scheduler` (issue #1052, #453, ADR-037): espera a que el contenedor del planificador ejecute de verdad
# `auth:close-expired-lockouts` (cada 5 minutos, la tarea más frecuente de routes/console.php) y que termine sin error.
# Requiere el servicio ya levantado (`compose up -d scheduler`). Los tests Pest solo comprueban que está declarado.
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

contenedor="${SCHEDULER_CONTAINER:-plataforma-scheduler}"
# 5 minutos entre ejecuciones más un margen de un minuto.
limite="${E2E_PLANIFICADOR_SEGUNDOS:-360}"
fin=$((SECONDS + limite))

while :; do
  # Línea de `schedule:work`: «AAAA-MM-DD HH:MM:SS Running ['artisan' auth:close-expired-lockouts] ... 1s DONE».
  linea="$("$CONTAINER_RUNTIME" logs "$contenedor" 2>&1 | grep -m1 -E "Running .*auth:close-expired-lockouts.*(DONE|FAIL)" || true)"
  if [[ -n "$linea" ]]; then
    break
  fi
  if ((SECONDS >= fin)); then
    echo "E2E planificador: «${contenedor}» no ejecutó la tarea en ${limite} s." >&2
    "$CONTAINER_RUNTIME" logs --tail 40 "$contenedor" >&2 || true
    exit 1
  fi
  sleep 10
done
echo "$linea"
if [[ "$linea" == *FAIL* ]]; then
  echo "E2E planificador: la tarea terminó con fallo." >&2
  exit 1
fi

# «DONE» no basta: Laravel lo escribe también cuando la orden sale con error. El fallo solo consta en el registro de la
# aplicación («Scheduled command [...] failed with exit code [1]»), así que se mira desde la hora de la ejecución.
desde="$(grep -oE "[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}" <<<"$linea" | head -1)"
if [[ -z "$desde" ]]; then
  echo "E2E planificador: la línea de ejecución no trae fecha y hora." >&2
  exit 1
fi
# Sin fichero no hay errores registrados; un fichero ilegible sí corta aquí.
registro="$("$CONTAINER_RUNTIME" exec "$contenedor" sh -c 'for f in storage/logs/laravel*.log; do [ ! -e "$f" ] || cat "$f" || exit 1; done')"
fallo="$(awk -v desde="[$desde]" 'substr($0, 1, 21) >= desde && /\.ERROR:/ && /auth:close-expired-lockouts/' <<<"$registro" | cut -c1-200)"
if [[ -n "$fallo" ]]; then
  echo "E2E planificador: la tarea terminó con fallo:" >&2
  echo "$fallo" >&2
  exit 1
fi
