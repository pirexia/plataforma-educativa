<?php

// Messages of `php artisan make:module` (ADR-056 §3.5, CA-056-30 to -33). INV-009: no literal outside this file.

return [
    'failed' => 'Nothing was generated: fix the following and run it again.',
    'created' => 'Module :name generated (:count new files).',
    'edited' => 'Shared file edited: :file',
    'next_steps' => 'Next steps: 1) create the web part in apps/web/src/modules/:module (shell.ts, locales/{es,en,de,fr}.json, api/index.ts, types/index.ts) and register it in src/navigation/modules.ts and src/i18n/index.ts (AR-11); 2) write the module specification in docs/modulos/; 3) run `php artisan platform:sync-registry` to materialise the module.',

    'production' => 'This command does not run in production: it writes source code, which is written in development and reaches production through deployment.',
    'entity_mixin' => 'Add `@mixin IdeHelper:entity` to the model docblock by hand, and its block to _ide_helper_models.php (CONTRIBUTING.md §3.1).',
    'sensitive_data' => 'Warning: if the entity stores health, special educational needs or behaviour (convivencia) data, it needs a separate table, encryption, its own permissions and read auditing; the generator adds none of that.',

    'errors' => [
        'entity_reserved' => 'The entity ":entity" is a PHP reserved word or clashes with a class imported by the generated code: choose another name.',
        'name_invalid' => 'The module name ":name" is not StudlyCase ([A-Z][A-Za-z0-9]*).',
        'module_exists' => 'Module :name already exists in app/Modules.',
        'option_missing' => 'The required option :option is missing.',
        'code_invalid' => 'The code ":code" does not match [a-z][a-z0-9_]*.',
        'code_taken' => 'The code ":code" is already declared by another module.',
        'lang_file_exists' => 'lang/es/:code.php already exists: the code ":code" names that language file and it is not overwritten.',
        'entity_invalid' => 'The entity ":entity" is not StudlyCase ([A-Z][A-Za-z0-9]*).',
        'morph_alias_taken' => 'The alias ":alias" is already in the morph map of another model (ADR-034 §3).',
        'audit_policy_required' => '--entity requires --audit-policy=full|selective|redacted: ADR-035 classifies every model and fails closed, so the generator does not choose for you.',
        'audit_policy_invalid' => 'The audit policy ":policy" is not valid (ADR-035): use :allowed.',
        'audit_policy_without_entity' => '--audit-policy only makes sense with --entity.',
        'table_taken' => 'The table “:table” that entity “:entity” would derive already exists in a migration or belongs to the framework: choose another entity name.',
        'table_too_long' => 'The table name “:table” exceeds the :max characters PostgreSQL allows: shorten the entity name.',
        'path_exists' => 'The path :path already exists: the generator does not overwrite files.',
        'shared_file_unexpected' => 'The shared file :file cannot be edited: it is missing or does not have the expected shape.',
    ],
];
