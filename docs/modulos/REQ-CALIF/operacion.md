# REQ-CALIF · Operación

> **Estado**: `1.16-a` (API, sin pantallas) **implementada** (2026-12-22); §9 describe su despliegue. `1.16-b` está implementada (2026-12-23) y su despliegue es §10; `1.16-c1` (catálogo de competencias) está implementada; su despliegue no necesita más que las migraciones y la imagen; `1.16-d1` está implementada (§12); `1.16-d2` está implementada (§13); `1.17-b1` está implementada (§16); `1.17-b2` (aviso) está sin construir (`funcional.md`). Lo relativo al servicio `pdf`, a su red y a su unidad Quadlet es de `ADR-078` (aceptada) y de su propio paso, `P`, ya implementado (`OPEN-CALIF-20`; `REQ-CORE/servicio-pdf.md`): aquí solo consta lo que este módulo añade. `1.17-a` (emisión de boletines, API) está implementada (2026-12-24) y su despliegue es §14.

## 1. Variables de entorno

Ninguna nueva en `1.16`. `calif.competency_templates.path` y `.test_path` (`config/calif.php`, sin variable de entorno) fijan de dónde se leen las plantillas; `test_path` solo se mira en `local` y `testing`, para el E2E. En `1.17-a`, ninguna propia del módulo: la dirección del servicio `pdf` y sus tiempos de espera son configuración de `App\Support\Pdf` (`ADR-078`). Desde `1.17-a`, `apps/api/config/calif.php` añade `report_cards` (`signed_url_ttl_minutes` 5, `stale_run_minutes` 120, `orphan_grace_hours` 24). El otro parámetro es `write_rate_limit` (300 escrituras por centro y usuario en 3.600 s, contando todos los intentos; `api.md §2.1`). Sin secretos. El resto de la tabla siguiente son propuestas que **no** están en `config/calif.php` (en `1.16-a` los topes de elementos y de celdas son constantes de `GradeService`: 100 y 2.000):

| Clave | Propuesta | Uso |
|-------|-----------|-----|
| `calif.grades.max_items` | 100 | Tope de `RN-CALIF-33` |
| `calif.grades.max_cells` | 2.000 | Tope de la rejilla (`api.md §2`) |
| `calif.report_cards.signed_url_ttl_minutes` | 5 (implementado) | Caducidad de la URL firmada de descarga |
| `calif.report_cards.stale_run_minutes` | 120 (implementado) | Emisión sin progreso que se da por huérfana |
| `calif.report_cards.orphan_grace_hours` | 24 (implementado) | Edad mínima de un PDF sin fila para borrarlo |
| `calif.report_cards.download_rate_limit` | 300 en 3.600 s (implementado) | Descargas de boletines por centro y usuario |
| `calif.report_cards.slow_logo_seconds` | 30 (implementado) | En el último intento, si el servicio `pdf` no responde y tarda esto o más en fallar, se reintenta sin logotipo |

La cola (`calif-pdf`), los intentos (5) y las esperas (30, 60, 120, 300 y 300 s) son constantes de `GenerateReportCard`, no configuración.

## 2. Servicios externos de los que depende

| Servicio | Entrega | Si no responde |
|----------|---------|----------------|
| PostgreSQL, Redis | Todas | Como el resto de la aplicación |
| Servicio `pdf` (interno, `ADR-078`) | `1.17-a` | Los trabajos reintentan con espera; la emisión sigue `en_curso`. La API **no** se degrada: pedir una emisión sigue respondiendo `202`. `Wants=` + `After=` desde `worker`, nunca `Requires=` (`ADR-028`) |
| Almacén de objetos S3 (`ADR-076`) | `1.17-a` | La escritura del objeto falla ⇒ el trabajo reintenta; la descarga responde el error del almacén sin URL |
| Motor de notificaciones (`ADR-079`) y su proveedor de correo | `1.17-b` | El aviso se reintenta según `ADR-079`; **la publicación no depende del aviso**: publicar confirma aunque el aviso falle |
| Prestador de firma | No aplica | N1 se registra en la propia plataforma (`ADR-082`) |

