<?php

namespace Tests\Support\Seed;

use RuntimeException;

/** REQ-SEED `api.md §2`: fallo durante la ejecución (código de salida 1). */
final class SeedRunFailed extends RuntimeException {}
