# REQ-SEED · Datos de demostración · Funcional

| Campo | Valor |
|-------|-------|
| Código | `REQ-SEED` (`docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md §5.53`) |
| Paso del plan | `1.15b`, habilitante. Va después de `1.15a` (los centros de demostración nacen con la capa visual nueva) |
| Prioridad | MUST (`ADR-030`: sin datos sintéticos no se puede desarrollar) |
| Fase | 1 |
| Depende de | Según el requisito: `CORE`, `CURSO`, `ALUM`, `RRHH`. **`RRHH` no está implementado** (§0.2). Dependencias reales de `1.15b`: `Core`, `Auth`, `Curso`, `Acad`, `Alum`, `FamUnit`, `Prl` y `Backoffice` (aprovisionamiento) |
| Esencial | No aplica: se propone que no sea un módulo del catálogo (`OPEN-SEED-01`) |
| Naturaleza | Herramienta interna. **No se despliega en producción** (`§5.53`) |
| Estado | **APROBADO (2026-12-23, el usuario), con la revisión de vigencia §16 y sus cuatro entregas; decisiones en §17, que prevalecen sobre «abierta» o «PROPUESTO» en el resto del texto.** Historia: PROPUESTO (2026-11-12; correcciones de la revisión `C3` el 2026-11-13). **Decididas por el usuario (2026-11-12)**: `OPEN-SEED-01`, `-02`, `-03` y `-06`; el resto de §13 sigue abierto. **Revisión de vigencia del 2026-12-23 en §16**: donde §16 y el resto difieran, prevalece §16. **La purga y la medición, llamadas `1.15b-c` hasta esa fecha, son ahora `1.15b-d`** |
| **Clasificación del paso** | **crítico** las cuatro entregas (`ADR-069 §4.2`), motivo por entrega en §11 |
| Decisiones vinculantes de partida | `ADR-020`, `ADR-029`, `ADR-030`, `ADR-033`, `ADR-034`, `ADR-035`, `ADR-039`, `ADR-045`, `ADR-048`, `ADR-057`, `ADR-060`, `ADR-066`, `ADR-068`, `ADR-076`. `ADR-080` (staging, **ACEPTADA** el 2026-11-14; `OPEN-STG-09` decidida allí), `ADR-098` (notas en `docs/pendiente/`). Sigue en `PROPUESTA`: `ADR-077` (purga de tenant). Contraste en §16 |

## 0. Resumen y avisos previos

### 0.1 Qué es

Un generador de consola que crea tres centros ficticios completos con datos sintéticos, de forma reproducible a partir de una semilla, para desarrollar, medir rendimiento, probar permisos y aislamiento con casos verosímiles y hacer demostraciones. Se construye **por bloques**: `1.15b` entrega los bloques de los módulos que existen hoy y cada paso posterior del plan añade el suyo (§6.3).

Precedentes que sustituye o absorbe:

- `seed/` (Python, biblioteca estándar): genera JSON, no escribe en la base. Contiene la lógica de dominio y los catálogos que se portan (`seed/README.md`, «Paso a Laravel»). Su destino tras `1.15b` es `OPEN-SEED-16`.
- `apps/api/tests/Support/e2e-real-tenant.php`: crea centros de usar y tirar para el E2E real y el escaparate de la landing. **No se sustituye**: sigue siendo el soporte del E2E. `1.15b` le hace un único cambio: marcar como sintéticos los centros que crea (`RN-SEED-08`).

### 0.2 Avisos que el usuario debe conocer antes de aprobar

1. **Dependencia no implementada: `RRHH`.** `REQ-SEED-003` pide plantilla completa con jornadas, contratos y personal de empresa externa. No existe `Employee` ni nada de `REQ-RRHH` (fase 2). En `1.15b` solo se puede representar al personal como persona con cuenta y rol predefinido. La parte de plantilla que exige `RRHH` se difiere a su bloque (`OPEN-SEED-06`, bloqueante de alcance).
2. **Contradicción entre `REQ-SEED-005` y una regla ya implementada.** `REQ-SEED-005` exige documentos de identidad con dígito de control deliberadamente incorrecto. `Core` valida el dígito de control de `dni`/`nie` (`RN-CORE-90` a `-93`, `PersonDocumentRules`) en el alta y **revalida el par resultante en cada edición**. Un documento con dígito inválido solo puede escribirse por debajo de esa validación, y la persona resultante no se podría editar desde la aplicación (cualquier `PATCH` devolvería `422`). El precedente E2E lo esquivó con `pasaporte` ficticio (`REQ-PRL/operacion.md`). **Decidido por el usuario (2026-11-12, `OPEN-SEED-03` = A)**: pasaporte ficticio para casi todas las personas y un grupo pequeño y fijo con `dni`/`nie` de dígito inválido. Esa decisión **se aparta del texto vigente de `REQ-SEED-005` y de `CLAUDE.md §11`**: §14 deja el texto exacto propuesto para ambos, que se aplica solo con aprobación del usuario. **Hecho comprobado el 2026-11-13, no visto al decidir**: `apps/api/config/core.php` (`documents.validate_check_digit`, variable `CORE_VALIDATE_DOCUMENT_CHECK_DIGIT`, decisión `OPEN-CORE-06 (b)`) permite apagar la validación del dígito de control **por entorno**, y `production` la fuerza a `true` sin excepción (`CoreServiceProvider::boot()`, `DocumentValidationConfigTest`); existe justo para `REQ-SEED-005`. Por tanto: en `local`, CI y E2E (`APP_ENV=local` o `testing`) se puede sembrar `dni`/`nie` inválidos para todas las personas apagando ese conmutador, y la persona sí es editable; **en staging (`APP_ENV=production`, `ADR-080`) no**, y ahí rige `OPEN-SEED-03` = A. El usuario, informado de esto, **mantuvo `OPEN-SEED-03` = A** para todos los entornos (2026-11-13). La opción C de `§13` («relajar la validación en centros sintéticos») sigue desaconsejada: el conmutador es por entorno, no por centro.
3. **(Obsoleto en parte desde 2026-12-23: asistencia y calificaciones ya existen, §16.2 y §16.3.)** **`REQ-SEED-004` casi entero queda fuera de `1.15b`** porque sus módulos no existen: asistencia (`1.13`), calificaciones (`1.16`), convivencia, comunicaciones (`1.19`), transporte, cuotas, becas y facturación. También NEAE (`REQ-SEED-002`): no hay tabla de categoría especial y `AR-09` es un cable trampa. Entran con el bloque de cada módulo (§6.3). El paso `1.15b` del plan dice «datos operativos»: con lo construido hoy, el único dato operativo disponible son horarios y asignación docente (`Acad`) y, si se aprueba, movimientos de puerta (`OPEN-SEED-13`).
4. **No existe hoy ninguna marca de «sintético» en el esquema** (búsqueda en `apps/api` sin resultados). `REQ-SEED-005` y la guarda de `REQ-SEED-006` («detecta datos no sintéticos») la necesitan: `OPEN-SEED-02`, bloqueante, toca la tabla de plataforma `tenants`.
5. **No hay purga física de un centro en la aplicación.** Las tablas con `tenant_id` no tienen cascada y el rol de plataforma no puede borrar de las de solo anexar; el E2E purga con el superusuario del contenedor de desarrollo desde un guion de *shell*. El «comando complementario de purga» de `REQ-SEED-006` depende de esa decisión (`ADR-077`, en `PROPUESTA`): `OPEN-SEED-04`, bloquea solo la entrega `1.15b-c`.

## 1. Alcance

### 1.1 Entra en `1.15b`

| Requisito | Qué entra | Entrega |
|---|---|---|
| `REQ-SEED-001` | Tres perfiles de centro (concertado con 0-3 privado, público, privado), cada uno con subdominio, color de marca, curso y calendario, y módulos contratados distintos | `-a` |
| `REQ-SEED-002` | 300-1.200 alumnos por centro, distinto en cada uno; reparto por etapa, curso y líneas; edades coherentes y repetidores; altas y bajas a mitad de curso; unidades familiares variadas, custodia compartida y restricción judicial; consentimiento de imagen en los tres estados; idioma preferido entre los cuatro | `-b` |
| `REQ-SEED-003` | Personal **con cuenta**: equipo directivo, docentes (tutores y especialistas), administración y conserjería, con los roles predefinidos existentes | `-a` |
| `REQ-SEED-004` | Horarios y asignación docente (`Acad`), pases de lista, notas de la primera evaluación y movimientos de puerta (§16.3) | `-a`, `-b`, `-c` |
| `REQ-SEED-005` | Convención de datos sintéticos completa, con verificación automática (§4.3) | `-a`, `-b` |
| `REQ-SEED-006` | Comando con parámetros, semilla reproducible, bloqueo en producción, ejecución por lotes en cola con progreso, purga, base de las mediciones | `-a`, `-b`, `-c` |

### 1.2 No entra (y por qué)

| Qué | Motivo | Cuándo |
|---|---|---|
| Jornadas, contratos, personal subcontratado, puestos sin cuenta (cocina, limpieza, mantenimiento, monitores, enfermería) | Exige `REQ-RRHH` | Bloque `rrhh` |
| NEAE en tabla separada | No existe la tabla ni el mecanismo de categoría especial (`ADR-044 §4.4`) | Bloque `neae` |
| Cierre y publicación de una evaluación | `1.15b-c` no siembra el cierre ni la publicación de `1.16-b`, ni lo añadido por `1.18-a2`; pendiente de una entrega posterior (asistencia y notas **sí entran**, §16.3) | Ampliación del bloque `calif` |
| Convivencia, comunicaciones | Sin implementar | Bloques `conv`, `com` |
| Transporte, cuotas 0-3, becas, facturación, IBAN de prueba | `REQ-TRAN`, `REQ-FIN`, `REQ-BEC` en fase 2 | Bloques propios |
| Cualquier *endpoint* HTTP, pantalla o permiso | El requisito pide un comando de consola. Lanzar el generador desde el backoffice no está en el documento | No previsto |
| Pruebas de carga (`RNF-PERF-008`) | El generador es su base, no las pruebas | Paso propio |
| Datos reales, importados o anonimizados | Prohibido (`ADR-030`, `CLAUDE.md §11`). La anonimización de una copia real no es un dato sintético | Nunca |

## 2. Actores y roles implicados

- **Operador de consola**: quien ejecuta el comando dentro del contenedor de la API en un entorno permitido. No es un usuario de la aplicación; no hay sesión ni permiso (`permisos.md`).
- **Trabajador de cola `worker`** (ver `RN-SEED-35`): ejecuta los lotes.
- **Cuentas sintéticas** de cada centro: reciben roles predefinidos (`permisos.md §3`). Son el resultado, no actores del generador.

## 3. Flujos principales

### 3.1 Generar (`demo:seed`)