Ningún dato del módulo sale a un tercero salvo el aviso de `1.17-b`, que no lleva calificaciones.

## 3. Despliegue: registro de módulos y permisos (`ADR-034 §5`)

- `platform:sync-registry` materializa el descriptor `calif` (`depends_on` de `OPEN-CALIF-01`), su catálogo de permisos (`permisos.md §2`) y ningún *feature flag*. Aborta si `depends_on` cita un código inexistente o forma ciclo: `calif` depende de `curso`, `acad` y `alum`, y ninguno de ellos depende de `calif` (los vetos y validaciones se registran por interfaces de **sus** `Domain`, en el sentido permitido).
- Tras el despliegue de cada entrega con permisos nuevos: `php artisan calif:grant-permissions` para los centros existentes (idempotente). Sin él, los roles predefinidos de esos centros no ven el módulo.
- Contratar `calif` en un centro exige `curso`, `acad` y `alum` contratados (`RMOD-006`); el backoffice lo resuelve en la vista previa de impacto.
- **Migraciones expand/contract** (`CLAUDE.md §9`): las de este módulo son tablas nuevas. Excepción de `1.16-a`: la migración `2026_12_22_100100` de `acad` añade índices únicos a `subjects`, `grading_scales` y `grading_scale_values`, que son tablas existentes (`REQ-ACAD/datos.md §7`). Las demás ampliaciones de `acad` y `alum` (`funcional.md §7.3`) son de código, sin migración. Reversión de cada entrega: revertir el despliegue y, si procede, `migrate:rollback` de sus tablas, que solo es seguro **antes** de que un centro haya escrito calificaciones; después, la reversión es de código y las tablas se quedan (se documenta en el procedimiento de la entrega).
- Si `sync-registry` aborta: no se abre tráfico; se corrige el descriptor y se repite.

## 4. Tareas programadas y jobs

