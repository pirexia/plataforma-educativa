<?php

// Issues #245, #186 y #201 (skill `migracion-segura`): ampliar o corregir un `CHECK` ya desplegado con
// `ADD CONSTRAINT … CHECK` a secas valida todas las filas bajo un lock `ACCESS EXCLUSIVE`. La norma estaba
// escrita y aun así se repitió: aquí se comprueba sola.

pest()->group('arch');

/**
 * Migraciones ya desplegadas con el patrón antiguo, que no se editan (`CLAUDE.md §9`). Solo puede reducirse.
 *
 * @return list<string>
 */
function legacyBlockingCheckMigrations(): array
{
    return [
        '2026_08_22_100100_widen_audit_logs_vocabulary_for_auth.php',
        '2026_09_09_100200_add_invitation_actions_to_admin_action_logs.php',
        '2026_09_11_100200_add_tenant_lifecycle_actions_to_admin_action_logs.php',
        '2026_09_11_100300_fix_dual_authorizations_approved_coherence_check.php',
        '2026_09_22_100100_add_feature_flag_actions_to_admin_action_logs.php',
    ];
}

/** Un `ADD CONSTRAINT … CHECK` que sigue a un `DROP CONSTRAINT` (amplía o corrige) sin `NOT VALID`. */
function hasBlockingCheckChange(string $source): bool
{
    // Solo `up()`: el `down()` de una reversión no se ejecuta en un despliegue normal.
    $up = preg_split('/function\s+down\s*\(/', $source)[0];

    return preg_match('/DROP CONSTRAINT/i', $up) === 1
        && preg_match('/ADD CONSTRAINT\b[^;]*?\bCHECK\b/is', $up) === 1
        && preg_match('/NOT VALID/i', $up) !== 1;
}

test('issue #245: ninguna migración nueva cambia un CHECK sin NOT VALID', function (): void {
    $files = array_merge(
        glob(database_path('migrations/*.php')),
        glob(app_path('Modules/*/Database/migrations/*.php')),
    );

    $offenders = array_values(array_map('basename', array_filter(
        $files,
        fn (string $file): bool => hasBlockingCheckChange((string) file_get_contents($file)),
    )));

    sort($offenders);

    expect(count($files))->toBeGreaterThan(50);
    expect(array_values(array_diff($offenders, legacyBlockingCheckMigrations())))->toBe([]);
    expect(array_values(array_diff(legacyBlockingCheckMigrations(), $offenders)))->toBe([]);
});

test('issue #245: la detección reconoce el patrón bloqueante y deja pasar el correcto', function (): void {
    $blocking = 'DROP CONSTRAINT c; ALTER TABLE t ADD CONSTRAINT c CHECK (a > 0)';

    expect(hasBlockingCheckChange($blocking))->toBeTrue();
    expect(hasBlockingCheckChange($blocking.' NOT VALID'))->toBeFalse();
    expect(hasBlockingCheckChange('ALTER TABLE t ADD CONSTRAINT c CHECK (a > 0)'))->toBeFalse();
});
