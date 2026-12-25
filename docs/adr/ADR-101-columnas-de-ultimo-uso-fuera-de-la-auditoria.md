# ADR-101 — Columnas de «último uso» fuera del registro automático de auditoría

**Estado**: **ACEPTADA** (2026-12-25, el usuario, tarjeta de decisión del issue #142).

**Amplía `ADR-040`**: allí se excluyen eventos enteros; aquí, columnas concretas de un `updated`. `ADR-035` y `ADR-040` siguen vigentes.

## Contexto

`REQ-AUTH/datos.md §C.2` y `§E.2` dicen que `user_mfa_factors.last_used_at`, `last_used_step` y `user_identities.last_login_at` no se registran. El mecanismo automático no lo cumplía: cada acceso con segundo factor escribía una fila `updated` en `audit_logs`.

## Decisión

`Auditable::auditUsageOnlyAttributes()` (`[]` por defecto en `HasAuditableAttributes`) declara columnas de último uso. No entran en `changes` y, si son lo único que cambia, no hay fila `updated`. Solo afecta a `updated`.

Declaran columnas únicamente `MfaFactor` (`last_used_at`, `last_used_step`) y `UserIdentity` (`last_login_at`). Un test de arquitectura fija la lista: añadir otra exige un ADR que justifique lo que pide `ADR-040 §4.5` (el hecho consta por otro camino, fijado con test, y el ahorro es material).

## Justificación

El acceso consta como `login` sobre `User` (`ADR-039`) y en `login_attempts`, y la columna guarda el último instante. El volumen es una fila por acceso.

## Consecuencias

Ni el `login` ni `login_attempts` dicen **qué factor** se usó; las filas `updated` suprimidas lo indicaban de forma indirecta. Si hiciera falta, se añade al contexto del evento `login`, no recuperando esas filas.
