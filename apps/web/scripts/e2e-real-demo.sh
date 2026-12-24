#!/usr/bin/env bash
# E2E del generador de datos sintéticos (REQ-SEED, 1.15b-a, -b y -c: CA-SEED-004, -013, -015, -016, -017, -031, -049, -050, -052) contra la API real:
# `demo-seed-http-real.spec.ts` (HTTP real con cookie de sesión y CSRF, sin navegador). Comprueba antes dos rechazos por consola
# (centro sin marca de sintético y `--env=local` con `APP_ENV=production`), ejecuta `demo:seed --sync` (volumen `reduced`, los tres
# centros) y los retira al terminar, también si falla (purga de `lib/e2e-purge.sh`, solo centros con las tres marcas de RN-SEED-40).
# AVISO: la retirada incluye los centros `demo-*` generados a mano con `demo:seed` antes de lanzarlo.
# La contraseña de las cuentas es aleatoria por ejecución, viaja en `DEMO_SEED_PASSWORD` y no se imprime.
#
# Requisitos: pila de desarrollo levantada (`plataforma-api` en :8000 y `plataforma-postgres`), migraciones aplicadas y ningún centro
# sin marca de sintético. No necesita entradas de `hosts`: cada centro se alcanza por 127.0.0.1:8000 con la cabecera `Host`.
#
# Uso: npm run test:e2e:real:demo -- [argumentos de playwright]
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

API_CONTAINER="${API_CONTAINER:-plataforma-api}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"

# shellcheck source=lib/e2e-tiempo.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-tiempo.sh"
# shellcheck source=lib/e2e-ci.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-ci.sh"
# shellcheck source=lib/e2e-informe.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-informe.sh"
export E2E_ALLOW_DESTRUCTIVE=1
# shellcheck source=lib/e2e-purge.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-purge.sh"

support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-demo.php "$@"; }
artisan_seed() { "$CONTAINER_RUNTIME" exec -e DEMO_SEED_PASSWORD "$@"; }

# Primero la purga y después la fila de `tenants`: un fallo deja el centro a la vista y el guion sale con error.
cleanup() {
  local ids id fallo=0
  support real-off
  ids="$(support teardown)"
  for id in $ids; do
    if ! { purge_tenant_rows "$id" && support drop "$id"; }; then
      echo "ERROR: no se pudo retirar el tenant $id." >&2
      fallo=1
    fi
  done
  return "$fallo"
}

echo "AVISO: este guion borra TODOS los centros demo-* generados con demo:seed, también los generados a mano." >&2

teardown_final() { e2e_tiempo_medir demo teardown cleanup; }
trap teardown_final EXIT
cleanup

DEMO_SEED_PASSWORD="Demo-$(python3 -c 'import secrets; print(secrets.token_hex(16))')-aA1"
export DEMO_SEED_PASSWORD
e2e_enmascarar "$DEMO_SEED_PASSWORD"

inicio=$SECONDS

# CA-SEED-004: con un centro sin marca, el generador se niega (salida 2) y no crea nada.
support real-on
guard_exit=0
artisan_seed "$API_CONTAINER" php artisan demo:seed --sync >/dev/null 2>&1 || guard_exit=$?
export E2E_DEMO_GUARD_EXIT="$guard_exit"
E2E_DEMO_GUARD_CREATED="$(support count)"
export E2E_DEMO_GUARD_CREATED
cleanup

# RN-SEED-01/-02: `--env=local` no salta la guarda de un despliegue con APP_ENV=production.
env_exit=0
artisan_seed -e APP_ENV=production "$API_CONTAINER" php artisan demo:seed --sync --env=local >/dev/null 2>&1 || env_exit=$?
export E2E_DEMO_ENV_EXIT="$env_exit"
E2E_DEMO_ENV_CREATED="$(support count)"
export E2E_DEMO_ENV_CREATED
cleanup

artisan_seed "$API_CONTAINER" php artisan demo:seed --seed=4242 --sync
# Guion de medición (funcional.md §10): una repetición basta para comprobar que mide; sale con error si un endpoint no responde 200.
artisan_seed "$API_CONTAINER" php artisan demo:measure --runs=1 >/dev/null
e2e_tiempo_emitir demo setup "$inicio"
export E2E_REAL_API=1

# El código de salida de Playwright es el del guion; el informe lleva la clave `demo-http`.
e2e_tiempo_medir demo playwright e2e_playwright demo-http e2e/demo-seed-http-real.spec.ts --workers=1 "$@"
