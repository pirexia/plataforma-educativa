<?php

namespace App\Support\Audit;

use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * ADR-102 (#455), ADR-029: las claves internas (`bigint`) no llegan a `audit_logs.changes`. Sabe, por el catálogo de
 * PostgreSQL, qué columnas de una tabla son referencias internas (`bigint` con clave foránea, o llamada `*_id`/`*_by`) y
 * traduce su valor al `public_id` de la fila enlazada.
 *
 * El catálogo se lee una vez por conexión y tabla (el esquema no cambia con el proceso en marcha). Los valores se leen
 * en la misma conexión y transacción del modelo, así que rigen su RLS y sus permisos, y los encontrados se recuerdan
 * (las escrituras masivas repiten curso, año y autor): `id` y `public_id` no cambian ni se reutilizan. Solo se consulta
 * una tabla si el rol de la conexión puede leer `id` y `public_id`: una consulta denegada abortaría la transacción de
 * negocio. Un `REVOKE` posterior exige reiniciar los procesos (el despliegue ya lo hace).
 */
final class AuditReferenceResolver
{
    private const COLUMNS_SQL = <<<'SQL'
        select a.attname as column_name,
               (select t.oid::regclass::text
                  from pg_constraint c
                  cross join lateral unnest(c.conkey, c.confkey) as k(col, ref)
                  join pg_attribute r on r.attrelid = c.confrelid and r.attnum = k.ref and r.attname = 'id'
                  join pg_class t on t.oid = c.confrelid
                  join pg_attribute p on p.attrelid = c.confrelid and p.attname = 'public_id' and not p.attisdropped
                 where c.contype = 'f' and c.conrelid = a.attrelid and k.col = a.attnum
                   and has_column_privilege(c.confrelid, r.attnum, 'SELECT')
                   and has_column_privilege(c.confrelid, p.attnum, 'SELECT')
                 limit 1) as target
          from pg_attribute a
         where a.attrelid = to_regclass(?) and a.attnum > 0 and not a.attisdropped
           and a.atttypid = 'int8'::regtype and a.attname not in ('id', 'tenant_id')
           and (a.attname like '%\_id' or a.attname like '%\_by'
                or exists (select 1 from pg_constraint c
                            where c.contype = 'f' and c.conrelid = a.attrelid and a.attnum = any (c.conkey)))
        SQL;

    /** @var array<string, array<string, string|null>> "conexión|tabla" => [columna => tabla enlazada o null] */
    private array $columns = [];

    private const MAX_REMEMBERED = 10000;

    /** @var array<string, string> "conexión|centro|tabla|id" => public_id */
    private array $publicIds = [];

    public function isReference(Model $model, string $attribute): bool
    {
        return array_key_exists($attribute, $this->columnsOf($model));
    }

    /**
     * `null` si el destino no tiene `public_id`, no se puede leer o la fila no se ve.
     */
    public function publicId(Model $model, string $attribute, mixed $value): ?string
    {
        $target = $this->columnsOf($model)[$attribute] ?? null;

        if ($target === null || ! is_numeric($value)) {
            return null;
        }

        // El centro forma parte de la clave: un valor recordado no pasa por la RLS.
        $tenant = app(TenantContext::class);
        $key = ($model->getConnectionName() ?? DB::getDefaultConnection()).'|'
            .($tenant->hasTenant() ? $tenant->tenantId() : '-').'|'.$target.'|'.(int) $value;

        if (isset($this->publicIds[$key])) {
            return $this->publicIds[$key];
        }

        $publicId = $this->connection($model)->table($target)->where('id', (int) $value)->value('public_id');

        if (! is_string($publicId)) {
            return null;
        }

        if (count($this->publicIds) >= self::MAX_REMEMBERED) {
            $this->publicIds = [];
        }

        return $this->publicIds[$key] = $publicId;
    }

    /**
     * @return array<string, string|null>
     */
    private function columnsOf(Model $model): array
    {
        $connection = $this->connection($model);
        $key = ($model->getConnectionName() ?? DB::getDefaultConnection()).'|'.$model->getTable();

        if (! isset($this->columns[$key])) {
            $map = [];

            foreach ($connection->select(self::COLUMNS_SQL, [$model->getTable()]) as $row) {
                $map[(string) $row->column_name] = $row->target === null ? null : (string) $row->target;
            }

            $this->columns[$key] = $map;
        }

        return $this->columns[$key];
    }

    private function connection(Model $model): ConnectionInterface
    {
        return DB::connection($model->getConnectionName());
    }
}
