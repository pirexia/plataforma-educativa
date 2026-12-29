#!/usr/bin/env bash
# Ejecuta los e2e de alumnado (REQ-ALUM, 1.15-a CA-ALUM-009/012/018a, 1.15-b CA-ALUM-020 a -042 y 1.15-d CA-ALUM-071/072) contra la API real:
# `alum-worker-two-tenants-http-real.spec.ts` (issue #855: importación en un centro y exportación en otro con el mismo `worker`),
# `alum-timetable-boletines-http-real.spec.ts` (REQ-CALIF-002, 1.17-a, CA-CALIF-064: emisión y descarga de boletines, con `worker`, el servicio `pdf` y Garage),
# `alum-timetable-boletines-validacion-http-real.spec.ts` (REQ-CALIF-002, 1.17-b1: validación del tutor, freno a publicar y vista familiar),
# `alum-timetable-competencias-http-real.spec.ts` (REQ-CALIF-001, 1.16-c1: catálogo e importación de una plantilla de prueba), `alum-timetable-calificaciones-cierre-http-real.spec.ts` (REQ-CALIF-001/003, 1.16-b: elementos, cierre, publicación e historial) y `alum-timetable-calificaciones-http-real.spec.ts` (REQ-CALIF-001, 1.16-a, ambos con `calif` contratado), `alum-students-real.spec.ts`, `alum-enrollments-real.spec.ts` y `alum-photo-real.spec.ts` (foto contra Garage; HTTP real con cookie de sesión y CSRF, sin navegador) y, en navegador real,
# `alum-calificaciones-pantalla-real.spec.ts` (REQ-CALIF-001, 1.16-d1: configuración y evaluaciones de grupo en pantalla; antes de `alum-group-change-real`, que cierra el curso activo),
# `alum-boletines-pantalla-real.spec.ts` (REQ-CALIF-002, 1.17-b1: ajustes, emisión, validación y publicación de boletines en pantalla; antes de `alum-group-change-real`),
# `alum-competencias-pantalla-real.spec.ts` (REQ-CALIF-001, 1.16-e1: catálogo de competencias en pantalla; antes de `alum-group-change-real`),
# `alum-attendance-reports-real.spec.ts` (CA-ACAD-190: informes, ficha, alertas y ajustes de asistencia, 1.13-b T3), `alum-authorization-real.spec.ts` (E2E-CI-d1: autorización en pantalla de docente, secretaría y dirección), `alum-screens-real.spec.ts`, `alum-group-change-real.spec.ts`, `alum-image-consent-real.spec.ts` y `alum-student-detail-real.spec.ts`, `alum-family-unit-real.spec.ts`, `alum-enrollment-detail-real.spec.ts` y `alum-terms-wall-real.spec.ts` (E2E-CI-d2: consentimiento de imagen, ficha del alumno, alta de unidad familiar, matrículas y muro de condiciones), `core-authorization-real.spec.ts` (E2E-CI-d1: roles, usuarios e invitaciones) y `data-table-real.spec.ts` (tabla TanStack 9, RNF-MANT-007, PR #727; 1.15-d T3; Playwright arranca la SPA con VITE_API_URL del centro `demo`
# y se niega si ya hay otra en :5173 con otra URL, como `e2e-real-prl.sh`; necesita `demo.plataforma.test` en /etc/hosts). Prepara DOS centros sintéticos con `alum` y `fam_unit`
# contratados y un tutor con el rol `tutor_legal` (apps/api/tests/Support/e2e-real-tenant.php setup <slug> alum), lanza Playwright
# con sus credenciales y los retira al terminar, también si falla (mismo método y garantías que `e2e-real-api.sh`: solo
# contenedores de desarrollo, solo centros con la marca del script, solo datos sintéticos). Usa Garage como almacén S3 (ADR-076, lib/e2e-garage.sh): las exportaciones CSV se sirven por URL firmada.
#
# Requisitos: pila de desarrollo levantada (`plataforma-api` en :8000, `plataforma-postgres` y `worker`), migraciones y
# `platform:sync-registry` aplicados. No necesita entradas de `hosts`: cada centro se alcanza por 127.0.0.1:8000 con la cabecera `Host`.
#
# Uso: npm run test:e2e:real:alum -- [argumentos de playwright]
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

