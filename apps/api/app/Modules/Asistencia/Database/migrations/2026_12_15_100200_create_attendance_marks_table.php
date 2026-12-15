<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §5.2, §5.5 (1.13-a2, `REQ-ACAD-003`). Marca de un pase: solo excepciones (`falta` o
 * `retraso`, `RN-ACAD-166`, `-168`). Migración *expand*: tabla nueva y vacía. Reversión: `down()` elimina la tabla.
 *
 * `justified_at` y `justified_by` se crean ya en `1.13-a` (la justificación es de `1.13-b`) para no migrar dos veces una
 * tabla que crecerá. `academic_year_id` es el del pase, desnormalizado para el disparador `academic_year_write_guard`
 * (`ADR-057`, `AR-13`); las FK compuestas con el curso hacia `attendance_rolls` y `enrollments` impiden que diverja
 * (el único `(tenant_id, academic_year_id, id)` de `attendance_rolls` lo crea la migración anterior). Ninguna FK usa
 * acciones referenciales.
 *
 * Índices (§5.5): el único parcial de la clave `(pase, matrícula)` y el parcial por matrícula (informe por alumno,
 * recuento del umbral, ámbito `unidad_familiar`, veto de anulación). Las FK de pase y de matrícula llevan además su índice
 * no parcial (`AR-16`: un índice parcial no vale para una FK); `db-reviewer` quita las redundancias. Con marcas solo de
 * excepciones el volumen es de decenas de miles por curso y centro: sin particionado (§5.5).
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('attendance_marks', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // Sin índice propio: los de pase y matrícula de abajo cubren la FK de curso por su prefijo (`AR-16`).
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('roll_id');
            $table->foreignId('enrollment_id');
            $table->text('mark_type');
            $table->timestampTz('justified_at')->nullable();
            $table->unsignedBigInteger('justified_by')->nullable();

            // La marca es del curso de su pase y de su matrícula.
            $table->foreign(['tenant_id', 'academic_year_id', 'roll_id'], 'attendance_marks_tenant_year_roll_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('attendance_rolls');
            $table->foreign(['tenant_id', 'academic_year_id', 'enrollment_id'], 'attendance_marks_tenant_year_enrollment_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('enrollments');

            // `AR-16`: prefijo = columnas de cada FK, en su orden; no parciales.
            $table->index(['tenant_id', 'academic_year_id', 'roll_id'], 'attendance_marks_tenant_year_roll_idx');
            $table->index(['tenant_id', 'academic_year_id', 'enrollment_id'], 'attendance_marks_tenant_year_enrollment_idx');
            $table->index(['tenant_id', 'justified_by'], 'attendance_marks_tenant_justified_by_idx');
        });

        $owner = DB::connection('pgsql_owner');

        // Quien justifica; nulo mientras no está justificada. FK compuesta a mano (precedente
        // `group_change_requests_decided_by_fkey`): `MATCH SIMPLE`, sin comprobación con `justified_by` nulo.
        $owner->statement(
            'ALTER TABLE attendance_marks ADD CONSTRAINT attendance_marks_justified_by_fkey '.
            'FOREIGN KEY (tenant_id, justified_by) REFERENCES users (tenant_id, id)'
        );

        $owner->statement(<<<'SQL'
            ALTER TABLE attendance_marks
                ADD CONSTRAINT attendance_marks_mark_type_check
                    CHECK (mark_type IN ('falta', 'retraso')),
                ADD CONSTRAINT attendance_marks_justified_check
                    CHECK ((justified_at IS NULL) = (justified_by IS NULL))
            SQL);

        // `RN-ACAD-168`: una marca viva por (pase, matrícula).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX attendance_marks_tenant_roll_enrollment_unique
                ON attendance_marks (tenant_id, roll_id, enrollment_id)
                WHERE deleted_at IS NULL
            SQL);

        // Informe por alumno, recuento del umbral, ámbito `unidad_familiar` y veto de anulación de matrícula.
        $owner->statement(<<<'SQL'
            CREATE INDEX attendance_marks_tenant_year_enrollment_alive_idx
                ON attendance_marks (tenant_id, academic_year_id, enrollment_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. En producción, con pases ya guardados, se revierte el código (expand/contract, `CLAUDE.md §9`), no el esquema. */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS attendance_marks');
    }
};
