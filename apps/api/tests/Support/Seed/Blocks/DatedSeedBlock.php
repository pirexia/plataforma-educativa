<?php

namespace Tests\Support\Seed\Blocks;

/**
 * REQ-SEED `RN-SEED-46`, `OPEN-SEED-21`: marca de un bloque con hechos fechados (`asistencia`, `puerta`). Solo se genera si
 * el primer trimestre del curso de referencia ha terminado en la fecha de ejecución; si no, se rechaza en validación, antes
 * de escribir.
 */
interface DatedSeedBlock extends SeedBlock {}