API_CONTAINER="${API_CONTAINER:-plataforma-api}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"
SLUG_A="${E2E_TENANT_SLUG_A:-demo}"
SLUG_B="${E2E_TENANT_SLUG_B:-demo2}"

for slug in "$SLUG_A" "$SLUG_B"; do
  if [[ ! "$slug" =~ ^[a-z0-9][a-z0-9-]{0,39}$ ]]; then
    echo "Slug no válido ($slug): minúsculas, dígitos y guiones, hasta 40." >&2
    exit 2
  fi
done

# shellcheck source=lib/e2e-tiempo.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-tiempo.sh"
# shellcheck source=lib/e2e-ci.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-ci.sh"
# shellcheck source=lib/e2e-informe.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-informe.sh"

# shellcheck source=e2e-vite-api-url.sh
source "$(dirname "${BASH_SOURCE[0]}")/e2e-vite-api-url.sh"
prepare_vite_api_url "$SLUG_A" || exit 2

# Almacén S3 de desarrollo (Garage, ADR-076): levantado, inicializado y con api/worker configurados contra él.
# shellcheck source=lib/e2e-garage.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-garage.sh"
ensure_garage || exit 2
# Servicio de PDF (red interna `plataforma-pdf`), que el `worker` usa para los boletines (lib/e2e-pdf.sh).
# shellcheck source=lib/e2e-pdf.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-pdf.sh"
ensure_pdf || exit 2