1. El operador ejecuta el comando con perfiles, semilla, volumen y bloques (`api.md §2`).
2. **Guardas** (`RN-SEED-01` a `-07`), antes de cualquier escritura. Si alguna falla, el comando termina con código distinto de cero, un mensaje que dice qué guarda falló, y no escribe nada.
3. Se valida la entrada completa (perfiles conocidos, bloques conocidos y con sus dependencias, semilla entera, slugs libres, contraseña conforme a `RN-SEED-30`). Un error aquí tampoco escribe nada.
4. Se crea la ejecución (`seed_runs`, estado `pendiente`) con sus parámetros. *(ajuste de diseño en 1.15b-a T1)* Aquí solo se crea `seed_runs`: las filas de `tenants`, `seed_run_tenants` y los bloques (`seed_run_blocks`) se insertan después, en una sola transacción de `pgsql_platform` (se implementa en T2), porque `seed_run_tenants.affected_tenant_id` necesita el centro ya creado (`datos.md §1.4`).
5. Por cada perfil, el bloque `centros` **inserta él mismo la fila de `tenants`** por la conexión de plataforma, con `is_synthetic = true` **en el mismo `INSERT`** (`RN-SEED-09`), y después llama a la superficie pública de aprovisionamiento de `Core` (`TenantProvisioner::provision`, `ADR-048`) con ese `Tenant` ya creado; por último contrata sus módulos. Motivo: `ADR-048` no crea la fila (`TenantProvisioner` recibe un `Tenant` existente); quien la crea en la aplicación es `Backoffice\TenantLifecycleService::create()`/`clone()` (`Tenant::create` en las líneas ~80 y ~260, comprobado el 2026-11-13), que exige un `PlatformAdmin` como actor y registra transición y `admin_action_log`, y que el generador de consola no tiene. Es el mismo camino que ya sigue `e2e-real-tenant.php` (crea la fila y llama a `TenantProvisioner::provision`). **Es una ampliación de `REQ-BO`, aprobada con esta especificación** (`RN-SEED-44`): una segunda vía de alta de centros, fuera del backoffice, solo para centros sintéticos y solo en entornos permitidos.
6. Se encolan los lotes de los demás bloques en orden de dependencias (§6.2). Cada lote fija el contexto del centro, repite las guardas, escribe en una transacción y anota su resultado y sus recuentos.
7. El comando informa del identificador de la ejecución y termina; el progreso se consulta con `demo:status`. Con la opción síncrona (`OPEN-SEED-15`) espera y muestra el progreso.
8. Al completarse todos los bloques de todos los centros, la ejecución pasa a `completada`, se calcula la huella del conjunto (`RN-SEED-23`) y se ejecuta el verificador de la convención sintética (§4.3). Si el verificador falla, la ejecución queda `fallida`.

### 3.2 Consultar progreso (`demo:status`)

Muestra, por ejecución, centro y bloque: estado, lotes hechos y totales, recuentos, duración y último error. Solo lectura.

### 3.3 Ampliar (`demo:seed --blocks=…` sobre una ejecución existente)

Cuando un paso posterior añade un bloque, se ejecuta ese bloque sobre los centros de una ejecución `completada`, sin regenerar lo anterior. La semilla de un bloque se deriva de la semilla de la ejecución, del perfil y del código del bloque (`RN-SEED-21`), de modo que añadir un bloque no cambia los datos de los ya generados.

### 3.4 Purgar (`demo:purge`)

1. Guardas (las mismas; además `RN-SEED-40` a `-43`).
2. El operador indica una ejecución o un centro y confirma escribiendo su slug.
3. Se retiran las filas de todas las tablas con `tenant_id` de ese centro, los objetos de su prefijo en el almacén, sus claves de caché y la fila de `tenants`. El mecanismo de las filas es `OPEN-SEED-04`. **Los objetos del almacén** se retiran calculando el prefijo del centro **solo** con la función de prefijo de `RN-STO-09` (`REQ-CORE/almacen-objetos.md`, entrega `S-2`) y, cuando exista, por la interfaz de borrado por prefijo de `ADR-077 §5.6`; nunca componiendo la ruta a mano ni llamando a `Storage` directamente (`RN-STO-04`). Revisión `C3-08`.
4. Se anota la purga en la ejecución (`purgada`) con recuentos por tabla.

### 3.5 Medir (§10)

No es un flujo del generador: es el uso del conjunto generado para las mediciones pendientes de pasos anteriores.

## 4. Reglas de negocio

### 4.1 Bloqueo y seguridad (`REQ-SEED-006`)

- **RN-SEED-01** El generador y la purga solo se ejecutan si el entorno de la aplicación está en una **lista cerrada de entornos permitidos**. Se comprueba por lista de permitidos, no por lista de prohibidos: `production`, un valor desconocido o vacío se rechazan igual. Lista: `local` y `testing`; `staging` solo si se aprueba (`OPEN-SEED-05`).
- **RN-SEED-02** No existe parámetro, variable de entorno, opción ni confirmación interactiva que permita saltar `RN-SEED-01` ni `RN-SEED-03`. Un test lo comprueba sobre la firma de los comandos y sobre el comportamiento (`CA-SEED-003`).
- **RN-SEED-03** El generador se niega a ejecutarse si detecta **datos no sintéticos** en la base. Definición propuesta (`OPEN-SEED-07`): existe al menos un centro sin la marca de sintético. El mensaje dice cuántos y sus slugs, y no escribe nada.
- **RN-SEED-04** El código del generador **no forma parte de la imagen de producción** (`OPEN-SEED-01` = A, decidida): en producción el comando no existe. **Ruta fijada** (revisión `C3-07`): todo el código del generador —comandos, trabajos de lote, bloques, catálogos y verificador— vive bajo **`apps/api/tests/Support/Seed/`**. Esa ruta ya queda fuera de la imagen por la línea `tests/Support` de `apps/api/.dockerignore` (comprobado el 2026-11-13: es su única línea efectiva); el tramo T1 de `1.15b-a` amplía el comentario de ese fichero para nombrar también el generador. Ni `app/` (entraría en la imagen y bajo `AR-17`) ni un `tools/` fuera de `apps/api` (fuera del contexto de construcción y del contenedor de desarrollo). Cómo se registran los comandos y se resuelven las clases de esa ruta solo fuera de producción (autocarga de desarrollo, proveedor condicionado al entorno) lo fija el *briefing* de `explorer` de T1, sin añadir nada a `app/` salvo, si hiciera falta, un registro condicionado que no referencie clases inexistentes en la imagen. Las guardas en ejecución se mantienen igualmente (defensa en profundidad): la ausencia del código no sustituye a `RN-SEED-01`.
- **RN-SEED-05** Solo se ejecuta por consola. No hay ruta HTTP, tarea programada ni disparador que lo invoque.
- **RN-SEED-06** Las guardas se evalúan en el comando **y al comienzo de cada lote en cola**. Un lote que no las supera se marca `fallido` y no escribe.
- **RN-SEED-07** Las guardas se evalúan antes de leer cualquier otro parámetro que pueda escribir, y antes de `platform:sync-registry` o cualquier otra orden con efectos.
- **RN-SEED-08** `e2e-real-tenant.php` marca como sintéticos los centros que crea, en **todos** sus modos (hoy normal, `door`, `door academico`, `alum`, `inf` y `showcase`). Sin esto, `RN-SEED-03` bloquearía el generador en cualquier base de desarrollo con un centro de E2E. Es el único cambio a ese guion.
- **RN-SEED-09** La marca de sintético se fija **al crear el centro** y no se puede cambiar después, ni de sintético a real ni al revés (`datos.md §1.1`). Ninguna pantalla ni *endpoint* del backoffice la escribe.
- **RN-SEED-10** El generador no envía correos, SMS ni notificaciones, ni encola trabajos de otros módulos que los envíen. Las cuentas nacen activas sin invitación. Un test lo comprueba con el correo simulado (`CA-SEED-014`).
- **RN-SEED-11** El generador no hace ninguna petición de red saliente (ni servicios de nombres, ni imágenes, ni generadores externos).

### 4.2 Aislamiento y escritura (`INV-001`, `INV-003`, `INV-007`)

- **RN-SEED-12** Todo dato de un centro se escribe dentro del contexto de ese centro (`TenantContext::runFor`) y por la **conexión de tenant**, con RLS activa. El generador no usa el rol propietario ni un superusuario para escribir datos de negocio. Únicas escrituras de plataforma: crear el centro, sus suscripciones de módulo y las tablas `seed_*`.
- **RN-SEED-13** Un lote pertenece a un único centro. Ningún lote, transacción ni consulta del generador abarca dos centros.
- **RN-SEED-14** La escritura va por los **modelos y factorías** de cada módulo (`database/factories/…`, que `REQ-ALUM funcional.md §7.5` dejó preparadas) o por sus servicios de dominio, de modo que los observadores de auditoría (`INV-003`) y los disparadores (`academic_year_write_guard`, tablas de solo anexar) actúan como en una escritura normal. Prohibido el SQL de inserción masiva que los salte. Qué bloque usa servicio y cuál factoría lo fija el briefing de `explorer` de cada tramo; el criterio es: servicio de dominio cuando exista y no envíe comunicaciones; factoría en caso contrario.
- **RN-SEED-15** Toda escritura del generador queda en `audit_logs` del centro como cualquier otra, con el `actor_type` de `OPEN-SEED-14` (propuesto: `console`, valor ya existente en `ADR-039`). El generador no añade valores al vocabulario de auditoría.
- **RN-SEED-16** La ejecución, sus parámetros, su resultado, sus recuentos y su purga quedan registrados en `seed_runs` (`datos.md`): es el rastro de qué hizo el generador, cuándo y con qué semilla.
- **RN-SEED-17** Un curso académico cerrado no se escribe (`ADR-057`). Si un bloque futuro necesita histórico de cursos cerrados, crea los datos con el curso activo y lo cierra después por el flujo de `REQ-CURSO`; nunca siembra como propietario. En `1.15b` solo se genera el curso activo (`OPEN-SEED-17`).
- **RN-SEED-18** El generador vive fuera de `app/Modules` y no añade ninguna excepción a las listas cerradas de los tests de arquitectura. Si un tramo necesitara ampliarlas, para y lo reporta.
- **RN-SEED-44** (ampliación de `REQ-BO`, aprobada con esta especificación; revisión `C3-06`) La fila de `tenants` de un centro sintético la inserta el bloque `centros` por la conexión de plataforma, con `is_synthetic = true` en el propio `INSERT`, `status` de alta y slug de la lista cerrada de `RN-SEED-26`; a continuación llama a `TenantProvisioner::provision` (`ADR-048`). No usa `Backoffice\TenantLifecycleService` ni ningún código de `Backoffice` (`INV-007`; el generador no tiene `PlatformAdmin` que figure como actor). Consecuencias que se aceptan: el alta de un centro sintético no deja transición en `tenant_lifecycle_events` ni fila en `admin_action_log`; su rastro es `seed_runs`/`seed_run_tenants` (`RN-SEED-16`). El alta del backoffice **no cambia**: sigue insertando sin la columna, que toma su valor por defecto `false`. Que el `status` inicial y las comprobaciones de slug reservado del backoffice se repliquen o se invoquen por una interfaz pública lo fija el *briefing* de `explorer` del tramo T2 de `1.15b-a`; si exigiera tocar `Backoffice`, el tramo para y lo reporta.
  - *(1.15b-a)* Los slugs reservados del backoffice **no** se comprueban al generar: los slugs salen de la lista cerrada `demo-*` de los perfiles.

### 4.3 Convención de datos sintéticos (`REQ-SEED-005`)

- **RN-SEED-19** Convención, verificada por un verificador automático que se ejecuta al final de cada ejecución y en la suite (porta `seed/verificar.py`):

