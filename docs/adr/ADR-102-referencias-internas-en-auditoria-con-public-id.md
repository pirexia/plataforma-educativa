# ADR-102 — En la auditoría, las claves internas se registran como `public_id`

**Estado**: **ACEPTADA** (2026-12-28, el usuario, tarjeta de decisión del issue #455).

**Amplía `ADR-035 §4`**: donde un valor se registraría y es una clave interna, se registra el identificador público. Las políticas `Full`, `Selective` y `Redacted` no cambian. `ADR-029` y `ADR-034` siguen vigentes.

## Contexto

`changes` guardaba las claves foráneas `bigint` (`group_id`, `created_by`…) y `GET /audit-logs` y su exportación las devolvían, contra `ADR-029` («la clave interna no sale de la base de datos ni de la capa de aplicación»).

## Decisión

Al construir `changes` (`AuditChangeBuilder`, paso 5), una columna `bigint` que sea clave foránea, o se llame `*_id` o `*_by`, registra el `public_id` de la fila enlazada. Si no lo hay (destino sin `public_id`, referencia sin clave foránea, fila no visible o sin privilegio de lectura), la entrada es `{"redacted":"identifier", …}`. Las columnas se leen del catálogo de PostgreSQL (`AuditReferenceResolver`), no de una lista por modelo.

**Lo ya escrito no cambia** (`audit_logs` es de solo anexar): las filas anteriores conservan la clave interna.

## Alternativas descartadas

Traducir al servir (una consulta por fila leída y resolución por tipo en cada lectura y exportación) y redactar siempre las claves foráneas (la auditoría dejaría de decir qué se enlazó).

## Consecuencias

Una consulta por clave interna registrada, en la transacción de negocio y con el mismo rol y RLS. Quedan fuera los identificadores guardados dentro de columnas `jsonb`.
