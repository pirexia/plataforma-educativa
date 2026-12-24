# Servicio de PDF (paso `P`) — especificación ejecutable

> **APROBADO** · 2026-12-23 (el usuario). `OPEN-PDF-08`: sí, veraPDF solo en el CI. `OPEN-PDF-06`: Noto Sans, confirmando la licencia en T1. `OPEN-PDF-10`: conservar todos los boletines hasta asesoría jurídica. Estas decisiones prevalecen sobre §9.
> **IMPLEMENTADO** · 2026-12-23 (tramos T1 a T3). Qué se verificó y qué no: §10.
> Decisión: `ADR-078` (ACEPTADA). Este documento **no la repite ni la cambia**: dice qué se construye, en qué orden y cómo se comprueba. Las secciones del ADR se citan como `ADR-078 §N` o, si no existe esa sección en este documento, como «§N».
> Marcas: **[DERIVADA]** = deducida de un ADR o del código; **[PROPUESTA]** = la fija este documento; **[SIN VERIFICAR]** = se comprueba en el tramo indicado.

**Clasificación del paso: crítico** (`ADR-069 §4.2`). Servicio nuevo que recibe datos personales de menores y produce ficheros. La duda ya bastaría. Revisión: Codex y después `security-reviewer` (columna de paso crítico). Sin migraciones ⇒ sin `db-reviewer`.

## 1. Alcance

**Entra:** imagen y servicio `pdf` (§3.2, §3.2.1); red interna; contrato `App\Support\Pdf` con adaptador y doble (§4); hoja base y plantilla de referencia en cuatro idiomas (§3.3, §7); suite de conformidad; medición de §5.4; integración en CI, escaneo y Quadlet; documentación.

**No entra:**

- Boletines, sus plantillas y sus *endpoints* (`1.17-a`).
- Ninguna tabla, permiso, *endpoint* de la API ni pantalla.
- Firma de documentos (§8).
- **Ninguna cola de producción.** `PLAN-IMPLEMENTACION.md` pone «cola» en el tramo 2 de `P`, pero `REQ-CALIF/operacion.md §4` da de alta `calif-pdf` en `1.17-a`. Una cola sin ningún trabajo que la use no se puede probar de verdad: nace con su primer trabajo. En `P`, la cola de la medición existe solo en las pruebas. **[PROPUESTA]**; la fila del plan se ajusta al aprobar.

**Dependencias:** ninguna sin implementar. `REQ-SEED` (`1.15b`) no existe: la medición genera sus propios datos sintéticos (§6).

## 2. Dependencias nuevas (`CLAUDE.md §1`)

| Pieza | Para qué | Licencia | Mantenimiento | Dónde queda envuelta |
|---|---|---|---|---|
| WeasyPrint **≥ 70.0** | Motor | BSD-3 (`ADR-078`) | 70.0 publicada en 2026; corrige CVE-2026-55073 **y** CVE-2026-106443 (8.8; ejecución de código por EPS si hay Ghostscript) | Servicio `pdf`, tras `PdfRenderer` |
| Gunicorn 27.x | Servidor HTTP | MIT (`ADR-078`) | Datos de `ADR-078` (2026-11), no reverificados | Servicio `pdf` |
| Imagen oficial `python:3.x-slim-trixie` | Base | PSF y Debian | Oficial de Docker; por digest (`ADR-090`) | `infra/containers/pdf/Containerfile` |
| Tipografía | Texto incrustado | Abierta: **`OPEN-PDF-06`** | Ver §9 | Dentro de la imagen |
| veraPDF | Validar PDF/A y PDF/UA, **solo en CI** | MPL 2+ / GPL 3+ (doble) | 1.30.3 el 2026-10-07; antes 1.30.2 (junio) y 1.30.1 (abril) | Job de conformidad: **`OPEN-PDF-08`** |

- **Ghostscript no se instala** en la imagen (defensa adicional frente a CVE-2026-106443). Una prueba de la imagen comprueba que `gs` no existe. **[PROPUESTA]**
- Requisitos de Python en `infra/containers/pdf/requirements.txt`, con versiones exactas y **hashes**; instalación con `--require-hashes`.
- No se añade nada a `composer.json`: el adaptador usa el cliente HTTP de Laravel.
- Al empezar T1 se comprueba la última versión de cada pieza; si hay un aviso de seguridad nuevo, se para y se informa.

## 3. Contratos

### 3.1 HTTP del servicio (interno, no es la API del producto)

Rutas de §3.2: `POST /render` y `GET /healthz`. Este documento concreta el formato **[PROPUESTA]**:

