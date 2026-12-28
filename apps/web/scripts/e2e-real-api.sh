#!/usr/bin/env bash
# Ejecuta los tests e2e que necesitan la API real (RNF-MANT-007 scroll, CA-PERM-133, CA-CURSO-086, CA-CURSO-147, CA-ACAD-053, CA-ACAD-101, CA-ACAD-135 y CA-FAM-UNIT-142, E2E_REAL_API=1):
# prepara un centro de pruebas sintético en el contenedor de la API, lanza
# Playwright con sus credenciales y lo retira por completo al terminar, también
# si falla.
#
# Requisitos: la pila de desarrollo levantada (`plataforma-api` en :8000,
# `plataforma-web` en :5173 y `plataforma-postgres`) y `demo.plataforma.test`
# apuntando a 127.0.0.1 (/etc/hosts). Usa el centro «demo», el de VITE_API_URL
# en desarrollo; se niega a tocar un «demo» que no haya creado el propio script.
#
# Retirada: el script de la API borra la fila de `tenants` (solo si lleva su
# marca) y devuelve el `tenant_id`; este script purga con el superusuario del
# contenedor de PostgreSQL de DESARROLLO las filas de ese tenant en las tablas
# con `tenant_id`, porque no hay `ON DELETE CASCADE` y el rol de plataforma no
# puede borrar de las tablas de solo anexar. Nunca corre contra producción:
# solo habla con los contenedores de desarrollo, y el script de la API se
# niega fuera de `APP_ENV` local/testing y de las bases plataforma/plataforma_test.
#
# Uso: npm run test:e2e:real -- [argumentos de playwright]
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

# shellcheck source=lib/e2e-tiempo.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-tiempo.sh"
# shellcheck source=lib/e2e-ci.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-ci.sh"
# shellcheck source=lib/e2e-informe.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-informe.sh"

API_CONTAINER="${API_CONTAINER:-plataforma-api}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"
SLUG="${E2E_TENANT_SLUG:-demo}"

if [[ ! "$SLUG" =~ ^[a-z0-9][a-z0-9-]{0,39}$ ]]; then
  echo "E2E_TENANT_SLUG no válido: minúsculas, dígitos y guiones, hasta 40." >&2
  exit 2
fi

# La SPA que arranca Playwright usa el subdominio del centro, no el `localhost` de `apps/web/.env` (issue #530).
# shellcheck source=e2e-vite-api-url.sh
source "$(dirname "${BASH_SOURCE[0]}")/e2e-vite-api-url.sh"
prepare_vite_api_url "$SLUG" || exit 2

# `E2E_ONLY` no vacío: una suite o una lista de suites separadas por comas (E2E-CI-c3: el job `resto` del CI ejecuta ocho de las
# nueve). Cada elemento debe estar en la lista cerrada; un elemento vacío o desconocido se rechaza antes de tocar nada (un typo
# no puede salir en verde sin haber ejecutado la suite).
E2E_SUITES_VALIDAS=(core core-notificaciones acad-structure acad-periods acad-scales acad-timetable curso-rollover fam-unit auth-pantallas)
if [[ -n "${E2E_ONLY:-}" ]]; then
  # Forma estricta: nombres separados por una coma, sin elementos vacíos (`read` descartaría una coma final sin avisar).
  _error=""
  if [[ ! "$E2E_ONLY" =~ ^[a-z-]+(,[a-z-]+)*$ ]]; then
    _error="forma no válida"
  else
    IFS=',' read -r -a _only_items <<<"$E2E_ONLY"
    for _item in "${_only_items[@]}"; do
      _valida=0
      for _s in "${E2E_SUITES_VALIDAS[@]}"; do
        [[ "$_item" == "$_s" ]] && _valida=1
      done
      ((_valida == 1)) || _error="elemento «${_item}» desconocido"
    done
  fi
  if [[ -n "$_error" ]]; then
    echo "E2E_ONLY no válido: «${E2E_ONLY}» (${_error}). Valores, solos o separados por comas: core, core-notificaciones, acad-structure, acad-periods, acad-scales, acad-timetable, curso-rollover, fam-unit, auth-pantallas." >&2
    exit 2
  fi
fi

# Almacén S3 de desarrollo (Garage, ADR-076): levantado, inicializado y con api/worker configurados contra él. Va DESPUÉS de
# validar `E2E_ONLY`: un valor inválido debe salir con código 2 antes de tocar ningún contenedor (lo comprueba
# `e2e-real-api.spec.ts`).
# shellcheck source=lib/e2e-garage.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-garage.sh"
ensure_garage || exit 2