| Elemento | Regla | Comprobación |
|---|---|---|
| Centros | Nombre explícitamente ficticio (`Colegio Demo Uno`, `CEIP Demo Dos`, `Colegio Demo Tres`); slug con prefijo reservado `demo-` | Nombre y slug en lista cerrada |
| Personas | Nombres y apellidos de catálogos propios con localización española (portados de `seed/catalogos.py`) | Ninguno fuera del catálogo |
| Correos | Solo `@example.com` y `@example.org`, de acceso y de contacto | Cero filas fuera de esos dominios |
| Teléfonos | Rangos no asignables a personas reales. **El rango concreto se verifica con fuente primaria antes de implementar** (§15) | Todos dentro del rango |
| Documentos de identidad | `OPEN-SEED-03` = A (decidida): `pasaporte` ficticio con prefijo reconocible para casi todas las personas; un grupo pequeño y fijo por centro con `dni`/`nie` de dígito de control inválido, escrito por debajo de la validación y documentado como no editable hasta corregir el documento | Ningún `dni`/`nie` con dígito de control válido; todo `pasaporte` con el prefijo ficticio; el grupo de `dni`/`nie` existe y tiene el tamaño fijado |
| Direcciones | Vías inexistentes en municipios reales | Vía de catálogo ficticio |
| Fotografías | Ninguna, o marcadores sin rostro generados por el propio generador (`OPEN-SEED-12`). Nunca fotos de personas reales ni de bancos de imágenes | Ningún fichero de imagen de origen externo en el repositorio |
| Fechas de nacimiento | Sintéticas, coherentes con el curso | Edad dentro del rango del curso, salvo repetidores |
| Marca | Todo registro generado es distinguible como sintético (`OPEN-SEED-02`) | Todo centro generado lleva la marca |

*(implementado en 1.15b-a T3)* El generador **no escribe ningún teléfono**: no se ha verificado con fuente primaria ningún rango no asignable (§15, punto 4), y el verificador rechaza cualquier `contact_phone`. Tampoco escribe direcciones ni fotografías en los bloques de `-a`. El grupo con `dni`/`nie` de letra incorrecta son las dos cuentas de conserjería de cada centro (uno y uno); el resto, pasaporte con prefijo `DEMO`. La edad de los alumnos se comprobará con su bloque (`-b`).

- **RN-SEED-20** Datos de menores (`INV-008`): no hay interesado real, así que no hay tratamiento de datos personales. El generador sí crea, coherentes, los registros que los módulos exigen para un menor (vínculos de tutor con representación legal verificada, decisiones de consentimiento de imagen), porque sin ellos el dato no sería verosímil ni probaría las reglas. Ninguna de esas filas es un consentimiento real y los textos legales de demostración lo dicen de forma visible (`OPEN-SEED-11`).

### 4.4 Reproducibilidad (`REQ-SEED-006`)

- **RN-SEED-21** Una única semilla entera por ejecución. De ella se deriva una subsemilla por (perfil, bloque, lote). Ningún generador de números aleatorios se comparte entre lotes: el orden en que la cola ejecute los lotes no cambia el resultado.
- **RN-SEED-22** Ninguna fuente de azar fuera de la semilla: ni reloj, ni azar del sistema, ni orden de filas sin `ORDER BY`. Las fechas del conjunto son relativas al **curso académico de referencia**, que es un parámetro de la ejecución y se guarda con ella; no a la fecha del día.
- **RN-SEED-23** «El mismo conjunto» se define por una **huella**: resumen criptográfico de una exportación canónica y ordenada de los datos de negocio generados, **excluidos** identificadores internos, `public_id`, marcas de tiempo de sistema, *hashes* de contraseña y secretos. Misma semilla, mismos perfiles, mismo volumen, mismo curso de referencia y misma versión del generador producen la misma huella. La huella se guarda en `seed_runs`.
- **RN-SEED-24** El generador tiene una **versión** propia, que se guarda en cada ejecución. Un cambio que altere los datos de un bloque existente para la misma semilla sube la versión y se anota en `docs/pendiente/changelog/` (`ADR-098`).
- **RN-SEED-25** Los catálogos (nombres, vías, materias por etapa) son ficheros de datos del propio generador, no los de una biblioteca externa cuyo contenido cambie entre versiones. Si se usa una biblioteca de datos ficticios, solo como apoyo y nunca como fuente de lo que entra en la huella.

### 4.5 Perfiles y volumen (`REQ-SEED-001`, `-002`)

- **RN-SEED-26** Tres perfiles, definidos en el código del generador (`OPEN-SEED-19`):

| Clave y slug | Nombre | Régimen | Particularidad |
|---|---|---|---|
| `demo-concertado` | Colegio Demo Uno | Concertado | Etapas obligatorias concertadas; primer ciclo de Infantil 0-3 en régimen privado (`ADR-020`) |
| `demo-publico` | CEIP Demo Dos | Público | Sin facturación de enseñanza |
| `demo-privado` | Colegio Demo Tres | Privado | Todas las etapas |

  El régimen por etapa se escribe siempre: `Acad` ya lo modela (`regime` en la etapa, comprobado el 2026-12-23).
- **RN-SEED-27** Cada centro tiene un conjunto de módulos contratados distinto, para probar `RMOD-008` y `RMOD-009`. Reparto propuesto con los módulos no esenciales existentes: `OPEN-SEED-08`. Las suscripciones las escribe la conexión de plataforma con motivo (`RMOD-002`), respetando `depends_on`.
- **RN-SEED-28** Número de alumnos por centro: entero en [300, 1.200] derivado de la semilla, **distinto en los tres**. Volúmenes: `full` usa todo el rango; `reduced` (día a día, `ADR-030`) acota a la parte baja del rango, sin bajar de 300 [DERIVADA: el requisito fija 300 como mínimo y `ADR-030` pide 300 para el día a día]. Un volumen de medición por encima de 1.200 es `OPEN-SEED-10`.
- **RN-SEED-29** Distribuciones mínimas que todo conjunto contiene, sea cual sea la semilla (lo comprueba el verificador): al menos un repetidor por etapa con repetición posible; altas y bajas a mitad de curso; unidades biparentales, monoparentales, con hermanos y con custodia compartida; **al menos un caso con restricción judicial de acceso** por centro (`REQ-FAM-UNIT-002`); los tres estados de consentimiento de imagen en ambos niveles; los cuatro idiomas preferidos.

### 4.6 Cuentas y contraseñas

- **RN-SEED-30** Ninguna contraseña de una cuenta sintética está escrita en el repositorio, ni en código, ni en documentación, ni en ejemplos de `.env`. Origen, por entorno (`OPEN-SEED-05`):
  - `local` y `testing`: si no se define la variable de `operacion.md §1`, el generador crea una contraseña aleatoria por ejecución y la muestra **una vez** por la salida estándar. No se guarda en `seed_runs` ni en ningún registro.
  - cualquier otro entorno permitido: la variable es **obligatoria** y viene del gestor de secretos; si falta, el comando se niega. Nunca hay valor por defecto.
- **RN-SEED-31** La contraseña cumple `PasswordPolicy` (`REQ-AUTH`, la interfaz se expuso para esto). Una que no la cumpla se rechaza antes de escribir nada.
- **RN-SEED-32** La salida del comando nunca imprime una contraseña que venga de la variable de entorno.
- **RN-SEED-33** MFA de las cuentas cuyo rol lo exige (`REQ-AUTH-003`): `OPEN-SEED-09`. Propuesto: exención temporal solo en `local`/`testing`, como hace el E2E; en cualquier otro entorno, ninguna exención.
- **RN-SEED-34** Las cuentas sintéticas reciben solo roles predefinidos (`permisos.md §3`). Ninguna recibe un permiso de categoría especial.

### 4.7 Ejecución (`INV-012`)

- **RN-SEED-35** Los bloques se ejecutan por lotes en la cola `long` (`worker-long`, `retry_after` de 900 s). El tamaño de lote se fija para que un lote termine muy por debajo de ese plazo en el equipo de desarrollo; se calibra en el primer tramo y se documenta en `operacion.md`.
  - *(cambio de 1.15b-a T3, **decidido por el coordinador de sesión el 2026-12-23, sin aprobación expresa del usuario; reversible**)* Los lotes van a la cola `default` de la conexión `database`, la que consume `worker` (`retry_after` de 180 s; `timeout` del trabajo, 60 s), **no** a `long`: `worker-long` no recibe a propósito las credenciales de plataforma que cada lote necesita (guardas y cierre de la ejecución). Sin cambios en `compose.yaml` ni en Quadlet.
- **RN-SEED-36** Un lote es atómico: sus datos y su anotación de «hecho» se confirman en la misma transacción. Reintentar un lote ya hecho no duplica nada; reintentar uno fallido parte de cero.
- **RN-SEED-37** El progreso es visible en todo momento (`demo:status`), por centro y bloque.
- **RN-SEED-38** Una ejecución fallida se puede reanudar: se reencolan solo los lotes no hechos, con las mismas subsemillas.
- **RN-SEED-39** Todo texto que el comando muestra pasa por el sistema de traducción (`INV-009`), en los cuatro idiomas, con el idioma de consola por defecto del proyecto. El contenido del centro traducible (`ADR-062`) se genera en los idiomas activos del centro.

### 4.8 Purga

- **RN-SEED-40** Solo se purga un centro que cumpla **las tres** condiciones: marca de sintético, slug con prefijo `demo-` y estar registrado en `seed_run_tenants` como creado por el generador. Precedente: la triple marca del escaparate en `e2e-real-tenant.php`.
- **RN-SEED-41** La purga nunca se ejecuta sin que el operador escriba el slug del centro. No hay purga «de todo» sin enumerar.
- **RN-SEED-42** La purga valida el `tenant_id` y el slug antes de usarlos y nunca construye SQL por concatenación (`CLAUDE.md §8`).
- **RN-SEED-43** Tras purgar se verifica que no queda ninguna fila con ese `tenant_id` en ninguna tabla que lo tenga (salvo `seed_run_tenants` y `seed_run_blocks`, que lo conservan sin clave foránea como rastro, `datos.md §1.4`-`§1.5`), ni objetos bajo su prefijo, y el resultado se anota en la ejecución. El prefijo, tanto para borrar como para verificar, sale de la función de prefijo de `RN-STO-09` (`REQ-CORE/almacen-objetos.md`) y el borrado va por la interfaz de borrado por prefijo de `ADR-077 §5.6` cuando exista; mientras no exista, por `TenantObjectStore` de `S-2`, nunca por `Storage` (`RN-STO-04`). Dependencia: `1.15b-c` va después de `S-2`; si `S-2` no está mezclada al empezar `1.15b-c` T1, el tramo para y lo reporta. La coordinación figura en la tabla de `REQ-CORE/almacen-objetos.md §10` (la añade la sesión orquestadora).

## 5. Casos límite y errores