| Trabajo | Cola y proceso | Disparo | Notas |
|---------|----------------|---------|-------|
| Generación de un boletín (`1.17-a`) | `calif-pdf`, en el proceso `worker` existente, **al final** de su lista de prioridad (`ADR-078 §5.3`, opción Q1) | `POST /report-card-runs`, agrupados con `Bus::batch` | Uno por boletín; carga = identificadores; fija centro e idioma; idempotente; cabe en `--timeout=120`. Pasar a un proceso dedicado solo con la medición en la mano (`OPEN-PDF-09`). Alta de la cola: ver la lista de abajo |
| Cierre de la emisión | Retrollamada del lote | Fin del lote | Fija `completada`, `completada_con_errores` o `fallida` y los recuentos |
| Aviso a tutores legales (`1.17-b`) | La que defina `ADR-079` | Evento `GroupEvaluationPublished` | Un aviso por destinatario y alumno |
| Emisiones huérfanas y PDF sin fila (`1.17-a`, P4 y P7) | `default`, un trabajo por centro | `calif:cancel-stale-report-card-runs` (cada hora; 120 min sin progreso) y `calif:purge-orphan-report-cards` (diario; más de 24 h) | Programados en `routes/console.php`; los ejecuta el planificador (#453). No hay cierre ni publicación automáticos por fecha |

**Alta de la cola `calif-pdf`, en la misma entrega (`1.17-a`) que crea el trabajo** (como las colas `notify-*` de `REQ-COM`). Comprobado el 2026-11-13 contra el código de `develop`:

1. `compose.yaml`, servicio `worker` (perfiles `worker` y `full`): añadir `calif-pdf` **al final** de `--queue=…` (termina en `…,notify-bulk,calif-pdf`) y al final de `--queues=…` de su `healthcheck` (`core:queue-health`). **Orden único de colas del `worker`** (criterio de la revisión de coherencia H3, 2026-11-13; el mismo en `ADR-078 §5.3`, `ADR-079 §4.8` y `REQ-COM/operacion.md §4`): `…, notify, notify-bulk, calif-pdf`, lo más urgente primero y los lotes después; `calif-pdf` es el **único** último puesto. Si `1.17-a` llega antes que las colas `notify` y `notify-bulk` de `REQ-COM`, `calif-pdf` va al final y la entrega de `REQ-COM` inserta las suyas **delante** de `calif-pdf`. El mismo orden se propone para `SYSADMIN.md`, la skill `colas-y-workers` y `QueueWorkerTest` (ficheros compartidos, los aplica la orquestadora).
2. `infra/quadlet/worker.container`: lo mismo en `Exec=` (`--queue=`) y en `HealthCmd=` (`core:queue-health --queues=`).
3. `core:queue-health` no necesita código nuevo: recibe las colas por `--queues`; basta el punto 1 y el 2.
4. `apps/api/tests/Feature/Core/QueueWorkerTest.php` ya lo vigila sin cambios si el trabajo usa la forma literal `->onQueue('calif-pdf')`: su detector busca `onQueue('…')` en `app/` y exige que la cola esté en el `worker` de `compose.yaml` y en las unidades Quadlet, y otro test exige que `--queues` del `HealthCmd`/`healthcheck` coincida **exactamente** con `--queue` del proceso. Si el trabajo fijara la cola de otra forma (propiedad `$queue`, constante o el valor de `calif.report_cards.queue`), el detector no la vería: o se usa el literal o la entrega amplía el test para cubrirla. Lo decide la implementación; omitirlo deja trabajos sin consumidor (issue #128).
5. No va a `worker-long` (`database_long`): el trabajo cabe en `--timeout=120` del `worker` (fila de arriba).

**Compatibilidad entre versiones** (`CLAUDE.md §9`): un trabajo encolado por la versión anterior se resuelve con la plantilla vigente porque su carga son identificadores. Un cambio de plantilla **no** altera boletines ya emitidos.

**Emisión huérfana** [DERIVADA, lección de `RN-CURSO-85`]: si el `worker` muere, una emisión puede quedar `en_curso` y bloquear nuevas emisiones del grupo (`RN-CALIF-50`). El comando `calif:cancel-stale-report-card-runs` marca `fallida` la que lleve más de `stale_run_minutes` sin progreso, salvo que aún tenga trabajos en la cola `calif-pdf` (solo se puede saber con la cola `database`): esa espera turno. Si ya no le quedan boletines `pendiente`, la cierra con su resultado. Si el encolado falla en la propia petición, las emisiones sin encolar quedan `fallida` en el acto y sus boletines `pendiente`, `fallido` con `failure_code` `enqueue_failed`.

## 5. Métricas y alertas

Propuesta, a concretar cuando exista la pila de observabilidad:

- Trabajos de `calif-pdf` pendientes y antigüedad del más viejo (ya cubierto por `core:queue-health` al registrar la cola).
- Boletines `fallido` por emisión; duración por boletín (mediana y percentil 95, las mismas cifras de `ADR-078 §5.4`).
- Emisiones `en_curso` más allá del umbral.
- Los registros **no** contienen nombres, calificaciones, comentarios ni HTML: solo identificadores, recuentos, duración y código de error (`ADR-078 §6.2` control 7).

Picos previsibles (`RNF-PERF-008`): la publicación de notas concentra lecturas de familias; la consulta de `unidad_familiar` usa los índices de `datos.md §3`. `RNF-PERF-007` (boletines de un curso completo en cola sin afectar al tiempo de respuesta general) se comprueba con `CA-CALIF-050` y `-063`.

## 6. Problemas conocidos y diagnóstico

| Síntoma | Causa probable | Qué mirar |
|---------|----------------|-----------|
| El docente recibe `409 scale_not_assigned` | Falta la asignación de escala de la etapa | `GET /grading-scale-assignments` |
| El docente no ve su clase | Sin asignación docente viva en ese curso académico, o rol sin ámbito `clase` | Ficha del grupo en `acad`; permisos efectivos del usuario |
| La familia no ve notas | Evaluación sin publicar, o reabierta; vínculo no activo | `GET /group-evaluations/{id}/transitions`; vínculo en `fam_unit` |
| No se puede cerrar el curso | Evaluaciones abiertas o sin publicar (`RN-CALIF-28`) | El `409` de `curso` trae los recuentos |
| No se puede borrar una escala, un grupo o una asignatura | Vetos de `calif` (`RN-CALIF-14`, `-17`, `-29`) | `params.dependents` del `409` |
| Boletines en `pendiente` indefinidamente | `worker` sin la cola `calif-pdf`, o servicio `pdf` caído | `core:queue-health`; estado del contenedor `pdf` |
| Boletín `fallido` con `render_failed` o `resource_missing` | La plantilla o un dato rompe el maquetado (un logotipo rechazado **no** llega aquí: el boletín sale sin él) | `failure_code`; reproducir contra el servicio `pdf` real |
| El boletín sale sin el logotipo del centro | El motor o la conversión de WebP rechazaron el fichero, o el motor no acabó a tiempo en el último intento | Registro `calif.report_card.logo_rejected` del `worker` (solo el id); volver a subir el logotipo y reemitir |
| Códigos de error con prefijo `core.` | Issue #60 (resuelto el 2026-12-28) | Solo los `code` publicados antes (`core.validation.plain_text`) |

Con `calif` descontratado en un centro, sus vetos sobre `acad` (estructura, períodos y escalas) se siguen ejecutando (#1143): un `409 acad.conflict.has_dependents` es intencionado. Los vetos sobre matrículas (`alum`) no se ejecutan (`funcional.md §9`).

## 7. Impacto en copias de seguridad y restauración

- Las tablas entran en el PITR y en la exportación lógica por centro (`ADR-022`) sin tratamiento especial.
- **Los PDF viven en el almacén de objetos, no en la base**: una restauración de la base a un punto anterior puede dejar filas `report_cards` sin objeto (objeto creado después del punto) o al revés. El objeto huérfano lo limpia la purga; la fila sin objeto se detecta porque la descarga falla, y se reemite. El procedimiento de `1.26` debe contemplarlo y las copias del almacén deben cubrir el prefijo de boletines (`ADR-076`).
- Restaurar una copia anterior a una **retirada de publicación** devuelve la visibilidad a las familias: el procedimiento de restauración debe revisar las evaluaciones reabiertas después del punto de la copia (`datos.md §5`, precedente `OPEN-FAM-UNIT-21`).
- La purga física de un centro (`ADR-077`, propuesta) incluye las tablas de este módulo y el prefijo de boletines.

## 8. E2E contra la API real (`CLAUDE.md §3`)

Cada entrega con *endpoints* lleva su E2E real (HTTP con cookie de sesión y CSRF) ejecutado por `verificador`: `1.16-a` (configurar, abrir, calificar como docente, denegación de otra clase), `1.16-b` (cerrar, publicar, lectura como tutor legal antes y después), `1.17-a` (emisión y descarga desde el almacén, `CA-CALIF-064`), `1.16-d` y `1.17-b` de navegador. El S3 real del proveedor no se prueba en desarrollo (`ADR-076 §2.3`): se dice en el informe del paso.

El E2E `CA-CALIF-001` de `1.16-a` se demostró rojo al romper la comprobación de clase de la escritura (`writableClass`: esperaba `404`) y al quitar `evaluacion.leer` al `docente` en la siembra (esperaba `200`, recibió `403`).

**E2E de `1.16-b`** (`alum-timetable-calificaciones-cierre-http-real.spec.ts`, suite `alum`): el modo `alum` de `e2e-real-tenant.php` añade la cuenta `e2e-tutor-grupo@example.com` (rol `tutor_grupo`). Demostrado rojo con cuatro roturas: sin la condición de publicación del resolutor `unidad_familiar`, con `groupIdsFor` en el cierre, sin la comprobación de evaluación abierta y sin registrar la validación de cierre del curso. Como un curso con evaluaciones sin publicar ya no se cierra, `alum-group-change-real.spec.ts`, que cierra el curso compartido, las cierra y publica antes (`settleEvaluations`). No cubre la simultaneidad (grupo `Concurrency`) ni el historial de un curso cerrado (Pest).

## 9. Despliegue de `1.16-a` (API, sin pantallas)

Estado: implementado; su código está en `develop` (2026-12-23). Orden para cada centro, con la versión que lo contenga:

1. Tener contratados `curso`, `acad` y `alum` en el centro antes de contratar `calif` (`RMOD-006`).
2. `php artisan migrate --database=pgsql_owner` (SYSADMIN, `1.13-b` en adelante, usa este mismo `--database`). Cinco migraciones: `2026_12_22_100100` (índices únicos de `acad`, §3) y `2026_12_22_100200` a `_100500` (`evaluation_periods`, `grading_scale_assignments`, `group_evaluations` y `grades`, tablas nuevas y vacías).
3. `php artisan platform:sync-registry`.
4. `php artisan calif:grant-permissions` en los centros que ya existían. Idempotente: concede a los roles predefinidos de centros `Activo` y no toca roles personalizados. Los centros nuevos reciben la siembra de `tenant:provision-defaults`.

**Variables de entorno, colas y tareas programadas**: ninguna nueva. El diff de la rama no toca `compose.yaml` ni las plantillas de entorno, y no añade jobs ni tareas programadas.

**Reversión**: desplegar la imagen anterior. No ejecutar `migrate:rollback` sin revisarlo antes: los `down()` de las migraciones de `calif` hacen `DROP TABLE` y borrarían las calificaciones. Si un centro ya tiene calificaciones, las tablas se quedan.

## 10. Despliegue de `1.16-b` (**APROBADO**, 2026-12-23; `funcional.md §14`)

1. `php artisan migrate --database=pgsql_owner`: tres tablas nuevas y vacías (`grading_components`, `component_grades`, `group_evaluation_transitions`). Ninguna tabla existente cambia, así que la versión anterior sigue funcionando.
2. `php artisan platform:sync-registry` (declara `evaluacion.aprobar` y `evaluacion.publicar`).
3. `php artisan calif:grant-permissions` en los centros existentes. Concede lo que nunca se concedió; un permiso que el centro retiró a un rol predefinido no se repone (issue #980).

**Efecto inmediato**: desde este despliegue, un centro con `calif` contratado no puede cerrar un curso académico con evaluaciones abiertas o sin publicar (`RN-CALIF-28`).

**Variables de entorno, colas y tareas programadas**: ninguna nueva.

**Reversión**: desplegar la imagen anterior y dejar las tablas. Los `down()` borran elementos, notas de elemento y el registro de cierres: no se ejecutan si un centro ya los usa. Con la versión anterior, lo cerrado sigue sin admitir escritura y lo publicado sigue visible para las familias, pero **no hay forma de reabrir ni de retirar una publicación** hasta volver a desplegar.

**E2E**: `funcional.md §14.5`.

## 11. Despliegue de `1.16-c1` (catálogo de competencias, sin pantallas)

1. `php artisan migrate --database=pgsql_owner`: tres migraciones, `2026_12_23_100300` a `_100500`, con tablas nuevas y vacías. Ninguna tabla existente cambia.
2. `php artisan platform:sync-registry`. No hay permisos nuevos: no hace falta `calif:grant-permissions`.

**Variables de entorno, colas y tareas programadas**: ninguna nueva. Las plantillas del BOE (T3) viajan en la imagen (`Calif/Infrastructure/CompetencyTemplates/*.v1.json`); una etapa sin plantilla responde `409 template_not_available`.

**Reversión**: desplegar la imagen anterior y dejar las tablas (los `down()` borrarían los catálogos). Con la imagen anterior no se ejecutan los vetos sobre el catálogo: una etapa o una escala usada por un catálogo se podría borrar desde `acad`; revisarlo antes de volver a desplegar.

**E2E**: `alum-timetable-competencias-http-real.spec.ts` (suite `alum`) copia una plantilla de prueba en `storage/app/competency-templates-test/` y la retira al terminar; si se interrumpe y queda ahí, en `local` y `testing` **sustituye** a las publicadas hasta borrar el directorio.

## 12. Despliegue de `1.16-d1` (pantallas de configuración y evaluaciones de grupo)

Sin migraciones, permisos, variables, colas ni tareas nuevas. Se despliegan las imágenes de `api` (campos de solo lectura, `api.md §3.4`) y de `web`. **Reversión**: imágenes anteriores; la SPA anterior ignora los campos añadidos. **E2E**: `interfaz-1.16-d.md §9.1` (E1, E8 y la parte de E7).

## 13. Despliegue de `1.16-d2` (rejilla de calificación e historial)

Sin migraciones, permisos, variables, colas ni tareas nuevas. Se despliegan las imágenes de `web` y de `api` (los campos de `api.md §3.4` ya van desde `1.16-d1`). **Reversión**: imagen anterior de `web`; la API no cambia. Cada consulta de la rejilla y del historial deja una fila `read` en la auditoría. **E2E**: `interfaz-1.16-d.md §9.1` (E2 a E7, E9 y E10).

## 14. Despliegue de `1.17-a` (emisión de boletines, API sin pantallas)

- **Migraciones** *expand*, tres tablas nuevas y vacías (`report_card_settings`, `report_card_runs`, `report_cards`): `php artisan migrate --database=pgsql_owner`, `php artisan platform:sync-registry` y, en los centros existentes, `php artisan calif:grant-permissions`.
- **Servicio `pdf`** (paso `P`) levantado y el `worker` en la red `plataforma-pdf`, con `PDF_RENDERER_URL`.
- **Cola `calif-pdf`** en `compose.yaml` y `infra/quadlet/worker.container` (§4). Reiniciar el `worker` tras desplegar.
- **Tareas programadas** (§4): las ejecuta el planificador (#453, desplegable desde #1054; `SYSADMIN.md`).
- **Reversión**: imagen anterior sin `migrate:rollback`. Los trabajos `calif-pdf` pendientes quedan sin consumidor y la emisión sin terminar: vaciar la cola `calif-pdf` (la imagen a la que se vuelve no cierra necesariamente la emisión).
- **Antes de datos reales**: validación jurídica del aviso de documento no oficial (`OPEN-CALIF-33`) y medición del boletín real (`CA-CALIF-063`, `infra/containers/pdf/herramientas/medir.py --plantilla`).

## 15. Despliegue de `1.16-c2` (valoración por competencias)

1. Migración: crea `competency_results`, vacía. 2. `php artisan platform:sync-registry`. 3. `php artisan calif:grant-permissions` (concede `evaluacion_competencias.*` a los roles predefinidos; no toca roles personalizados ni repone concesiones revocadas). Sin variables, colas ni tareas nuevas.

**Reversión**: desplegar la imagen anterior y dejar la tabla.

## 16. Despliegue de `1.17-b1` (validación y pantallas de boletines)

- **Migraciones** *expand* (columnas en `report_card_settings` y `report_cards`, índice único `(tenant_id, academic_year_id, id)` en `report_cards` creado con `CONCURRENTLY` y tabla `report_card_validations`), `platform:sync-registry` y `calif:grant-permissions` (permiso `boletin.firmar`) en los centros existentes. Sin variables, colas ni tareas nuevas. Se despliegan las imágenes de `api` y de `web`.
- **Reversión**: imagen anterior sin `migrate:rollback`. Antes, comprobar si algún centro tiene activa la validación: la versión anterior **mostraría a las familias** los boletines publicados y sin validar.
- **Antes de datos reales**: validación jurídica del texto de la acción de validar y de la validación N1 (`ADR-082`, `OPEN-FIRMA-08`).
- **E2E**: `alum-timetable-boletines-validacion-http-real.spec.ts` y `alum-boletines-pantalla-real.spec.ts` (`boletines-1.17-b.md §9`).
