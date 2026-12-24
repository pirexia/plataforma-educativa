## 2026-12-24 · Cabeceras de seguridad básicas (#704, parcial)

- La API y el nginx de la SPA envían `X-Content-Type-Options`, `X-Frame-Options` y `Referrer-Policy` (la SPA, además, `Permissions-Policy`) en toda respuesta (`RSEC-OWASP-005`, `CLAUDE.md §8`). Quedan pendientes la CSP (#677) y HSTS, que espera al certificado de producción.