| Caso | Comportamiento |
|---|---|
| Entorno no permitido | Código de salida distinto de cero, mensaje, cero escrituras (`RN-SEED-01`) |
| Existe un centro sin marca de sintético | Igual, con el recuento y los slugs (`RN-SEED-03`) |
| Ya existe un centro con el slug de un perfil | No se reutiliza ni se toca; el comando se niega y sugiere `demo:purge` si lo creó el generador |
| Módulo de un bloque no contratado en ese centro | El bloque se omite en ese centro y queda `omitido`, no `fallido` |
| Bloque pedido sin su dependencia | Rechazo en validación, antes de escribir |
| Sin trabajador de cola en marcha | El comando lo avisa (`core:queue-health` ya detecta la cola sin consumidor); la ejecución queda `pendiente` |
| Lote que supera el plazo de la cola | Se reintenta entero (`RN-SEED-36`); tras agotar reintentos, bloque y ejecución `fallida`, reanudable |
| Sin almacén S3 configurado y bloque con ficheros | Los ficheros se omiten y se anota; el resto del bloque se genera (`OPEN-SEED-12`) |
| La semilla no permite tres volúmenes distintos al primer intento | Se deriva de forma determinista el siguiente valor hasta que difieran |
| Dos ejecuciones simultáneas | La segunda se rechaza mientras haya una `pendiente` o `en_curso` (cerrojo en `seed_runs`) |
| Purga de un centro con la ejecución en curso | Rechazo |
| Límite de accesos por IP durante una demostración | No lo cambia el generador; es una medición pendiente (§10.3) |

## 6. Interacción con otros módulos

### 6.1 Principio

El generador es herramienta de desarrollo, no un módulo de negocio: no emite ni consume eventos de dominio y ningún módulo depende de él. Usa de cada módulo sus factorías y sus servicios (`RN-SEED-14`). Si un evento de dominio emitido al escribir tuviera un consumidor que envía comunicaciones, el bloque lo evita y lo declara (`RN-SEED-10`).

### 6.2 Contrato de bloque

Cada bloque declara: **código**, **módulo** del que depende (se omite si no está contratado en el centro), **bloques previos**, **división en lotes** y, por lote, qué genera a partir de su subsemilla. Además aporta: su parte del **verificador** (las distribuciones mínimas que garantiza), su parte de la **exportación canónica** para la huella y su entrada en la tabla de §6.3. Un bloque no lee datos de otro centro ni escribe fuera del suyo.

### 6.3 Bloques

**Los bloques `asistencia`, `calif` e `inf` entran en `1.15b` según §16.3, que además cambia el orden y la entrega de los de estas tablas.**

Bloques de `1.15b` (redacción de 2026-11-12):

| Bloque | Módulo | Contenido | Previos | Entrega |
|---|---|---|---|---|
| `centros` | `Core`, `Backoffice` | Centro marcado como sintético, ajustes iniciales, color de marca, módulos contratados, administrador | — | `-a` |
| `curso` | `Curso` | Curso académico activo de referencia y su calendario (lo que `REQ-CURSO` tenga construido) | `centros` | `-a` |
| `personal` | `Core`, `Auth` | Personas con cuenta y rol predefinido: dirección, jefatura, secretaría, docentes, conserjería. Idioma preferido repartido | `centros` | `-a` |
| `estructura` | `Acad` | Etapas, cursos, grupos (líneas según tamaño), materias, espacios, asignación docente, tutorías y horarios | `curso`, `personal` || `-b` |
| `alumnado` | `Alum` | Alumnos y matrículas en el curso activo, repetidores, altas y bajas a mitad de curso | `estructura` | `-b` |
| `familias` | `FamUnit` | Unidades, tutores (parte con cuenta y rol `tutor_legal`), vínculos, custodia compartida, revocación por restricción judicial, textos legales de demostración, decisiones de consentimiento en los tres estados, autorizados de recogida con documento ficticio | `alumnado` | `-b` |
| `puerta` | `Prl` | Movimientos de salida de un periodo (`OPEN-SEED-13`) | `familias` | `-c` |

*(implementado en 1.18-c)* Existe además `informes_infantil` (tras `estructura`, `inf`, `alumnado` y `familias`, solo en `demo-concertado`; usa la escala `CUAL` para el ciclo), con su verificador y su E2E `CA-INF-123`. *(implementado en 1.18-d)* Existe además `adaptacion_infantil` (tras `inf`, `alumnado` y `familias`, solo en `demo-concertado`; `datos.md §6`), con su verificador y su E2E `CA-INF-133`. *(implementado en 1.15b-b)* Existen `estructura`, `inf`, `alumnado` y `familias`, en ese orden de dependencias (`datos.md §6` dice qué siembra cada uno, los máximos por grupo y lo que el esquema no modela: repetidores y custodia compartida). *(implementado en 1.15b-c)* Existen además `asistencia`, `calif` y `puerta` (`datos.md §6`), que se pueden añadir a una ejecución `completada` con `--run` sin cambiar la huella de los anteriores (`CA-SEED-029`). *(implementado en 1.18-b)* Existe además `agenda_infantil` (tras `inf`, `alumnado` y `familias`, solo en `demo-concertado`; `datos.md §6`), con su verificador y su E2E `CA-INF-109` en `demo-seed-http-real.spec.ts`. Los tutores usan el correo `tutor{n}.{perfil}@example.com`. E2E de la entrega (`CA-SEED-015`, `-016`, `-017`, `-049`): `apps/web/e2e/demo-seed-http-real.spec.ts`; en ese mismo fichero, los de `1.15b-c` (`CA-SEED-050`, `-052` y las salidas de la puerta).

Bloques futuros (no se especifican aquí; cada uno entra en la especificación de su módulo, en una sección «Bloque de `REQ-SEED`», y en su definición de terminado):

| Bloque | Paso | Requisito de `REQ-SEED` que cubre |
|---|---|---|
| `inf` | `1.18` | `-001`, `-004`: 0-3 |
| `com` | `1.19` | `-004`: comunicaciones |
| `rrhh` | Fase 2 | `-003`: plantilla completa, jornadas, contratos, subcontratas |
| `neae`, `conv` | Fase 2 | `-002`, `-004`: categoría especial en tabla separada |
| `fin`, `bec`, `tran` | Fase 2 | `-004`, `-005` (IBAN de prueba) |

## 7. Descriptor del módulo

**No aplica**, si se aprueba `OPEN-SEED-01` = A: el generador no es un módulo del catálogo. Un descriptor lo materializaría en `modules` (`platform:sync-registry`) y lo haría contratable desde el backoffice y visible para un centro, lo que contradice «herramienta interna, no se despliega en producción». Sin descriptor no hay `name_key`, `depends_on`, `essential` ni *feature flags*.

## 8. Comportamiento con el módulo desactivado

**No aplica**: no es contratable. Lo que sí aplica es la regla inversa: un bloque cuyo módulo no está contratado en un centro se omite (§5).

## 9. Interfaz: *shell* del frontend

**No aplica**: sin pantallas, rutas, navegación ni bloques de panel. `apps/web` no cambia.

## 10. Medición con volumen

### 10.1 Qué se mide en `1.15b`: `STATE_SQL`

`ImageConsentService::STATE_SQL` (`REQ-FAM-UNIT`, `ADR-066 §5.2`) calcula el estado de consentimiento en cada consulta, sin caché. Quedó «sin probar con miles de alumnos» desde `1.14-b`. Tiene cuatro usos y un riesgo conocido por lectura del código:

| Uso | Consulta | Riesgo a comprobar |
|---|---|---|
| `GET /image-consents` | Página con `count(*) OVER ()`, `LIMIT`/`OFFSET` sobre el resultado completo | Se calcula el estado de **todos** los alumnos alcanzables para devolver una página |
| Informe (`exportRows`) | El mismo cálculo completo repetido por cada tramo de 1.000 filas | Coste que crece con el cuadrado del número de alumnos |
| `authorizedAmong` | Lista de identificadores como parámetro de *array* | Tamaño del parámetro con 1.200 alumnos |
| `statesOf` | Igual | Igual |

**Método propuesto:**

1. **Conjunto**: los tres centros generados a la vez con volumen `full` y una semilla fija anotada, de modo que la selectividad de `tenant_id` sea real y no la de una base con un solo centro. El centro medido es el de mayor número de alumnos; si `OPEN-SEED-10` se aprueba, además el volumen de medición.
2. **Datos que estresan la consulta**: el bloque `familias` genera, por alumno, uno o dos tutores con representación legal y, por tutor y nivel, entre una y cuatro decisiones sucesivas (cambios de opinión), más vínculos revocados y vínculos sin verificar. Es la forma realista de que `DISTINCT ON` y los filtros tengan trabajo.
3. **Condiciones**: estadísticas actualizadas tras la carga; conexión con el **rol de tenant y RLS activa** (medir con un superusuario cambia el plan y no mide lo que se ejecuta); caché caliente; base sin otra carga.
4. **Qué se registra por uso**: plan de ejecución con tiempos y *buffers*; mediana y percentil 95 de 30 ejecuciones; número de filas de `guardian_student_links` e `image_consent_decisions` del centro. Para el listado: primera página con cada ordenación admitida, filtro `state=pendiente`, y última página. Para el informe: duración total.
5. **Umbral**: `RNF-PERF-001`, percentil 95 por debajo de 200 ms en servidor para el listado. El informe va en cola y no tiene umbral de respuesta; se registra su duración.
6. **Dónde queda**: en `operacion.md §5.1` de este módulo (tabla de resultados con fecha, semilla, versión del generador y equipo) y una nota en `REQ-FAM-UNIT/operacion.md`.
7. **Qué pasa si no cumple**: **no se corrige en `1.15b`**. Se abre un issue contra `REQ-FAM-UNIT` con la severidad de `CLAUDE.md §5` y el plan de ejecución adjunto. `1.15b` mide; no optimiza código ajeno.
8. **Límite de validez**: `ADR-030` declara orientativas las cifras del equipo de desarrollo. El resultado detecta órdenes de magnitud y planes malos; el dimensionado se valida en el entorno de destino.

Quién lo ejecuta: `verificador`, con un guion de medición que escribe `implementer` en `1.15b-c`. No añade *endpoints* ni cambia `FamUnit`.

### 10.2 Otras mediciones que el conjunto habilita

Inventario de lo que pasos anteriores aplazaron a «`REQ-SEED` (`1.15b`)», localizado en el repositorio. Solo las tres primeras se proponen dentro de `1.15b-c`; el resto, como issue (Baja) por medición, para no desbordar los tres tramos.

| Medición | Origen | En `1.15b-c` |
|---|---|---|
| `STATE_SQL` | `memory.md`, `1.14-b` | Sí |
| `GET /users`: ¿hace falta índice de búsqueda por texto? | `REQ-CORE/datos.md §A.7` | Sí |
| `GET /me`: coste de `PermissionResolver::decideAll` | `REQ-CORE/operacion.md §11.2` | Sí |
| `student_movements` sin particionar (~180.000 filas por curso con 1.000 alumnos) | `REQ-FAM-UNIT/datos.md §8.6` | Solo si entra el bloque `puerta` |
| `MAX_CURSOR_ROWS = 1000` | `ADR-054`, `apps/web/src/data-table/constants.ts` | Issue |
| Límite de 10 accesos por minuto e IP | `REQ-AUTH/operacion.md §6` | Issue (es prueba de carga) |
| `AUTH_NEW_DEVICE_ALERTS_PER_DAY = 5` | `REQ-AUTH/operacion.md §B.2.1` | Issue |
| Índices de filtros múltiples de `Core` | `REQ-CORE/datos.md` | Issue |

### 10.3 Lo que el generador no puede medir

Concurrencia y picos (`RNF-PERF-002`, `-008`): requieren una herramienta de carga, que sería una dependencia nueva (`CLAUDE.md §1`) y un paso propio.

## 11. Entregas y tramos

