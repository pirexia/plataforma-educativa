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

/**
 * Un cambio de `CHECK` (hay `DROP CONSTRAINT`) en el que algún `ADD CONSTRAINT … CHECK` no lleva su propio
 * `NOT VALID`, o no hay `VALIDATE CONSTRAINT`. Los comentarios no cuentan. Límite: un `CHECK` nuevo sin `DROP`
 * previo y la transacción que envuelva la migración no se detectan (los mira `db-reviewer`).
 */
function hasBlockingCheckChange(string $source): bool
{
    $code = implode('', array_map(
        fn (PhpToken $token): string => $token->is([T_COMMENT, T_DOC_COMMENT]) ? ' ' : $token->text,
        PhpToken::tokenize($source),
    ));

    // Solo `up()`: el `down()` de una reversión no se ejecuta en un despliegue normal.
    $up = preg_split('/function\s+down\s*\(/', $code)[0];

    if (preg_match('/DROP CONSTRAINT/i', $up) !== 1) {
        return false;
    }

    $changes = 0;

    foreach (preg_split('/(?=ADD CONSTRAINT)/i', $up) as $chunk) {
        // La sentencia termina en `;` o donde empieza la siguiente llamada a `statement(`.
        $sentence = preg_split('/;|statement\s*\(/i', $chunk)[0];

        if (preg_match('/^ADD CONSTRAINT\b.*\bCHECK\b/is', $sentence) !== 1) {
            continue;
        }

        $changes++;

        if (preg_match('/NOT VALID/i', $sentence) !== 1) {
            return true;
        }
    }

    return $changes > 0 && preg_match('/VALIDATE CONSTRAINT/i', $up) !== 1;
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
    $php = fn (string $sql): string => "<?php\n// NOT VALID en un comentario no cuenta\n\$x = \"$sql\";";
    $drop = 'ALTER TABLE t DROP CONSTRAINT c; ';
    $add = 'ALTER TABLE t ADD CONSTRAINT c CHECK (a > 0)';
    $validate = '; ALTER TABLE t VALIDATE CONSTRAINT c';

    expect(hasBlockingCheckChange($php($drop.$add)))->toBeTrue();
    expect(hasBlockingCheckChange($php($drop.$add.' NOT VALID')))->toBeTrue();
    expect(hasBlockingCheckChange($php($drop.$add.' NOT VALID; '.$add.$validate)))->toBeTrue();
    expect(hasBlockingCheckChange($php($drop.$add.' NOT VALID'.$validate)))->toBeFalse();
    expect(hasBlockingCheckChange($php($add)))->toBeFalse();
});
