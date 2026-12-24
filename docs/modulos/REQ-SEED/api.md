# REQ-SEED · API

Estado: APROBADO (2026-12-23, `funcional.md §17`); antes PROPUESTO (2026-11-12). **Revisión de vigencia del 2026-12-23** (`funcional.md §16`): sigue sin haber API; los bloques admitidos incluyen `inf`, `asistencia` y `calif`; la purga es ahora `1.15b-d`.

## 1. API HTTP: no hay

`REQ-SEED` **no expone ningún *endpoint***. `REQ-SEED-006` pide un comando de consola y `RN-SEED-05` prohíbe cualquier otra vía. Por tanto no aplican, y se dice expresamente para que `doc-reviewer` no los eche en falta:

- `ADR-038` (envoltura, paginación, filtrado, errores RFC 9457, versionado): sin *endpoints*.
- OpenAPI: `openapi.yaml` no cambia.
- `INV-006` (API primero): no hay funcionalidad de interfaz; no hay nada que exponer antes.
- Exportación de listados (`ADR-054`, `ADR-055`): no hay.
- Eventos de dominio emitidos: ninguno. Webhooks: ninguno.

Un *endpoint* del backoffice para lanzar o ver ejecuciones no está en el documento de requisitos y no se propone.

Lo que sigue documenta la **interfaz de consola**, que es el contrato público del módulo. Se describe; no es código.

## 2. `demo:seed`

Genera centros de demostración o amplía una ejecución con bloques nuevos.

| Parámetro | Obligatorio | Valores | Descripción |
|---|---|---|---|
| `--profiles` | No | Lista de claves de `RN-SEED-26`; por defecto, los tres | Centros a generar (`REQ-SEED-006`: «centros a generar») |
| `--seed` | No | Entero | Semilla. Si se omite, se elige una y **se muestra**, para poder repetir la ejecución |
| `--volume` | No | `reduced` (por defecto), `full` | `RN-SEED-28` |
| `--academic-year` | No | Curso de referencia | Ver la nota de abajo; se guarda con la ejecución (`RN-SEED-22`) |
| `--blocks` | No | Lista de códigos de `funcional.md §6.3`; por defecto, todos los disponibles | Con sus dependencias; un bloque sin su previo se rechaza |
| `--run` | No | `public_id` de una ejecución `completada` | Amplía esa ejecución con los bloques indicados (`funcional.md §3.3`); incompatible con `--profiles`, `--seed`, `--volume` y `--academic-year`, que se toman de ella |
| `--sync` | No | — | Ejecuta los lotes en línea (`OPEN-SEED-15`) |
| `--resume` | No | `public_id` de una ejecución `pendiente`, `en_curso` o `fallida` | *(ajuste de diseño en 1.15b-a T2)* Reejecuta solo los lotes no hechos (`RN-SEED-38`); salida para una ejecución colgada |
| `--abandon` | No | `public_id` de una ejecución `pendiente` o `en_curso` | *(ajuste de diseño en 1.15b-a T2)* La marca `fallida` y libera el cerrojo, sin borrar nada; sus lotes encolados ya no escriben |

`--run`, `--resume` y `--abandon` son excluyentes entre sí y con `--profiles`, `--seed`, `--volume` y `--academic-year`. `--blocks` se combina con `--run`, pero es incompatible con `--resume` y `--abandon`. `--resume` exige la misma `generator_version` que la ejecución; `--abandon`, no. `--resume` y `--run` se rechazan (código `2`) si otro proceso está escribiendo la ejecución.

*(ajuste de diseño en 1.15b-a T2)* `--academic-year` es el año de inicio (`2025`); por defecto, el último curso cuyo primer trimestre ha terminado: el año actual si hoy (Europe/Madrid) es posterior al 22 de diciembre y el anterior en caso contrario (`funcional.md §17`, `OPEN-SEED-21`). *(1.15b-c)* Con los bloques `asistencia` o `puerta`, un curso cuyo primer trimestre no ha terminado se rechaza con código `2` (`seed.error.term_not_finished`, `RN-SEED-46`, `CA-SEED-051`), también al ampliar con `--run`.

**No existe** `--force`, `--env`, `--yes` ni ninguna opción que afecte a las guardas (`RN-SEED-02`, `CA-SEED-003`).

