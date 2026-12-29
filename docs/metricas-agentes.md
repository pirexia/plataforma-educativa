# Métricas de subagentes

Registro del gasto de cada subagente, para calibrar el tamaño de los tramos de `implementer` y el uso de revisores (norma de ahorro de cuota, `CLAUDE.md` sección 2, punto 4).

**Cómo se mantiene.** Al terminar cada subagente se añade una fila con los datos de su aviso de fin (`subagent_tokens`, `tool_uses`, `duration_ms`). En una reanudación el aviso muestra cifras **acumuladas** del agente: se anota el **delta**. Al cerrar cada paso se recalculan media, mediana y tokens por llamada **por tipo de agente** (sección «Resumen») y se decide el número de tramos del paso siguiente. Con menos de 5 observaciones por tipo, las cifras son orientativas.

**Limitación.** `subagent_tokens` parece contar solo tokens nuevos (entrada no cacheada y salida), no las lecturas de caché: una reanudación muestra pocos tokens aunque haga decenas de llamadas. Sirve para comparar tramos entre sí, no como coste real. Si el cliente muestra el consumo de cuota de un paso, anotarlo en «Notas».

**Nemotron (`ADR-093`, piloto hasta el 2026-12-28).** Cada consulta con `infra/tools/nemotron-ask` añade una fila con el agente `nemotron-ask (ultra|lightning)`, los tokens de su línea de stderr (`tokens_in`+`tokens_out`, que no gastan cuota de Claude) y, en Notas, la estimación de los tokens de Claude evitados. Al cerrar el piloto se suman para decidir si se mantiene. Igual con `copilot-ask` (`ADR-095`): agente `copilot-ask`, y en Notas `cuota_chat_antes`/`_despues` y los tokens de Claude evitados. Cómo medir el uso: «Piloto: uso de Nemotron y Copilot», al final. **Piloto cerrado el 2026-12-28: Nemotron y Copilot retirados; Codex sigue (`ADR-069`).**

## Registro

