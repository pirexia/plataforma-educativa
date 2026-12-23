# Pendiente de consolidar (`ADR-098 §2.1`)

`CHANGELOG.md`, `memory.md` y `docs/metricas-agentes.md` **no se editan en un PR normal**: todos añadían líneas en el mismo sitio y casi todos los PR chocaban. Cada PR crea aquí ficheros propios.

| Carpeta | Nombre del fichero | Contenido |
|---|---|---|
| `changelog/` | `AAAA-MM-DD-<paso-o-issue>.md` | Una entrada con el formato de `CHANGELOG.md`: empieza por `## AAAA-MM-DD · título` |
| `memoria/` | `AAAA-MM-DD-<paso-o-issue>.md` | La nota viva del paso (`CLAUDE.md §3`): se sobrescribe mientras dura. Empieza por `**` |
| `metricas/` | `AAAA-MM-DD-<paso-o-issue>.md` | Solo filas de la tabla «Registro» (8 columnas), sin cabecera. Las tablas «Codex» y de pilotos no reciben fragmentos: sus datos van en la columna Notas |

`<paso-o-issue>` en minúsculas, cifras y guiones (`1-18-a2`, `issue-927`), distinto del de cualquier otro PR abierto.

**Al arrancar una sesión** se leen `memory.md` y todo `memoria/`: el estado vigente es la suma de los dos.

**Consolidar**: al cerrar fase, o antes si hay más de 30 ficheros, en un PR que no haga otra cosa, sin otra consolidación abierta y sin ningún PR abierto que modifique un fichero ya existente de aquí (la consolidación lo borraría):

```bash
bash infra/tools/consolidar-pendientes.sh
```

Comprobar el formato sin tocar nada: `bash infra/tools/consolidar-pendientes.sh --comprobar` (lo ejecuta el CI).
