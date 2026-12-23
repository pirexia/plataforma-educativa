<?php

namespace Tests\Support\Seed;

use RuntimeException;

/**
 * REQ-SEED `api.md §2`: rechazo previo sin escrituras (código de salida 2). El mensaje ya viene traducido (`INV-009`).
 */
final class SeedRejected extends RuntimeException {}
