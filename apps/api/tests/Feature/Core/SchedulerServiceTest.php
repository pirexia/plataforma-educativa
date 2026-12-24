<?php

/**
 * #453, `ADR-037`: sin un servicio con `schedule:work` ninguna tarea de `routes/console.php` corre. En el contenedor de tests
 * solo está `apps/api`, así que el test se salta si el monorepo no está montado (el CI lo tiene entero).
 */
test('ADR-037: compose y Quadlet definen un servicio de planificador que ejecuta schedule:work', function (): void {
    $root = dirname(base_path(), 2);

    if (! is_file($root.'/compose.yaml')) {
        $this->markTestSkipped('El monorepo no está montado.');
    }

    expect((string) file_get_contents($root.'/compose.yaml'))->toMatch('/^  scheduler:\n(?:    .*\n|\n)*?      - schedule:work\n/m')
        ->and((string) file_get_contents($root.'/infra/quadlet/scheduler.container'))->toContain('Exec=php artisan schedule:work');
});
