# ADR-095 · GitHub Copilot CLI (plan Free) como segunda consulta auxiliar

**Estado**: ACEPTADA (2026-12-15, el usuario: «monta el guion para usarlo siempre que salga rentable a nivel de tokens»)
**Fecha**: 2026-12-15
**Sustituye en parte a**: `ADR-093`, solo en la alternativa descartada «Copilot como nivel propio». Lo demás de `ADR-093` sigue vigente.

> **Retirado (2026-12-28, decisión del usuario al cerrar el piloto de `ADR-093`).** Se eliminan los guiones `infra/tools/nemotron-ask` y `copilot-ask`, sus pruebas, la skill `consulta-nemotron` y las consultas de `explorer`, `triage-ci` y `doc-precheck`. Cifras anotadas en trabajo real: 5 consultas a Nemotron (2 respondidas, una errónea; 3 fallidas), 0 de Copilot y ningún ahorro medido; en la nube no hay clave ni CLI. El texto de abajo se conserva como registro. Codex (`ADR-069`) no cambia.

## Contexto

`ADR-093` descartó Copilot porque no estaba instalado, se suponía un tope de 50 peticiones al mes y su papel (revisar el diff) ya lo cubre Codex. El 2026-12-14 el usuario pidió instalarlo y usarlo siempre que ahorre tokens de Claude.

Hechos comprobados entre el 2026-12-14 y el 2026-12-15:

- `@github/copilot` 1.0.126 está instalado con npm, que es el método oficial. La sesión está iniciada como el usuario. WSL no tiene llavero, así que el token queda en `~/.copilot/config.json`, con permisos 600.
- La cuota real de la cuenta, según `gh api /copilot_internal/user`, que se consulta sin gastar peticiones, es de **200 peticiones de chat al mes** y 0 premium, con reinicio el día 1. El CLI funciona con esa cuota: la prueba del 2026-12-15 pasó de 200 a 199. La API puede tardar en reflejar el gasto.
- En modo `-p -s`, Copilot **no** toma la entrada estándar como contexto. El material tiene que ir dentro del prompt.
- Cada llamada añade unos 3,6 k tokens de sistema, que corren a cargo de Copilot y no de Claude.

## Opciones consideradas

1. Solo uso manual, sin guion.
2. Un guion propio con las barreras de `ADR-093`, reserva de cuota para el usuario y un criterio de uso por rentabilidad.
3. Copilot como revisor obligatorio o como sustituto de los revisores de Claude.

## Decisión

Opción 2.

1. **Interfaz propia** (`RNF-MANT-007`): `infra/tools/copilot-ask`. Reutiliza los filtros de `nemotron-ask` cargando su código, sin copiarlo, así que la barrera de datos es la misma. Copilot corre con `--available-tools ""`, sin instrucciones personalizadas y en un directorio temporal vacío. No lee el disco, no ejecuta órdenes y no usa el MCP de GitHub. El material va en el prompt, con un tope de 100 KB por el límite de un argumento en Linux.
2. **Reserva**: con un candado por usuario que serializa la comprobación y la llamada, antes de cada llamada se consulta la cuota que queda. Si es igual o menor que 50, que se reservan para el uso manual del usuario y se ajustan con `--reserve`, el guion se niega con código 6. Si no se puede leer la cuota, también se niega: no se gasta a ciegas.
3. **Criterio de rentabilidad**:
   - Nemotron va primero, porque es gratuito, no tiene tope mensual y admite 400 KB.
   - Copilot se usa cuando ahorra tokens de Claude y Nemotron no sirve:
     - (a) `nemotron-ask` falla, con código 4 o 5, o está limitado (`429`).
     - (b) Hace falta una segunda opinión de otra familia de modelos sobre un fragmento o diff de 100 KB como máximo, en una duda que Claude resolvería con un subagente o leyendo él mismo.
     - (c) La respuesta de Nemotron es dudosa y contrastarla con Copilot cuesta menos que leer el material.
   - Para un material que Claude puede leer en menos de unas 300 líneas, no compensa usar ninguno de los dos.
4. **Sin autoridad**: igual que Nemotron, la respuesta es una pista que la sesión verifica. Copilot no sustituye a Codex ni a ningún revisor obligatorio (`ADR-069`, `ADR-050`), ni a `verificador`.
5. **Traza**: cada uso lleva una fila en `docs/metricas-agentes.md`, con la cuota de antes y de después y la estimación de los tokens de Claude evitados. Entra en el piloto de `ADR-093`, que termina el 2026-12-28.

## Alternativas descartadas y por qué

- **Solo uso manual**: el usuario pidió expresamente que se use siempre que sea rentable.
- **Revisor obligatorio o sustituto de revisores**: no hay evidencia de su calidad en este proyecto, y una cuota limitada no puede sostener un paso obligatorio del proceso.
- **Pasar el material por la entrada estándar**: Copilot lo ignora en `-p -s` (comprobado el 2026-12-15).
