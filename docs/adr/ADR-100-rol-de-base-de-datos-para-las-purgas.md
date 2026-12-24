# ADR-100 · Un rol propio para la purga de tablas de solo anexar

**Estado**: **ACEPTADA** (2026-12-24, el usuario, tarjeta de decisión del issue #457).
**Fecha**: 2026-12-24
**Amplía** `ADR-033 §5` (roles de base de datos): de tres a cuatro.
**Afecta a**: `INV-001`, `INV-003`, `REQ-AUTH-001`, `REQ-AUTH-004`.

## Contexto

El `worker` recibía `DB_OWNER_*` porque tres purgas de `auth-maintenance` usaban la conexión del propietario del esquema. Esas credenciales permiten alterar tablas y desactivar la RLS. Solo `login_attempts` es de solo anexar; las dos tablas SAML admiten `DELETE` con el rol de la aplicación.

## Decisión

- Rol `plataforma_purge`: `LOGIN`, sin `BYPASSRLS`, sin privilegios por defecto. Cada migración le concede, tabla a tabla, `SELECT` y `DELETE`. Hoy solo `login_attempts`.
- Las purgas de `saml_auth_requests` y `saml_consumed_assertions` pasan a la conexión de la aplicación.
- El rol lo crea el aprovisionamiento (`01-tenancy.sql.tpl`, `TENANCY_PURGE_PASSWORD`); el `worker` se conecta con `DB_PURGE_*` y deja de recibir `DB_OWNER_*`.

Descartado: funciones `SECURITY DEFINER` (evitan la contraseña nueva, pero permiten a la aplicación borrar filas antiguas de esas tablas).

## Consecuencias

- Un secreto más y un paso manual en instalaciones existentes (`SYSADMIN.md`).
- Una tabla de solo anexar nueva con purga exige su `GRANT` en la migración; `PurgeRoleTest` fija la lista de privilegios.
