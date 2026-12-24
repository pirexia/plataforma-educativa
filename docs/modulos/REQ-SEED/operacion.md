# REQ-SEED · Operación

Estado: APROBADO (2026-12-23, `funcional.md §17`); antes PROPUESTO (2026-11-12). Los nombres de variables son propuestas; se fijan en `1.15b-a`. **Revisión de vigencia del 2026-12-23** (`funcional.md §16`; prevalece sobre este fichero): el generador no puede ejecutarse en staging (§16.1); la purga y la medición, aquí `1.15b-c`, son ahora `1.15b-d`; el E2E genera en modo síncrono. Lo que ese fichero dice de la cola `long`/`worker-long` no rige: los lotes van a `default`/`worker` (`retry_after` 180 s; `§3`).

## 1. Variables de entorno

| Variable | Por defecto | Descripción |
|---|---|---|
| `DEMO_SEED_PASSWORD` | sin valor | Contraseña común de las cuentas sintéticas (`RN-SEED-30`). En `local`/`testing`, opcional: sin ella se genera una aleatoria por ejecución y se muestra una vez. En cualquier otro entorno permitido, **obligatoria** y procedente del gestor de secretos. Nunca en el repositorio ni en `.env.example` con valor. Debe cumplir `PasswordPolicy` |

*(1.15b-a T3)* `DEMO_SEED_BATCH_SIZE` no existe todavía: los bloques `centros`, `curso` y `personal` son de un solo lote por centro (menos de 1 s cada uno; los tres centros completos, 7-9 s en modo síncrono). Se introducirá si un bloque de `-b` lo necesita. *(1.15b-b)* No ha hecho falta: el tamaño de lote está fijado en cada bloque (100 alumnos en `alumnado`, 50 unidades en `familias`). Los tres centros en volumen `reduced` y modo síncrono (sin los bloques de `1.15b-c`; con todos, unos 4 minutos, §4) tardan unos 2 minutos en la base de desarrollo en la nube (medido el 2026-12-24; antes de `familias`, segundos); el tiempo por lote no se ha medido por separado. El E2E `demo` tarda por tanto unos 2 minutos de preparación. La contraseña generada se muestra una vez por invocación que crea cuentas (también con `--resume` y `--run`: solo vale para las cuentas creadas en esa invocación); a los lotes en cola no viaja la contraseña, solo su hash, dentro de un trabajo cifrado (`ShouldBeEncrypted`).

**No existe** ninguna variable que habilite el generador en un entorno no permitido ni que relaje una guarda (`RN-SEED-02`). La lista de entornos permitidos es una constante del código, no configuración.

Variables existentes que condicionan su uso:

- `APP_ENV`: es lo que evalúa `RN-SEED-01`.
- `QUEUE_CONNECTION` y la cola `default`: `§3` y `§4`.
- `CORS_ALLOWED_ORIGINS` y `VITE_API_URL`: el entorno de desarrollo está configurado para el slug `demo`. Para abrir en el navegador un centro `demo-…` hay que añadir su origen y apuntar la SPA a su subdominio (`OPEN-SEED-18`; valores exactos por comprobar, `funcional.md §15`).
- Almacén S3 (`ADR-076`): solo si un bloque genera ficheros (`OPEN-SEED-12`); en `1.15b` no se propone ninguno.

## 2. Servicios externos de los que depende

Ninguno fuera de la pila: PostgreSQL, la cola `database` y Redis para la caché de resolución de centro y de módulos. El generador no hace peticiones de red salientes (`RN-SEED-11`) y no envía correo (`RN-SEED-10`).

Si falta el trabajador de cola, la ejecución queda `pendiente` y el comando lo avisa. Si falta el almacén S3 y un bloque lo usa, los ficheros se omiten y se anota.

## 3. Despliegue