`1.15b` no cabe en tres tramos de `implementer` (`CLAUDE.md §2.7`). Se parte en cuatro entregas (repartición PROPUESTA el 2026-12-23; sustituye a la de tres), cada una con tres tramos secuenciales y su PR. E2E de cada una en §16.5:

| Entrega | Contenido | Tramos | Clasificación |
|---|---|---|---|
| **`1.15b-a` Cimientos** | Antes de T1: `db-reviewer` revisa el diseño de las migraciones (`datos.md §1.5`). T1: migraciones (`is_synthetic`, tablas `seed_*`, RLS y `GRANT` de `seed_run_blocks`), guardas, marca en `e2e-real-tenant.php`. T2: `demo:seed` y `demo:status`, cola y modo síncrono, semilla y subsemillas, huella por bloque, bloque `centros`. T3: bloques `curso` y `personal`, contraseñas, verificador, *spec* y guion de E2E | 3 | **crítico**: migraciones, `GRANT` y RLS; tabla de plataforma; cuentas, contraseñas y exención de MFA |
| **`1.15b-b` Centro completo** | T1: bloque `estructura` (con períodos lectivos y escalas). T2: bloques `inf` y `alumnado`, en ese orden. T3: bloque `familias` y *specs* de E2E | 3 | **crítico**: datos con forma de datos de menores y de terceros; vínculos revocados |
| **`1.15b-c` Datos operativos** | T1: bloque `asistencia`. T2: bloque `calif` y `puerta` (`OPEN-SEED-13`). T3: ampliación por bloque (§3.3), volumen `full`, *specs* de E2E | 3 | **crítico**: mismos motivos; escribe en tablas de solo anexar |
| **`1.15b-d` Purga y medición** | T1: `demo:purge` según `OPEN-SEED-04`, con su E2E. T2: guion de medición y resultados de §10. T3: destino de `seed/` (`OPEN-SEED-16`) y documentación | 3 | **crítico**: borrado físico por encima de RLS y de tablas de solo anexar |

`1.15b-d` no empieza hasta decidir `OPEN-SEED-04` y mezclar `S-2`. Las demás son útiles sin la purga: en desarrollo la base se puede recrear, que es lo que se hace hoy.

Para cada tramo, la sesión pasa a `implementer` solo las secciones que necesita y el briefing de `explorer`, con las comprobaciones pendientes de §15.

## 12. Criterios de aceptación

Formato Dado/Cuando/Entonces. Cada uno tiene un test que cita su ID (`INV-015`).

### 12.1 Bloqueo (`REQ-SEED-006`)

- **CA-SEED-001** *Dado* el entorno `production`, *cuando* se ejecuta `demo:seed` con cualquier combinación de parámetros, *entonces* termina con código distinto de cero, no crea ninguna fila en ninguna tabla y no encola ningún trabajo.
- **CA-SEED-002** *Dado* un entorno con un nombre que no está en la lista de permitidos (desconocido o vacío), *cuando* se ejecuta `demo:seed` o `demo:purge`, *entonces* el resultado es el de `CA-SEED-001`.
- **CA-SEED-003** *Dado* el código de los comandos, *cuando* se inspeccionan sus opciones y las variables de entorno que leen, *entonces* ninguna desactiva ni relaja las guardas; y *dado* cualquier valor de cualquier opción existente, *cuando* se ejecuta en `production`, *entonces* se niega igual.
- **CA-SEED-004** *Dado* un entorno permitido y un centro sin marca de sintético, *cuando* se ejecuta `demo:seed`, *entonces* se niega, el mensaje indica cuántos centros no sintéticos hay, y no escribe nada.
- **CA-SEED-005** *Dado* un lote ya encolado, *cuando* el trabajador lo toma en un entorno no permitido o con un centro no sintético en la base, *entonces* el lote no escribe y queda `fallido`.
- **CA-SEED-006** *Dado* un entorno no permitido, *cuando* se ejecuta `demo:seed`, *entonces* no se ha ejecutado `platform:sync-registry` ni ninguna otra orden con efectos.
- **CA-SEED-007** (`OPEN-SEED-01` = A, `RN-SEED-04`) *Dado* `apps/api/.dockerignore`, *cuando* se analiza, *entonces* excluye `tests/Support` (y con ello `tests/Support/Seed/`); *y dado* el contexto de construcción de la imagen de producción con esas exclusiones aplicadas, *cuando* se busca `tests/Support/Seed`, *entonces* no está; *y dado* un contenedor de esa imagen, `php artisan list` no muestra `demo:seed`, `demo:status` ni `demo:purge` y arranca sin error. *Y dado* el código de `app/`, ninguna clase referencia un espacio de nombres de `tests/Support/Seed` sin comprobar antes que existe.
- **CA-SEED-008** *Dado* un centro creado por `e2e-real-tenant.php` en cualquiera de sus modos, *cuando* se consulta, *entonces* lleva la marca de sintético y no impide ejecutar `demo:seed`.
- **CA-SEED-009** *Dado* un centro existente, *cuando* se intenta cambiar su marca de sintético en cualquier sentido, por la conexión de plataforma o por la de tenant, *entonces* la base de datos lo rechaza.

### 12.2 Perfiles, volumen y contenido (`REQ-SEED-001` a `-004`)

- **CA-SEED-010** *Dado* un entorno permitido y una base sin centros reales, *cuando* se ejecuta `demo:seed` con los tres perfiles y termina, *entonces* existen tres centros con los slugs y nombres de `RN-SEED-26`, cada uno resoluble por su subdominio, con su color de marca, su curso activo y un conjunto de módulos contratados distinto de los otros dos.
- **CA-SEED-011** *Dado* ese conjunto con volumen `full`, *cuando* se cuentan los alumnos con matrícula viva por centro, *entonces* cada recuento está entre 300 y 1.200 y los tres son distintos.
- **CA-SEED-012** *Dado* un centro generado, *cuando* se ejecuta el verificador, *entonces* confirma todas las distribuciones mínimas de `RN-SEED-29`.
- **CA-SEED-013** *Dado* un centro generado sin el módulo `X` contratado, *cuando* un usuario con sesión pide un *endpoint* de `X`, *entonces* recibe `403` con `urn:pge:error:module-disabled`, y el bloque de `X` figura como `omitido` en la ejecución.
- **CA-SEED-014** *Dado* el correo simulado, *cuando* se ejecuta una generación completa, *entonces* no se ha enviado ni encolado ningún correo ni notificación.
- **CA-SEED-015** *Dado* un centro generado, *cuando* un docente sintético inicia sesión por HTTP real y pide sus grupos, *entonces* ve solo los de su asignación docente (E2E real).
- **CA-SEED-016** *Dado* el caso de restricción judicial generado, *cuando* el tutor revocado con cuenta pide los datos del alumno, *entonces* recibe la misma respuesta que si no existiera (`REQ-FAM-UNIT-002`).
- **CA-SEED-017** *Dado* un centro generado, *cuando* se consulta `GET /image-consents` filtrando por cada estado y nivel, *entonces* cada combinación devuelve al menos un alumno.
- **CA-SEED-018** *Dado* un centro generado, *cuando* se agrupan las personas por idioma preferido, *entonces* aparecen `es-ES`, `en`, `de` y `fr`.
- **CA-SEED-019** *Dado* un curso generado, *cuando* se compara la edad de cada alumno con la del curso en el que está matriculado, *entonces* es coherente, salvo en los marcados como repetidores, que tienen exactamente la edad esperada más los años repetidos.

### 12.3 Convención sintética (`REQ-SEED-005`)

- **CA-SEED-020** *Dado* un conjunto generado, *cuando* se buscan correos de acceso o de contacto fuera de `@example.com` y `@example.org`, *entonces* no hay ninguno.
- **CA-SEED-021** *Dado* un conjunto generado, *cuando* se valida el dígito de control de cada documento `dni`/`nie`, *entonces* ninguno es válido; *y cuando* se revisan los documentos `pasaporte`, *entonces* todos llevan el prefijo ficticio; *y* cada centro tiene el grupo fijo de personas con `dni`/`nie` de dígito inválido (`OPEN-SEED-03` = A).
- **CA-SEED-022** *Dado* un conjunto generado, *cuando* se revisan los teléfonos, *entonces* todos están en el rango no asignable documentado.
- **CA-SEED-023** *Dado* un conjunto generado, *cuando* se revisan los nombres de centro y los slugs, *entonces* están en la lista cerrada de `RN-SEED-26`.
- **CA-SEED-024** *Dado* el repositorio, *cuando* se revisan los ficheros que añade el generador, *entonces* no hay ninguna imagen de origen externo ni ninguna fotografía de una persona.
- **CA-SEED-025** *Dado* un conjunto generado, *cuando* un informe pregunta por los registros sintéticos, *entonces* puede distinguir todos los registros de los tres centros de los de cualquier centro no sintético.

### 12.4 Reproducibilidad

- **CA-SEED-026** *Dado* una semilla, unos perfiles, un volumen, un curso de referencia y una versión del generador, *cuando* se genera dos veces en bases vacías, *entonces* las dos huellas coinciden.
- **CA-SEED-027** *Dado* lo anterior con otra semilla, *cuando* se genera, *entonces* la huella es distinta.
- **CA-SEED-028** *Dado* una generación con los lotes ejecutados en orden distinto (un trabajador frente a ejecución en serie), *cuando* se comparan las huellas, *entonces* coinciden.
- **CA-SEED-029** *Dado* una ejecución `completada`, *cuando* se añade después un bloque nuevo, *entonces* la huella de cada bloque anterior no cambia.
- **CA-SEED-030** *Dado* una generación en dos fechas del calendario distintas con el mismo curso de referencia, *cuando* se comparan las huellas, *entonces* coinciden.

### 12.5 Aislamiento, auditoría y ejecución

- **CA-SEED-031** (`INV-001`) *Dado* los tres centros generados, *cuando* un usuario de uno pide por `public_id` un alumno, una unidad familiar o un usuario de otro, y *cuando* pide los listados, *entonces* recibe la misma respuesta que si no existieran y los listados no los cuentan.
- **CA-SEED-032** (`INV-001`) *Dado* un bloque en ejecución, *cuando* intenta escribir una fila con el `tenant_id` de otro centro, *entonces* la base de datos lo rechaza por RLS (test con un bloque de prueba malicioso).
- **CA-SEED-033** *Dado* un bloque, *cuando* se inspecciona la conexión con la que escribe datos de negocio, *entonces* es la de tenant, no la de plataforma ni la del propietario.
- **CA-SEED-034** (`INV-003`) *Dado* un centro generado, *cuando* se consulta su auditoría, *entonces* cada alta de entidad auditable tiene su registro `created`, con el `actor_type` acordado y los identificadores personales redactados (`ADR-035`).
- **CA-SEED-035** *Dado* una ejecución terminada, *cuando* se consulta `seed_runs`, *entonces* constan semilla, perfiles, volumen, curso de referencia, versión, entorno, inicio, fin, estado, recuentos por bloque y huella, y **no** consta ninguna contraseña.
- **CA-SEED-036** *Dado* un lote que falla a mitad, *cuando* se reintenta, *entonces* no quedan filas duplicadas ni a medias, y la huella final es la de una ejecución sin fallos.
- **CA-SEED-037** *Dado* una ejecución en curso, *cuando* se ejecuta `demo:status`, *entonces* muestra el estado de cada centro y bloque con lotes hechos y totales.
- **CA-SEED-038** *Dado* una ejecución `pendiente` o `en_curso`, *cuando* se lanza otra, *entonces* se rechaza.
- **CA-SEED-039** (`INV-009`) *Dado* los textos de los comandos, *cuando* se ejecuta la paridad de traducciones, *entonces* existen en `es`, `en`, `de` y `fr`.