Salida: identificador de la ejecución, semilla, perfiles y número de alumnos por centro, y la contraseña generada si procede (`RN-SEED-30`, solo en `local`/`testing` y solo si no viene de variable).

| Código de salida | Significado |
|---|---|
| `0` | Ejecución creada y encolada (o completada, con `--sync`) |
| `1` | Fallo durante la ejecución síncrona, o el verificador no pasa. También sin `--sync` si falla el bloque `centros`, que se ejecuta en el propio comando |
| `2` | Rechazo previo sin escrituras: guarda, validación de entrada, slug ocupado, ejecución simultánea, contraseña ausente o no conforme |

El código `2` reutiliza la convención del precedente (`e2e-real-tenant.php`: «aborta» = `2`).

Idempotencia: no. Dos ejecuciones con los mismos parámetros sobre la misma base chocan en el slug y la segunda se rechaza. Sobre bases vacías producen la misma huella (`CA-SEED-026`).

## 3. `demo:status`

| Parámetro | Obligatorio | Descripción |
|---|---|---|
| `run` | No | `public_id` de la ejecución; por defecto, la última |
| `--json` | No | Salida estructurada, para guiones de medición y E2E |

Solo lectura. Muestra lo descrito en `funcional.md §3.2`. Pasa las guardas de entorno igual que los demás (en producción no existe).

*(ajuste de diseño en 1.15b-a T2)* Forma de `--json`: `run` (`public_id`, `status`, `seed`, `volume`, `reference_academic_year`, `generator_version`, `environment`, `fingerprint`, `verifier_passed`, `error_summary`, `started_at`, `finished_at`) y `tenants[]` (`slug`, `profile`, `students`, `status`, `blocks[]` con `code`, `status`, `batches_done`, `batches_total`, `row_counts`, `duration_seconds`, `last_error`).

## 3 bis. `demo:measure` (`1.15b-d`)

Mide el centro generado con más alumnos (o `--tenant=<slug>`): las cuatro consultas de `STATE_SQL` con su plan y, si `DEMO_SEED_PASSWORD` está definida, `GET /me`, `/users`, `/image-consents` y `/student-movements` por HTTP (`funcional.md §10`). `--runs` (30) y `--api` (`http://127.0.0.1:8000`). No modifica datos de negocio: hace `ANALYZE` y, con contraseña, el acceso HTTP deja sesión y registro `login` en la auditoría. `--api` solo admite `127.0.0.1` o `localhost`. Sale con `2` si no pasa la guarda o no hay centro, y con `1` si el acceso o un *endpoint* fallan. Resultados en `operacion.md §5.1`.

## 4. `demo:purge` (`1.15b-d`)

Se usa siempre por su guion, desde la máquina de desarrollo: `bash infra/tools/demo-purge.sh <slug> --confirm <slug>`.

| Parámetro | Obligatorio | Descripción |
|---|---|---|
| `tenant` | Sí | Slug del centro a purgar |
| `--confirm` | Sí | Debe repetir exactamente el slug (`RN-SEED-41`) |
| `--finish`, `--report` | No | Segunda fase, la que usa el guion: retira la fila del centro y su caché y anota los recuentos |

Primera fase: guardas, las tres marcas de `RN-SEED-40`, ninguna ejecución en curso, ningún rastro del backoffice sobre el centro (si lo hay no se puede purgar: recrear la base), y borrado de los objetos del centro. El guion borra las filas con el superusuario del contenedor de desarrollo (`lib/e2e-purge.sh`), comprueba que no queda ninguna y llama a `--finish`, que se niega si quedan objetos o filas en las tablas que lee la aplicación. El rastro `seed_*` se conserva (`RN-SEED-47`); la ejecución pasa a `purgada` cuando lo están todos sus centros. Códigos de salida: `2` rechazo previo sin escrituras; `1` cualquier fallo posterior (puede haber objetos ya borrados: se repite la purga).

## 5. Paginación, filtrado y ordenación

No aplica.

## 6. Contrato que consumen otros

- **E2E real y guiones de medición**: `demo:status --json` y la salida de `demo:seed`. Su forma se fija en el tramo `1.15b-a` T2 y, una vez usada por un guion, cambia solo de forma aditiva.
- **Bloques de módulos futuros**: el contrato de bloque de `funcional.md §6.2`.
