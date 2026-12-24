# REQ-CALIF · Revisión de vigencia de `1.17-a` (emisión de boletines)

> **APROBADO** · 2026-12-23 (el usuario). `OPEN-CALIF-32`: A (dos consultas de solo lectura). `OPEN-CALIF-34`: A (el boletín anterior a una corrección se oculta hasta reemitir). `OPEN-CALIF-33`: A (borrador aprobado **para desarrollar**; validación jurídica antes de datos reales). `OPEN-CALIF-35`: el aviso va en todos los boletines. `OPEN-PDF-10`: conservar todos. Estas decisiones prevalecen sobre §7. Se implementa tras mezclar `1.16-b` y el paso `P`. **Implementada** el 2026-12-24: el §1 es la foto previa a la implementación (requisitos ya cumplidos).
> Contrasta lo aprobado el 2026-11-14 (`funcional.md §4.7`, `§5.6`, `§7`, `§11.4`; `datos.md §1.8`-``funcional.md §1.1`0`; `api.md §4`; `operacion.md §4`) con el código de hoy. **No reabre** `OPEN-CALIF-01` a `-09`, `-12`, `-20` a `-24`, `-26` ni lo aprobado de `1.16-b` (`§14`). Donde precisa esos textos, prevalece este fichero.
> Es lectura estática: no se ha ejecutado nada. `1.17-b` queda fuera.

**Clasificación del paso: crítico** (`ADR-069 §4.2`): crea tablas con RLS, declara permisos y resolutores de ámbito, genera y sirve ficheros y trata datos de menores. Revisión: Codex, `security-reviewer`, `db-reviewer`, `doc-precheck` y `doc-reviewer`.

## 1. Qué tiene que estar antes

| Requisito previo | Por qué | Estado |
|---|---|---|
| **Paso `P` mezclado** | `PdfRenderer`, su doble y el servicio | No empezado: `docs/modulos/REQ-CORE/servicio-pdf.md` |
| **`1.16-b` mezclada** | Sin cierre no hay evaluación `cerrada`; aporta también `tutoredGroupIdsFor()` y la publicación | En curso en otro hilo. **`§1.1` no la citaba como bloqueo de `1.17-a`** |
| `OPEN-CALIF-32` (y `-33`, `-34` para T3) | Ver §7 | Sin decidir |

`1.16-d` (pantallas) no hace falta: `1.17-a` es solo API. Las pantallas de boletines son de `1.17-b`.

## 2. Qué ha cambiado y qué falta

| # | Comprobado | Consecuencia |
|---|---|---|
| B1 | `funcional.md` (fila 12) y `operacion.md` (cabecera y §7) llaman «propuesta» a `ADR-078`, `-079` y `-082`, ya aceptadas | Texto obsoleto. No se toca ahora, porque otro hilo edita esos ficheros; lo corrige la documentación de T3 |
| B2 | `TenantObjectStore` **no existe** (`S-2` sin implementar) | Se usa `PrivateObjectStore`, ya previsto en `§7.1` |
| B3 | `PrivateObjectStore::put()` genera un ULID nuevo en cada llamada | Si el trabajo muere entre guardar el objeto y la fila, el reintento deja un PDF huérfano. Hace falta un barrido (P4) |
| B4 | `temporaryUrl()` no admite nombre de descarga | El fichero se baja como `<ULID>.pdf` hasta `S-2`. Se acepta (P5) |
| B5 | `PersonDirectory::localesByPersonIds()` **no existe** | Se construye aquí; ya aprobada (`OPEN-CALIF-06`) |
| B6 | `FamilyMembership::activeGuardiansOf()` da los tutores activos **por persona**, tengan o no cuenta, y si son tutores legales | Basta para los idiomas. No hace falta nada nuevo en `fam_unit` |
| B7 | `TenantSettingsReader` no expone nombre ni logotipo del centro, y no se ha encontrado otra lectura en `Core\Domain` | **Hueco**: `RN-CALIF-53` y `CA-CALIF-061` lo exigen. `§7.1` obliga a pedir la ampliación (`OPEN-CALIF-32`) |
| B8 | `GroupDirectory` y `GroupSummary` no traen los tutores del grupo; `TeachingMembership` va de usuario a grupos, no al revés | **Hueco**: `RN-CALIF-53` pide su nombre (`OPEN-CALIF-32`) |
| B9 | El logotipo puede ser SVG, PNG o WebP (`BrandingAssetKind`) | La conformidad de `1.17-a` cubre los tres formatos. El SVG lo sube el centro: es entrada no confiable y se aplica `ADR-078 §6.2` |
| B10 | `AR-04` no admite `character(64)` | `sha256` es `text` con `CHECK` de 64 hexadecimales en minúscula. Cierra la duda de `datos.md §1.10` |
| B11 | `CalifServiceProvider` no declara `boletin.*` ni sus resolutores | Se añaden en T1; `AR-10` ya aprobado (`OPEN-CALIF-05`) |
| B12 | `api.md §4` prevé `503 calif.unavailable.pdf_renderer` | `api` no está en la red del servicio (`ADR-080 §3.7`) y no puede saber si responde; además contradice `operacion.md §2` («sigue respondiendo `202`»). **Se retira** |
| B13 | La lista de colas del `worker` termina en `core-exports,core-imports`; `notify*` no existen hasta `1.19` | `calif-pdf` va la última; `1.19` insertará las suyas delante (`operacion.md §4`, sin cambios) |
| B14 | `REQ-SEED` (`1.15b`) no existe y `CHANGELOG.md` ya no se edita (`ADR-098`) | `CA-CALIF-063` usa datos sintéticos del propio guion y se anota en `docs/pendiente/` |
| B15 | La medición del motor pasa a `P` | T1 de `1.17-a` deja de llevarla; aquí solo se mide la plantilla real |
| B16 | `ADR-097` permite traducir textos legales avisando al usuario | Supera el «no se traduce automáticamente» de `OPEN-CALIF-23`. El texto en español sigue necesitando al usuario (`OPEN-CALIF-33`) |

