---
name: i18n-cuatro-idiomas
description: Reglas de internacionalización del proyecto. Úsala al escribir cualquier texto visible, plantilla de documento, correo, notificación o campo de contenido editable por el centro.
---

# Internacionalización

Idiomas obligatorios: **es-ES (por defecto), en, de, fr** (`ADR-021`). El idioma se elige **por usuario**, no por tenant.

## Tres capas, no una

1. **Interfaz**: ningún literal escrito en el código (`INV-009`). Todo por clave de traducción.
2. **Documentos y comunicaciones generadas**: boletines, informes de desarrollo, facturas, recibos, autorizaciones, certificados, circulares y correos transaccionales se emiten **en el idioma del destinatario**, no en el del emisor ni en el del sistema.
3. **Contenido del centro**: nombres de asignaturas y actividades, condiciones de uso, páginas públicas. Campos multi-idioma con idioma de respaldo cuando falte traducción.

La capa 2 es la que se olvida y la que no se puede añadir después sin reescribir toda la generación de documentos.

## Reglas prácticas

- El idioma del destinatario se resuelve **al generar** el documento, no al encolarlo: un job que renderiza un PDF debe recibir el idioma en su payload.
- Fechas, monedas y números se formatean según la localización del usuario. La moneda es la del tenant.
- Nunca construyas frases concatenando fragmentos traducidos: el orden cambia entre idiomas. Usa una clave por frase completa con parámetros.
- Cuidado con plurales y géneros: usa el sistema de pluralización, no condicionales.
- Toda clave nueva se añade a los cuatro ficheros de idioma en el mismo commit, aunque sea con el texto en castellano pendiente de traducir.
- La traducción a en/de/fr de esas claves pendientes: hasta ~15 claves nuevas no legales las traduce la sesión orquestadora directamente (lanzar `traductor` cuesta más que traducirlas); con más, el subagente `traductor` (Haiku), después de `implementer`. Tratamiento formal («Sie», «vous»), placeholders intactos y paridad comprobada con `TranslationParityTest` (skill `ahorro-de-cuota`, punto 9; resumen en `CLAUDE.md §2`).
- **Textos legales, de consentimiento, de privacidad y de seguridad** (p. ej. `prl.protocol.minimal`): los traducen `implementer` o `traductor`, no la sesión, y **se avisa siempre al usuario** (`ADR-097`). El agente lista en su informe la clave, el texto es-ES y las tres traducciones; la sesión lo traslada en su respuesta y en la sección «Textos legales traducidos» del PR. El texto legal que redacta cada centro es contenido suyo y no se genera.
- Antes de cerrar un módulo, ejecuta el informe de cobertura de traducción.
