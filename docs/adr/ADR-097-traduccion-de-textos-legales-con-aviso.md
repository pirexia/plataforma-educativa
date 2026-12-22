# ADR-097 · Los textos legales del producto los traducen los agentes, con aviso al usuario

**Estado**: **ACEPTADA** (2026-12-22, el usuario).
**Fecha**: 2026-12-22
**Origen**: auditoría de instrucciones de Claude Code del 2026-12-22. `implementer` tenía orden de traducir los textos legales y `CLAUDE.md §2` lo prohibía «en ningún caso». La sesión propuso mantener la prohibición; el usuario decidió lo contrario.
**Sustituye en parte a**: `ADR-079` (`§4.6`, punto 4, traducción humana de las plantillas legales), `ADR-082` (`§4.5`, texto de la acción de firmar cuando lo redacta la plataforma; `§4.6.1`, justificante de firma; y fila `INV-009`; en los tres casos solo textos fijos del producto), `ADR-078` (la frase sobre textos legales de un documento) y `ADR-072` (`§4.2`, la frase sobre el aviso legal y la política de privacidad, y la condición de traducción humana de `OPEN-072-05`). El resto de esos ADR sigue vigente.

## Contexto

Los textos legales, de consentimiento, de privacidad y de seguridad quedaban en es-ES en los cuatro idiomas hasta que una persona los tradujera. Eso deja la interfaz a medias en en, de y fr.

## Decisión

1. `implementer` y `traductor` traducen a en, de y fr los textos legales, de consentimiento, de privacidad y de seguridad **fijos del producto** (claves de idioma y plantillas).
2. **Se avisa siempre al usuario.** El agente lista en su informe la clave, el texto es-ES y las tres traducciones. La sesión lo traslada en su respuesta y en la sección «Textos legales traducidos» del PR.
3. La traducción es literal: no suaviza, resume ni adapta el alcance jurídico. Las dudas se señalan.
4. No cambia el contenido que redacta cada centro (condiciones de uso, consentimientos propios): sigue sin generarse ni traducirse automáticamente (`ADR-062`, `ADR-070`).
5. No cambia la validación jurídica que exige `ADR-082` antes de usar la firma con datos reales.

## Discrepancia registrada (`CLAUDE.md §0`)

El criterio de la sesión era mantener la traducción humana: una traducción imprecisa de un consentimiento puede restarle validez, y `traductor` corre en Haiku. El aviso permite revisar cada texto, pero no garantiza que alguien lo haga: el PR no se bloquea por ello.

## Alternativas descartadas

- **Solo traducción humana**: lo vigente hasta hoy; la descarta el usuario.
- **Traducir y bloquear la mezcla hasta la revisión humana**: el usuario pidió aviso, no bloqueo.

## Consecuencias

- Los textos legales que hoy siguen en es-ES no se traducen con este cambio: se hará cuando se toque su módulo o cuando el usuario lo pida.
- `ADR-077` (certificado de destrucción, `OPEN-PURGA-09`) y `ADR-081` (mandato SEPA y preaviso, `OPEN-PAY-06`) siguen en `PROPUESTA` y piden traducción humana. No se modifican aquí: se resuelve al aceptarlos, teniendo en cuenta este ADR.