- **Petición**: JSON con `html`, `css`, `locale`, `profile` (`accessible` | `archival`), `title` y `assets` (nombre → tipo y contenido en base64). Los recursos se citan en el HTML solo por su nombre declarado.
- **Respuesta 200**: `application/pdf`, con cabeceras de número de páginas y perfil aplicado.
- **Errores**: JSON `{ "code": "…" }`, sin fragmentos de HTML, nombres ni trazas.

| Código HTTP | `code` | Excepción en la API (§4) | ¿Se reintenta? |
|---|---|---|---|
| 400 | `invalid_request` | `PdfRenderingFailed` | No |
| 413 | `too_large` | `PdfRenderingFailed` | No |
| 422 | `resource_missing` | `PdfResourceMissing` | No |
| 422 | `render_failed` | `PdfRenderingFailed` | No |
| 500, 502, 503, 504, conexión o tiempo agotado | — | `PdfRendererUnavailable` | Sí, lo decide el trabajo |

- **Tope del cuerpo**: 8 MiB, comprobado en el adaptador antes de enviar y en el servicio por `Content-Length` antes de leer; sin `Content-Length`, se rechaza.
- **Límites de los recursos** (añadidos en T1 tras la revisión de seguridad, #990 y #991; `400 invalid_request`): solo PNG, JPEG y SVG; imagen de hasta 12 Mpx y 24 Mpx en total; SVG de hasta 512 KiB y sin DTD; nombres `[A-Za-z0-9][A-Za-z0-9._-]{0,99}`. `FakePdfRenderer` aplica los mismos (CA-PDF-011).
- **Tiempos** (cada capa agota después de la anterior): Gunicorn 60 s < cliente HTTP 75 s < `worker` 120 s < `retry_after` 180 s.
- Los registros del servicio llevan duración, tamaño, páginas y código; **nunca** contenido, título ni nombres de recursos.

### 3.2 PHP

El de §4, en `App\Support\Pdf`. Precisiones:

- Configuración en `config/pdf.php`: URL del servicio (`PDF_RENDERER_URL`, no secreta), tiempo de espera y tope. La variable va en `infra/quadlet/plataforma-worker.env.example` y en `worker` de `compose.yaml`; **no** en `api`.
- Sin URL configurada, el adaptador lanza `PdfRendererUnavailable`; no hay valor por defecto que apunte a otro sitio.
- `HttpPdfRenderer` no reintenta por su cuenta ni registra el contenido.
- `FakePdfRenderer` aplica las mismas reglas de plantilla y recursos que el servicio real, para que un test con el doble no pase con una plantilla que el real rechazaría.

### 3.3 Plantillas

Reglas de §3.3. Hoja y *layout* base en `apps/api/resources/views/pdf/`; textos comunes (paginación) en `lang/{es,en,de,fr}/pdf.php`. La plantilla de referencia, sin datos personales, vive solo en las pruebas.

**Test de arquitectura**: en plantillas de PDF se prohíben `{!!`, `<script`, `http:`, `https:` y `file:`; fuera de `App\Support\Pdf` nadie usa `HttpPdfRenderer` ni llama al servicio.

## 4. Infraestructura

### 4.1 Contenedor

Usuario sin privilegios, raíz de solo lectura con `tmpfs` para temporales, `cap_drop ALL`, `no-new-privileges`, límite de 512 MB; sin puertos publicados, volúmenes, secretos ni variables de entorno sensibles. Comprobación de salud con `/healthz`.

### 4.2 Red (`ADR-080 §3.7`, `ADR-028`)

`plataforma-pdf`, `Internal=true`, subred declarada distinta de `10.89.10.0/24`, externa, nunca destruida. Solo la usan `worker` y `pdf`. `api`, `worker-long`, `postgres` y `redis` no.

- `worker` queda en **dos** redes. En `compose.yaml`, al declarar `networks`, hay que incluir también `default` o pierde la base de datos.
- `worker.container`: `Wants=` y `After=` hacia `pdf.service`, nunca `Requires=`. El `worker` arranca y procesa el resto de colas aunque `pdf` esté caído.
- **[SIN VERIFICAR, T1]**: resolución de nombres del `worker` con dos redes, una interna; límite de memoria con Quadlet *rootless* (delegación de cgroups); directiva disponible en la versión de Podman del VPS (`Memory=` o `PodmanArgs=--memory`).

### 4.3 Ficheros compartidos que cambian

| Fichero | Cambio |
|---|---|
| `compose.yaml` | Servicio `pdf`, segunda red del `worker`; se retira el comentario «motor sin decidir» (líneas 6-8) |
| `infra/quadlet/` | `pdf.container`, `plataforma-pdf.network` (nuevos); `worker.container`; `plataforma-worker.env.example` |
| `infra/install.sh` | Órdenes impresas: red y `pdf.service`. `install-lib.sh` ya copia las unidades nuevas |
| Guion de arranque de desarrollo (`init.sh`) | Crear `plataforma-pdf` si no existe |
| `.github/workflows/build-images.yml` | `build-pdf` con Trivy; `pdf` en las matrices de SARIF y limpieza y en los `needs` |
| `.github/scripts/comprobar-fijado.sh` | Exención de la imagen propia `plataforma-pdf` |
| `.github/scripts/planificar-escaneo.sh` | Imagen `pdf` si existe su `Containerfile`; ampliar `test-escaneo.sh` |
| `.github/workflows/ci-api.yml` | Job `pdf-conformance`, a imagen de `storage-conformance` |
| `.github/workflows/ci-e2e-real.yml` y `apps/web/scripts/lib/` | Red, imagen con caché y `ensure_pdf`, a imagen de `ensure_garage`. Solo en el grupo que lo use |
| `renovate.json` | Requisitos de Python con hashes; mayores de la imagen `python`, una por PR |
| `apps/api/composer.json` | *Script* `test:pdf-conformance`, fuera de `composer test` |

`compose.prodlike.yaml` no cambia: no tiene `worker`.

### 4.4 Despliegue y reversión

- **Orden**: imagen → red → `pdf` → `worker` reiniciado con la segunda red. Hasta `1.17-a` nadie llama al servicio.
- **Reversión**: volver a la etiqueta anterior. `install.sh` **no borra** unidades: si esa etiqueta no tiene imagen `pdf`, `pdf.service` falla y hay que pararlo y retirar su unidad a mano. La red se queda. Va en `RUNBOOK.md`.
- **Staging**: en `P` se dejan las unidades listas. El despliegue en el VPS entra en la siguiente promoción (`ADR-080 §3.6`) y no condiciona el cierre de `P`; se dice en el informe qué no se probó allí.

## 5. Criterios de aceptación

| ID | Dado / Cuando / Entonces |
|---|---|
| **CA-PDF-001** | Dada la plantilla de referencia en es, en, de y fr, cuando se genera contra el servicio real, entonces es un PDF válido con el texto extraíble correcto, incluidos `ñ ç ß œ € ·`, y todas las fuentes incrustadas |
| **CA-PDF-002** | Dado cada perfil, cuando se valida el resultado, entonces cumple el nivel de §7 según la herramienta de `OPEN-PDF-08` |
| **CA-PDF-003** | Dada una plantilla que cita `http://`, `https://`, `file://`, una dirección interna o un recurso no declarado, cuando se genera, entonces falla con `PdfResourceMissing` y no sale ninguna petición |
| **CA-PDF-004** | Dada una imagen EPS o un tipo no permitido, cuando se genera, entonces se rechaza; y la imagen del servicio no contiene Ghostscript |
| **CA-PDF-005** | Dado un cuerpo de más de 8 MiB, cuando se envía, entonces el adaptador no llega a llamar; y si se llama directamente al servicio, responde `413` |
| **CA-PDF-006** | Dado el servicio parado, cuando se genera, entonces se obtiene `PdfRendererUnavailable` y el `worker` sigue procesando otras colas |
| **CA-PDF-007** | Dado un documento que supera 60 s, cuando se genera, entonces falla sin dejar el servicio inutilizado para el siguiente |
| **CA-PDF-008** | Dada la pila completa, cuando se intenta alcanzar `pdf` desde `api`, entonces no se puede; y desde `pdf` no se alcanza Internet, PostgreSQL ni Redis |
| **CA-PDF-009** | Dada una generación con un texto marcador, correcta o fallida, cuando se leen los registros de `pdf` y `worker`, entonces el marcador no aparece |
| **CA-PDF-010** | Dado contenido con HTML hostil en un dato, cuando se genera, entonces sale como texto |
| **CA-PDF-011** | Dado el mismo conjunto de casos, cuando se ejecuta contra `FakePdfRenderer` y `HttpPdfRenderer`, entonces ambos aceptan y rechazan lo mismo |
| **CA-PDF-012** | Dada la medición de §6, cuando termina, entonces se cumplen los tres umbrales de `ADR-078` |

Los controles 1-10 de §6.2 se cubren con CA-PDF-003 a -010 y con el test de arquitectura; `implementer` entrega la correspondencia uno a uno en el informe de T2.

## 6. Medición (puerta de salida de T1)

Se hace **al final de T1**, antes de escribir el contrato: si el motor no da la talla, no se construye nada encima.

- 1.200 documentos sintéticos con la complejidad de un boletín (tablas, logotipo, cuatro idiomas), generados por el guion, en serie, como hará un único `worker`.
- Umbrales: total ≤ 30 min, ninguno > 60 s, memoria del servicio ≤ 512 MB.
- Con `pdf` limitado a los recursos que tendrá en staging (VPS de 2 vCPU / 4 GB), para no aprobar con el portátil.
- La espera de los avisos urgentes (§5.4) se **simula** con dos colas de prueba: las `notify*` no existen hasta `1.19`. Se vuelve a medir entonces.
- T1 mide el servicio a solas. T2 repite una muestra pasando por el adaptador y la cola.
- **Si no se cumple**: se para y se informa al usuario; la vuelta atrás a Gotenberg es la prevista en `ADR-078`.
- El resultado se anota en `docs/pendiente/` (`ADR-098`), no en `CHANGELOG.md`.

## 7. E2E y pruebas reales

`P` no tiene *endpoint* ni flujo de usuario, así que un E2E con cookie y CSRF **no es viable** (`CLAUDE.md §3`). Sustituto, más un *issue* que se cierra con `CA-CALIF-064` en `1.17-a`:

| Prueba | Dónde corre | Cubre | Rotura deliberada: debe fallar al… |
|---|---|---|---|
| Suite `PdfConformance` contra el servicio real | Job `pdf-conformance` | CA-PDF-001 a -005, -007, -010, -011 | …permitir una URL externa; quitar la fuente de la imagen |
| `pdf-pila-real`: un trabajo de prueba en `worker` genera por `pdf` y guarda en Garage | `ci-e2e-real.yml`, grupo `resto`; registrado en el guion de E2E real y en `e2e-real-esperados.json` | CA-PDF-006, -009 y el recorrido completo | …quitar la red `plataforma-pdf` del `worker` |
| Comprobación de red | Mismo job | CA-PDF-008 | …quitar `internal` a la red; meter `api` en ella |

Una red interna no publica puertos: `pdf-conformance` levanta el servicio con el puerto publicado **solo en ese job**, y el aislamiento se comprueba en la pila real.

## 8. Tramos (3, los de §9.1)

| Tramo | Contenido | Sale cuando |
|---|---|---|
| **T1** | Imagen, envoltorio HTTP, red, `compose.yaml`, Quadlet, integración en construcción y escaneo, medición | §6 cumplida y comprobaciones de §4.2 anotadas |
| **T2** | `App\Support\Pdf`, adaptador, doble, `config/pdf.php`, suite de conformidad y su job, prueba en la pila real | CA-PDF-003 a -011 en verde y roturas demostradas |
| **T3** | Hoja base, plantilla de referencia en cuatro idiomas, validación PDF/A y PDF/UA, test de arquitectura de plantillas, documentación | CA-PDF-001 y -002 en verde |

Secuenciales. T1 no necesita ninguna decisión pendiente salvo la tipografía, que se puede sustituir después sin rehacer nada.

**Documentación de T3**: `ARCHITECTURE.md`, `SYSADMIN.md`, `RUNBOOK.md`, `docs/proceso/normas-detalle.md#stack-pdf`, `CLAUDE.md §1` (fila PDF), skills `colas-y-workers` y `contenedores-y-red`; entrada, nota y métricas en `docs/pendiente/`.

## 9. Preguntas abiertas

| ID | Pregunta | Recomendación | ¿Bloquea? |
|---|---|---|---|
| `OPEN-PDF-08` | ¿Se admite veraPDF como herramienta, solo en el CI, para validar los PDF? | **Sí**: doble licencia MPL/GPL, activo, no se distribuye ni toca datos. Sin él, CA-PDF-002 no se puede demostrar | **T3** |
| `OPEN-PDF-06` | ¿Qué tipografía llevan los documentos? | Noto Sans del paquete de Debian: cubre los cuatro idiomas. Licencia (se espera OFL) por confirmar en el fichero de *copyright* del paquete antes de usarla | No para T1; **T3** |

Siguen como están en `ADR-078 §11.2`, sin bloquear `P`: `OPEN-PDF-07`, `-09`, `-10`, `-11`, `-12`.

## 10. No verificado

Verificado en la nube con Docker: construcción de la imagen, medición de §6, conformidad contra el servicio real (incluida veraPDF) y la prueba en la pila real. **Sin verificar:** Podman, Quadlet *rootless*, el VPS de *staging*, la calidad de la partición de palabras en alemán (`ADR-078 §7.3`, sin CA) y el comportamiento con un lector de pantalla (antes de cerrar `1.17`).

El test de plantillas de §3.3 prohíbe además el PHP sin escapar (`<?`, `echo` en `@php`, `HtmlString`, `Htmlable`) e incluir desde una plantilla de PDF vistas que no sean `pdf.*`, y comprueba también las vistas de otras carpetas que usan una vista `pdf` (#1021). Afecta a quien escriba las plantillas de `1.17-a`.