## 3. Un hueco en las reglas: notas antiguas visibles

Secuencia posible con lo aprobado:

1. Se cierra, se emiten boletines y se publica.
2. Se reabre para corregir una nota: se retira la publicación y los boletines no se tocan (`OPEN-CALIF-08`).
3. Se vuelve a cerrar y a publicar **sin reemitir**. Como publicar es un solo acto (`OPEN-CALIF-22`), la familia vuelve a ver el boletín viejo, **con la nota equivocada**, junto a la calificación corregida.

`RN-CALIF-58` solo lo sustituye si alguien reemite, y nada lo exige. No contradice lo decidido, pero falta la regla: `OPEN-CALIF-34`.

## 4. Precisiones [DERIVADA]

| ID | Precisión |
|---|---|
| **P1** | El trabajo comprueba, antes de generar **y** al guardar la fila (con `FOR SHARE` de la evaluación), que la evaluación sigue `cerrada`. Si se reabrió, el boletín queda `fallido` con código `evaluation_reopened`, sin reintento. Evita emitir notas en revisión |
| **P2** | `PdfRendererUnavailable` se reintenta con intentos y espera **propios del trabajo**, no los del `worker` (3 intentos cada 30 s son poco si `pdf` se está reiniciando). Propuesta de partida: 5 intentos con espera de 30, 60, 120, 300 y 300 s; se ajusta con la medición. `PdfRenderingFailed` y `PdfResourceMissing` no se reintentan |
| **P3** | Un lote con fallos no se cancela: los demás boletines siguen (`Bus::batch` con fallos admitidos) |
| **P4** | Barrido de PDF huérfanos: objetos del área `calif-report-cards` sin fila que los cite y con más de 24 h. Precedente: `PurgeOrphanPickupPhotos`. Nunca borra un objeto con fila, tampoco `sustituido` |
| **P5** | Nombre del fichero descargado: el que da el almacén hasta `S-2`. No se escribe otra vía de descarga para esto |
| **P6** | Idiomas: los de todos los tutores **activos** devueltos por `activeGuardiansOf()` que sean tutores legales, tengan cuenta o no; se descartan los no activos en el centro; más el del centro (`RN-CALIF-52`). Con `fam_unit` no contratado, solo el del centro |
| **P7** | Emisión huérfana: `calif:cancel-stale-report-card-runs` (`operacion.md §4`). Se programa, porque sin él un corte del `worker` bloquea el grupo por `RN-CALIF-50`. Corrige el «Ninguna» de la fila «Tareas programadas», igual que P4 |
| **P8** | Un lote sin ninguna matrícula activa no crea emisión: `409` con un código propio que fija T2 en `api.md` |
| **P9** | El trabajo relee de la base todo lo que imprime; su carga son identificadores (`RN-CALIF-51`). Sus excepciones y registros no llevan nombres, notas ni HTML |

## 5. Tramos (3)

| Tramo | Contenido | Criterios |
|---|---|---|
| **T1 · Datos y permisos** | Migraciones de `report_card_settings`, `report_card_runs` y `report_cards`; modelos y auditoría; permisos `boletin.leer` y `.crear`, resolutores `grupo` y `unidad_familiar`, `AR-10`, siembra y `calif:grant-permissions`; ajustes del boletín; `localesByPersonIds()` y las lecturas de `OPEN-CALIF-32` | `CA-CALIF-022`, `-023`, `-025`, `-066` |
| **T2 · Emisión** | Servicio y *endpoints* (`202`, listado, detalle, descarga); trabajo y lote; cola en `compose.yaml` y `worker.container`; P1-P9; `RN-CALIF-09` con `tutoredGroupIdsFor()`; regla de `OPEN-CALIF-34`. Con `FakePdfRenderer` y una plantilla mínima | `CA-CALIF-050` a `-052`, `-055` a `-060`, `-065`, `-090` a `-092` |
| **T3 · Documento** | Plantilla real en cuatro idiomas, logotipo, aviso de no oficialidad, conformidad, medición, *spec* de E2E y documentación | `CA-CALIF-053`, `-054`, `-061` a `-064` |

