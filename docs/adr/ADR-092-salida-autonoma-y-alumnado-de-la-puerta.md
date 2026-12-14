# ADR-092 · Salida autónoma del menor: alumnado de la puerta, `prl` depende de `alum` y quinto `kind` de `terms_versions`

**Estado**: **ACEPTADA** (2026-12-08, el usuario, al aprobar la especificación del paso `1.14c` con `OPEN-PRL-07` A y `OPEN-PRL-08` A).
**Fecha**: 2026-12-08
**Paso**: `1.14c · REQ-FAM-UNIT-005 + REQ-PRL-004` (`docs/modulos/REQ-PRL/funcional.md`, sección «Paso `1.14c`», apartados 2 y 12).
**Sustituye en parte a `ADR-068`**, solo en los tres puntos de `§Decisión`. El resto de `ADR-068` sigue vigente, incluida la condición de revisión de `§5.1` para `COM`, `RRHH` y `ESP`.
**`ADR-094` (`PROPUESTA`, 2026-12-14, paso `1.14d-b`) propone sustituir en parte** la decisión (a): se mantiene «faceta de alumno viva, sin exigir matrícula», pero desaparece la intersección con el universo de `OPEN-068-06` que `RN-PRL-30` conservaba (alumnado sin unidad familiar ni vínculo incluido). (b) y (c) siguen vigentes.
**Se apoya en**: `ADR-032` (fuente única de la lista), `ADR-045 §4.5` (dependencias y aristas nuevas), `ADR-048` (contratos construidos con su primer consumidor), `ADR-070` (texto legal en texto plano, que rige también para el `kind` nuevo).

## Contexto

El paso `1.14c` cierra `OPEN-FAM-UNIT-52` (la puerta debe devolver solo alumnos) y añade la autorización de salida autónoma. Su especificación (apartado 2, `C-1c-2`, `C-1c-3`, `C-1c-7`) encontró tres puntos de `ADR-068` que no encajan:

1. `OPEN-068-06` dice que, con `1.15`, la puerta busca «alumnado matriculado». Con esa lectura, un alumno sin matrícula que cubra hoy (verano, día no lectivo con aula matinal) no aparecería en la puerta y no podría ser entregado ni a una persona de su lista.
2. Distinguir alumno de no alumno exige `Alum\Domain\StudentDirectory`, y evaluar la etapa exige el puerto de etapa que implementa `alum`. `ADR-068 §6 L3` fija `prl` con `depends_on ['fam_unit']`.
3. La autorización de salida autónoma se acepta sobre un texto versionado, y `ADR-068 §6 L2` cerró `terms_versions.kind` en 4 valores.

## Decisión

- **(a) `OPEN-068-06`**: «Con `1.15`, alumnado matriculado» pasa a «**persona con faceta de alumno viva**» (`StudentDirectory`, sin exigir matrícula). Lo aplica `RN-PRL-30`.
- **(b) `§6 L3`**: `prl` pasa a `depends_on ['fam_unit', 'alum']`. Se leen igual la frase de `depends_on` de `§5.1` y `CA-068-07`, que expresan la misma decisión.
- **(c) `§6 L2`**: el `CHECK` de `terms_versions.kind` y el vocabulario de `TermsVersionService` pasan de **4 a 5** valores con `autorizacion_salida_autonoma`.

## Motivo

- (a) Matrícula responde a «¿cursa este año?»; la puerta necesita «¿es alumno del centro?». Exigir matrícula dejaría fuera a alumnos reales en días con servicio y sin curso lectivo, lo mismo que llevó a `OPEN-FAM-UNIT-39`.
- (b) Sin `alum` no hay forma de saber quién es alumno ni su etapa. La alternativa (que `prl` reconstruya ese dato o lo copie) duplica la fuente y contradice `ADR-032`. El grafo sigue sin ciclos: `prl → {fam_unit, alum}`, `alum → {curso, acad, fam_unit}`, `acad → {curso}`, y nadie depende de `prl`. `fam_unit` no importa `alum`: declara el puerto de etapa y `alum` lo implementa (`INV-007`).
- (c) La autorización tiene que demostrar qué texto aceptó el tutor y en qué versión. `terms_versions` ya es el mecanismo para eso (`ADR-066`, `ADR-068`); un mecanismo paralelo no aporta nada.

## Consecuencias

- **Despliegue**: un centro con `prl` contratado y sin `alum` **pierde la puerta** (fallo en cerrado: no encuentra alumnos y nadie sale solo). Antes de desplegar `1.14c` hay que contratar `alum` (y con él `curso` y `acad`, `RMOD-006`) en cada centro con `prl`. Según `ADR-045 §4.5`, `platform:sync-registry` informa de la arista nueva y no contrata nada; lo hace un humano desde la matriz. Es una decisión con efecto en la factura (`RMOD-007`). Lo documenta `REQ-PRL/operacion.md`.
- Contratar `prl` arrastra a partir de ahora `alum`, `curso` y `acad` en la vista previa de impacto.
- Los datos de E2E de la puerta tienen que crear alumnos con faceta `students` (`C-1c-9`).
- La migración de `kind` amplía un `CHECK`. Es aditiva y compatible con la versión anterior. El texto `autorizacion_salida_autonoma` es contenido del centro en texto plano (`ADR-062`, `ADR-070`) y no se traduce de forma automática. No activa el muro de condiciones, que solo mira `condiciones_uso` (`ADR-067`).

## Alternativas descartadas

- **Mantener «matriculado»**: deja alumnos reales fuera de la puerta en verano y en días no lectivos.
- **`prl` sin `alum`, con lectura directa o copia del dato de alumno**: rompe `INV-007` o crea una segunda fuente que caduca.
- **Texto de la autorización fuera de `terms_versions`**: duplica el versionado, la publicación y la auditoría que ya existen.