- **Producción**: el generador no se despliega (`§5.53`, `RN-SEED-04`). Lo único que llega a producción son las migraciones de `datos.md` (`tenants.is_synthetic`, siempre `false`, y las tablas `seed_*`, vacías). Motivo de no dejarlas fuera: el esquema debe ser idéntico en todos los entornos (`CLAUDE.md §9`).
- **`platform:sync-registry`**: **no cambia nada** en `modules`, `permissions` ni `feature_flags`, porque el generador no declara descriptor, permisos ni *flags* (`OPEN-SEED-01` = A). El bloque `centros` lo invoca antes de aprovisionar, igual que el precedente E2E, y siempre **después** de las guardas (`RN-SEED-07`).
- **Migraciones**: aditivas, compatibles con la versión anterior. Reversión: retirar las tablas `seed_*` y la columna dos versiones después, por el procedimiento habitual; el disparador de inmutabilidad se retira antes que la columna.
- **Trabajadores**: los lotes van a la cola `default`, que consume `worker` (`§3`). Un lote encolado por una versión anterior del generador se ejecuta con la versión nueva solo si la `generator_version` de la ejecución coincide; si no, el lote se marca `fallido` y la ejecución se reinicia (no se mezclan versiones en una misma huella).
- **Acceso**: ejecutar el generador exige consola en el contenedor de la API. En un entorno compartido (staging, si se aprueba) ese acceso es el control; se documenta en `SYSADMIN.md` quién lo tiene.

### Orden de uso en desarrollo

1. Pila levantada con el perfil `worker` (o usar `--sync`).
2. Migraciones aplicadas.
3. Retirar los centros sin marca que hubiera (`§6`).
4. `demo:seed`; anotar la semilla y, si se generó, la contraseña.
5. `demo:status` hasta `completada`.

*(1.15b-a T3, **decidido por el coordinador de sesión el 2026-12-23, sin aprobación expresa del usuario; reversible**)* Los lotes en cola van a la conexión `database`, cola `default`, que consume el proceso `worker` (perfil `worker` de `compose.yaml`), no a `long`/`worker-long`: este último no recibe a propósito `DB_PLATFORM_*`. El bloque `centros` se ejecuta en el propio comando y no encola nada. Lo que dicen las secciones anteriores y posteriores sobre `long` y `worker-long` queda sustituido por este párrafo (`RN-SEED-35`).

Exención de MFA (`RN-SEED-33`): solo las cuentas cuyo rol la exige (el administrador), en `local`/`testing`, durante 30 días. Entorno: la guarda exige que `app()->environment()` **y** `config('app.env')` estén en la lista, de modo que `--env=local` no la salta. `--env` no altera `config('app.env')` (sale de `APP_ENV` o de la caché de configuración); solo lo haría la existencia de un fichero `.env.<entorno>` sin `APP_ENV` definido en el entorno del proceso, que la imagen y el repositorio no tienen.

E2E: `npm run test:e2e:real:demo` (`apps/web/scripts/e2e-real-demo.sh`); genera los tres centros y los retira al terminar. **Borra todos los centros `demo-*` generados**, también los creados a mano con `demo:seed`: antes de lanzarlo, dé por perdidos los que hubiera (el guion lo avisa).

## 4. Tareas programadas y jobs

- **Tareas programadas**: ninguna. El generador nunca se ejecuta solo (`RN-SEED-05`).
- **Jobs**: un tipo de trabajo por lote de bloque, en la cola `default` de `database` (`retry_after` de 180 s; ver §3). Cada trabajo lleva el identificador de la ejecución, el centro, el bloque y el número de lote; fija el contexto del centro al arrancar (regla transversal de `REQ-CORE/operacion.md`); repite las guardas (`RN-SEED-06`); no contiene datos personales ni la contraseña en su carga: solo viaja el hash, en un trabajo cifrado (`ShouldBeEncrypted`). Un trabajo encolado antes de un `--resume` o `--run` posterior no escribe (contador `seed_runs.generation`).
- **Módulos no contratados** (`RMOD-005`): el bloque de un módulo no contratado no encola nada.
- Las purgas programadas de los demás módulos actúan sobre los centros sintéticos como sobre cualquier otro.

*(1.15b-c T1)* Bloque `asistencia`: un umbral (3) por centro y, por grupo, 15 días lectivos del primer trimestre (de lunes a viernes; no hay calendario de festivos), por sesión en ESO, Bachillerato y 4.º-6.º de Primaria y en pase diario en el resto. Exige que el primer trimestre del curso haya terminado (después del 22 de diciembre); el curso por defecto es el último que lo cumple. Medido en la base de pruebas: unos 2-4 s por lote de 4 grupos, también en volumen `full` (un centro: 795 pases en 26 s).

*(1.15b-c T2)* Bloques `calif` y `puerta`. `calif` califica con el reloj fijado en el último día del primer trimestre (`calif` solo admite matrículas activas «hoy»), y `puerta` registra cada salida con el reloj en su instante (`StudentMovementService` fija `occurred_at = now()`). Las filas y **su auditoría** llevan por tanto fechas del curso de referencia, no la de generación. Ambos se escriben por los servicios de su módulo. `puerta` exige el trimestre terminado (`RN-SEED-46`); `calif` no.

