# ADR-099 · Sin ningún tutor vinculado activo, un tercero autorizado no puede recoger

**Estado**: **ACEPTADA** (2026-12-24, el usuario, tarjeta de decisión del issue #879).
**Fecha**: 2026-12-24
**Sustituye en parte a `ADR-094`**: solo el matiz de `D3` sobre el issue #879 (opción A, del 2026-12-15) y la frase del Contexto que lo anuncia. El resto sigue vigente.
**Afecta a**: `RN-FAM-UNIT-82` a `-85`, `RN-PRL-30`, `REQ-FAM-UNIT/api.md §8.1`, `INV-002`, `INV-008`.

## Contexto

Una autorización de recogida de un tercero seguía vigente aunque después se borraran todos los vínculos de los tutores del alumno. En ese estado nadie de la familia puede revocarla y la puerta permitía entregar al menor. `ADR-094 D3` lo dejó así (opción A). El 2026-12-24 el usuario cambia la decisión.

## Decisión

Una autorización de tercero (`permanente` o `puntual`) **solo es vigente si el alumno tiene al menos un vínculo vivo en estado `activo`** con un tutor vivo. No se exige representación legal ni que sea el tutor que la firmó.

- No se borra ni se retira nada: la fila se conserva y **vuelve a valer** si se vincula de nuevo un tutor.
- Se aplica en el cálculo de la lista (`PickupListService::compose()`), en el filtro `effective` y en `is_effective`. Causa nueva: `ineffective_reason = sin_tutor` (sin `revocacion_tutor.leer` se ve `no_vigente`, como las demás).
- Un vínculo `revocado` no cuenta como tutor vinculado.
- Quitar al alumno de la unidad familiar, por sí solo, no cambia nada mientras quede un tutor vinculado.
- La comprobación dentro de la transacción de entrega bloquea los tutores y vínculos vivos del alumno (`lockGrantRows()`).

## Consecuencias

- Un alumno cuyos vínculos se borran por error no puede ser recogido por terceros hasta corregirlo. Es denegar por defecto.
- El barrido de fotografías no cambia: conserva la de un tercero con autorización sin retirar ni caducar.