| Paso | Agente | Tramo / pasada | Tokens | Llamadas | Min | Tok/llamada | Notas |
|------|--------|----------------|-------:|---------:|----:|------------:|-------|
| 1.14b-a | implementer | P1 implementación | 727282 | 209 | 97.7 | 3480 | 13 endpoints, 3 migraciones, Core |
| 1.14b-a | implementer | P2 correcciones (S3, límites, índices, docs) | 86340 | 65 | 58.2 | 1328 | reanudación |
| 1.14b-a | implementer | P3 correcciones (N1, tests, docs) | 35504 | 46 | 39.4 | 772 | reanudación |
| 1.14b-a | traductor | 26 claves × 3 idiomas | 65742 | 22 | 1.5 | 2988 | |
| 1.14b-a | traductor | 1 clave | 30285 | 12 | 0.5 | 2524 | |
| 1.14b-a | verificador | suite completa (rojo por `gd` ausente) | 35229 | 12 | 11.6 | 2936 | |
| 1.14b-a | verificador | suite completa (verde) | 36419 | 13 | 23.1 | 2802 | |
| 1.14b-a | db-reviewer | ronda 1 | 88525 | 14 | 2.0 | 6323 | |
| 1.14b-a | security-reviewer | ronda 1 | 185996 | 39 | 5.9 | 4769 | |
| 1.14b-a | doc-reviewer | ronda 1 | 127967 | 25 | 3.1 | 5119 | |
| 1.14b-a | db-reviewer | ronda 2 | 61726 | 4 | 0.6 | 15432 | |
| 1.14b-a | security-reviewer | ronda 2 | 101950 | 15 | 2.3 | 6797 | |
| 1.14b-a | doc-reviewer | ronda 2 | 108809 | 20 | 2.6 | 5440 | |
| proceso | architect (Opus) | ADR-069 Codex | 137258 | 27 | 5.1 | 5084 | lee ADR-049/050, skill y agentes |
| proceso | implementer | recorte CLAUDE.md y memory.md | 140117 | 22 | 4.8 | 6369 | 3 commits, solo documentación |
| 1.14b-b | implementer | P1 implementación (agente único, sin tramos) | 632476 | 197 | 70.7 | 3211 | módulo prl, E2E real; referencia de agente largo |
| 1.14b-b | implementer | P2 correcciones (M1, docs) | 51243 | 32 | 16.6 | 1601 | reanudación; tokens = delta; llamadas y min tal como los reporta el aviso |
| 1.14b-b | implementer | P3 ajuste S3 | 15863 | 9 | 6.2 | 1763 | reanudación |
| 1.14b-b | traductor | 25 claves × 3 idiomas | 54572 | 17 | 1.0 | 3210 | |
| 1.14b-b | traducción directa (sesión) | 1 clave × 3 idiomas | ~3000 | 4 | <1 | n/d | regla de traducciones pequeñas |
| 1.14b-b | doc-precheck | pasada previa | 83036 | 12 | 1.1 | 6920 | |
| 1.14b-b | db-reviewer | ronda única | 76023 | 5 | 1.3 | 15205 | 0 C/A/M |
| 1.14b-b | security-reviewer | ronda única | 145515 | 18 | 3.1 | 8084 | 2 Medios |
| 1.14b-b | doc-reviewer | ronda única | 103117 | 18 | 2.2 | 5729 | 3 Medios |
| 1.14b-b | verificador | suite completa + E2E real | 37742 | 17 | 11.7 | 2220 | |
| 1.14b-c (spec) | spec-writer (Opus) | P1 especificación UI §23 | 197804 | 37 | 7.9 | 5346 | clasificación crítico; partición c1/c2 |
| 1.14b-c (spec) | spec-writer (Opus) | P2 enmiendas tras doc-reviewer | 75177 | 31 | 4.2 | 2425 | reanudación; tokens = delta (273k acumulado) |
| 1.14b-c (proceso) | general-purpose (Sonnet) | 3 skills nuevas | 91759 | 14 | 1.5 | 6554 | frontend-spa, auditoria, colas-y-workers |
| 1.14b-c (spec) | doc-precheck | pasada 1 | 86340 | 11 | 0.9 | 7849 | 4 hallazgos |
| 1.14b-c (spec) | doc-reviewer | ronda única | 194526 | 41 | 4.0 | 4744 | 0 C/A, 7 Medios, 12 Bajos |
| 1.14b-c (spec) | doc-precheck | pasada 2 (sobre enmiendas) | 110265 | 15 | 1.6 | 7351 | 2 menores |
| 1.14b-c1 | implementer | T1 lectura | 174266 | 40 | 6.2 | 4357 | 16 ficheros, 1634 líneas; sin incidencias |
| 1.14b-c1 | implementer | T2 escritura | 87130 | 32 | 4.2 | 2723 | reanudación; delta de 261396 acumulado; 21 tests nuevos |
| 1.14b-c1 | traductor | 120 claves × 3 idiomas | 82128 | 14 | 1.9 | 5866 | 7 [NT] dejadas; list.empty revertida a es-ES |
| 1.14b-c1 | implementer | T3 E2E real | 46821 | 24 | 6.6 | 1951 | reanudación; delta |
| 1.14b-c1 | verificador | suite web tras T3 | 27642 | 10 | 2.3 | 2764 | 1 rojo (falso positivo roleLiterals), corregido por la sesión |
| 1.14b-c1 | security-reviewer | ronda única, columna acotada | 130561 | 21 | 2.3 | 6217 | 0 C/A; 2 Bajos + 1 observación |
| 1.14b-c1 | implementer | correcciones de revisión (ronda 1) | 11000 | 7 | 2.1 | n/d | reanudación; delta aprox. |
| 1.14b-c1 | implementer | corrección de carrera (ronda 2) | 9200 | 7 | 2.3 | n/d | reanudación; delta aprox. |
| 1.14b-c2 | implementer | T1 módulo web y lectura | 196982 | 43 | 9.5 | n/d | 30 ficheros; 50 tests |
| 1.14b-c2 | implementer | T1b nombres en alertas (API) y filtro fecha | 122350 | 31 | 5.5 | n/d | decisión del usuario |
| 1.14b-c2 | implementer | T2 salida, entrada y alerta | 205803 | 50 | 12.3 | n/d | 31 tests nuevos |
| 1.14b-c2 | traductor | 93 claves × 3 idiomas | 77710 | 20 | 2.2 | n/d | 8 [NT] dejadas |
| 1.14b-c2 | implementer | T3 E2E real | 152085 | 38 | 10.3 | n/d | 3/3; S3 falso |
| 1.14b-c2 | implementer | #518 y suites completas | 87183 | 27 | 12.2 | n/d | Pest 2210 y Vitest 2000 |
| 1.14b-c2 | security-reviewer | lista completa (sin Codex) | 115441 | 22 | 2.5 | n/d | 0 C/A; 2 Bajos; 1 duda de auditoría |
| 1.14b-c2 | implementer | correcciones B-1 y B-2 | 68183 | 9 | 3.2 | n/d | |
| 1.14b-c2 | doc-precheck | ronda 1 | 111236 | 12 | 1.6 | n/d | |
| 1.14b-c2 | implementer | auditoría del listado de alertas y docs | 94927 | 23 | 4.6 | n/d | decisión del usuario |
| 1.14b-c2 | doc-reviewer | ronda 1 | 121728 | 32 | 3.1 | n/d | 0 C/A; 4 Medios; 4 Bajos |
| 1.14b-c2 | verificador | suite backend completa | 31284 | 13 | 9.8 | n/d | cifras intermedias; web no ejecutable (sin contenedor) |
| 1.14b-c2 | implementer | correcciones doc-reviewer y suite web | 79899 | 12 | 2.8 | n/d | |
| 1.14b-c2 | doc-precheck | ronda 2 | 110949 | 15 | 1.7 | n/d | 1 residuo, corregido por la sesión |
| 1.14b-d1 | spec-writer | especificación (Opus) | 196072 | 32 | 6.0 | n/d | propone partición `-d1`..`-d4`; 5 OPEN-PRL |
| 1.14b-d1 | implementer | T1 datos (migración) | 146377 | 48 | 23.9 | n/d | 576 Pest afectados |
| 1.14b-d1 | implementer | T2 bloqueo | 173499 | 54 | 13.1 | n/d | `Verificado` con cifra inflada (solapamiento) |
| 1.14b-d1 | db-reviewer | migración | 96199 | 10 | 1.6 | n/d | 0 C/A/M; 3 Bajos |
| 1.14b-d1 | security-reviewer | lista completa (sin Codex) | 107794 | 15 | 2.5 | n/d | 0 C/A; 1 Medio (tests de baja de vínculo/tutor); 4 Bajos |
| 1.14b-d1 | verificador | suite completa (1.ª) | 29655 | 6 | 12.4 | n/d | 1 fallo real de T2 (`grantFor()` compartida) |
| 1.14b-d1 | implementer | correcciones únicas | 112934 | 27 | 6.0 | n/d | 313 Pest afectados |
| 1.14b-d1 | verificador | suite completa (2.ª) | 33452 | 13 | 9.7 | n/d | 2161 + 65 Pest |
| 1.14b-d1 | doc-precheck | ronda 1 | 95212 | 10 | 1.1 | n/d | CHANGELOG y estados |
| 1.14b-d1 | verificador | E2E real (x2) | 81085 | 20 | 5.3 | n/d | fallo de entorno: `VITE_API_URL`; 3/3 al exportarla |
| 1.14b-d1 | doc-reviewer | ronda 1 | 131955 | 23 | 1.8 | n/d | 0 C/A; 5 Medios; 6 Bajos |
| 1.14b-d1 | implementer | correcciones doc-reviewer | 97122 | 15 | 1.9 | n/d | |
| 1.14b-d1 | doc-precheck | ronda 2 | 98539 | 13 | 1.2 | n/d | 3 residuos, corregidos por la sesión |
| proceso | implementer | aplicar ADR-069 (skill, docs) | 106801 | 16 | 2.4 | 6675 | |
| 1.15 (spec) | spec-writer (Opus) | especificación REQ-ALUM | 318164 | 58 | 13.3 | n/d | clasificación crítico; partición `-a`..`-d`; 30 OPEN-ALUM (8 bloqueantes resueltas) |
| 1.15 (spec) | doc-precheck | ronda 1 | 79851 | 8 | 0.9 | n/d | 0 hallazgos; CHANGELOG pendiente |
| 1.15 (spec) | doc-reviewer | ronda 1 | 152088 | 21 | 3.4 | n/d | 1 Alto, 7 Medios, 10 Bajos |
| 1.15 (spec) | spec-writer (Opus) | correcciones doc-reviewer | 73655 | 40 | 7.5 | n/d | reanudación; tokens = delta (391819 acumulado); reescribió funcional.md entero |
| 1.15 (spec) | doc-reviewer | ronda 2 | 130051 | 17 | 2.0 | n/d | 0 C/A; 2 Medios y 5 Bajos textuales, corregidos por la sesión |
| #426 recorte | doc-precheck | ronda 1 | 101226 | 6 | 1.1 | 16871 | 2 Medios, 6 Bajos; cifras de la notificación de fin de agente |
| #426 recorte | doc-reviewer | ronda 1 | 98835 | 5 | 0.9 | 19767 | 0 C/A; 3 Medios, 3 Bajos |
| #737 spec | spec-writer (Opus) | E2E-CI-a | 249466 | 52 | 7.4 | 4797 | sin `Bash` (no pudo commitear: lo hizo la sesión); 15 OPEN; error del encargo (`REQ-INF` no es infraestructura) |
| #737 spec | doc-precheck | ronda 1 | 138159 | 16 | 2.2 | 8635 | 1 Medio, 4 Bajos |
| #737 spec | doc-reviewer | ronda 1 | 151698 | 21 | 3.1 | 7224 | 0 C/A; 7 Medios, 8 Bajos |
| #737 spec | doc-precheck | ronda 2 | 113957 | 6 | 1.4 | 18993 | 3 Medios, 5 Bajos (uno era un dato falso propagado desde el doc-reviewer) |
| 0.10e-b | explorer | briefing | 64856 | 10 | 1.2 | 6486 | experimental (CLAUDE.md §2, punto 2): sin dato comparativo del `implementer` sin briefing |
| 0.10e-b | implementer | T1 (único tramo) | 107919 | 19 | 3.2 | 5680 | lib + 18 ficheros, 19 Pest y 10 Vitest nuevos, demostradas en rojo |
| 0.10e-b | verificador | suite completa | 41921 | 17 | 10.8 | 2466 | informe parcial: 1 fallo de entorno (imagen de la API de antes de `pcntl`); no pudo ejecutar web (sin contenedor `plataforma-web`); la sesión repitió suite y web |
| 0.10e-b | security-reviewer | ronda 1 | 87725 | 5 | 0.9 | 17545 | 0 C/A; 1 Medio (preexistente, #752) y Bajos; ejecutó tests a la vez que el `verificador` (comparten BD) |
| 0.10e-b | doc-precheck | ronda 1 | 95611 | 11 | 1.3 | 8692 | 0 C/A/M |
| 0.10e-b | doc-reviewer | ronda 1 | 106282 | 14 | 1.2 | 7592 | 0 C/A; 2 Medios, 6 Bajos |
| ADR-091 | architect (Opus) | redacción | 138335 | 27 | 3.8 | 5123 | PROPUESTA; 2 OPEN |
| ADR-091 | doc-precheck | ronda 1 | 126555 | 16 | 2.0 | 7910 | 3 Bajos |
| ADR-091 | doc-reviewer | ronda 1 | 113451 | 9 | 1.8 | 12606 | 0 C/A; 4 Medios, 6 Bajos; 3 decisiones derivadas sin aprobar |
| ADR-091 | architect (Opus) | correcciones doc-reviewer | 173730 | 25 | 2.6 | 6949 | reanudación; no consta si el dato de la notificación es delta o acumulado |
| ADR-091 | doc-precheck | ronda 2 | 104501 | 8 | 1.1 | 13063 | 1 Baja |
| #741 | security-reviewer | ronda 1 | 68944 | 6 | 0.4 | 11491 | 0 C/A |
| 1.14b cierre | explorer | inventario de subtramos | 79918 | 18 | 1.2 | 4440 | no detectó que `OPEN-PRL-01` ya estaba aprobada |
| 1.14b cierre | doc-precheck | commit de documentación | 72641 | 6 | 0.5 | 12107 | 1 contradicción real |
| 1.14b cierre | doc-reviewer | commit de documentación | 83937 | 7 | 0.7 | 11991 | 1 Medio (d2 sin dueño) y 3 Bajos |
| 0.10g-a (2026-12-22) | implementer | implementación completa | 243165 | 34 | 8.0 | 7151 | sin briefing de explorer (encargo ya acotado); sin Nemotron/Copilot en la nube |
| 0.10g-a (2026-12-22) | security-reviewer | ronda única | 133961 | 12 | 2.0 | 11163 | Sonnet, sin Codex; 0 Críticos/Altos, 2 Medios, 7 Bajos |
| 0.10g-a (2026-12-22) | doc-precheck | pasada mecánica | 76041 | 9 | 0.7 | 8449 | sin fallos del diff |
| 0.10g-a (2026-12-22) | doc-reviewer | ronda única | 155217 | 12 | 1.1 | 12934 | Sonnet, sin Codex; 4 Medios y 5 Bajos, corregidos |

| #760/#744/#752 y ADR-091 (2026-11-18) | doc-precheck | ronda 1 sobre #761-#765 | 90270 | 7 | 1.2 | n/d | 1 Alto (cabecera de REQUISITOS rota por la sesión), 5 Medios, 2 Bajos; no pudo ejecutar `gh api` (perfil sin ello) |
| #760/#744/#752 y ADR-091 (2026-11-18) | doc-reviewer | ronda 1 sobre #761-#765 | 94598 | 8 | 1.3 | n/d | 0 C/A; 4 Medios, 4 Bajos |
| proceso | explorer | inventario de herramientas de test y seguridad | 87211 | 12 | 1.4 | n/d | para el esquema gráfico; no consultó la protección de ramas de GitHub |

| E2E-CI-b | explorer | briefing | 154712 | 24 | 2.9 | n/d | encontró la contradicción FrankenPHP/artisan serve y la falta de `composer install`; experimental |
| E2E-CI-b | implementer | T1 (workflow, guiones, esperados, tiempos) | 172685 | 35 | 6.4 | n/d | 52 Vitest; no pudo validar el YAML (sin actionlint ni docker): 3 fallos de arranque en Actions corregidos por la sesión (`runner.temp` en `env`, `dockerfile:`, `env_file` de web) |
| E2E-CI-b | security-reviewer | ronda 1 | 99306 | 7 | 1.0 | n/d | 0 C/A/M; 2 Bajos (corregidos o documentados); Codex no disponible |
| E2E-CI-b | doc-precheck | ronda 1 | 81418 | 7 | 0.7 | n/d | 2 Bajos |
| E2E-CI-b | doc-reviewer | ronda 1 | 111375 | 11 | 1.4 | n/d | 0 C/A; 3 Medios, 6 Bajos (docs desfasadas respecto a lo ya demostrado en Actions) |

| proceso (2026-11-18) | explorer | inventario de grafos (artefacto) | 180864 | 46 | 4.7 | n/d | 8 grupos de datos; marcó lo no verificado (SSO, MFA parcial) |
| #846 (2026-12-07) | doc-precheck | ronda 1 | 86114 | 5 | 0.7 | n/d | 1 Medio, 2 Bajos |
| #846 (2026-12-07) | doc-reviewer | ronda 1 | 88849 | 7 | 0.9 | n/d | 1 Medio, 1 Bajo |
| #846 (2026-12-07) | doc-precheck | ronda 2 | 61385 | 3 | 0.2 | n/d | 3/3 corregidos |
| #844 (2026-12-08) | doc-reviewer | revisión | 68581 | 3 | 0.6 | n/d | 2 Medios de redacción |
| 1.14c (2026-12-08) | spec-writer (Opus) | especificación | 287492 | 60 | 8.0 | 4791 | 7 preguntas abiertas; sin Grep ni Glob |
| 1.14c (2026-12-08) | spec-writer (Opus) | reanudación: aprobación | 22967 | 49 | 2.2 | n/d | delta de tokens; no pudo escribir ADR ni plan |
| 1.14c (2026-12-08) | architect (Opus) | ADR-092 | 88525 | 19 | 1.5 | 4659 | detectó un error en operacion.md |
| 1.14c (2026-12-08) | explorer | briefing 1.14c-a T1 | 97723 | 26 | 2.2 | 3759 | detectó 3 tests que se romperían |
| 1.14c (2026-12-08) | implementer | 1.14c-a T1 | 294936 | 77 | 59.8 | 3830 | con briefing; 1 test en rojo por residuo en la base de test |
| 1.14c (2026-12-08) | explorer | briefing 1.14c-a T2 | 199951 | 42 | 3.4 | 4761 | detectó una contradicción de la especificación (`StudentDirectory` no consumible desde `fam_unit`) |
| 1.14c (2026-12-08) | implementer | 1.14c-a T2 | 252789 | 41 | 28.9 | 6166 | con briefing; la sesión corrigió un `catch` que ocultaba el error de bloqueo (`RN-PRL-16`) |
| 1.14c (2026-12-08) | explorer | briefing 1.14c-a T3 | 123685 | 29 | 2.3 | 4265 | sin contradicciones bloqueantes |
| 1.14c (2026-12-08) | implementer | 1.14c-a T3a | 276633 | 50 | 27.8 | 5533 | con briefing; cerró #851; 2 huecos de especificación |
| 1.14c (2026-12-08) | implementer | 1.14c-a T3b | 240558 | 46 | 23.5 | 5230 | P5, seed y E2E-1c-1; la suite completa encontró 2 reglas de arquitectura que no ejecutó |
| 1.14c (2026-12-08) | security-reviewer | 1.14c-a columna acotada | 201919 | 25 | 2.2 | 8076 | 0 C/A/M; coincide con #857 B-2 |
| 1.14c (2026-12-08) | db-reviewer | 1.14c-a migraciones | 147836 | 17 | 1.6 | 8696 | 0 C/A/M; 4 Bajos (#857) |
| 1.14c (2026-12-08) | doc-precheck | 1.14c-a ronda 1 | 91677 | 10 | 0.8 | 9167 | 2 fallos corregidos |
| 1.14c (2026-12-08) | doc-reviewer | 1.14c-a | 205697 | 24 | 1.7 | 8570 | 0 C/A; 6 Medios |
| 1.14c (2026-12-08) | implementer | 1.14c-a correcciones | 186062 | 24 | 3.2 | 7752 | 11 puntos; migrate:fresh denegado por el clasificador |
| 1.14c (2026-12-08) | doc-precheck | 1.14c-a ronda 2 | 84247 | 9 | 0.9 | 9360 | 1 fallo (glosario), corregido por la sesión |
| 1.14c (2026-12-09) | explorer · briefing | 1.14c-b T1 | 124001 | 33 | 2.4 | 3758 | Sin hallazgos de fallo; señaló hueco «quién la registró» |
| 1.14c (2026-12-09) | implementer | 1.14c-b T1 | 194348 | 57 | 13.0 | 3410 | Vitest fam-unit 177/177; API +2 campos de nombre |
| 1.11d (2026-12-10) | explorer · briefing | 1.11d | 75608 | 9 | 0.8 | 8401 | Briefing con reglas, tests y E2E existentes |
| 1.11d (2026-12-10) | implementer | 1.11d + corrección Codex | 246305 | 24 | 191.2 | 10263 | Solo pruebas; Pest 18/18, E2E acad-scales 3/3; duración incluye esperas |
| 1.11d (2026-12-10) | verificador | 1.11d | 37350 | 17 | 15.6 | 2197 | Pest completa, lint, analyse, tsc y i18n en verde |
| #853 (2026-12-08) | security-reviewer | acotado | 89056 | 6 | 1.0 | 14843 | sin hallazgos |
| #853 (2026-12-08) | doc-reviewer | diff | 83584 | 6 | 0.5 | 13931 | 1 Bajo, corregido |
| proceso (2026-12-16) | doc-precheck | agentes con Nemotron | 81099 | 5 | 0.4 | 16220 | sin consulta a Nemotron (diff corto) |
| proceso (2026-12-16) | doc-reviewer | agentes con Nemotron | 92614 | 6 | 0.6 | 15436 | en Sonnet (sin Codex); 2 Medios y 4 Bajos |
| proceso (2026-12-16) | triage-ci | prueba sin Nemotron | 42377 | 8 | 0.9 | 5297 | la sesión tenía cargada la definición anterior |
| proceso (2026-12-16) | triage-ci | prueba con Nemotron | 50947 | 7 | 1.4 | 7278 | proceso nuevo; mismo log |
| proceso (2026-12-16) | nemotron-ask (lightning) | triage-ci, log de CI | 230281 | 1 | n/d | n/d | prueba; pista útil; evitados ≈ 0 (9 k más que sin él) |
| 1.16-a T1 | explorer · briefing | 1.16-a T1 | 141464 | 69 | 2.5 | n/d | sin consulta a Nemotron (material corto y localizable con grep); detectó que `SubjectSummary` es más estrecha de lo que pide §7.3 de REQ-CALIF |
| 1.16-a T1 | implementer | T1 interfaces y vetos en `acad`, esqueleto `calif` | 268985 | 37 | 37.3 | 7270 | Sonnet 5.6; no consultó a Nemotron (ficheros ya localizados por el briefing; escribe código, no lee ficheros largos); ahorro de terceros: 0, sin medir |
| 1.16-a T2 | explorer · briefing | 1.16-a T2 | 79830 | 14 | 1.4 | 5702 | consultó a Nemotron una vez |
| 1.16-a T2 | nemotron-ask (ultra) | lanzada por `explorer`: localizar §1.1 en `funcional.md` | 28825 | 1 | sin medir | n/d | tokens de NVIDIA (no gastan cuota de Claude); **errónea**: daba líneas ~298-332 y son 76-88; evitados: sin medir (el agente leyó igualmente las secciones con grep) |
| 1.16-a T2 | implementer | datos, permisos, ámbitos y vetos (incluye reanudación tras reinicio) | 336170 | 56 | 31.9 (última pasada) | n/d | Sonnet 5.6; no consultó a Nemotron (ficheros cortos o necesarios literales como molde); ahorro de terceros: 0 |
| 1.16-a T3 | explorer · briefing | 1.16-a T3 | 114828 | 22 | 4.3 | 5219 | Haiku; consultó a Nemotron una vez |
| 1.16-a T3 | nemotron-ask (lightning) | lanzada por `explorer`: resumen de `funcional.md` | 37026 | 1 | sin medir | n/d | tokens de NVIDIA; **útil** como pista (secciones comprobadas después); evitados: sin medir |
| 1.16-a T3a | implementer | endpoints 1 a 10 | 316047 | 42 | 25.1 | 7525 | Sonnet 5.6; sin Nemotron (necesitaba el texto literal) |
| 1.16-a T3b | implementer | endpoints 11 a 15, #897 y E2E | 325938 | 60 | 33.8 | 5432 | Sonnet 5.6; sin Nemotron (código que había que tener en contexto) |
| 1.16-a | Codex `adversarial-review` | ronda 1 | sin medir | 1 | sin medir | n/d | approve, sin hallazgos materiales; útil como primer filtro; no vio los 4 Medios de base de datos ni el 500 por grupo de otro curso |
| 1.16-a | janitor | documentación de cierre | 156357 | 35 | 2.3 | 4467 | Haiku |
| 1.16-a | db-reviewer | ronda 1 | 140826 | 14 | 2.4 | 10059 | Haiku; 5 Medios (3 corregidos, 1 en RUNBOOK, 1 ya decidido), 4 Bajos; útil |
| 1.16-a | security-reviewer | ronda 1, modo acotado | 186104 | 25 | 2.9 | 7444 | Haiku; 0 C/A, 1 Medio fuera de columna y 1 Bajo, útiles |
| 1.16-a | implementer | correcciones y permiso de docente (reanudación T3b, delta) | 97285 | 19 | 25.5 | 5120 | Sonnet 5.6 |
| 1.16-a | doc-precheck | previa de documentación | 89987 | 9 | 0.9 | 9999 | Haiku; sin fallos reales; no usó Nemotron (le bastó grep) |
| 1.16-a | doc-reviewer | ronda única | 154737 | 21 | 2.2 | 7368 | Haiku; 5 Medios y 3 Bajos, todos aceptados; útil |
| 1.16-a | Codex `adversarial-review` | ronda 2 (correcciones) | sin medir | 1 | sin medir | n/d | 1 Medio válido (finalidad de auditoría mezclada) que no vio security-reviewer; **útil** |
| 1.16-a | implementer | suite en rojo, Medio de Codex y documentación (delta) | 193442 | 19 | 17.1 | 10181 | Sonnet 5.6; sin Nemotron |
| 1.6f (ADR-096) | architect | redacción del ADR de OPEN-BO-UI-01 | 141872 | 13 | 1.9 | 10913 | sesión remota; útil (detectó acoplamiento de `data-table` y choque de CSP con `Select`, sin verificar en navegador) |
| 1.6f (ADR-096) | nemotron-ask (lightning) | sesión, comprobación de disponibilidad | sin medir | 1 | n/d | n/d | salida 4 (sin `NVIDIA_API_KEY` en el entorno remoto); evitados 0. `copilot-ask` tampoco: CLI no instalada |
| 1.6f (ADR-096) | doc-precheck | previa de documentación | 70043 | 5 | 0.4 | 14009 | útil (2 referencias desfasadas); sin Nemotron (diff corto y sin clave) |
| 1.6f (ADR-096) | doc-reviewer (sonnet) | revisión; sin Codex en el entorno remoto | 98877 | 5 | 0.5 | 19775 | 3 Bajos, corregidos |
| Lectura asistencia (2026-12-22) | nemotron-ask (ultra) | sesión, caminos sin auditar en 7 ficheros (85 KB) | 0 | 1 | <0.1 | n/d | fallida: código 5, HTTP 404 (la función no existe para la cuenta); evitados 0 |
| Lectura asistencia (2026-12-22) | nemotron-ask (lightning) | sesión, misma consulta | n/d | 1 | 1.8 | n/d | fallida: sin respuesta en 110 s, cortada; evitados 0. No se pasó a `copilot-ask`: la misma pregunta es el enfoque de Codex |
| Lectura asistencia (2026-12-22) | security-reviewer | ronda única, columna acotada | 108717 | 13 | 1.4 | 8363 | Haiku; 0 C/A, 1 Medio (recuento de la justificación sin auditar), 3 Bajos |
| Lectura asistencia (2026-12-22) | doc-precheck | pasada mecánica | 111155 | 8 | 0.6 | 13894 | 2 fallos reales; no consultó a Nemotron (le bastó `grep`, `ADR-093`); evitados 0 |
| Lectura asistencia (2026-12-22) | doc-reviewer | ronda única | 110733 | 8 | 1.1 | 13842 | Haiku; 1 Medio y 2 Bajos, todos aceptados |
| Lectura asistencia (2026-12-22) | Codex `adversarial-review` | ronda 2 (base `c4c0c31`) | sin medir | n/d | n/d | n/d | approve, 0 hallazgos |
| 1.18-a1 (vigencia spec, 2026-12-22) | explorer | contraste spec frente al código | 96545 | 23 | 2.0 | 4198 | Haiku; útil (7 puntos, 5 divergencias); no usó Nemotron |
| 1.18-a1 (vigencia spec, 2026-12-22) | spec-writer | revisión de vigencia de 1.18-a1 | 320394 | 77 | 3.4 | 4161 | Opus; 6 preguntas nuevas (OPEN-INF-27 a -32) |
| 1.18-a1 (vigencia spec, 2026-12-22) | doc-precheck | previa de documentación | 85097 | 8 | 0.9 | 10637 | solo Bajas esperadas |
| 1.18-a1 (vigencia spec, 2026-12-22) | doc-reviewer (sonnet) | ronda única; sin Codex en la nube | 119879 | 8 | 0.9 | 14985 | 2 Medios y 3 Bajos, todos corregidos |
| 1.18-a1 (vigencia spec, 2026-12-22) | doc-precheck | segunda ronda, lista cerrada | 66100 | 3 | 0.2 | 22033 | 4/4 cumplidos |
| 1.18-a1 (vigencia spec, 2026-12-22) | nemotron-ask / copilot-ask | hilo en la nube | 0 | 0 | 0 | n/d | no disponibles (sin clave ni CLI); ahorro 0 |
| ADR-084 (2026-12-22) | architect (Opus) | redacción del ADR | 188915 | 30 | 4.3 | 6297 | sesión remota; 17 hechos de código y fuentes web comprobados |
| ADR-084 (2026-12-22) | nemotron-ask / copilot-ask | no lanzados | 0 | 0 | 0 | n/d | entorno remoto sin `NVIDIA_API_KEY` ni CLI de Copilot; evitados 0 |
| ADR-084 (2026-12-22) | doc-precheck | pasada mecánica | 95135 | 10 | 1.3 | 9514 | 5 fallos de citas, todos corregidos; sin Nemotron (sin clave) |
| ADR-084 (2026-12-22) | doc-reviewer (sonnet) | ronda única; sin Codex en el entorno remoto | 124678 | 9 | 1.2 | 13853 | 0 C/A, 5 Medios y 6 Bajos, corregidos |
| Decisiones 0.10g-a (2026-12-22) | architect | segunda opinión sobre `OPEN-090-13` a `-19` | 73227 | 3 | 0.9 | 24409 | Opus; solo lectura; 6 fallos de E1 que la sesión no había visto, 5 aceptados (el sexto, comprobar el lockfile de `staging`, verificado). Hilo en la nube: sin `nemotron-ask`, Copilot ni Codex; ahorro por terceros 0 |
| Decisiones 0.10g-a (2026-12-22) | doc-precheck | pasada mecánica | 76403 | 8 | 0.6 | 9550 | sin fallos del diff; no consultó a Nemotron |
| Decisiones 0.10g-a (2026-12-22) | doc-reviewer | ronda única | 93061 | 5 | 0.4 | 18612 | Sonnet (sin Codex en la nube); 2 Medios y 2 Bajos, corregidos |
| 0.10g-b | security-reviewer | ronda única | 115457 | 9 | 1.0 | 12829 | Sonnet (sin Codex); 2 Altas, 1 Media, 2 Bajas; corregidas salvo parte de la Media. Implementó la sesión, sin `implementer`. Hilo en la nube: sin Nemotron, Copilot ni Codex; ahorro por terceros 0 |
| 0.10g-b | doc-precheck | pasada mecánica | 81413 | 9 | 0.9 | 9046 | sin fallos del diff; sin Nemotron |
| 0.10g-b | doc-reviewer | ronda única | 140825 | 10 | 0.8 | 14083 | Sonnet (sin Codex); 2 Medios (#922) y Bajos |
| Issues lote B (2026-12-22) | test-writer | cuatro tests intermitentes | 153777 | 29 | 40.8 | 5303 | cortado por el límite de 5 h con 3 commits hechos; hilo en la nube, sin modelos externos |
| Issues lote B (2026-12-22) | security-reviewer | ronda única | 86450 | 8 | 0.6 | 10806 | Sonnet (sin Codex); sin Crítico/Alto/Medio; 1 Bajo (#919) |
| Issues lote B (2026-12-22) | doc-reviewer | ronda única | 68522 | 2 | 0.2 | 34261 | Sonnet; 1 Medio (CONTRIBUTING), corregido |
| #593 favicon (2026-12-22) | security-reviewer | ronda única | 69172 | 2 | 0.1 | 34586 | Sonnet (sin Codex); sin hallazgos |
| #593 favicon (2026-12-22) | doc-reviewer | ronda única | 73626 | 2 | 0.1 | 36813 | Sonnet; 1 Bajo (README), corregido |
| Dependabot #947 (2026-12-23) | security-reviewer | ronda única | 83196 | 2 | 0.1 | 41598 | Sonnet (sin Codex); sin hallazgos |

Filas del 2026-11-17 (sesión de cierre del 2026-11-18): tokens y llamadas de la notificación de fin de cada agente, duraciones redondeadas; el resumen de abajo se recalculó solo para `0.10e-b` (n = 1 `implementer`); el resto de pasos de hoy no son de `implementer`. Las filas del 2026-11-18 no entran en ninguna media.

### Filas consolidadas el 2026-12-23

| Paso | Agente | Tramo / pasada | Tokens | Llamadas | Min | Tok/llamada | Notas |
|------|--------|----------------|-------:|---------:|----:|------------:|-------|
| 1.15b | spec-writer (opus) | vigencia | 199714 | 80 | 4.4 | 2496 | en paralelo con otros dos; lectura estática |
| 1.19a | spec-writer (opus) | vigencia | 171928 | 71 | 3.6 | 2421 | en paralelo |
| P + 1.17-a | spec-writer (opus) | especificación y vigencia | 193264 | 95 | 6.7 | 2034 | en paralelo |
| 1.16-c | spec-writer (opus) | especificación | 292496 | 43 | 3.7 | 6802 | hilo en la nube; detalle de 279 líneas |
| 1.16-c | doc-precheck (haiku) | precheck | 125351 | 15 | 1.9 | 8357 | sin fallos |
| 1.16-c | doc-reviewer (sonnet) | revisión | 159561 | 14 | 1.4 | 11397 | sin Codex; 2 Medios, 2 Bajos, corregidos |
| P | explorer | briefing T1 | 92215 | 24 | 2.0 | 3842 | |
| P | implementer | T1 | n/d | n/d | n/d | n/d | cortado por cuota antes de informar; la sesión verificó y midió |
| P | explorer | briefing T2 | 107120 | 25 | 2.0 | 4285 | |
| P | implementer | T2 | 290004 | 47 | 26.5 | 6170 | |
| P | security-reviewer | T2 (Sonnet, sin Codex) | 142246 | 17 | 1.4 | 8367 | 3 Bajos (#1009) |
| P | doc-reviewer | T2 (Sonnet, sin Codex) | 141157 | 11 | 1.0 | 12832 | 1 Medio y 4 Bajos |
| Issues lote F (2026-12-23) | security-reviewer | ronda única | 124239 | 15 | 1.2 | 8283 | Sonnet (sin Codex); 3 Bajos (#968 abierto, test de #954 añadido). Implementó la sesión; un primer lanzamiento murió por cuota; sin Nemotron ni Copilot (hilo en la nube); sin doc-precheck |
| Issues lote F (2026-12-23) | doc-reviewer | ronda única | 123913 | 10 | 0.8 | 12391 | Sonnet; 3 Medios, corregidos |
| Issues lote E (2026-12-23) | security-reviewer | ronda única | 90107 | 10 | 0.8 | 9011 | Sonnet (sin Codex); 1 Bajo (#965), corregido. Implementó la sesión |
| Issues lote E (2026-12-23) | doc-precheck | ronda 1 | 66913 | 6 | 0.5 | 11152 | sin fallos |
| Issues lote E (2026-12-23) | doc-reviewer | ronda 1 | 86376 | 4 | 0.3 | 21594 | Sonnet; 3 Medios y 1 Bajo previo |
| Issues lote D (2026-12-23) | security-reviewer | ronda única | 108160 | 8 | 0.7 | 13520 | Sonnet (sin Codex); sin hallazgos. Implementó la sesión, sin `implementer`; sin Nemotron ni Copilot (hilo en la nube) |
| Issues lote D (2026-12-23) | doc-precheck | ronda 1 | 69987 | 5 | 0.4 | 13997 | Formato de dos commits de Dependabot ya en develop; nada propio salvo un `fix` sin ámbito |
| Issues lote D (2026-12-23) | doc-reviewer | ronda 1 | 123053 | 5 | 0.5 | 24611 | Sonnet (sin Codex); 4 Medios y 1 Bajo, corregidos |
| Issues lote C (2026-12-23) | security-reviewer | ronda única | 106627 | 7 | 0.7 | 15232 | Sonnet (sin Codex); 3 Bajos. Implementó la sesión, sin `implementer`; sin Nemotron ni Copilot (hilo en la nube) |
| Issues lote C (2026-12-23) | db-reviewer | ronda única | 82939 | 3 | 0.4 | 27646 | Sonnet; 1 Bajo, corregido |
| Issues lote C (2026-12-23) | doc-precheck | pasada mecánica | 69208 | 6 | 0.4 | 11535 | sin fallos |
| Issues lote C (2026-12-23) | doc-reviewer | ronda única | 108972 | 7 | 0.6 | 15567 | Sonnet; 1 Medio y 1 Bajo, corregidos |
| Issues #968, #984, #1010, #1011 (2026-12-23) | security-reviewer | ronda única, con documentación | 131037 | 12 | 1.2 | 10920 | Sonnet (sin Codex); 1 Media y 3 Bajos, corregidos |
| Issues #977-#980 (2026-12-23) | security-reviewer | ronda única | 126665 | 10 | 0.9 | 12667 | Sonnet (sin Codex); 1 Media (E2E, issue aparte) y 3 Bajas |
| Issues #977-#980 (2026-12-23) | doc-reviewer | ronda única | 139316 | 12 | 0.7 | 11610 | Sonnet; 5 Medios y 3 Bajos, corregidos salvo E2E |
| Issue #974 (2026-12-23) | security-reviewer | ronda única, con documentación | 103954 | 5 | 0.4 | 20791 | Sonnet (sin Codex); solo 3 Bajos |
| Issues #973/#975/#976 (2026-12-23) | security-reviewer | ronda única | 111642 | 11 | 1.2 | 10149 | Sonnet (sin Codex); 1 Media previa (#987), corregida en el mismo PR |
| Issues #973/#975/#976 (2026-12-23) | doc-reviewer | ronda única | 109325 | 8 | 0.5 | 13666 | Sonnet; 2 Medios y 1 Bajo, corregidos |
| Issue #971 (2026-12-23) | security-reviewer | ronda única | 141687 | 9 | 1.1 | 15743 | Sonnet (sin Codex); 1 Media (faltaba E2E) y 5 Bajas, corregidas salvo dos documentadas |
| Issue #971 (2026-12-23) | doc-reviewer | ronda única | 109439 | 8 | 0.7 | 13680 | Sonnet; 5 Medios y 1 Bajo, corregidos |
| Issues #969/#970 (2026-12-23) | security-reviewer | ronda 1 | 133542 | 10 | 1.2 | 13354 | Sonnet (sin Codex); 1 Alto real (sesión del primer alta sin fila), corregido |
| Issues #969/#970 (2026-12-23) | security-reviewer | ronda 2 | 91896 | 3 | 0.4 | 30632 | Alto cerrado; 2 Bajos |
| Issues #969/#970 (2026-12-23) | doc-reviewer | ronda única | 132576 | 11 | 0.8 | 12052 | Sonnet; 4 Medios de documentación (1 pasó a #984) y 1 de proceso |
| #955 | security-reviewer (sonnet) | ronda 1, sin Codex | 140840 | 9 | 1.7 | 15649 | 1 Alto (renombrados saltaban el CI), 1 Medio, 3 Bajos |
| #955 | doc-precheck | ronda 1 | 86896 | 6 | 0.9 | 14483 | órdenes de escritura directa que quedaban en `.claude/` |
| #955 | doc-reviewer (sonnet) | ronda 1, sin Codex | 185973 | 14 | 1.2 | 13284 | 4 Medios y 5 Bajos, corregidos (uno a issue) |
| e2e-arreglos-recientes | implementer | E2E de arreglos (Sonnet) | 221334 | 38 | 31.1 | 5825 | 4 tests de backoffice y 3 ampliados en web; cada uno visto fallar con la función rota |
| e2e-arreglos-recientes | security-reviewer | única (Sonnet, sin Codex) | 137685 | 14 | 1.6 | 9835 | 1 Medio (#1014) y 2 Bajos (#1015), corregidos |
| e2e-arreglos-recientes | doc-reviewer | única (Sonnet) | 116206 | 12 | 1.0 | 9684 | 3 Medios y 1 Bajo, corregidos |
| auditoría 2026-12-23 | security-reviewer (sonnet) | calif 1.16-a, sin Codex | 187674 | 20 | 1.8 | 9384 | 2 Medios, 2 Bajos (#975-#978) |
| auditoría 2026-12-23 | security-reviewer (sonnet) | inf 1.18-a1, sin Codex | 147885 | 13 | 1.2 | 11376 | 2 Bajos (#979, #980) |
| auditoría 2026-12-23 | security-reviewer (sonnet) | backoffice 1.6f-a/b, sin Codex | 282719 | 30 | 2.2 | 9424 | 2 Altos confirmados (#969, #970), 3 Medios, 1 Bajo; sin Nemotron ni Copilot en la nube |
| 1.6f-d | explorer | briefing | 212137 | 71 | 4.5 | 2988 |  |
| 1.6f-d | implementer | T1 | 275898 | 32 | 17.0 | 8622 | flags |
| 1.6f-d | implementer | T2 | 330882 | 62 | 35.2 | 5337 | administración; cortado por cuota antes del E2E completo |
| 1.6f-d | security-reviewer (sonnet) | ronda 1, sin Codex | 188278 | 24 | 1.4 | 7845 | 1 Medio, 2 Bajos |
| 1.6f-d | doc-reviewer (sonnet) | ronda 1, sin Codex ni doc-precheck | 156243 | 16 | 1.3 | 9765 | 5 Medios, 5 Bajos |
| 1.6f-c | explorer | briefing | 192735 | 50 | 3.4 | 3855 |  |
| 1.6f-c | implementer | T1 | 279600 | 41 | 26.0 | 6820 | módulos |
| 1.6f-c | implementer | T2 | 229069 | 36 | 45.2 | 6363 | salud y métricas |
| 1.6f-c | security-reviewer (sonnet) | ronda 1, sin Codex | 137253 | 13 | 1.1 | 10558 | 2 Bajos |
| 1.6f-c | doc-reviewer (sonnet) | ronda 1, sin Codex ni doc-precheck | 164281 | 13 | 0.9 | 12637 | 4 Medios, 6 Bajos |
| 1.6f-b | explorer | briefing | 142713 | 57 | 3.0 | 2504 |  |
| 1.6f-b | implementer | T1 | 194905 | 29 | 12.6 | 6721 | #931 |
| 1.6f-b | implementer | T2 | 283606 | 34 | 25.9 | 8341 | ficha del centro |
| 1.6f-b | implementer | T3 | 212393 | 28 | 14.4 | 7585 | doble autorización y docs |
| 1.6f-b | security-reviewer (sonnet) | ronda 1, sin Codex | 176453 | 16 | 1.2 | 11028 | 1 Alto anterior (#952), 3 Bajos |
| 1.6f-b | doc-precheck | ronda 1 | 88005 | 11 | 0.8 | 8000 |  |
| 1.6f-b | doc-reviewer (sonnet) | ronda 1, sin Codex | 162622 | 14 | 0.9 | 11616 | 3 Medios, 2 Bajos, corregidos |
| 1.6f-b | implementer | correcciones | 177510 | 20 | 22.3 | 8876 | #952 y documentación |
| 1.19a-2 | explorer (haiku) | briefing | 158157 | 55 | 3.4 | 2875 | nemotron y copilot no disponibles en la nube |
| 1.19a-2 | implementer (sonnet) | tramo 2, servicios y API | 281215 | 39 | 18.1 | 7211 | el tramo 1 se cortó por cuota; lo cerró la sesión |
| 1.19a-2 | implementer (sonnet) | tramo 3, UI y E2E | 290461 | 51 | 17.5 | 5695 | |
| 1.19a-2 | doc-precheck (haiku) | precheck | 93890 | 13 | 1.1 | 7222 | |
| 1.19a-2 | security-reviewer (sonnet) | revisión | 148147 | 17 | 1.5 | 8715 | sin Codex; 2 Bajos |
| 1.19a-2 | db-reviewer (sonnet) | revisión | 130928 | 9 | 0.8 | 14548 | sin Codex; 1 Medio, 1 Bajo |
| 1.19a-2 | doc-reviewer (sonnet) | revisión | 159706 | 14 | 1.0 | 11408 | sin Codex; 5 Medios, 3 Bajos |
| 1.19a-2 | implementer (sonnet) | correcciones | 160158 | 24 | 9.3 | 6673 | |
| 1.19a-1 (2026-12-23) | explorer | briefing del tramo 1 | 115241 | 28 | 2.0 | 4116 | sin Nemotron (nube) |
| 1.19a-1 (2026-12-23) | implementer | T1 datos y catálogo (con briefing) | 248371 | 27 | 6.4 | 9199 |  |
| 1.19a-1 (2026-12-23) | implementer | T2 motor, retomado tras corte de cuota | 183966 | 24 | 6.8 | 7665 | el primer intento murió por cuota dejando el código hecho |
| 1.19a-1 (2026-12-23) | implementer | T3 API y E2E | 285009 | 64 | 61.1 | 4453 |  |
| 1.19a-1 (2026-12-23) | security-reviewer | revisión, sin Codex (Sonnet) | 159219 | 17 | 1.8 | 9366 | 3 Bajos (#1001-#1003) |
| 1.19a-1 (2026-12-23) | db-reviewer | revisión (Sonnet) | 113317 | 7 | 0.9 | 16188 | 2 Medios, 4 Bajos |
| 1.19a-1 (2026-12-23) | implementer | correcciones de revisión | 167828 | 23 | 9.8 | 7297 |  |
| 1.19a-1 (2026-12-23) | doc-reviewer | revisión (Sonnet) | 161346 | 13 | 0.9 | 12411 | 4 Medios, 6 Bajos |
| 1.18-a2 (2026-12-23) | explorer | briefing del tramo 1 | 103870 | 29 | 2.0 | 3582 | sin Nemotron (nube) |
| 1.18-a2 (2026-12-23) | implementer | T1 datos, contratos y autorizaciones (con briefing) | 326483 | 61 | 73.0 | 5352 | incluye montar el entorno PHP |
| 1.18-a2 (2026-12-23) | explorer | briefing del tramo 2 | 96769 | 19 | 1.7 | 5093 | sin Nemotron (nube) |
| 1.18-a2 (2026-12-23) | implementer | T2 excepciones, retomado tras corte de cuota | 174813 | 29 | 39.3 | 6028 | el primer intento murió por cuota dejando el código hecho |
| 1.18-a2 (2026-12-23) | explorer | briefing del tramo 3 | 125539 | 30 | 1.6 | 4185 | sin Nemotron (nube) |
| 1.18-a2 (2026-12-23) | implementer | T3 registro diario y E2E | 273057 | 49 | 46.3 | 5573 | con briefing |
| 1.18-a2 (2026-12-23) | security-reviewer | única (Sonnet, sin Codex) | 194170 | 21 | 2.0 | 9246 | 1 Medio aceptado |
| 1.18-a2 (2026-12-23) | db-reviewer | única (Sonnet, sin Codex) | 137759 | 10 | 0.9 | 13776 | el mismo Medio y 2 Bajos |
| 1.18-a2 (2026-12-23) | doc-precheck | única | 85909 | 9 | 1.0 | 9545 | sin Nemotron (nube) |
| 1.18-a2 (2026-12-23) | doc-reviewer | única (Sonnet, sin Codex) | 183683 | 22 | 1.1 | 8349 | 2 Medios corregidos |
| 1.16-b | explorer | briefing T1 | 164842 | 57 | 3.9 | 2892 |  |
| 1.16-b | implementer | T1 | 322333 | 41 | 23.4 | 7862 | datos y elementos |
| 1.16-b | explorer | briefing T2 | 99584 | 24 | 1.5 | 4149 |  |
| 1.16-b | implementer | T2 | 292596 | 42 | 68.5 | 6967 | transiciones y cierre del curso |
| 1.16-b | explorer | briefing T3 | 73790 | 15 | 0.9 | 4919 |  |
| 1.16-b | implementer | T3 | 316999 | 56 | 25.9 | 5661 | historial, familia y E2E |
| 1.16-b | security-reviewer (sonnet) | ronda 1, sin Codex | 218079 | 21 | 2.8 | 10385 | 1 Medio (#996), 2 Bajos |
| 1.16-b | db-reviewer (sonnet) | ronda 1, sin Codex | 158187 | 13 | 1.5 | 12168 | 2 Bajos |
| 1.16-b | doc-precheck | ronda 1 | 79931 | 9 | 0.7 | 8881 |  |
| 1.16-b | doc-reviewer (sonnet) | ronda 1, sin Codex | 226674 | 25 | 3.3 | 9067 | 4 Medios, 7 Bajos |
| 1.16-b | verificador | suite completa | 46137 | 20 | 31.0 | 2307 | 4 rojos encontrados |
| 1.16-b | verificador | suite completa 2 | 34688 | 11 | 28.7 | 3153 | en verde |
| 1.15b-a | explorer (haiku) | briefing | 157710 | 58 | 3.4 | 2719 | briefing previo; sin Nemotron (nube) |
| 1.15b-a | db-reviewer (sonnet) | diseño previo | 152034 | 16 | 1.4 | 9502 | sin Codex (nube) |
| 1.15b-a | implementer (sonnet) | T1 | 194778 | 21 | 16.1 | 9275 | |
| 1.15b-a | implementer (sonnet) | T2 | 289692 | 31 | 13.5 | 9345 | |
| 1.15b-a | implementer (sonnet) | T3 | 299894 | 40 | 16.5 | 7497 | |
| 1.15b-a | security-reviewer (sonnet) | revisión | 148924 | 15 | 1.7 | 9928 | solo Bajos |
| 1.15b-a | db-reviewer (sonnet) | revisión | 155304 | 14 | 1.7 | 11093 | 2 Medios |
| 1.15b-a | doc-precheck (haiku) | previo | 83084 | 9 | 0.8 | 9232 | |
| 1.15b-a | doc-reviewer (sonnet) | revisión | 184980 | 16 | 0.9 | 11561 | 4 Medios |
| 1.15b-a | implementer (sonnet) | correcciones | 194838 | 29 | 32.5 | 6719 | una sola reanudación |
| 1.15b-a | doc-precheck (haiku) | segunda ronda | 88674 | 6 | 0.4 | 14779 | todo OK |

### Filas consolidadas el 2026-12-24

| Paso | Agente | Tramo / pasada | Tokens | Llamadas | Min | Tok/llamada | Notas |
|------|--------|----------------|-------:|---------:|----:|------------:|-------|
| issues #453/#558/#606 | security-reviewer (sonnet) | revisión única | 147506 | 12 | 1.0 | 12292 | Sin Críticos ni Altos; Codex no disponible |
| issues #453/#558/#606 | doc-reviewer (sonnet) | revisión única | 165891 | 11 | 0.8 | 15081 | 4 Medios y 8 Bajos, corregidos |
| 2026-12-23 | explorer · briefing (3) | haiku | 143630 / 69412 / 67670 | 49 / 20 / 15 | 192492 / 52816 / 45681 | 1.17-a T1-T3 | sin Nemotron en la nube |
| 2026-12-24 | implementer (T1, cortado por cuota; T2; T3) | sonnet | 319673 / 320227 / 314296 | 44 / 42 / 51 | 2693537 / 1528184 / 1115030 | 1.17-a | tres tramos con briefing |
| 2026-12-24 | security-reviewer / db-reviewer / doc-reviewer | sonnet | 205666 / 136824 / 135147 | 21 / 9 / 11 | 127438 / 42721 / 46345 | 1.17-a | sin Codex; 0 críticos, 0 altos, 7 medios |
| 1.16-e diseño | spec-writer (opus) | redacción de interfaz | 289643 | 47 | 2.9 | 6163 | Interfaz de competencias, PROPUESTA |
| 1.16-e1 | explorer (haiku) | briefing | 132197 | 56 | 2.9 | 2361 | Previo a un único tramo de implementer |
| 1.16-e1 | implementer (sonnet) | tramo único T1+T2 | 271402 | 34 | 21.4 | 7982 | 6 E2E con sus roturas |
| 1.16-e1 | security-reviewer (sonnet) | revisión única | 106955 | 6 | 0.5 | 17826 | 1 Bajo (#1071); Codex no disponible |
| 1.16-e1 | doc-precheck (haiku) | pasada mecánica | 77525 | 7 | 0.6 | 11075 | Limpia |
| 1.16-e1 | doc-reviewer (sonnet) | revisión única | 115320 | 6 | 0.4 | 19220 | 1 Bajo, corregido |
| 2026-12-24 | 1.16-c2 | security-reviewer | sonnet | 148807 | 10 | 62 | sin Codex (nube); 1 Bajo |
| 2026-12-24 | 1.16-c2 | db-reviewer | sonnet | 87651 | 5 | 23 | 1 Bajo |
| 2026-12-24 | 1.16-c2 | doc-reviewer | sonnet | 140208 | 10 | 42 | 6 Medios corregidos; segunda pasada hecha por la sesión |
| 1.16-c1 | explorer | briefing T1 | 99440 | 31 | 1.7 | 3208 | Sonnet 5.6 en la sesión |
| 1.16-c1 | implementer | T1 | 221390 | 34 | 14.0 | 6511 | Con el briefing |
| 1.16-c1 | implementer | T2 (cortado por cuota) | 313820 | 54 | 30.3 | 5812 | Cerrado por la sesión |
| 1.16-c1 | security-reviewer | única (Sonnet, sin Codex) | 183268 | 18 | 1.9 | 10182 | 2 Medios, 1 Bajo, válidos |
| 1.16-c1 | db-reviewer | única (Sonnet, sin Codex) | 136027 | 14 | 1.0 | 9716 | 1 Bajo (#1044) |
| 1.16-c1 | doc-precheck | primera | 90309 | 15 | 1.2 | 6021 | — |
| 2026-12-24 | 1.15b-d | security-reviewer (Sonnet) | revisión | 93057 | 4 | 27246 | sin Codex; 1 Bajo, corregido |
| 2026-12-24 | 1.15b-d | doc-reviewer (Sonnet) | revisión | 97410 | 8 | 35543 | 3 Medios, corregidos |
| 2026-12-24 | 1.15b-d | security-reviewer (Sonnet) | revisión de la purga | 117296 | 7 | 56488 | sin Codex; 2 Medios y 3 Bajos, corregidos (issue 1075 aparte) |
| 2026-12-24 | explorer · briefing | haiku | 106586 | 39 | 151650 | 1.15b-c | uno para los tres tramos; sin Nemotron en la nube |
| 2026-12-24 | implementer (T1; T2; T3) | sonnet | 245239 / 293785 / 207239 | 8 / 44 / 42 | 473110 / 2629729 / 3268169 | 1.15b-c | tres tramos |
| 2026-12-24 | verificador / security-reviewer / doc-precheck | haiku / sonnet / haiku | 37800 / 155663 / 86453 | 10 / 18 / 5 | 2190659 / 87939 / 39695 | 1.15b-c | sin Codex; 0 medios o más de seguridad |
| 1.15b-b | explorer (haiku) | briefing T1 | 153370 | 44 | 2.8 | 3486 | sin Nemotron (nube) |
| 1.15b-b | implementer (sonnet) | T1 | 227503 | 30 | 23.8 | 7583 | |
| 1.15b-b | explorer (haiku) | briefing T2-T3 | 146198 | 46 | 3.7 | 3178 | |
| 1.15b-b | implementer (sonnet) | T2 (retomado) | 142425 | 19 | 13.5 | 7496 | el primer intento se cortó por cuota, sin cifras |
| 1.15b-b | implementer (sonnet) | T3 | 298671 | 55 | 42.5 | 5430 | |
| 1.15b-b | security-reviewer (sonnet) | revisión | 171552 | 16 | 1.0 | 10722 | sin hallazgos; sin Codex |
| 2026-12-23 | aviso-faltas | security-reviewer (sonnet) | revisión | 129991 | 11 | 1.0 | sin Codex; 1 Bajo (#1040) |
| 2026-12-23 | aviso-faltas | doc-reviewer (sonnet) | revisión | 124760 | 7 | 0.5 | incluye la pasada mecánica; 6 Medios, 4 Bajos |
| 1.16-d | spec-writer (opus) | interfaz | 174634 | 73 | 5.0 | 2392 | detalle de interfaz |
| 1.16-d1 | explorer (haiku) | briefing T1a | 81821 | 21 | 1.1 | 3896 |  |
| 1.16-d1 | implementer (sonnet) | T1a API | 224017 | 27 | 12.7 | 8297 |  |
| 1.16-d1 | explorer (haiku) | briefing T1b | 102224 | 16 | 1.0 | 6389 |  |
| 1.16-d1 | security-reviewer (sonnet) | revisión | 166660 | 16 | 1.0 | 10416 | sin Codex (nube); sin graves |
| 1.16-d1 | doc-reviewer (sonnet) | revisión | 167641 | 13 | 0.8 | 12895 | sin Codex (nube) |
| 1.16-d2 | explorer (haiku) | briefing T2 | 102232 | 35 | 1.8 | 2921 |  |
| 1.16-d2 | implementer (sonnet) | T2 rejilla | 274698 | 39 | 22.5 | 7044 |  |
| 1.16-d2 | implementer (sonnet) | T3 historial | 221037 | 35 | 15.9 | 6315 |  |
| 1.16-d2 | security-reviewer (sonnet) | revisión | 146830 | 16 | 1.9 | 9177 | sin Codex; 1 Alto, 1 Medio |
| 1.16-d2 | doc-reviewer (sonnet) | revisión | 175047 | 17 | 1.0 | 10297 | sin Codex |
| 1.16-d2 | implementer (sonnet) | correcciones | 133467 | 9 | 6.0 | 14830 |  |

### Filas consolidadas el 2026-12-29

| Paso | Agente | Tramo / pasada | Tokens | Llamadas | Min | Tok/llamada | Notas |
|------|--------|----------------|-------:|---------:|----:|------------:|-------|
| 2026-12-28 | #145/#219/#222/#245 | security-reviewer | sonnet | 120645 | 9 | 57617 | Sin Codex; 2 Bajos corregidos |
| 2026-12-28 | #145/#219/#222/#245 | db-reviewer | sonnet | 96756 | 7 | 50563 | 3 Bajos, corregidos 1 y 3 |
| 2026-12-28 | #145/#219/#222/#245 | doc-precheck | haiku | 75647 | 5 | 25885 | Sin fallos |
| 2026-12-28 | #145/#219/#222/#245 | doc-reviewer | sonnet | 100645 | 4 | 26470 | 2 Medios, corregidos |
| 2026-12-28 | #1171 | security-reviewer | sonnet | 108178 | 9 | 41 s | Sin Codex; 1 Bajo (corregido); cubrió también la coherencia documental |
| 2026-12-28 | #65 | doc-reviewer (sonnet, sin Codex) | 173106 | 19 | 1.1 | 9111 | 3 Medios y 3 Bajos, todos corregidos |
| 2026-12-28 | #428 | security-reviewer (sonnet, sin Codex) | 103630 | 10 | 1.4 | 10363 | 1 Medio y 2 Bajos; Medio corregido (la rama del muro no saltaba con la API real) |
| 2026-12-28 | #428 | doc-reviewer (sonnet, sin Codex) | 85565 | 5 | 0.4 | 17113 | 1 Bajo, corregido |
| 2026-12-28 | #1143 | security-reviewer | sonnet | 125881 | 14 | 65 s | Sin Codex; 1 Medio (documentación) y 1 Bajo (#1171) |
| 2026-12-28 | #1143 | doc-reviewer | sonnet | 120525 | 9 | 55 s | Sin Codex; 3 Medios y 1 Bajo, corregidos |
| 2026-12-28 | #258 | security-reviewer | sonnet | 98150 | 6 | 53 s | Sin Codex; 1 Medio real (inyección en el log por la clave de consulta) y 2 Bajos, corregidos |
| 2026-12-28 | #258 | doc-reviewer | sonnet | 103794 | 7 | 41 s | Sin Codex; 2 Medios y 3 Bajos, corregidos |
| 2026-12-28 | #141 | security-reviewer | sonnet | 100897 | 5 | 39 s | Sin Codex; sin hallazgos de seguridad |
| 2026-12-28 | #857 y #710 (atrasadas) | db-reviewer | sonnet | 91000 | - | - | Sin Codex; cifra del traspaso, redondeada |
| 2026-12-28 | #857 y #710 (atrasadas) | security-reviewer | sonnet | 124000 | - | - | Primera de dos ejecuciones; cifra redondeada |
| 2026-12-28 | #857 y #710 (atrasadas) | security-reviewer | sonnet | 76000 | - | - | Segunda ejecución; cifra redondeada |
| 2026-12-28 | #857 y #710 (atrasadas) | doc-reviewer | sonnet | 96000 | - | - | Cifra del traspaso, redondeada |
| 2026-12-24 | issues 1047-1076 | security-reviewer | sonnet | 145703 | 15 | 104741 | Sin Codex; un Medio real (test de #1075 que no detectaba el fallo), corregido |
| 2026-12-24 | 1.16-e2 | implementer (T2) | sonnet | - | - | - | E2E R1-R7 y documentación; sin cifras de consumo (las anota la sesión) |

## Resumen (se recalcula al cerrar cada paso)

Provisional, n = 1 paso (`1.14b-a`). **Añadido al cerrar `0.10e-b` (n = 1, un solo tramo de `implementer`; cifras de las notificaciones de fin, sin contrastar):** total 504 k tokens, 76 llamadas, ~19 min de reloj. `implementer` 108 k (21 %), `explorer` (briefing) 65 k, `verificador` 42 k (lo más lento: 10,8 min, y su informe fue parcial), revisores 290 k (57 %: `security-reviewer` 88 k, `doc-precheck` 96 k, `doc-reviewer` 106 k). Con un único tramo de ~19 llamadas la proporción revisores/`implementer` es 2,7 frente a ~0,5 en `1.14b-a`; con n = 1 no es una media y no se saca conclusión.


- `implementer`: 849 k tokens y 320 llamadas en total. La primera pasada fue el 86 % de los tokens y el 65 % de las llamadas.
- Revisores: ronda 1 = 402 k tokens; ronda 2 = 272 k (68 % de la ronda 1). La ronda 2 solo se justificó por un Medio de seguridad y los Medios de documentación.
- `verificador` y `traductor`: 30-65 k tokens cada uno; el `verificador` es lento en reloj (12-23 min).
| Bajos 2026-11-05 | explorer | inventario de 21 Bajos | 56711 | 4 | 1.1 | 14178 | |
| Bajos 2026-11-05 | implementer | grupo A tramo 1 (7 issues) | 141516 | 51 | 11.6 | 2775 | |
| Bajos 2026-11-05 | implementer | grupo A tramo 2 (#527) | 100629 | 20 | 10.5 | 5031 | |
| Bajos 2026-11-05 | verificador | suite completa grupo A | 36658 | 12 | 7.9 | 3055 | |
| Bajos 2026-11-05 | security-reviewer | grupo A | 66432 | 6 | 0.5 | 11072 | |
| Bajos 2026-11-05 | implementer | evidencia consentimiento P1 (#482-#484, #480) | 184549 | 84 | 21.5 | 2197 | |
| Bajos 2026-11-05 | db-reviewer | evidencia consentimiento | 78317 | 9 | 1.2 | 8702 | |
| Bajos 2026-11-05 | security-reviewer | evidencia consentimiento | 74554 | 7 | 0.9 | 10651 | |
| Bajos 2026-11-05 | implementer | evidencia consentimiento P2 correcciones (delta de la reanudación) | 64053 | 68 | 15.3 | 942 | |
| Bajos 2026-11-05 | verificador | suite evidencia (rojo: CA-067-08, consulta de más) | 43327 | 9 | 6.5 | 4814 | |
| Bajos 2026-11-05 | verificador | suite evidencia (verde) | 25039 | 5 | 8.7 | 5008 | |
| Bajos 2026-11-05 | doc-precheck | evidencia consentimiento | 80282 | 8 | 1.0 | 10035 | |
| Bajos 2026-11-05 | doc-reviewer | evidencia consentimiento | 84296 | 11 | 1.3 | 7663 | |
| Bajos 2026-11-05 | architect | ADR-070 (#481) | 87925 | 16 | 3.2 | 5495 | |
| Bajos 2026-11-05 | implementer | ADR-070 implementación | 122646 | 54 | 25.2 | 2271 | |
| Bajos 2026-11-05 | verificador | suite ADR-070 (verde) | 27972 | 9 | 15.1 | 3108 | |
| Bajos 2026-11-05 | security-reviewer | ADR-070 | 76080 | 12 | 1.1 | 6340 | |
| Bajos 2026-11-05 | doc-precheck | ADR-070 | 60063 | 6 | 0.5 | 10010 | |
| Bajos 2026-11-05 | doc-reviewer | ADR-070 | 81580 | 9 | 0.9 | 9064 | |
| Bajos 2026-11-05 | implementer | #537 orden de bloqueo | 117752 | 39 | 20.8 | 3019 | |
| Bajos 2026-11-05 | verificador | suite #537 (rojo AR-10, FamilyUnit) | 28337 | 7 | 12.4 | 4048 | |
| Bajos 2026-11-05 | verificador | suite #537 (rojo AR-10, Guardian) | 25844 | 6 | 13.0 | 4307 | |
| Bajos 2026-11-05 | verificador | suite #537 (verde) | 25298 | 6 | 15.4 | 4216 | |
| Bajos 2026-11-05 | security-reviewer | #537 | 65657 | 6 | 0.7 | 10943 | |
| Bajos 2026-11-05 | doc-reviewer | #537 | 64340 | 5 | 0.6 | 12868 | |
| Bajos 2026-11-05 | implementer | documentales (#529, #511, #479, #531) | 127226 | 36 | 4.7 | 3534 | |
| Bajos 2026-11-05 | doc-precheck | documentales | 58272 | 5 | 0.4 | 11654 | |
| Bajos 2026-11-05 | doc-reviewer | documentales | 98667 | 22 | 2.6 | 4485 | |
| Bajos 2026-11-05 | implementer | #509 y #512 | 154962 | 75 | 19.8 | 2066 | |
| Bajos 2026-11-05 | verificador | suite #509/#512 (verde) | 25610 | 6 | n/d | 4268 | |
| Bajos 2026-11-05 | security-reviewer | #509/#512 (cifra aproximada) | 65000 | 5 | 0.7 | 13000 | |
| Bajos 2026-11-05 | doc-reviewer | #509/#512 | 76786 | 7 | 0.9 | 10969 | |
| proceso | doc-precheck | #545 asignación de modelos y E2E a Haiku | 79861 | 7 | 0.8 | 11409 | 0 fallos; 1 referencia obsoleta y falta de CHANGELOG, corregidos por la sesión |

**Sesión 2026-11-05 (recapitulación de Bajos, 32 pasadas):** no es un paso del plan, así que no se recalcularon medias por tipo. Cifras tomadas de los avisos de fin; las de verificador y las de reanudaciones son las acumuladas del último aviso (la del implementer de la evidencia, P2, es el delta). Las filas «n/d» o «aproximada» no se anotaron en el momento. Codex sigue sin cuota hasta 2026-12-02 (régimen `ADR-050`).

## Codex (`ADR-069`)

Solo cuota de OpenAI; no se mide en tokens de Claude. Registrar por revisión: paso, duración, hallazgos por severidad, válidos frente a falsos positivos y hallazgos que Claude encuentra después y Codex no.

| Paso | Subcomando | Hallazgos | Válidos | Falsos positivos | Notas |
|------|------------|-----------|--------:|-----------------:|-------|
| 1.14b-b | adversarial-review --base develop | 1 Medio | 1 | 0 | carrera `PickupAlertService::raise()` (alumno borrado entre validación e `INSERT`); misma clase que `OPEN-FAM-UNIT-51`; llegó tras la revisión de Claude, que no lo vio; revisión de calibración sin ahorro |
| 1.14b-c1 | adversarial-review --base develop (ronda 1) | 1 Alto, 2 Medios | 3 | 0 | seguridad no vio nada de su columna que Codex no señalase; Codex no ejecutó Vitest (solo lectura) |
| 1.14b-c1 | adversarial-review --base 0902515 (ronda 2) | 1 Alto | 1 | 0 | carrera introducida por la propia corrección de la ronda 1; Claude no la habría visto |
| 1.14b-c1 | adversarial-review --base 76fe7c3 (ronda 3) | 0 | 0 | 0 | approve |
| 1.14b-c2 | adversarial-review --base develop | no disponible | 0 | 0 | cuota de OpenAI agotada (hasta 2026-12-02): el turno falló y su «approve» no cuenta; régimen de respaldo con security-reviewer completo |
| 1.14b-d1 | adversarial-review | no disponible | 0 | 0 | cuota de OpenAI agotada (hasta 2026-12-02): régimen de respaldo `ADR-050` con `security-reviewer` completo |
| 1.15-a T1 | implementer (reanudado tras corte) | datos y permisos | 122183 | 33 | 6.7 | 3702 | sin briefing; auditó trabajo previo sin commitear |
| 1.15-a T2 | explorer · briefing | briefing T2 | 165580 | 52 | 4.8 | 3184 | experimental; destapó 10 huecos spec/código |
| 1.15-a T2 | implementer | servicio, endpoints, resolutor, OpenAPI | 274862 | 65 | 15.1 | 4228 | con briefing; 0 cortes |
| 1.15-a cierre | security-reviewer | revisión completa (ADR-050, sin Codex) | 122463 | 24 | 3.6 | 5103 | 0 Crít./Altos; 2 Medios, 3 Bajos |
| 1.15-a cierre | db-reviewer | migración students | 73201 | 8 | 0.7 | 9150 | sin hallazgos |
| 1.15-a cierre | doc-precheck (ronda 1) | mecánica | 103430 | 14 | 1.6 | 7388 | |
| 1.15-a cierre | doc-reviewer | ronda 1 | 139482 | 20 | 2.6 | 6974 | 6 Medios, 5 Bajos (todos documentales) |
| 1.15-a cierre | verificador | suite completa (1.ª) | 35463 | 12 | 9.1 | 2955 | 4 rojos por expectativas de Core |
| 1.15-a cierre | implementer | reanudación única de correcciones | 137183 | 36 | 6.4 | 3811 | |
| 1.15-a cierre | doc-precheck (ronda 2) | lista cerrada | 70686 | 7 | 0.7 | 10098 | |
| 1.15-a cierre | verificador | suite completa (2.ª) | 30364 | 12 | 8.4 | 2530 | 2250+67 en verde |
| 1.15-a cierre | implementer | spec E2E real alum | 106808 | 25 | 3.6 | 4272 | |
| 1.15-a cierre | verificador | E2E real alum | n/d | n/d | n/d | n/d | 3/3 verde; cifras no recibidas |
| 1.15-b T1a | explorer | briefing | 137516 | 42 | 3.0 | 3189 | experimental (punto 2 de §2) |
| 1.15-b T1a | implementer | acad vetos, GroupDirectory, groupIdsFor | 131752 | 37 | 16.3 | 3561 | 743/743 ficheros afectados |
| 1.15-b T1b | explorer | briefing | 174599 | 42 | 3.8 | 4157 | |
| 1.15-b T1b | implementer | enrollments, vetos alum, permisos, medición #382 | 243629 | 131 | 63.7 | 1860 | 2 rojos a propósito hasta T2 |
| 1.15-b T2 | explorer | briefing | 165181 | 49 | 4.4 | | |
| 1.15-b T2a | implementer | CourseDirectory, EnrollmentService, 3 resolutores | 239281 | 52 | 73.9 | | |
| 1.15-b T2b | explorer | briefing | 120649 | 32 | 2.1 | | |
| 1.15-b T2b | implementer | endpoints matrícula, filtros GET /students, enrollments[], concurrencia | 217558 | 42 | 13.8 | | 98/98 informado; la sesión reejecutó 95/95 |
| 1.15-b T2b | implementer (reanudación) | ámbito matricula.leer en enrollments[] y enrollment en StudentSummary (delta) | 14482 | 11 | 8.7 | | 97/97 reejecutado por la sesión |

| 1.15-b T2c | implementer | exportación, OpenAPI, docs, CHANGELOG | 194256 | 53 | 9.3 | | 350/350 informado |
| 1.15-b cierre | implementer (reanudaciones) | correcciones A-F (M1, M2, índice, E2E spec), import, test CA-040, #598/#599/#601 (delta acumulado) | 128385 | 76 | | | duración acumulada con esperas, no fiable |
| 1.15-b cierre | db-reviewer | revisión | 84472 | 11 | 1.4 | | |
| 1.15-b cierre | security-reviewer | revisión (paso crítico) | 149271 | 23 | 3.2 | | |
| 1.15-b cierre | doc-precheck | pasada mecánica | 103288 | 11 | 1.4 | | |
| 1.15-b cierre | doc-reviewer | revisión | 135882 | 40 | 2.9 | | |
| 1.15-b cierre | janitor | 7 issues + correcciones documentales | 225083 | 37 | 7.4 | | |
| S-1a T1 | explorer | briefing | 127956 | 27 | 1.9 | | |
| S-1a T1 | implementer | experimento Garage, servicio, `garage.toml` e `init.sh` | 92845 | 43 | 5.3 | | |
| S-1a T2 | implementer | config `s3`, endpoint de firma, tope de TTL y tests (sin explorer propio: se reutilizó el briefing del T1) | 73604 | 7 | 1.0 | | Telemetría baja pero el trabajo es real: contrastado con el diff y Pest/Pint/Larastan por `verificador` |
| S-1a T3 | implementer | test de conformidad, job de CI y documentación (briefing del T1 reutilizado) | 137057 | 35 | 4.4 | | |
| S-1a cierre | verificador | T2: Pest afectados, Pint, Larastan | 27024 | 6 | 0.4 | | |
| S-1a cierre | verificador | suite completa en `e2b856c` | 38462 | 18 | 10.9 | | |
| S-1a cierre | verificador | correcciones y conformidad real contra Garage | 30981 | 9 | 0.9 | | |
| S-1a cierre | security-reviewer | revisión (paso crítico) | 83538 | 12 | 1.2 | | |
| S-1a cierre | doc-precheck | pasada mecánica | 109729 | 29 | 1.7 | | |
| S-1a cierre | doc-reviewer | revisión | 105753 | 13 | 1.4 | | |
| S-1b T1 | explorer | briefing | 126659 | 25 | 2.6 | | |
| S-1b T1 | implementer | #625: firmas por `PrivateObjectStore` | 92100 | 31 | 9.3 | | |
| S-1b T1 | verificador | suite completa | 29266 | 7 | 10.5 | | |
| S-1b T2 | implementer | pila con Garage, retirada de MinIO y scripts/specs de E2E | 132873 | 31 | 15.9 | | Dejó una regresión (orden de `E2E_ONLY`) por no ejecutar `npm test` |
| S-1b T3 | implementer | E2E de foto y CSV, documentación viva | 173610 | 52 | 17.7 | | |
| S-1b cierre | verificador | suite completa, Vitest y E2E reales | 50062 | 28 | 20.0 | | Detectó el Vitest en rojo |
| S-1b cierre | verificador | arreglos de scripts, Vitest y E2E | 34448 | 11 | 5.9 | | |
| S-1b cierre | security-reviewer | revisión (paso crítico) | 102657 | 12 | 1.2 | | |
| S-1b cierre | doc-precheck | 1.ª pasada | 134747 | 20 | 2.7 | | |
| S-1b cierre | doc-reviewer | revisión | 171459 | 41 | 4.0 | | |
| S-1b cierre | janitor | correcciones documentales (lista cerrada) | 127688 | 34 | 3.0 | | |
| S-1b cierre | doc-precheck | 2.ª ronda | 117956 | 15 | 2.5 | | |
| #846 (2026-12-07) | adversarial-review | 1 Medio | 1 (en parte) | 0 (una afirmación errónea: el E2E sí fallaba sin el arreglo) | Segunda ronda: aprobada sin hallazgos |
| #844 (2026-12-08) | adversarial-review | 1 Alto (rebajado a Bajo) | 1 (mecanismo real, no alcanzable) | 0 | Reprodujo el fallo con un patrón que ningún consumidor pasa |
| 1.14c-a | adversarial-review --base develop | 0 | 0 | 0 | approve; después doc-reviewer 6 Medios y db-reviewer 4 Bajos (columnas ajenas a Codex); no ejecutó Pest ni E2E |
| 1.14c-a | adversarial-review --base 278f005 (ronda 2) | 0 | 0 | 0 | approve sobre las correcciones |
| Lectura asistencia (2026-12-22) | adversarial-review --base origin/develop | 2 Medios | 2 (el de cobertura, en parte) | 0 | Recuento de la corrección desfasado; E2E ampliado con alertas y `409`, familia en Pest; el fallo de auditoría no se puede provocar por HTTP. Tokens: sin medir |

Medias por tipo de `1.15-a` sin recalcular: el paso `1.15` no está cerrado (faltan `-b`..`-d`); se recalculan al cerrar `1.15`.

## Ola 1 de arquitectura y especificación (2026-11-12 y 2026-11-13)

Ola sin código: 7 ADR y 7 especificaciones, 4 revisiones críticas, 3 rondas de correcciones, integración y 15 PR (#636 a #650). Primera medición de **Fable 5.2** en el proyecto. `Tokens` son los `subagent_tokens` del aviso de fin; en agentes cortados por cuota y reanudados, **solo el último tramo** (los tramos previos no dejaron cifras), así que **subestiman** el gasto real. No incluyen lecturas de caché.

| Paso | Agente | Tramo / pasada | Tokens | Llamadas | Min | Notas |
|------|--------|----------------|-------:|---------:|----:|-------|
| ola 1 · lote 1 | architect (Fable) | A1 ADR-077 purga física de tenant | 202031 | 9 | 4.6 | 2 cortes por cuota; cifras del último tramo |
| ola 1 · lote 1 | architect (Fable) | A2 ADR-078 motor de PDF | 136746 | 9 | 3.2 | 1 corte por cuota; último tramo |
| ola 1 · lote 1 | architect (Fable) | A3 ADR-079 notificaciones | 176427 | 3 | 0.3 | 2 cortes; último tramo (solo cerró y commiteó) |
| ola 1 · lote 1 | architect (Fable) | A4 ADR-080 staging y runtime | 175587 | 7 | 2.8 | 2 cortes; último tramo |
| ola 1 · lote 1 | architect (Fable) | A5 ADR-081 pasarela y SEPA | 194680 | 4 | 2.0 | 2 cortes; último tramo |
| ola 1 · lote 1 | architect (Fable) | A6 ADR-082 firma digital | 165274 | 26 | 3.1 | 1 corte; último tramo |
| ola 1 · lote 1 | architect (Fable) | A7 ADR-083 + docs/cumplimiento | 224922 | 30 | 6.5 | 1 corte; último tramo |
| ola 1 · lote 2 | spec-writer (Fable) | B1 S-2 almacén de objetos | 214795 | 35 | 6.2 | relanzado tras corte con el worktree vacío |
| ola 1 · lote 2 | spec-writer (Fable) | B2 1.13 asistencia | 296092 | 62 | 13.5 |  |
| ola 1 · lote 2 | spec-writer (Fable) | B3 1.15a capa visual | 341056 | 53 | 12.5 |  |
| ola 1 · lote 2 | spec-writer (Fable) | B4 1.15b REQ-SEED | 231383 | 24 | 9.5 | relanzado tras corte con el worktree vacío |
| ola 1 · lote 2 | spec-writer (Fable) | B5 1.16 y 1.17 REQ-CALIF | 338052 | 14 | 5.9 | relanzado; último tramo |
| ola 1 · lote 2 | spec-writer (Opus) | B6 1.18 REQ-INF (retomado) | 184410 | 33 | 5.2 | Fable agotó créditos; el tramo previo de Fable sin cifras |
| ola 1 · lote 2 | spec-writer (Opus) | B7 1.19 REQ-COM | 224676 | 50 | 11.4 | empezó con Fable, cortado antes de escribir; hecho entero con Opus |
| ola 1 · lote 3 | architect (Opus) | C1 revisión ADR legales y seguridad | 185929 | 15 | 3.6 | 16 hallazgos (3 Altos) |
| ola 1 · lote 3 | architect (Opus) | C2 revisión ADR técnicos | 197719 | 2 | 0.7 | reanudado; 18 hallazgos (3 Altos); cifras del último tramo |
| ola 1 · lote 3 | architect (Opus) | C3 revisión B1-B4 | 179799 | 53 | 4.8 | 17 hallazgos (1 Alto); verificó código que los autores no pudieron |
| ola 1 · lote 3 | architect (Opus) | C4 revisión B5-B7 | 190128 | 27 | 3.2 | reanudado; 12 hallazgos (4 Altos) |
| ola 1 · correcciones | architect (Opus) | G1 ADR-077/082/083 y cumplimiento | 199586 | 80 | 6.9 | aplicó 16 hallazgos |
| ola 1 · correcciones | architect (Opus) | G2 ADR-078 a 081 | 204599 | 63 | 6.8 | aplicó 18 hallazgos |
| ola 1 · correcciones | spec-writer (Opus) | G3a B1 y B2 | 172385 | 51 | 3.7 |  |
| ola 1 · correcciones | spec-writer (Opus) | G3b B3 y B4 | 214088 | 74 | 5.3 |  |
| ola 1 · correcciones | spec-writer (Opus) | G4a B5 | 183836 | 57 | 4.5 |  |
| ola 1 · correcciones | spec-writer (Opus) | G4b B6 y B7 | 230683 | 68 | 5.4 |  |
| ola 1 · coherencia | architect (Opus) | H ADR-077 a 082 | 162597 | 43 | 4.1 |  |
| ola 1 · coherencia | spec-writer (Opus) | H B1, B2, B4, B5, B6, B7 | 279980 | 89 | 5.6 | reinterpretó H5 con buen criterio |
| ola 1 · integración | doc-precheck | pasada mecánica de 14 ramas | 94629 | 7 | 2.6 |  |
| ola 1 · integración | doc-reviewer | coherencia entre las 14 ramas | 208861 | 62 | 7.8 | 0 Críticos ni Altos; 8 Medios, 7 Bajos |
| ola 1 · integración | doc-precheck | 2.ª ronda sobre los hallazgos H | 120152 | 13 | 1.4 | un falso positivo (H9) |
| ola 1 · integración | architect (Opus) | rama de ficheros compartidos (solo §18) | 91876 | 20 | 1.7 | se negó a ampliar su alcance por su definición |
| ola 1 · integración | implementer (Sonnet) | resto de la rama de ficheros compartidos | 210538 | 44 | 6.1 |  |
| ola 1 · #634 | implementer (Sonnet) | PickupPhotoSweepTest y reloj | 81861 | 8 | 1.3 | reanudado; último tramo |

**Medias de la ola** (n, tokens medios, mediana de tokens, llamadas medias, minutos medios):

| Tipo | n | Tokens medios | Mediana | Llamadas medias | Min medios |
|------|--:|--------------:|--------:|----------------:|-----------:|
| architect (Fable), lote 1 | 7 | 182238 | 176427 | 12 | 3.2 |
| spec-writer (Fable), lote 2 | 5 | 284275 | 296092 | 37 | 9.5 |
| architect/spec-writer (Opus), todo | 15 | 193486 | 190128 | 48 | 4.8 |
| revisores críticos (Opus), lote 3 | 4 | 188393 | 188028 | 24 | 3.1 |

**Lo que dicen los datos.** (1) Un agente de especificación o ADR consume unos 150-340 mil tokens nuevos por entrega, con 30-90 llamadas, aunque la cifra real es mayor por las lecturas de caché. (2) **Fable agotó la ventana de 5 horas tres veces** con 3 a 7 agentes simultáneos y después se quedó **sin créditos** (Opus la agotó una vez más); los cortes costaron reanudaciones y dos *worktrees* vacíos que hubo que recrear. Concurrencia de 2 a 3 agentes fue la que terminó trabajos. (3) Los revisores críticos con Opus encontraron 63 hallazgos (11 Altos) en 4 informes; el que más aportó fue C3, porque tenía `Grep` y `Bash` y comprobó el código que los autores no pudieron (B1, B2, B4 y B5 a B7 no los tenían). (4) La revisión de coherencia de `doc-reviewer` (Sonnet) cazó 8 Medios que ningún revisor anterior vio, todos de **coherencia entre documentos**. (5) Un `architect` no puede escribir fuera de `docs/adr/` y §18 de REQUISITOS por su definición: A7 y la rama de ficheros compartidos lo muestran.

Con estas observaciones no hay aún base para comparar coste Fable frente a Opus por entrega: A y B de Fable no tienen un equivalente Opus del mismo documento, salvo B6 y B7.
| lote C seguridad | implementer | #612, #867, #620 (agente único) | 205240 | 29 | 6.0 | 7077 | nube, sin podman; lote pequeño |
| lote C seguridad | security-reviewer (sonnet) | ronda 1 | 140759 | 14 | 1.1 | 10054 | sin Codex en la nube; solo Bajos |
| lote C seguridad | doc-precheck | ronda 1 | 86984 | 8 | 0.7 | 10873 | sin Nemotron ni Copilot (nube): 0 ahorro |
| lote C seguridad | doc-reviewer (sonnet) | ronda 1 | 98197 | 4 | 0.4 | 24549 | 1 Medio real (OPEN-CORE-71) |
| 1.6f-a | explorer · briefing | T1 | 129463 | 49 | 2.4 | 2642 | nube: sin Nemotron/Copilot (0 ahorro externo) |
| 1.6f-a | implementer | T1 API y esqueleto SPA | 274914 | 50 | 11.6 | 5498 | halló #902 |
| 1.6f-a | explorer · briefing | T2 | 124400 | 63 | 2.7 | 1975 | |
| 1.6f-a | implementer | T2 pantallas y #902 | 276345 | 31 | 10.9 | 8914 | |
| 1.6f-a | implementer | T3 despliegue y E2E | — | — | — | — | cortado por límite de cuota; dejó 4 commits; sin cifras |
| 1.6f-a | implementer | T3 cierre y fusión | 184615 | 31 | 31.3 | 5955 | 9 sabotajes de E2E |
| 1.6f-a | security-reviewer (sonnet) | ronda 1 | 183788 | 21 | 2.0 | 8752 | sin Codex en la nube; 3 Medios, 2 Bajos |
| 1.6f-a | doc-precheck | ronda 1 | 114690 | 12 | 1.3 | 9558 | sin Nemotron |
| 1.6f-a | doc-reviewer (sonnet) | ronda 1 | 192111 | 21 | 1.5 | 9148 | 9 Medios, 5 Bajos |
| 1.6f-a | implementer | correcciones | 218829 | 33 | 11.3 | 6631 | una sola reanudación |
| 1.6f-a | doc-precheck | ronda 2 | 100865 | 7 | 0.6 | 14409 | |
| Auditoría de skills (2026-12-22) | general-purpose (haiku) | extraer agentes y skills de las sesiones, 1.ª pasada | 251874 | 52 | 2.9 | 4844 | útil; paginación incompleta en varias sesiones |
| Auditoría de skills (2026-12-22) | general-purpose (haiku) | 2.ª pasada | 202715 | 9 | 1.1 | 22524 | poco útil: las páginas vinieron en línea y no corrió el script |
| Carga de skills (2026-12-22) | doc-reviewer (sonnet) | ronda única; sin Codex en la nube; sin doc-precheck | 95270 | 5 | 0.7 | 19054 | 2 Medios y 3 Bajos; útil |
| 1.18-a1 | explorer | briefing T1 | 91502 | 24 | 1.4 | 3812 | sin Nemotron (nube) |
| 1.18-a1 | implementer | T1 contratos | 132240 | 14 | 27.6 | 9445 |  |
| 1.18-a1 | explorer | briefing T2 | 103701 | 29 | 1.7 | 3575 |  |
| 1.18-a1 | implementer | T2 módulo | 325595 | 51 | 39.2 | 6384 |  |
| 1.18-a1 | implementer | T3 ratio y E2E (sin briefing) | 257320 | 38 | 17.9 | 6771 | 9 sabotajes; comparar con T2 |
| 1.18-a1 | security-reviewer (sonnet) | ronda única | 163360 | 14 | 1.3 | 11668 | sin Codex; 2 Medios, 1 Baja |
| 1.18-a1 | db-reviewer (sonnet) | ronda única | 137595 | 12 | 1.3 | 11466 | sin Codex; 4 Bajos (#940) |
| 1.18-a1 | doc-precheck | ronda 1 | 92450 | 11 | 1.0 | 8404 | sin Nemotron |
| 1.18-a1 | doc-reviewer (sonnet) | ronda 1 | 212410 | 17 | 1.0 | 12494 | 1 Media, 6 Bajas |
| 1.18-a2 vigencia (2026-12-23) | explorer | briefing del código para la especificación | 181461 | 48 | 3.5 | 3780 | sin Nemotron (nube) |
| 1.18-a2 vigencia (2026-12-23) | spec-writer | revisión de vigencia §13.2 y §14.5 | 211135 | 47 | 3.7 | 4492 | con briefing previo; 3 preguntas abiertas |
| 1.18-a2 vigencia (2026-12-23) | doc-precheck | ronda 1; sin Nemotron | 105288 | 12 | 1.2 | 8774 | 1 cabecera y CHANGELOG |
| 1.18-a2 vigencia (2026-12-23) | doc-reviewer (sonnet) | ronda única; sin Codex (solo documentación) | 149453 | 9 | 1.0 | 16606 | 3 Medios y 5 Bajos; útil |
| 1.18-a2 vigencia (2026-12-23) | doc-precheck | ronda 2, lista cerrada | 98898 | 10 | 0.8 | 9890 | 8/8 y 1 hueco |
| Auditoría de instrucciones (2026-12-22) | doc-precheck | ronda 1; sin Nemotron | 116875 | 10 | 1.4 | 11688 | 2 restos reales de `ADR-097` y 1 falso (`REQ-INF`) |
| Auditoría de instrucciones (2026-12-22) | doc-reviewer (sonnet) | ronda única; sin Codex (solo documentación) | 171450 | 14 | 1.5 | 12246 | 3 Medios y 9 Bajos; útil |
| Auditoría de instrucciones (2026-12-22) | doc-precheck | ronda 2, lista cerrada | 97788 | 10 | 0.9 | 9779 | 8/8 correctas |
| #942, #939 y `§2` sin duplicar (2026-12-22) | doc-precheck | ronda única; sin Nemotron | 113012 | 7 | 1.3 | 16145 | 3 referencias antiguas; útil |
| #942, #939 y `§2` sin duplicar (2026-12-22) | doc-reviewer (sonnet) | ronda única; sin Codex (solo documentación) | 140316 | 9 | 1.2 | 15591 | 4 Bajos; útil |
| #927 E2E de los arreglos de #929 (2026-12-23) | security-reviewer (sonnet) | ronda única; Codex no disponible | 122593 | 8 | 0.9 | 15324 | 1 Medio y 4 Bajos; útil |
| #927 E2E de los arreglos de #929 (2026-12-23) | doc-precheck | ronda única; sin Nemotron | 84229 | 7 | 0.4 | 12033 | 1 Bajo; útil |
| #927 E2E de los arreglos de #929 (2026-12-23) | doc-reviewer (sonnet) | ronda única; sin Codex | 89278 | 5 | 0.4 | 17856 | 2 Bajos; útil |
| `1.16-b` revisión de vigencia (2026-12-23) | spec-writer (opus) | ronda única; sin Nemotron | 189823 | 130 | 5.8 | 1460 | 1 pregunta nueva; útil |
| `1.16-b` revisión de vigencia (2026-12-23) | doc-precheck | ronda única; sin Nemotron | 102176 | 8 | 0.9 | 12772 | 2 hallazgos; útil |
| `1.16-b` revisión de vigencia (2026-12-23) | doc-reviewer (sonnet) | ronda única; sin Codex | 147004 | 13 | 1.0 | 11308 | 1 Medio y 3 Bajos; útil |

## Piloto: revisores obligatorios en Haiku (2026-12-15)

Por decisión del usuario, `security-reviewer`, `db-reviewer` y `doc-reviewer` pasan de Sonnet a Haiku (contra el criterio de la sesión; ver la skill `asignacion-de-modelos`, regla 3). **Vigilar la calidad de sus hallazgos**: en cada paso, anotar aquí cuántos hallazgos de cada revisor confirmó Codex, cuántos Codex encontró que el revisor Haiku no vio (falsos negativos) y cuántos hallazgos del revisor eran falsos. **Sin cuota de Codex, los tres revisores van en Sonnet** (norma del usuario, 2026-12-15); en ese caso se anota en la fila del paso que el revisor corrió en Sonnet. Criterio de vuelta a Sonnet propuesto: un solo Crítico o Alto que Codex o un humano encuentre y el revisor Haiku haya pasado por alto, o más de la mitad de hallazgos falsos en dos pasos seguidos.

| Paso | Revisor | Hallazgos | Confirmados por Codex | Perdidos (los vio Codex) | Falsos | Notas |
|------|---------|----------:|----------------------:|-------------------------:|-------:|-------|

## Piloto: uso de Nemotron y Copilot (`ADR-093`, `ADR-095`; cerrado el 2026-12-28, retirados)

Desde el 2026-12-16, `explorer`, `triage-ci` y `doc-precheck` consultan primero a Nemotron, con Copilot de reserva. **Punto de partida: 0 usos en trabajo real**; las 9 ejecuciones anteriores (5 de Nemotron y 4 de Copilot) fueron pruebas de instalación.

**Prueba previa (2026-12-16, lanzada por la sesión; no cuenta como uso real).** Log de 389 KB (2583 líneas) de un CI fallido: `lightning` (38 s) y `ultra` (28 s) identificaron los dos tests fallidos con fichero, línea y mensaje, comprobado con `grep` (unos 234 k tokens de entrada). Lista de rutas de `ARCHITECTURE.md §3.4`: `lightning` agotó los tokens sin responder y `ultra` (68 s) omitió 5 de 48 rutas y devolvió 9 inexistentes. Por eso `doc-precheck` no lo usa para listas de rutas.

**Primera comparación de `triage-ci` (2026-12-16, n = 1 por variante, mismo log).** Sin consultar a Nemotron: 42 k tokens y 8 llamadas. Consultándolo: 51 k tokens (entrada nueva, escritura de caché y salida) y 7 llamadas. Los dos informes dieron los dos fallos correctos. **Aquí no ahorró**: en un log de Pest, `grep` ya localiza los fallos y el agente no lee el resto. Hay que vigilar si compensa en logs de Playwright o de varios fallos encadenados.

**Anotar.** Los agentes cierran su informe con la línea de stderr de cada consulta. La sesión añade una fila en «Registro» por consulta, además de la fila del propio agente: agente `nemotron-ask (ultra|lightning)` o `copilot-ask`, en Tramo quién la lanzó y para qué, y en Notas `evitados ≈ N` y si la pista fue `útil`, `parcial` o `errónea` al contrastarla. Una consulta fallida también lleva fila, con su código de salida y 0 evitados.

**Estimar los tokens evitados.** Lo que Claude **habría leído de verdad** menos los tokens de la respuesta que entran en el contexto y menos lo que el agente releyó para comprobar. `tokens_in` es solo el techo: si el agente habría localizado el dato con `grep`, lo evitado es casi cero. `tokens_out` incluye el razonamiento del modelo, que no llega a Claude: la respuesta se estima en bytes/4. Es un orden de magnitud, no una medida. Si sale negativo, se anota negativo.

**Contrastar con las ejecuciones reales.** Lo anotado a mano se compara con las transcripciones locales de Claude Code, que guardan la línea de stderr de cada consulta que acabó bien:

```bash
cd ~/.claude/projects/-home-amatias-proyectos-plataforma-educativa
grep -rhoE 'nemotron-ask: modelo=nvidia/[^ ]+ ficheros=[0-9]+ bytes=[0-9]+ tokens_in=[0-9]+ tokens_out=[0-9]+' --include='*.jsonl' . | sort -u
grep -rhoE 'copilot-ask: ficheros=[0-9]+ bytes=[0-9]+ cuota_chat_antes=[0-9]+ cuota_chat_despues=[0-9]+' --include='*.jsonl' . | sort -u
```

Cada línea distinta es una ejecución: `sort -u` hace falta porque la misma línea se repite en la transcripción del agente, en su informe y en la sesión. Dos ejecuciones idénticas cuentan como una, las fallidas no salen y Claude Code borra las transcripciones antiguas, así que conviene sacarlo en cada cierre de paso. Las líneas de las pruebas (las anteriores al 2026-12-16 y las cuatro correctas del 2026-12-16, con `bytes=67210`, `bytes=389474` y `bytes=380020`) se descuentan.

**Decidir el 2026-12-28.** Con las filas del piloto: número de consultas y de fallos por agente, suma de tokens evitados, proporción de pistas útiles y tokens por pasada de los tres agentes frente a sus filas anteriores del «Registro».