*(1.15b-c T3)* Ampliar una ejecución (`demo:seed --run=<id> --blocks=asistencia,calif,puerta --sync`) no cambia la huella de los bloques anteriores (`SeedExtendTest`). Medido el 2026-12-24 en la base de pruebas, un centro (`demo-concertado`) en volumen `full`: 63 s los siete bloques previos y 37 s los tres nuevos (795 pases, 4.099 notas, 900 salidas). La generación `full` de los tres centros no se ha medido. En la base de desarrollo en la nube, los tres centros con todos los bloques en volumen `reduced` y modo síncrono tardan unos 4 minutos (236 s de preparación del E2E `demo`, que con las pruebas y la retirada queda en unos 4,5 minutos); es la cifra vigente para todos los bloques.

El E2E `demo` cubre además `CA-SEED-050` (resumen de asistencia por ámbito de docente), `CA-SEED-052` (rejilla de notas; grupo ajeno, `404`) y las salidas de `GET /student-movements`. Comprobado que falla con la función rota: sin marcas, notas ni salidas fallan los tres; con toda la docencia asignada a un solo docente fallan `-015`, `-050` y `-052`.

## 5. Métricas y alertas

Sin alertas: no es un servicio. Lo que se registra por ejecución está en `seed_runs` y `seed_run_blocks`: duración total y por bloque, lotes, reintentos y recuentos. Sirve para calibrar el tamaño de lote y para saber cuánto tarda regenerar la demo.

### 5.1 Resultados de medición (`funcional.md §10`)

Medido el 2026-12-24 (`1.15b-d`) con `demo:measure --runs=30`: los tres centros generados a la vez en volumen `full`, semilla **12**, versión del generador **2**, curso 2026. El centro medido es `demo-privado`, con **1.196 alumnos** (cerca del máximo del requisito, `OPEN-SEED-10`). Equipo: contenedor de desarrollo en la nube (4 CPU, 15 GB, `php artisan serve`, PostgreSQL 18).

Filas del centro: 2.054 usuarios, 2.138 vínculos tutor-alumno, 2.864 decisiones de imagen, 1.635 salidas, 37.736 registros de auditoría.

| Medición | Mediana (ms) | p95 (ms) | Cumple (`RNF-PERF-001`, p95 < 200 ms) |
|---|---|---|---|
| `STATE_SQL` · listado, primera página (cuatro ordenaciones) | 9,5-10,5 | 12,7-13,2 | Sí |
| `STATE_SQL` · listado, `state=pendiente` | 8,4 | 11,9 | Sí |
| `STATE_SQL` · listado, última página (96) | 11,2 | 14,4 | Sí |
| `STATE_SQL` · informe completo (`exportRows`) | 34,7 | 42,6 | Sin umbral (va en cola) |
| `STATE_SQL` · `authorizedAmong` con todos los alumnos | 6,0 | 8,7 | Sí |
| `STATE_SQL` · `statesOf` con todos los alumnos | 16,4 | 22,6 | Sí |
| `GET /image-consents` (HTTP) | 105,0 | 122,2 | Sí |
| `GET /image-consents?state=pendiente` (HTTP) | 100,4 | 112,5 | Sí |
| `GET /users` (HTTP) | 93,5 | 108,7 | Sí |
| `GET /users?q=` (HTTP) | 89,8 | 106,6 | Sí |
| `GET /me` (HTTP) | 95,6 | 107,6 | Sí |
| `GET /student-movements` (HTTP) | 103,7 | 118,3 | Sí |

**Plan de `STATE_SQL`**: recorrido secuencial de `family_unit_students`, `guardian_student_links` e `image_consent_decisions` (unos pocos miles de filas en total), entre 5 y 15 ms de ejecución. Con estos tamaños es el plan correcto y no se abre ningún issue. Una primera tanda con 641 alumnos (semilla 4242) dio cifras algo menores, también dentro del umbral.

Límites de validez:

- Las cifras HTTP son casi todo arranque del framework en el servidor de desarrollo; son orientativas (`ADR-030`), no un dimensionado.
- El bloque `familias` genera **una** decisión por tutor, alumno y nivel, no las una a cuatro sucesivas ni los vínculos sin verificar que propone `funcional.md §10.1`, punto 2: el `DISTINCT ON` no está estresado con historial.
- `GET /users` sin índice de texto no muestra problema con 2.000 usuarios (`REQ-CORE/datos.md §A.7`).
- No se mide concurrencia (`funcional.md §10.3`).

Para repetirlo: `demo:seed --seed=12 --volume=full --sync` y después `demo:measure` con `DEMO_SEED_PASSWORD` igual a la de la generación.

## 6. Problemas conocidos y diagnóstico

| Síntoma | Causa probable | Qué hacer |
|---|---|---|
| «Hay centros no sintéticos» en desarrollo | Un centro creado antes de `1.15b` (E2E antiguo, `demo` de escaparate) o a mano desde el backoffice | Retirarlo con su propio `teardown` o recrear la base. No hay forma de marcarlo después (`RN-SEED-09`), a propósito |
| La ejecución no avanza de `pendiente` | No hay `worker` en marcha (perfil reducido de `ADR-030`) | Levantar el perfil `worker` o usar `--sync` |
| Un lote queda `fallido` tras 3 intentos (`timeout` de 60 s) | Error en el bloque o lote demasiado lento | Ver `demo:status` (`last_error`), corregir y lanzar `demo:seed --resume=<ejecución>` |
| «Slug ocupado» | Ejecución anterior sin purgar | `bash infra/tools/demo-purge.sh <slug> --confirm <slug>` (`api.md §4`) |
| Huella distinta con la misma semilla | Distinta versión del generador, distinto curso de referencia, o un bloque usa azar fuera de la semilla | Comparar `seed_runs`; si los parámetros coinciden, es un defecto (issue, Media: rompe `REQ-SEED-006`) |
| Una persona generada no se puede editar (`422` en el documento) | Es del grupo con `dni`/`nie` de dígito inválido (`OPEN-SEED-03`) | Es el comportamiento esperado; corregir el documento en la edición |
| El navegador no abre un centro `demo-…` | Origen no permitido o SPA apuntando a otro subdominio | `§1` |
| El generador se ejecuta a la vez que el E2E real | El E2E crea y destruye centros; ya marcados, no bloquean, pero compiten por la cola y el límite de accesos | No lanzarlos a la vez |

## 7. Seguridad operativa

- La contraseña generada en local se muestra una vez y no se guarda; si se pierde, se regenera el conjunto o se cambia por el flujo normal de la aplicación.
- La salida de `demo:seed` puede contener esa contraseña: no se pega en issues, PR ni registros de CI. En CI, las cuentas no necesitan contraseña conocida salvo en el E2E, que la lee de la salida en memoria como hace hoy.
- Un entorno accesible desde internet con cuentas sintéticas sigue siendo una superficie de ataque real (subida de ficheros, envío de correo, cuentas de administrador), aunque los datos sean falsos. Por eso `OPEN-SEED-05` no admite contraseñas publicadas.
- Los datos generados parecen reales a simple vista. La marca del centro y el nombre explícitamente ficticio son lo que evita que se traten como reales (`REQ-SEED-005`).

## 8. Impacto en copias de seguridad y restauración

- **Desarrollo**: no hay copias que importen (`ADR-030`: solo el repositorio). El conjunto se regenera con su semilla; esa es su «restauración».
- **Producción**: ninguno. Las tablas `seed_*` están vacías y `is_synthetic` es `false`.
- **Otros entornos permitidos**: un centro sintético entra en las copias como cualquier otro. No necesita política propia, pero no debe contarse como centro real en el panel de estado de copias (`REQ-BKP-004`) cuando exista: la marca permite excluirlo. Se anota para la especificación de `1.26`.
- Restaurar una copia que contenga centros sintéticos ya purgados los reintroduce; no es un problema de protección de datos (no son personales), solo de orden.

## 9. Reversión de la entrega

- `1.15b-a`: revertir el código; las migraciones se quedan (aditivas). Los centros generados se retiran recreando la base de desarrollo. El cambio en `e2e-real-tenant.php` es compatible hacia atrás solo con la columna presente.
- `1.15b-b`: revertir el código; sin esquema.
- `1.15b-c`: revertir el código; sin esquema.
- `1.15b-d`: revertir el código; la purga no deja estado propio.

En producción no hay nada que revertir salvo las migraciones, que no tienen efecto funcional.