`report_card_validations` y `tutor_validation_required` son de `1.17-b`: la tabla no se crea aquí.

## 6. Criterios nuevos

- **`CA-CALIF-090`** (P1) *Dado* un boletín encolado, *cuando* la evaluación se reabre antes de que se genere o mientras se genera, *entonces* queda `fallido` con `evaluation_reopened`, no hay ningún boletín `generado` con esas notas y la emisión termina.
- **`CA-CALIF-091`** (P4) *Dado* un objeto sin fila de más de 24 h, otro reciente y otro con fila `sustituido`, *cuando* corre el barrido, *entonces* solo desaparece el primero, y solo en su centro.
- **`CA-CALIF-092`** (`OPEN-CALIF-34`, opción A) *Dado* un boletín emitido antes de una reapertura, *cuando* se vuelve a cerrar y publicar sin reemitir, *entonces* la familia recibe `404` al pedirlo y no aparece en su listado; el personal lo sigue viendo; tras reemitir, la familia ve el nuevo.

`CA-CALIF-061` se amplía: logotipo en SVG, PNG y WebP, y centro sin logotipo (el boletín sale con el nombre).

### E2E real (`CLAUDE.md §3`): `CA-CALIF-064`

*Spec* HTTP nuevo, con cookie y CSRF, en la lista `alum-http` de `apps/web/scripts/e2e-real-alum.sh`, tras el de cierre de `1.16-b`; su recuento se suma en `e2e-real-esperados.json`. Necesita `pdf`, `worker` y Garage en el grupo `alum` del CI.

| Paso | Espera |
|---|---|
| Emitir con la evaluación abierta | `409` |
| Cerrar y emitir como tutor del grupo | `202`; la emisión llega a `completada` |
| Emitir como docente que solo imparte en ese grupo | `404` |
| Descargar como personal | URL firmada; el contenido empieza por `%PDF-`; su SHA-256 coincide con la huella |
| Descargar como familia sin publicar, y tras publicar | `404`, y después `200` |
| Descargar como familia de otro alumno, y desde el otro centro | `404` |

**Roturas deliberadas; cada una debe ponerlo en rojo:** quitar la condición de publicación en el ámbito familiar; usar `groupIdsFor()` en lugar de `tutoredGroupIdsFor()`; quitar `calif-pdf` del `worker`.

El S3 real del proveedor no se prueba (`ADR-076 §2.3`).

## 7. Preguntas abiertas

### Bloquean

| ID | Pregunta | Opciones | Recomendación | Bloquea |
|---|---|---|---|---|
| `OPEN-CALIF-32` | El boletín necesita el nombre y el logotipo del centro y el nombre de los tutores del grupo, y hoy ningún módulo los ofrece a otro | **A** añadir dos consultas de solo lectura: una en `Core` (nombre y logotipo) y otra en `acad` (tutores vivos de un grupo). **B** boletín sin esos datos | **A**: B incumple `REQ-CALIF-002`. Mismo tipo de cambio que `OPEN-CALIF-06` y `-31` | T1 |
| `OPEN-CALIF-34` | ¿Qué ve la familia si se corrige una nota, se vuelve a publicar y nadie reemite el boletín? (§3) | **A** el boletín anterior a la corrección se le oculta hasta reemitir. **B** no se deja publicar sin reemitir. **C** sigue viendo el antiguo | **A**: nunca ve notas equivocadas y no bloquea la publicación. Se deduce comparando la fecha de emisión con la del último cierre, sin columna nueva | T2 |
| `OPEN-CALIF-33` | Texto en español del aviso de «documento no oficial» | **A** aprobar el borrador de abajo. **B** otro texto, tuyo o de un asesor | **A** para desarrollar, con validación jurídica antes de datos reales | T3 |

Borrador para `OPEN-CALIF-33`, **no validado jurídicamente**: «Documento informativo emitido por el centro. No tiene carácter oficial ni sustituye a los documentos oficiales de evaluación.»

### No bloquean

| ID | Pregunta | Recomendación |
|---|---|---|
| `OPEN-CALIF-35` | ¿Qué etapas llevan el aviso? `OPEN-CALIF-23` dice «etapas regladas»; `GroupSummary` trae el régimen de la etapa, pero no se han comprobado sus valores ni si significan eso | Mientras no se confirme, ponerlo en **todos** los boletines: ninguno de este módulo es oficial (`§0.2` C5) |
| `OPEN-PDF-10` | Cuánto tiempo se conservan los boletines | Conservar todo por ahora; decidir con asesoría jurídica antes de datos reales |

## 8. No verificado

- La búsqueda de una lectura de marca en `Core\Domain` (B7) se hizo por nombres probables y por los enlaces de `CoreServiceProvider`, sin buscador. El `explorer` del briefing de T1 la confirma antes de crear nada.
- Los valores de `education_levels.regime`.
- El comportamiento del motor con logotipos SVG reales.
- El código de `1.16-b`, que se escribe en paralelo: al empezar T1 se vuelve a contrastar `tutoredGroupIdsFor()`, el instante del último cierre (`closed_at`) y los nombres de sus *specs* de E2E.