support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-tenant.php "$@"; }
field() { python3 -c 'import json,sys; print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

# `purge_tenant_rows` (purga con el superusuario del contenedor de PostgreSQL de desarrollo), con sus salvaguardas (#753).
# Exige E2E_ALLOW_DESTRUCTIVE=1: estos guiones solo operan sobre el centro sintético de desarrollo.
export E2E_ALLOW_DESTRUCTIVE=1
# shellcheck source=lib/e2e-purge.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-purge.sh"

remove_tenant() {
  local out id
  if out="$(support teardown "$1" 2>/dev/null)" && [[ "$(printf '%s' "$out" | field outcome)" == "removed" ]]; then
    id="$(printf '%s' "$out" | field tenant_id)"
    purge_tenant_rows "$id" || echo "AVISO: no se pudieron purgar las filas del tenant $id." >&2
  fi
}

# Plantillas de competencias **de prueba** (1.16-c1): la API solo lee este directorio en `local` y `testing`
# (`JsonCompetencyTemplateSource`); los ficheros salen de `tests/`, que no viaja en la imagen de producción.
TEMPLATES_DIR=storage/app/competency-templates-test
remove_test_templates() { "$CONTAINER_RUNTIME" exec "$API_CONTAINER" sh -c "rm -rf $TEMPLATES_DIR"; }
install_test_templates() {
  "$CONTAINER_RUNTIME" exec "$API_CONTAINER" sh -c "mkdir -p $TEMPLATES_DIR && cp tests/Support/competency-templates/*.json $TEMPLATES_DIR/"
}

cleanup() {
  remove_tenant "$SLUG_A"
  remove_tenant "$SLUG_B"
  remove_test_templates
}

# Tiempo de la retirada final (`E2E_TIEMPO ... fase=teardown`); la previa a `prepare` no se mide.
teardown_final() { e2e_tiempo_medir alum teardown cleanup; }
trap teardown_final EXIT
cleanup
install_test_templates

prepare() {
  local prefix="$1" slug="$2" json
  json="$(support setup "$slug" alum)"
  export "E2E_${prefix}_SLUG=$slug"
  export "E2E_${prefix}_ADMIN_EMAIL=$(printf '%s' "$json" | field admin_email)"
  export "E2E_${prefix}_ADMIN_PASSWORD=$(printf '%s' "$json" | field admin_password)"
  export "E2E_${prefix}_TUTOR_EMAIL=$(printf '%s' "$json" | field tutor_email)"
  export "E2E_${prefix}_TUTOR_USER=$(printf '%s' "$json" | field tutor_user)"
  export "E2E_${prefix}_TUTOR_GRUPO_EMAIL=$(printf '%s' "$json" | field tutor_grupo_email)"
  export "E2E_${prefix}_TUTOR_GRUPO_USER=$(printf '%s' "$json" | field tutor_grupo_user)"
  export "E2E_${prefix}_DOCENTE_TUTOR_EMAIL=$(printf '%s' "$json" | field docente_tutor_email)"
  export "E2E_${prefix}_DOCENTE_TUTOR_USER=$(printf '%s' "$json" | field docente_tutor_user)"
  export "E2E_${prefix}_STAFF_PASSWORD=$(printf '%s' "$json" | field staff_password)"
  e2e_enmascarar "$(printf '%s' "$json" | field admin_password)" "$(printf '%s' "$json" | field staff_password)"
  export "E2E_${prefix}_SECRETARIA_EMAIL=$(printf '%s' "$json" | field secretaria_email)"
  export "E2E_${prefix}_DIRECCION_EMAIL=$(printf '%s' "$json" | field direccion_email)"
  export "E2E_${prefix}_DOCENTE_EMAIL=$(printf '%s' "$json" | field docente_email)"
  export "E2E_${prefix}_DOCENTE_USER=$(printf '%s' "$json" | field docente_user)"
  export "E2E_${prefix}_DOCENTE2_EMAIL=$(printf '%s' "$json" | field docente2_email)"
  export "E2E_${prefix}_DOCENTE2_USER=$(printf '%s' "$json" | field docente2_user)"
}

inicio=$SECONDS
prepare A "$SLUG_A"
prepare B "$SLUG_B"
e2e_tiempo_emitir alum setup "$inicio"
export E2E_REAL_API=1

# Dos invocaciones: primero los specs HTTP y después los de navegador. Los accesos a la API están limitados (429, 10 por minuto y centro desde
# una IP): los specs de navegador esperan lo que pida el servidor, los HTTP no, y por eso van antes.
# Cada invocación deja su propio informe (claves `alum-http` y `alum-browser`, lib/e2e-informe.sh) y se verifica por separado;
# si falla la primera, la segunda se ejecuta igualmente y el guion termina con código distinto de 0.
status=0
inicio=$SECONDS
e2e_playwright alum-http e2e/alum-students-real.spec.ts e2e/alum-enrollments-real.spec.ts e2e/alum-photo-real.spec.ts e2e/alum-timetable-asistencia-http-real.spec.ts e2e/alum-timetable-asistencia-justificacion-http-real.spec.ts e2e/alum-timetable-aviso-faltas-http-real.spec.ts e2e/alum-timetable-calificaciones-cierre-http-real.spec.ts e2e/alum-timetable-boletines-http-real.spec.ts e2e/alum-timetable-boletines-validacion-http-real.spec.ts e2e/alum-timetable-calificaciones-http-real.spec.ts e2e/alum-timetable-competencias-http-real.spec.ts e2e/alum-timetable-direccion-http-real.spec.ts e2e/alum-tutor-http-real.spec.ts e2e/alum-worker-two-tenants-http-real.spec.ts --workers=1 --pass-with-no-tests "$@" || status=1
e2e_playwright alum-browser e2e/alum-attendance-reports-real.spec.ts e2e/alum-attendance-roll-real.spec.ts e2e/alum-authorization-real.spec.ts e2e/alum-screens-real.spec.ts e2e/alum-boletines-pantalla-real.spec.ts e2e/alum-calificaciones-pantalla-real.spec.ts e2e/alum-competencias-pantalla-real.spec.ts e2e/alum-group-change-real.spec.ts e2e/core-authorization-real.spec.ts e2e/data-table-real.spec.ts e2e/alum-guardian-revocation-real.spec.ts e2e/alum-image-consent-real.spec.ts e2e/alum-student-detail-real.spec.ts e2e/alum-family-unit-real.spec.ts e2e/alum-enrollment-detail-real.spec.ts e2e/alum-terms-wall-real.spec.ts e2e/alum-direccion-modules-real.spec.ts --workers=1 --pass-with-no-tests "$@" || status=1
e2e_tiempo_emitir alum playwright "$inicio"
exit "$status"