### 12.6 Cuentas

- **CA-SEED-040** *Dado* el repositorio, *cuando* se busca cualquier contraseña de cuenta sintética, *entonces* no hay ninguna.
- **CA-SEED-041** *Dado* un entorno permitido distinto de `local`/`testing` sin la variable de contraseña, *cuando* se ejecuta `demo:seed`, *entonces* se niega sin escribir.
- **CA-SEED-042** *Dado* una contraseña que no cumple `PasswordPolicy`, *cuando* se ejecuta `demo:seed`, *entonces* se niega sin escribir.
- **CA-SEED-043** *Dado* una contraseña tomada de la variable de entorno, *cuando* se revisa la salida del comando, los registros de la aplicación y `seed_runs`, *entonces* no aparece.
- **CA-SEED-044** *Dado* un centro generado, *cuando* se revisan los roles de sus cuentas, *entonces* todos son predefinidos y ninguno concede un permiso de categoría especial.

### 12.7 Purga (`1.15b-d`)

- **CA-SEED-045** *Dado* un centro que no cumple las tres condiciones de `RN-SEED-40` (cada una por separado), *cuando* se ejecuta `demo:purge` sobre él, *entonces* se niega y no borra nada.
- **CA-SEED-046** *Dado* un centro generado y purgado, *cuando* se cuenta su `tenant_id` en toda tabla que lo tenga (salvo las dos tablas de rastro de `RN-SEED-43`) y los objetos de su prefijo calculado con la función de `RN-STO-09`, *entonces* el resultado es cero, y los otros dos centros conservan exactamente sus recuentos.
- **CA-SEED-047** *Dado* el entorno `production`, *cuando* se ejecuta `demo:purge`, *entonces* el resultado es el de `CA-SEED-001`.
- **CA-SEED-048** *Dado* un centro purgado, *cuando* se vuelve a generar con la misma semilla, *entonces* la huella coincide con la original.

### 12.8 Criterios de la plantilla

- **Ámbito restringido, acceso denegado en listado y detalle**: no aplica al generador (no tiene recursos ni *endpoints*). Los datos generados lo ejercitan en `CA-SEED-015`, `-016` y `-031`.
- **Lectura denegada de curso cerrado**: no aplica en `1.15b` (solo se genera el curso activo, `RN-SEED-17`).
- **Aislamiento entre tenants**: `CA-SEED-031` a `-033`.

## 13. Preguntas abiertas

**Decididas por el usuario (2026-11-12), según la recomendación**: `OPEN-SEED-01` (generador como herramienta de desarrollo fuera de `app/Modules`, cuyo código no entra en la imagen de producción), `OPEN-SEED-02` (`tenants.is_synthetic` inmutable por disparador; `e2e-real-tenant.php` marca sus centros), `OPEN-SEED-03` (pasaporte ficticio para casi todas las personas y un grupo pequeño fijo con DNI/NIE de dígito inválido) y `OPEN-SEED-06` (plantilla limitada a personal con cuenta y rol predefinido, porque RRHH no existe). Siguen abiertas las demás; `OPEN-SEED-04` bloquea solo `1.15b-c`.

Las cuatro decididas se conservan en la tabla de §13.1 como registro, marcadas «Decidida»; las demás siguen abiertas. Cada una lleva recomendación, impacto y quién decide.

### 13.1 Bloquean la implementación

| ID | Pregunta | Opciones | **Recomendada** | Impacto | Decide | Bloquea |
|---|---|---|---|---|---|---|
| `OPEN-SEED-01` (**Decidida: A**, 2026-11-12) | ¿Dónde vive el generador y con qué forma? | **A** Herramienta de desarrollo fuera de `app/Modules`, cuyo código no entra en la imagen de producción; sin descriptor. **B** Módulo normal `Seed` con descriptor. **C** Módulo de plataforma como `Backoffice` (excepción nominal en los tests de arquitectura) | **A** | A cumple «no se despliega en producción» de forma estructural y no amplía listas cerradas; exige comprobar cómo se construye la imagen (§15). B lo hace contratable y visible en el catálogo. C amplía excepciones cerradas. Revertir A a B es barato; B a A, no una vez sincronizado el catálogo | Usuario | `-a` |
| `OPEN-SEED-02` (**Decidida: A**, 2026-11-12) | ¿Cómo se marca un registro como sintético? | **A** Marca en el centro (`tenants`), inmutable; todo registro es sintético por su `tenant_id`. **B** Columna en cada tabla de negocio. **C** Tabla de registro de identificadores generados | **A** | A es una columna y un disparador en una tabla de plataforma; no admite mezclar datos sintéticos y reales en un mismo centro, que es justo lo que se quiere prohibir. B toca más de treinta tablas y todo módulo futuro. C no impide la mezcla y crece con el volumen. Si «todo registro» se lee de forma literal, A lo cumple por derivación: es una interpretación y por eso se pregunta | Usuario | `-a` |
| `OPEN-SEED-03` (**Decidida: A**, 2026-11-12; exige enmendar `REQ-SEED-005` y `CLAUDE.md §11`, texto en §14) | Documentos de identidad: `REQ-SEED-005` (dígito inválido) contra `RN-CORE-90` a `-93` (se valida en alta y en cada edición) | **A** Pasaporte ficticio con prefijo reconocible para casi todos, y un grupo pequeño y fijo por centro con `dni`/`nie` de dígito inválido, escrito por debajo de la validación y documentado como no editable hasta corregir el documento. **B** Literal: todos con `dni`/`nie` de dígito inválido; ninguna persona generada se puede editar. **C** Relajar la validación de `Core` en centros sintéticos. **D** Enmendar `REQ-SEED-005` y usar solo pasaporte | **A** | A mantiene la demo utilizable y conserva casos para probar la validación. B rompe la edición de toda persona de la demo. C hace que la demo se comporte distinto que producción: lo desaconsejo. D es A sin casos de dígito inválido. Cualquiera salvo B exige enmendar o aclarar `REQ-SEED-005` | Usuario | `-a` (`personal`), `-b` |
| `OPEN-SEED-06` (**Decidida: A**, 2026-11-12) | Plantilla de `REQ-SEED-003` sin `RRHH` | **A** En `1.15b` solo personal con cuenta y rol predefinido; el resto, con el bloque `rrhh`. **B** Crear además a los puestos sin cuenta como personas sueltas, sin puesto. **C** Aplazar todo `1.15b` hasta `RRHH` | **A** | B deja personas sin ningún papel en el modelo, que ninguna pantalla muestra y que habría que reconciliar después. C contradice `ADR-030` (habilitante). Con A, `REQ-SEED-003` queda cubierto parcialmente y así debe constar en el plan | Usuario | `-a` |
| `OPEN-SEED-04` | Mecanismo de la purga | **A** Guion de desarrollo que generaliza el del E2E (superusuario del contenedor de desarrollo), restringido por `RN-SEED-40`; se sustituye por el mecanismo de `ADR-077` cuando se implemente. **B** Esperar a `ADR-077` y reutilizarlo. **C** No hay purga por centro: se recrea la base | **A** | A no sirve en un entorno donde no haya superusuario disponible (staging). B retrasa `-c` a un paso sin fecha. C incumple «comando complementario de purga» | Usuario, con el `architect` de `ADR-077` | Solo `-c` |

### 13.2 No bloquean (hay valor por defecto si no se deciden)

| ID | Pregunta | **Recomendada** (y valor por defecto) | Alternativas | Impacto | Decide |
|---|---|---|---|---|---|
| `OPEN-SEED-05` | Entornos permitidos y contraseñas fuera de desarrollo (`ADR-080`, `OPEN-STG-09`: credenciales de demostración con repositorio público) | **Reformulada el 2026-12-23 (§16.1)**: solo `local` y `testing`. La recomendación anterior (añadir `staging` a la lista) es inviable: staging corre con `APP_ENV=production` y su imagen no contiene el generador | Contraseña fija documentada (descartada: con repositorio público cualquiera entraría en staging, que tiene subida de ficheros y cuentas de administrador); cuentas sin contraseña activadas por invitación (inviable con `@example.com`) | Sin `staging` en la lista, la demo comercial solo existe en local. No bloquea `-a` | Usuario |
| `OPEN-SEED-07` | ¿Qué es «detectar datos no sintéticos»? | Cualquier centro sin marca, sin excepciones | Ignorar centros vacíos; ignorar por nombre | Con la recomendada, un centro creado a mano desde el backoffice en desarrollo bloquea el generador hasta retirarlo. Es el fallo en cerrado | Usuario |
| `OPEN-SEED-08` | Módulos contratados por centro | **Reformulada el 2026-12-23**: `demo-concertado`, todos; `demo-publico`, sin `prl` ni `inf`; `demo-privado`, sin `inf` (su Infantil empieza a los 3 años) | Otro reparto con tres conjuntos distintos | Hoy hay siete no esenciales (`acad`, `fam_unit`, `alum`, `prl`, `asistencia`, `calif`, `inf`). El reparto anterior daba dos centros iguales e incumplía `RN-SEED-27` y `CA-SEED-010` | Usuario |
| `OPEN-SEED-09` | MFA de las cuentas con rol que lo exige | Exención temporal solo en `local`/`testing`; en otros entornos, ninguna | Exención en todos; ninguna en ninguno | Sin exención en local, cada regeneración obliga a inscribir un factor | Usuario |
| `OPEN-SEED-10` | Volumen de medición por encima de 1.200 | Medir a 1.200 (máximo del requisito). No añadir un volumen mayor en `1.15b` | Un perfil técnico de 3.000 (`RNF-PERF-002` habla de 3.000 usuarios por centro) | «Miles de alumnos» por centro excede `REQ-SEED-002`; añadirlo es un requisito nuevo | Usuario |
| `OPEN-SEED-11` | Texto legal de demostración (consentimiento de imagen, condiciones de uso) | Un texto marcador que dice que es de demostración y sin validez, escrito a mano en los cuatro idiomas; no es un texto legal y no se traduce automáticamente | Solo en es-ES | Sin texto publicado no se puede registrar `autorizo` | Usuario |
| `OPEN-SEED-12` | Fotografías y activos de marca | En `1.15b`, ninguna fotografía; color de marca sin imagen. Marcadores sin rostro generados, en un bloque posterior | Marcadores ya en `-b` | Las fotos exigen almacén S3 levantado y vuelven crítico el tramo (ficheros). `REQ-FAM-UNIT §21.11` las pide para los autorizados de recogida | Usuario |
| `OPEN-SEED-13` | Bloque `puerta` (movimientos de `Prl`) | Incluirlo en `-b`, un trimestre | No incluirlo | No está en `REQ-SEED-004`; lo piden las mediciones aplazadas de `REQ-FAM-UNIT/datos.md`. Es una propuesta, no un requisito | Usuario |
| `OPEN-SEED-14` | `actor_type` de la auditoría | `console`, existente | `system`; valor nuevo `seed` | Un valor nuevo cambia un `CHECK` de auditoría y `ADR-039` | Técnico |
| `OPEN-SEED-15` | Modo síncrono | Opción que ejecuta los mismos lotes en línea, para tests, CI y el perfil reducido de `ADR-030` (sin trabajadores) | Solo cola | Es consola, no HTTP: no afecta a `INV-012` | Técnico |
| `OPEN-SEED-16` | Destino de `seed/` (Python) | Retirarlo en `-c` una vez portados catálogos y verificador | Conservarlo para prototipos | Dos generadores divergen | Usuario |
| `OPEN-SEED-17` | Cursos anteriores cerrados | No en `1.15b` | Un curso anterior cerrado | No lo pide el requisito; lo necesitarán las pruebas de histórico | Usuario |
| `OPEN-SEED-18` | Slug `demo` | No usarlo: queda para el E2E, que lo destruye y recrea. Los centros persistentes usan `demo-…`, con el ajuste de orígenes permitidos en desarrollo (`operacion.md §1`) | Que un perfil ocupe `demo` | El E2E lo borraría | Técnico |
| `OPEN-SEED-19` | `DemoProfile`: ¿tabla o definición en código? | Definición en código, versionada con el generador | Tabla | El requisito lo lista como entidad principal sin exigir persistencia | Técnico |

