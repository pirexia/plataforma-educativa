<?php

use Illuminate\Support\Facades\DB;

// REQ-BO-004, REQ-BO-006 (issues #230, #231): las consultas agregadas y por centro del backoffice tienen índice válido.

test('REQ-BO-006: las métricas y los trabajos fallidos por centro tienen índice válido (issues #230, #231)', function (): void {
    $definitions = DB::connection('pgsql_owner')->table('pg_index as i')
        ->join('pg_class as c', 'c.oid', '=', 'i.indexrelid')
        ->whereIn('c.relname', ['tenant_lifecycle_events_occurred_at_idx', 'failed_jobs_tenant_failed_at_idx'])
        ->where('i.indisvalid', true)
        ->selectRaw('c.relname, pg_get_indexdef(c.oid) AS def')
        ->pluck('def', 'relname');

    expect($definitions)->toHaveCount(2)
        ->and($definitions['tenant_lifecycle_events_occurred_at_idx'])->toContain('(occurred_at)')
        ->and($definitions['failed_jobs_tenant_failed_at_idx'])->toContain("->> 'tenant_id'");
});
