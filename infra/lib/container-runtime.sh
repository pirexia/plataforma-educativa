#!/usr/bin/env bash
# Runtime de contenedores de los guiones (ADR-080 §5.3, paso 0.10e-b). Se carga con `source`; no se ejecuta.
#
# `resolve_container_runtime` fija y exporta CONTAINER_RUNTIME:
#   CONTAINER_RUNTIME, por defecto podman (el antiguo alias CONTAINER_CLI se retiró, #755: ya no se lee).
#   Lista cerrada: solo `podman` o `docker`; cualquier otro valor devuelve 2 con un mensaje en stderr, para no ejecutar lo
#   que venga en una variable de entorno.
# Uso:  source infra/lib/container-runtime.sh; resolve_container_runtime || exit 2;  "$CONTAINER_RUNTIME" exec ...
# Regla hacia delante (ADR-080 §5.3, punto 5): ningún guion nuevo escribe `podman` a mano. Podman es el único runtime verificado en
# desarrollo. `docker` lo ejecuta el CI para el camino del E2E real desde E2E-CI-b (ADR-091 §4.3) y queda VERIFICADO solo en ese
# camino (suite `core`): el agregador «E2E real (API)» quedó verde en `develop` el 2026-11-18 (commit 4071f75, run 44297600055).
# Fuera de él (`:prl`, `:alum`, `curso-rollover`: E2E-CI-c; y el uso local) sigue de mejor esfuerzo y sin verificar.
resolve_container_runtime() {
  local value="${CONTAINER_RUNTIME:-podman}"
  case "$value" in
    podman|docker) ;;
    *)
      echo "CONTAINER_RUNTIME no válido: «${value}». Valores admitidos: podman, docker (por defecto podman)." >&2
      return 2
      ;;
  esac
  CONTAINER_RUNTIME="$value"
  export CONTAINER_RUNTIME
}
