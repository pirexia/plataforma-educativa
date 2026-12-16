<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §5.3, §5.5 (1.13-b T1, `REQ-ACAD-003`, `RN-ACAD-190`, `-192`). Alerta de faltas sin justificar:
 * una por (matrícula, recuento). Migración *expand*: tabla nueva y vacía; reversión: `down()` elimina la tabla.
 *
 * `academic_year_id` es el de la matrícula (`RN-ACAD-160`): se declara con `tenantForeignId()` (disparador
 * `academic_year_write_guard`, `ADR-057`, `AR-13`) y las FK compuestas con el curso hacia `enrollments` y `groups` impiden
 * que diverja. `group_id` es el grupo de la matrícula al crearse la alerta (ámbito `grupo`, `RN-ACAD-192`); no se actualiza
 * si la matrícula cambia de grupo. `attended_by` es nulo mientras la alerta está `abierta`: FK compuesta a mano
 * (`MATCH SIMPLE`, sin comprobación con la columna nula, precedente `attendance_marks_justified_by_fkey`). Ninguna FK usa
 * acciones referenciales. Sin texto libre, nombre ni documento (`ADR-035`).
 *
 * Índices (§5.5): el único parcial de `RN-ACAD-190` y el de la bandeja. Las FK llevan su índice no parcial (`AR-16`: un
 * índice parcial no vale para una FK); los de matrícula y grupo cubren la FK de curso por su prefijo. Sin particionado:
 * una alerta por cada N faltas de un alumno, muy por debajo de las marcas (§5.5).
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('attendance_alerts', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // Sin índice propio: los de matrícula y grupo de abajo cubren la FK de curso por su prefijo (`AR-16`).
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('enrollment_id');
            $table->foreignId('group_id');
            $table->integer('absence_count');
            $table->integer('threshold');
            $table->text('status')->default('abierta');
            $table->unsignedBigInteger('attended_by')->nullable();
            $table->timestampTz('attended_at')->nullable();

            // La alerta es del curso de su matrícula y de su grupo.
            $table->foreign(['tenant_id', 'academic_year_id', 'enrollment_id'], 'attendance_alerts_tenant_year_enrollment_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('enrollments');
            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'attendance_alerts_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');

            // `AR-16`: prefijo = columnas de cada FK, en su orden; no parciales.
            $table->index(['tenant_id', 'academic_year_id', 'enrollment_id'], 'attendance_alerts_tenant_year_enrollment_idx');
            $table->index(['tenant_id', 'academic_year_id', 'group_id'], 'attendance_alerts_tenant_year_group_idx');
            $table->index(['tenant_id', 'attended_by'], 'attendance_alerts_tenant_attended_by_idx');
        });

        $owner = DB::connection('pgsql_owner');

        // Quien atiende; nulo mientras no está atendida. FK compuesta a mano (precedente `attendance_marks_justified_by_fkey`).
        $owner->statement(
            'ALTER TABLE attendance_alerts ADD CONSTRAINT attendance_alerts_attended_by_fkey '.
            'FOREIGN KEY (tenant_id, attended_by) REFERENCES users (tenant_id, id)'
        );

        $owner->statement(<<<'SQL'
            ALTER TABLE attendance_alerts
                ADD CONSTRAINT attendance_alerts_absence_count_check
                    CHECK (absence_count >= 1),
                ADD CONSTRAINT attendance_alerts_threshold_check
                    CHECK (threshold BETWEEN 1 AND 999),
                ADD CONSTRAINT attendance_alerts_status_check
                    CHECK (status IN ('abierta', 'atendida')),
                ADD CONSTRAINT attendance_alerts_attended_check
                    CHECK ((status = 'atendida') = (attended_by IS NOT NULL AND attended_at IS NOT NULL))
            SQL);

        // `RN-ACAD-190`: como mucho una alerta viva por (matrícula, recuento).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX attendance_alerts_tenant_enrollment_count_unique
                ON attendance_alerts (tenant_id, enrollment_id, absence_count)
                WHERE deleted_at IS NULL
            SQL);

        // Bandeja de alertas: por curso y estado, las más recientes primero.
        $owner->statement(<<<'SQL'
            CREATE INDEX attendance_alerts_tenant_year_status_created_idx
                ON attendance_alerts (tenant_id, academic_year_id, status, created_at DESC, id DESC)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. En producción, con alertas ya creadas, se revierte el código (expand/contract, `CLAUDE.md §9`), no el esquema. */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS attendance_alerts');
    }
};