## 14. Cambios propuestos en ficheros compartidos

No se tocan desde esta rama; los aplica la sesión orquestadora.

| Fichero | Cambio |
|---|---|
| `PLAN-IMPLEMENTACION.md` | Partir `1.15b` en `1.15b-a`, `-b` y `-c` (§11). Cambiar «plantilla completa de personal y datos operativos» por el alcance real: personal con cuenta; el resto por bloques. Añadir a cada paso posterior **a `1.15b`** con módulo nuevo (`1.16`, `1.18`, `1.19` y fase 2) la línea «incluye su bloque de `REQ-SEED`»; a `1.13`, que va antes, la línea «sin bloque de siembra propio: su bloque entra en `1.15b-b` o en una entrega posterior» (`C3-12`; criterio único de la revisión de coherencia H4, 2026-11-13: ningún paso posterior pide «ampliar `1.15b`», cada uno trae su bloque). Anotar que `1.15b-c` depende de `OPEN-SEED-04` |
| `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` | **Hay que modificar `REQ-SEED-005`** (`§5.53`): `OPEN-SEED-03` = A, decidida, se aparta de su texto vigente («documentos de identidad con dígito de control deliberadamente incorrecto»). Texto exacto propuesto en §14.1. Además, anotar en `§5.53` que `REQ-SEED-003` depende de `RRHH` para la plantilla sin cuenta (`OPEN-SEED-06` = A) y que la marca de sintético es del centro (`OPEN-SEED-02` = A). Es contenido de requisito: **se aplica solo con aprobación expresa del usuario** |
| `CLAUDE.md` | **Hay que modificar `§11`** por el mismo motivo: su línea «documentos de identidad con dígito de control inválido» deja de describir la convención decidida. Texto exacto propuesto en §14.1. **Esta rama no edita `CLAUDE.md`**; lo aplica la sesión orquestadora solo con aprobación del usuario (sube la versión de `CLAUDE.md` y su entrada de `CHANGELOG.md`) |
| `memory.md` | Nota viva de `1.15b`; quitar «`STATE_SQL` con miles de alumnos» de lo no probado cuando cierre `-c` |
| `CHANGELOG.md` | Entrada de la especificación y, después, una por entrega |
| `SYSADMIN.md` | Variables de `operacion.md §1`, orden de uso de los comandos y nota de orígenes permitidos en desarrollo |
| `RUNBOOK.md` | «Regenerar los centros de demostración» y «el generador se niega a ejecutarse» |
| `ARCHITECTURE.md` | §3.4: referencia al contrato de bloque; mención de la marca de sintético en `tenants` |
| `README.md` | Sección de datos de demostración; retirar la referencia a `seed/` si se aprueba `OPEN-SEED-16` |
| `.claude/skills/modulo-nuevo` | Añadir al checklist de alta: «bloque de `REQ-SEED` del módulo» |
| `docs/modulos/_PLANTILLA/funcional.md` | Sección «Bloque de `REQ-SEED`» (no es fichero compartido de la lista, pero es de todos: se propone, no se toca) |
| `docs/modulos/REQ-FAM-UNIT/operacion.md` | Nota con el resultado de la medición de `STATE_SQL` (al cerrar `-c`) |
| `docs/modulos/REQ-CORE/almacen-objetos.md §10` (rama de `S-2`) | Fila de coordinación con `demo:purge` (`RN-SEED-43`, revisión `C3-08`); la añade la orquestadora |

### 14.1 Texto exacto propuesto para `REQ-SEED-005` y `CLAUDE.md §11` (revisión `C3-11`)

Aprobado y aplicado el 2026-12-23 (§17). Solo cambia la parte de documentos de identidad; el resto de cada texto queda igual.

**`REQ-SEED-005`** (`docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md §5.53`): la cláusula de documentos de identidad del texto vigente se sustituye por esta, literal:

> Documentos de identidad ficticios: tipo pasaporte con un prefijo reconocible como ficticio para la generalidad de las personas generadas, y un grupo pequeño y fijo por centro con DNI/NIE de dígito de control deliberadamente incorrecto, para probar la validación. Ningún DNI/NIE generado tiene un dígito de control válido.

(La sesión que lo aplique copia antes el texto vigente de `§5.53`, que esta especificación no pudo leer literalmente, y solo sustituye esa cláusula.)

**`CLAUDE.md §11`**: la línea vigente

> - Los datos de prueba siguen la convención de `REQ-SEED-005`: dominios `@example.com`, documentos de identidad con dígito de control inválido, centros con nombre explícitamente ficticio, y nunca fotografías de personas reales.

pasa a ser, literal:

> - Los datos de prueba siguen la convención de `REQ-SEED-005`: dominios `@example.com`, documentos de identidad ficticios (pasaporte con prefijo reconocible y, en un grupo pequeño y fijo, DNI/NIE con dígito de control inválido; nunca un DNI/NIE válido), centros con nombre explícitamente ficticio, y nunca fotografías de personas reales.

**Mismo resumen en otros ficheros** (no los exige la revisión; se proponen para que no queden desfasados, con el mismo paréntesis): `PRIVACY.md` (párrafo de desarrollo en WSL2 y párrafo de Codex), `SECURITY.md §2.2` solo si se considera que cita la convención en detalle (hoy cita solo `REQ-SEED-005`) y `.claude/skills/revision-con-codex/contexto-codex.md` («documentos con dígito de control inválido»). Todos son ficheros compartidos o `.claude/**`: los aplica la orquestadora con la misma aprobación.

## 15. Lo que no se pudo comprobar

Esta sesión no disponía de búsqueda local ni de consola; se localizó con lectura directa y con la búsqueda de código del repositorio. Queda para el briefing de `explorer` de cada tramo:

1. **`ADR-080` y `OPEN-STG-09`**: `ADR-080` (`ACEPTADA` el 2026-11-14) pide que esta especificación resuelva `OPEN-STG-09` (credenciales de demostración con repositorio público). **No se resuelve aquí**: es decisión del usuario y queda abierta como `OPEN-SEED-05` (§13.2), con su recomendación. Al integrar hay que contrastar el texto de `OPEN-SEED-05` con el de `ADR-080`.
2. **`ADR-077`** (purga de tenant): ya existe en `PROPUESTA` (ola 1, 2026-11-12). Esta especificación se redactó sin leerlo; `OPEN-SEED-04` depende de él y se contrasta con su mecanismo de purga al integrar.
3. **Cómo se construye la imagen de producción**: comprobado solo que `apps/api/.dockerignore` excluye `tests/Support` (2026-11-13), que es la ruta fijada en `RN-SEED-04`. Sin verificar: el `Containerfile` (si copia `tests/` y si instala dependencias de desarrollo) y cómo se registran comandos cuyo código no está en la imagen. `CA-SEED-007` lo prueba sobre la imagen construida.
4. **Rango de teléfonos no asignables en España**: no verificado con fuente primaria (CNMC). No se fija ningún rango de memoria.
5. **Si `Acad` modela hoy el régimen por etapa** (`ADR-020`) y qué calendario tiene `Curso`: sin verificar (`RN-SEED-26`, bloque `curso`).
6. **Lista de roles predefinidos**: vistos `administrador_centro`, `direccion`, `secretaria`, `docente`, `conserjeria_pas` y `tutor_legal` en el precedente E2E. No se comprobó si existen jefatura de estudios u orientación como roles propios.
7. **Si `audit_logs` admite un identificador de correlación** con el que enlazar cada registro a su ejecución: sin verificar. Si no existe, el enlace es por intervalo de tiempo y `actor_type`; no se propone columna nueva.
8. ~~Que el aprovisionamiento público (`ADR-048`) admita pasar la marca de sintético en la creación~~ **Resuelto el 2026-11-13 (`C3-06`)**: `TenantProvisioner` recibe un `Tenant` ya creado y no crea la fila; la crea `Backoffice\TenantLifecycleService` (líneas ~80 y ~260). La marca se fija en el `INSERT` que hace el propio generador (`RN-SEED-44`), como el precedente `e2e-real-tenant.php`; `Core` no cambia por esto. Queda por comprobar en el *briefing* qué `status` inicial y qué comprobaciones de slug reservado replicar.
9. **Orígenes permitidos en desarrollo**: el precedente dice que solo `demo` está permitido; no se leyó la configuración.
10. No existe tabla de lotes de trabajos del framework (búsqueda sin resultados): el progreso se lleva en las tablas `seed_*`, que es lo especificado.
11. **Tamaño de lote y duración total** con 1.200 alumnos: sin medir; se calibra en `1.15b-a` T2.

## 16. Revisión de vigencia (2026-12-23) — APROBADO

Contraste con el código de `develop` en el *worktree* de esta rama, solo por lectura de ficheros: no se ejecutó ningún comando ni test. `OPEN-SEED-01`, `-02`, `-03` y `-06` no se reabren.

### 16.1 Staging: la recomendación anterior no funciona