# La purga (lib/e2e-purge.sh) exige E2E_ALLOW_DESTRUCTIVE=1 en el entorno: estos scripts solo operan sobre el centro sintético de desarrollo.
export E2E_ALLOW_DESTRUCTIVE=1
support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-tenant.php "$@"; }

# Lee un campo de una línea JSON recibida por stdin (no por argumentos, que
# serían visibles en `ps`).
field() { python3 -c 'import json,sys; print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

# `purge_tenant_rows` (purga con el superusuario del contenedor de PostgreSQL de desarrollo) vive en un fichero compartido con
# `landing-shots.sh`.
# shellcheck source=lib/e2e-purge.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-purge.sh"

cleanup() {
  local out id
  if out="$(support teardown "$SLUG" 2>/dev/null)" && [[ "$(printf '%s' "$out" | field outcome)" == "removed" ]]; then
    id="$(printf '%s' "$out" | field tenant_id)"
    purge_tenant_rows "$id" || echo "AVISO: no se pudieron purgar las filas del tenant $id." >&2
  fi
}

# El `trap` va antes de `setup`: si `setup` falla a mitad, tras crear el centro,
# también se limpia.
# Tiempo de la retirada final (`E2E_TIEMPO ... fase=teardown`); la de cada `prepare_tenant` cuenta como parte de su `setup`.
teardown_final() { e2e_tiempo_medir "${E2E_ONLY:-todas}" teardown cleanup; }
trap teardown_final EXIT

# Prepara un centro limpio y exporta sus credenciales. Cada suite recibe el
# suyo: los tests de curso y de estructura académica crean cursos académicos
# con el mismo código y se estorbarían en un centro compartido.
# `E2E_ONLY=<suite>[,<suite>...]` ejecuta solo esas suites (`core`, `core-notificaciones`, `acad-structure`, `acad-periods`, `acad-scales`,
# `acad-timetable`, `curso-rollover`, `fam-unit`); sin ella, todas, como siempre.
only() { [[ -z "${E2E_ONLY:-}" || ",${E2E_ONLY}," == *",$1,"* ]]; }

prepare_tenant() {
  local mode="${1:-}"

  # Un «demo» anterior de este script (ejecución interrumpida o suite previa) se
  # retira; si no lo creó el script, teardown se niega y la ejecución aborta en setup.
  cleanup

  # `prepare_tenant` se llama dentro de un `if` (ver `suite`), donde `set -e` no actúa: cada paso que pueda fallar devuelve su
  # código a mano para que un `setup` roto no siga con credenciales de otra suite.
  local json
  json="$(support setup "$SLUG" $mode)" || return 1

  export E2E_REAL_API=1
  E2E_ADMIN_EMAIL="$(printf '%s' "$json" | field admin_email)" || return 1
  E2E_ADMIN_PASSWORD="$(printf '%s' "$json" | field admin_password)" || return 1
  E2E_TARGET_EMAIL="$(printf '%s' "$json" | field target_email)" || return 1
  export E2E_ADMIN_EMAIL E2E_ADMIN_PASSWORD E2E_TARGET_EMAIL
  e2e_enmascarar "$E2E_ADMIN_PASSWORD"

  # Modo `core` (sin modo): usuario obligado a MFA, sin exención y con la gracia vencida (CA-E2ECI-33).
  if [[ -z "$mode" ]]; then
    E2E_MFA_EMAIL="$(printf '%s' "$json" | field mfa_email)" || return 1
    E2E_MFA_PASSWORD="$(printf '%s' "$json" | field mfa_password)" || return 1
    export E2E_MFA_EMAIL E2E_MFA_PASSWORD
    e2e_enmascarar "$E2E_MFA_PASSWORD"
  fi

  # Con `door` (`fam_unit`, `alum` y `prl` contratados, secretaría y conserjería, alumnado ficticio; sin curso académico).
  if [[ "$mode" == "door" ]]; then
    E2E_SECRETARIA_EMAIL="$(printf '%s' "$json" | field secretaria_email)" || return 1
    E2E_STAFF_PASSWORD="$(printf '%s' "$json" | field staff_password)" || return 1
    E2E_STUDENT_1="$(printf '%s' "$json" | field student_1)" || return 1
    export E2E_SECRETARIA_EMAIL E2E_STAFF_PASSWORD E2E_STUDENT_1
    e2e_enmascarar "$E2E_STAFF_PASSWORD"
  fi
}

# Una suite no oculta a las demás (docs/proceso/e2e-real-ci.md §12.1.2 paso 7, #737): si su `setup` o su Playwright fallan, se
# anota el fallo, se sigue con las siguientes y el guion termina con código distinto de 0 al final. Con `E2E_ONLY` solo se ejecutan
# las suites nombradas y los fallos se acumulan igual.
# `suite <nombre> <modo de setup o -> <argumentos de playwright test...>`; el informe lleva el nombre de la suite (`e2e_playwright`).
status=0
fallidas=()
suite() {
  local nombre="$1" modo="$2" inicio
  shift 2
  only "$nombre" || return 0
  if [[ "$modo" == "-" ]]; then modo=""; fi
  inicio=$SECONDS
  if ! prepare_tenant $modo; then
    echo "E2E real: el setup de la suite «${nombre}» falló." >&2
    e2e_tiempo_emitir "$nombre" setup "$inicio"
    status=1
    fallidas+=("$nombre")
    return 0
  fi
  e2e_tiempo_emitir "$nombre" setup "$inicio"
  if ! e2e_tiempo_medir "$nombre" playwright e2e_playwright "$nombre" "$@"; then
    status=1
    fallidas+=("$nombre")
  fi
  return 0
}

suite core - e2e/core-roles.spec.ts e2e/core-lists-real.spec.ts e2e/core-public-locale-real.spec.ts e2e/curso-academic-years.spec.ts e2e/core-scroll-real.spec.ts e2e/core-auth-real.spec.ts e2e/core-staff-async-real.spec.ts e2e/core-staff-writes-real.spec.ts e2e/core-shell-transversal-real.spec.ts e2e/z-core-fixes-real.spec.ts -g "CA-PERM-133|CA-CURSO-086|RNF-MANT-007|CA-E2ECI-32|CA-E2ECI-33|CA-E2ECI-34|CA-E2ECI-35|CA-E2ECI-36|CA-E2ECI-63|CA-E2ECI-37|CA-E2ECI-38|CA-E2ECI-39|CA-E2ECI-40|CA-E2ECI-41|CA-E2ECI-42|CA-UI-014|CA-AUTH-063|CA-E2ECI-62" --workers=1 "$@"
# CA-E2ECI-62 (z-core-fixes-real, #927): filtro de auditoría por módulo (#490), descarga solo por https (#619), 401 de carga (#334) y 429 de
# exportaciones (#296) y `/mfa-exemptions` (#117). Corre el último (nombre): agota límites por hora del administrador. Un acceso.
# REQ-CORE/REQ-CURSO (E2E-CI-d5 tramo 2), CA-E2ECI-42 (core-lists-real): listados de usuarios y de cursos con estado en la URL; crea tres
# cursos cerrados y un usuario pendiente, y ordena antes de `curso-academic-years` (no deja ningún curso activo ni en planificación).
# REQ-AUTH/REQ-CORE, CA-UI-014 y CA-AUTH-063 (core-public-locale-real, #674 y #676): idioma de `/entrar` sin sesión; y CA-E2ECI-62 (#817), la cookie CSRF lenta: un solo intento de acceso, con credencial errónea.
# REQ-AUTH (E2E-CI-d3 tramos 1-3), CA-E2ECI-32..36 (suite `core`): credencial errónea, exenciones y TOTP de MFA, enlaces de correo
# (invitación, recuperación, desbloqueo; mailer `log`, tests CA-E2ECI-35) y pantalla de SSO (CA-E2ECI-36).
# REQ-AUTH/REQ-CORE (E2E-CI-d4 tramo 1), CA-E2ECI-37 (core-staff-writes-real): sesiones propias, perfil, cambio de contraseña, edición de
# un usuario y ajustes del centro; un usuario desechable (alta con invitación, mailer `log`) y el valor fiscal original restaurado.
# REQ-CORE (E2E-CI-d4 tramo 2), CA-E2ECI-37 y -38 (core-staff-async-real): importación de usuarios por fichero (cola `core-imports`),
# auditoría filtrada y exportada (cola `core-exports`, CSV en Garage) y logotipo del centro (Garage), que se restaura. Corre entre
# `core-scroll-real` y `core-staff-writes-real` por su nombre: un solo acceso (presupuesto de `curso-academic-years`).
# REQ-CORE-007 (1.19a-1), E2E-19a1-1 a -4 (core-notifications-real, `REQ-COM` funcional.md §12.7): motor de avisos por HTTP
# real, con el `worker` real (mailer `log`) y el emisor de prueba `tests/Support/e2e-real-notify.php`. Centro propio: activa el
# alemán y crea un usuario.
# REQ-CORE-007 (1.19a-2), E2E-19a2-1 a -5 (core-notifications-ui-real): campana, preferencias, ajustes del centro y traza por la
# interfaz, con el mismo centro, `worker` y emisor. Corre detrás (nombre) y crea su propio usuario.
suite core-notificaciones - e2e/core-notifications-real.spec.ts e2e/core-notifications-ui-real.spec.ts --workers=1 "$@"
# REQ-ACAD (1.11-b), CA-ACAD-053: centro propio, con `acad` contratado por el setup.
suite acad-structure - e2e/acad-facilities-real.spec.ts e2e/acad-selector-real.spec.ts e2e/acad-structure.spec.ts -g "CA-ACAD-053|CA-E2ECI-37|CA-E2ECI-42c" --workers=1 "$@"
# REQ-ACAD (1.11d-a), CA-ACAD-101: períodos lectivos de la ficha de etapa. El test crea su propio curso y su etapa
# y necesita `acad` contratado, que el setup ya deja hecho.
suite acad-periods - e2e/acad-periods.spec.ts -g "CA-ACAD-101" --workers=1 "$@"
# REQ-ACAD (1.11d-b), CA-ACAD-101 (parte de escalas): escala cualitativa reordenada, mixta 0-10 y 320 px. Crea su propio
# curso, igual que el de períodos.
suite acad-scales - e2e/acad-scales.spec.ts -g "CA-ACAD-101" --workers=1 "$@"
# REQ-ACAD (E2E-CI-d4 tramo 3), CA-E2ECI-37 (acad-facilities-real, en la suite `acad-structure`): alta, código duplicado, edición y baja de
# espacios por pantalla; corre antes de `acad-structure.spec.ts` por su nombre y no toca la estructura.
# REQ-CURSO (E2E-CI-d4 tramo 3), CA-E2ECI-37 (curso-edit-reopen-real, en la suite `curso-rollover`): edición de un curso en planificación y
# reapertura de uno cerrado. Corre ANTES de `curso-rollover.spec.ts` (nombre) con un curso propio de 2024-2025 que deja cerrado.
# REQ-ACAD (1.12-b), CA-ACAD-135: aula, marco ordinario con franjas, asignaciones docentes, sesiones, conflicto de
# profesor y vista del profesor. Crea su propio curso, etapa, grupo y asignaturas; usa los dos profesores sintéticos
# (Daniel y Marta Docente) que deja el setup.
# REQ-CORE (E2E-CI-e tramo 1), CA-E2ECI-51/-55: capturas visuales de RN-UI-07 (7 pantallas x claro/oscuro) en
# e2e/acad-visual-capturas-real.spec.ts, que corre DESPUÉS de acad-timetable.spec.ts (nombre) y lee sus datos sin crear nada.
suite acad-timetable - e2e/acad-timetable.spec.ts e2e/acad-visual-capturas-real.spec.ts -g "CA-ACAD-135|CA-E2ECI-51" --workers=1 "$@"
# REQ-CURSO (1.12b), CA-CURSO-147: apertura del curso siguiente. Crea sus propios cursos y su etapa, y ejecuta la cola `long`
# dentro del contenedor de la API (`queue:work database_long --queue=long --stop-when-empty`); `acad` lo contrata el setup.
suite curso-rollover - e2e/curso-edit-reopen-real.spec.ts e2e/curso-rollover.spec.ts -g "CA-CURSO-147|CA-E2ECI-37" --workers=1 "$@"
# REQ-FAM-UNIT (1.14b-c1 T3), CA-FAM-UNIT-142: sección «Personas autorizadas» en navegador real contra la API real
# (persona → autorización → fotografía → lista vigente → retirada). Centro propio con `fam_unit`, `alum` y `prl` (modo `door`).
# El almacén S3 es Garage (ADR-076): `ensure_garage` lo levanta, ejecuta infra/garage/init.sh y recrea api/worker si hace falta.
# Su endpoint de firma es 127.0.0.1:3900, alcanzable desde el navegador y desde el host.
# CA-E2ECI-62 (fam-unit-z-rate-limit-real, #927): 429 del freno del módulo (#470); corre el último (nombre) y deja frenado al administrador.
suite fam-unit door e2e/curso-secretaria-real.spec.ts e2e/fam-unit-pickup-real.spec.ts e2e/fam-unit-shell-real.spec.ts e2e/fam-unit-z-rate-limit-real.spec.ts -g "CA-FAM-UNIT-142|CA-E2ECI-39|CA-E2ECI-40|CA-E2ECI-41|CA-E2ECI-42b|CA-E2ECI-62" --workers=1 "$@"
# REQ-AUTH (#69), CA-AUTH-060 a -062: las seis pantallas de acceso. Centro propio: cambia la marca y gasta dos accesos.
suite auth-pantallas - e2e/auth-screens-real.spec.ts --workers=1 "$@"

if ((${#fallidas[@]} > 0)); then
  echo "E2E real: suites con fallo: ${fallidas[*]}." >&2
fi
exit "$status"
