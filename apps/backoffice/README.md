# apps/backoffice

SPA propia del backoffice de plataforma (`REQ-BO-007`, `ADR-046 §4.1`). Especificación: `docs/modulos/REQ-BO/interfaz.md`.

- `npm run dev`: Vite en `http://panel.plataforma-bo.test:5174` (necesita `127.0.0.1 panel.plataforma-bo.test` en `hosts` y la API
  en el puerto 8000).
- Pantallas (`1.6f-a` y `1.6f-b`): `/activar/:token`, `/entrar`, `/segundo-factor`, `/centros`, `/centros/nuevo`, `/centros/:id`,
  `/autorizaciones`, `/autorizaciones/:id` (`src/areas/`). Manual:
  `docs/manual-usuario/plataforma.md`.
- **Código copiado de `apps/web`** (`ADR-096`): no se edita aquí. Se cambia en `apps/web` y se ejecuta `npm run sync-ui` en el
  mismo PR; el CI ejecuta `npm run sync-ui:check`. La lista de rutas está en `scripts/sync-ui.mjs`.
- Checks: `npm run lint`, `lint:i18n`, `typecheck`, `test`, `build`.
- Datos para desarrollo (solo local/testing): `apps/api/tests/Support/e2e-real-platform.php setup`.
- **E2E real** (`e2e-real/`, `npm run test:e2e:real`): necesita la API en `:8000` y el *worker*; construye la imagen de producción
  (`infra/containers/backoffice`) y la une a la API con `scripts/e2e-edge.mjs`, como Traefik. Número de tests en
  `e2e-real-esperados.json`. Detalle: `SYSADMIN.md §2d.0`.