`ADR-080 §3.2` fija que staging corre con `APP_ENV=production` y la imagen de producción. Esa imagen se construye sin dependencias de desarrollo y sin `tests/Support`: no contiene el generador, ni Faker, ni la autocarga de `Tests\`. Y `RN-SEED-01` rechaza `production`. Por tanto `demo:seed` **no puede ejecutarse en staging**, aunque `CLAUDE.md §9` y `ADR-080 §3.6` esperen allí datos de `REQ-SEED`. Además, un centro creado allí por el backoffice nace sin marca y activaría `RN-SEED-03`.

| Opción | Qué supone |
|---|---|
| **A (recomendada)** | `1.15b` sirve a `local` y `testing`. Staging se llena a mano desde el backoffice (`1.6f`), con datos ficticios, y su E2E con el contenedor de un solo uso de `ADR-080 §3.6 (a)` |
| B | Entrega posterior: contenedor de un solo uso con el generador montado y una señal positiva de «esto es staging». Exige enmendar `RN-SEED-01`, `-02` y `CA-SEED-001`, y revisión de seguridad: abre una excepción en el bloqueo de producción |
| C | Generar en local y restaurar el volcado en staging. Descartada: las claves de cifrado de cada entorno difieren y el volcado no sería legible en lo cifrado |

### 16.2 Qué ha quedado obsoleto

| Punto | Estado real a 2026-12-23 | Qué cambia |
|---|---|---|
| Marca de sintético | Sigue sin existir: `Tenant` solo declara `slug`, `name`, `status`; ni el guion E2E ni el backoffice marcan nada | Nada; `datos.md §1.1` sigue vigente |
| Módulos | Existen además `asistencia` (`1.13-a/-b`), `calif` (`1.16-a`) e `inf` (`1.18-a1`) | §0.2 punto 3, §1.2, §6.3, cabecera «Depende de»: se añaden los tres |
| Centros creados por el backoffice (`1.6f`) | Nacen sin marca | Uno en la base de desarrollo bloquea el generador (`OPEN-SEED-07`): hay que retirarlo o recrear la base |
| `RN-SEED-14` contra `-19`, `-22`, `-25` | `PersonFactory` usa `fake()` para nombres y correos | `RN-SEED-45` |
| `RN-SEED-22` contra `RN-ACAD-164` | Asistencia no admite fechas futuras; el generador promete el mismo resultado en cualquier fecha | `RN-SEED-46`, `OPEN-SEED-21` |
| Purga (`OPEN-SEED-04`) | `ADR-077` sigue `PROPUESTA`. `purge_tenant_rows` (`e2e-purge.sh`) borra de **toda** tabla con `tenant_id`, sin tocar S3 | `RN-SEED-47`. `ADR-077` (`OPEN-PURGA-10`) prevé unificar después las dos limpiezas |
| `S-2` | Especificada; `TenantObjectStore` no está en `app/Support/Files/` | Sigue siendo condición previa de la entrega de purga |
| `permisos.md §6`, §14 (`CHANGELOG.md`, `memory.md`) | Solución 1 de `datos.md §1.5` ya elegida; `ADR-098` mueve notas y changelog | Corregido, o léase `docs/pendiente/` |
| §15 puntos 1, 2, 3 y 5 | Resueltos: `ADR-080` aceptada; `ADR-077` leída; imagen comprobada; régimen por etapa existe | Los demás puntos siguen pendientes |
| Cola | Los lotes van a la conexión `database`, cola `default`, que consume `worker` (`retry_after` 180 s); `RN-SEED-35` (cola `long`) queda sustituido. Decidido por el coordinador de sesión, sin aprobación expresa del usuario; reversible | El E2E genera en modo síncrono (`OPEN-SEED-15`) |

### 16.3 Bloques nuevos (`OPEN-SEED-20`)

Orden completo: `centros` → `curso` → `personal` → `estructura` → `inf` → `alumnado` → `familias` → `asistencia` → `calif` → (`puerta`).

| Bloque | Módulo | Contenido | Previos | Entrega |
|---|---|---|---|---|
| `inf` | `Inf` | Solo `demo-concertado`: etapa 0-3 marcada como primer ciclo, tramo por grupo y regla de ratio por tramo. **Antes de `alumnado`**, para que el veto de ratio actúe al matricular | `estructura` | `-b` |
| `asistencia` | `Asistencia` | Primer trimestre de pases, con unos grupos en modo diario y otros por sesión (nunca los dos en el mismo grupo y día), faltas y retrasos, parte justificadas, umbral y alguna alerta | `alumnado` | `-c` |
| `calif` | `Calif` | Períodos de evaluación, escalas asignadas, evaluaciones de grupo abiertas y notas de la primera evaluación | `estructura`, `alumnado` | `-c` |

- `estructura` genera también los períodos lectivos y las escalas que `calif` necesita. `familias`, los textos legales de recogida además de los de imagen.
- **Cobertura parcial, dicha expresamente**: la «evaluación completa» de `REQ-SEED-004` no se alcanza hasta `1.16-b` (cierre y publicación).
- **Reparto con los pasos vecinos**: `1.15b` siembra lo que esté mezclado al empezar cada tramo. `1.16-b` y `1.18-a2`, si se mezclan después de `1.15b-a`, traen su propia ampliación de bloque; si se mezclan antes, la ampliación va en `-c` solo si cabe, y si no, en una entrega posterior. Esto salda la deuda anotada en `1.16-a` y `1.18-a1`.

Reglas nuevas:

- **RN-SEED-45** Quien use una factoría fija **todos** los campos que entran en la huella o en la convención sintética; ninguno queda al valor por defecto de `fake()`.
- **RN-SEED-46** (`OPEN-SEED-21`) Un bloque con hechos fechados (`asistencia`, `puerta`) exige que su período haya terminado en la fecha de ejecución. Si no, se rechaza en validación, antes de escribir. Nunca se genera a medias en silencio. El curso de referencia por defecto es el más reciente cuyo primer trimestre haya terminado.
- **RN-SEED-47** La purga excluye las tablas `seed_*` del borrado por catálogo (`RN-SEED-43`). Con `OPEN-SEED-04` = A, el comando comprueba las tres condiciones y la confirmación, y verifica al final; el borrado de filas lo hace el guion de *shell* de desarrollo, porque la aplicación no tiene credenciales de superusuario ni debe tenerlas.
- **RN-SEED-48** Las reglas de ratio sembradas son ficticias y su `legal_reference` lo dice de forma visible; no citan una norma real (`OPEN-SEED-22`).

*(implementado en 1.15b-d, 2026-12-24)* El bloque `calif` ya cierra y publica (un grupo abierto, otro cerrado sin publicar y el resto publicados), e `inf` crea la autorización del ciclo y una excepción de ratio anulada. Esto actualiza lo que dicen §1.2 y la tabla de arriba sobre ambos bloques.

*(implementado en 1.15b-d)* `demo:purge` se hizo **sin esperar a `S-2`** (decisión del usuario, 2026-12-24; sustituye a lo que dicen `RN-SEED-43` y §11): los objetos se borran por `PrivateObjectStore`, área por área, y un test vigila que la lista de áreas cubra las que escribe la aplicación.

### 16.4 Criterios de aceptación nuevos

- **CA-SEED-049** *Dado* `demo-concertado` generado, *cuando* se compara cada grupo 0-3 con su regla, *entonces* ninguno la supera, y matricular a uno más en un grupo lleno devuelve el `409` de `inf`.
- **CA-SEED-050** *Dado* un centro generado con `asistencia`, *cuando* se revisan sus pases, *entonces* todos caen en días lectivos del primer trimestre, ningún grupo mezcla los dos modos en una fecha, y hay faltas, retrasos, justificadas y al menos una alerta.
- **CA-SEED-051** *Dado* un curso de referencia cuyo primer trimestre no ha terminado, *cuando* se pide el bloque `asistencia`, *entonces* el comando se niega antes de escribir y dice por qué.
- **CA-SEED-052** *Dado* un centro generado con `calif`, *cuando* un docente pide la rejilla de una de sus materias, *entonces* recibe notas de la primera evaluación; *y* la de un grupo ajeno se le deniega.
- **CA-SEED-053** *Dado* un conjunto generado, *cuando* se ejecuta el verificador, *entonces* ningún nombre, apellido o correo procede de fuera de los catálogos propios.
- **CA-SEED-054** *Dado* un centro purgado, *cuando* se consultan `seed_run_tenants` y `seed_run_blocks`, *entonces* sus filas siguen ahí.

### 16.5 E2E reales (`CLAUDE.md §3`)

Guion nuevo `apps/web/scripts/e2e-real-demo.sh` (`npm run test:e2e:real:demo`), a imagen de `e2e-real-inf.sh`: HTTP real con cookie y CSRF, volumen `reduced`, modo síncrono. Se registra en `package.json`, en la matriz de `ci-e2e-real.yml` (no en el job `backoffice`, que crea centros sin marca) y en `e2e-real-esperados.json`. Los nombres son propuestas.

| Entrega | E2E | Criterios | Rotura que debe detectar |
|---|---|---|---|
| `-a` | Acceso con una cuenta generada en dos centros; módulo no contratado; petición cruzada entre centros; rechazo con un centro sin marca | `-013`, `-031` (usuarios), `-004` | Quitar la guarda; contratar todos los módulos |
| `-b` | Docente ve solo sus grupos; tutor revocado; estados de consentimiento; ratio 0-3 | `-015`, `-016`, `-017`, `-049` | No revocar el vínculo; no sembrar la regla de ratio |
| `-c` | Resumen de asistencia y rejilla de notas por ámbito de docente | `-050`, `-052` | Omitir las marcas; asignar mal la docencia |
| `-d` | Purga de un centro y acceso intacto a otro | `-046`, `-054` | Purgar sin filtrar por centro |

El tiempo de generación en el CI está **sin medir**: se mide en `-a` T3 y, si alarga el job más lento, se genera un solo perfil por suite.

### 16.6 Preguntas nuevas

| ID | Pregunta | **Recomendada** | Alternativas | Bloquea |
|---|---|---|---|---|
| `OPEN-SEED-20` | ¿Entran `asistencia`, `calif` e `inf` en `1.15b`? | Sí, los tres, con cuatro entregas | Solo asistencia y notas; ninguno, en pasos aparte | `-b` y `-c`; conviene decidir antes de `-a` |
| `OPEN-SEED-21` | ¿Qué hacer si el trimestre no ha terminado? | Usar por defecto el último curso con el primer trimestre terminado, y negarse si se pide otro | Generar solo hasta hoy (rompe la reproducibilidad de `REQ-SEED-006`) | `-c` |
| `OPEN-SEED-22` | Cifras de ratio 0-3 de la demo | Ficticias y rotuladas como tales | Esperar a las cifras legales reales | No |
| `OPEN-SEED-23` | ¿Casos de salida autónoma en `familias`? | No en `1.15b`: `REQ-SEED` no los pide | Unos pocos casos | No |

### 16.7 Sin comprobar

Texto literal de `REQ-SEED` en el documento de requisitos durante esta revisión; que ninguna migración añada ya una marca de sintético (visto solo el modelo y los dos caminos de alta); cómo retira sus centros el E2E del backoffice; rango de teléfonos ficticios; roles predefinidos completos; si `student_movements` admite fechas pasadas; tamaño de lote y tiempos.

---

Resuelto en §17.

## 17. Decisiones del usuario (2026-12-23)

| Pregunta | Decidido |
|---|---|
| Aprobación de la especificación y de las cuatro entregas | Sí |
| `REQ-SEED-005` y `CLAUDE.md §11` (§14.1) | Aprobado el texto propuesto; aplicado el 2026-12-23 |
| Crear centros sin pasar por el backoffice (solo ficticios, solo desarrollo) y progreso anotado por cada centro en una tabla de plataforma | Sí a ambas |
| `OPEN-SEED-08` | Concertado, todos los módulos; público, sin `prl` ni 0-3; privado, sin 0-3 |
| `OPEN-SEED-20` | Entran asistencia, calificaciones e Infantil |
| `OPEN-SEED-21` | Por defecto, el último curso con el primer trimestre terminado |
| `OPEN-SEED-04` | Reutilizar el guion de purga de los E2E, solo en desarrollo |
| `OPEN-SEED-13` | Se incluye el bloque `puerta`, en `1.15b-c` T2 |
| `OPEN-SEED-05` | A: staging se llena a mano por ahora |
| Resto de preguntas no bloqueantes | Se aplica la recomendación de §13 y §16.6 |
