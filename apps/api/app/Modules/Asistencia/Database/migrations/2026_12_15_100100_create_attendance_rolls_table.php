<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §5.1, §5.5 (1.13-a2, `REQ-ACAD-003`). Pase de lista: (grupo, fecha, sesión del horario
 * opcional). Migración *expand*: tabla nueva y vacía; ninguna tabla existente cambia y la versión anterior, que no la
 * conoce, sigue funcionando. Reversión: `down()` elimina la tabla.
 *
 * `academic_year_id` es el del grupo (`RN-ACAD-160`): se declara con `tenantForeignId()` (disparador
 * `academic_year_write_guard`, `ADR-057`, `AR-13`) y la FK compuesta `(tenant_id, academic_year_id, group_id)` →
 * `groups_tenant_year_id_unique` impide que el curso diverja del del grupo. Sesión, asignatura y autor son FK compuestas
 * con el centro. Ninguna FK usa acciones referenciales (solo `NO ACTION`).
 *
 * Unicidad (`RN-ACAD-163`, `-169`): un pase de sesión por (sesión, fecha) y un pase diario por (grupo, fecha), ambos
 * parciales sobre las filas vivas. La exclusión diario/sesión de un mismo grupo y fecha no la garantiza el motor: la
 * garantiza el servicio bajo `pg_advisory_xact_lock` (§5.4, opción A, `RN-ACAD-174`).
 *
 * `roster_enrollment_ids` (`bigint[]`): lista guardada al crear el pase (`RN-ACAD-167`); sin FK (PostgreSQL no la admite
 * sobre elementos de un *array*). Sin índice GIN de partida (§5.5; lo decide `db-reviewer` con `CA-ACAD-176`).
 *
 * Índices de FK (`AR-16`): el de `(tenant_id, academic_year_id, group_id, roll_date)` cubre las FK de curso y grupo por
 * prefijo; los demás son no parciales (un índice parcial no vale para una FK). Sin particionado (§5.5).
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('attendance_rolls', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // Sin índice propio: el de grupo y fecha de abajo cubre la FK de curso por su prefijo (`AR-16`).
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('group_id');
            $table->date('roll_date');
            $table->unsignedBigInteger('timetable_session_id')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->integer('version')->default(1);
            TenantMigration::tenantForeignId($table, 'taken_by', 'users');
            $table->timestampTz('recorded_at')->nullable();
            $table->rawColumn('roster_enrollment_ids', 'bigint[]');
            $table->integer('roster_size');

            // El pase es del curso académico de su grupo.
            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'attendance_rolls_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');
            // Sesión y asignatura opcionales: `MATCH SIMPLE`, sin comprobación con la columna nula.
            $table->foreign(['tenant_id', 'timetable_session_id'], 'attendance_rolls_tenant_session_foreign')
                ->references(['tenant_id', 'id'])
                ->on('timetable_sessions');
            $table->foreign(['tenant_id', 'subject_id'], 'attendance_rolls_tenant_subject_foreign')
                ->references(['tenant_id', 'id'])
                ->on('subjects');

            // Destino de la FK compuesta de las marcas (patrón `enrollments_tenant_year_id_unique`).
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'attendance_rolls_tenant_year_id_unique');

            // Listado e informes por grupo e intervalo; ámbito `grupo`; cubre las FK de curso y grupo.
            $table->index(['tenant_id', 'academic_year_id', 'group_id', 'roll_date'], 'attendance_rolls_tenant_year_group_date_idx');
            // `AR-16`: FK no parciales de sesión y asignatura.
            $table->index(['tenant_id', 'timetable_session_id'], 'attendance_rolls_tenant_session_idx');
            $table->index(['tenant_id', 'subject_id'], 'attendance_rolls_tenant_subject_idx');
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            ALTER TABLE attendance_rolls
                ADD CONSTRAINT attendance_rolls_session_subject_check
                    CHECK ((timetable_session_id IS NULL) = (subject_id IS NULL)),
                ADD CONSTRAINT attendance_rolls_version_check
                    CHECK (version >= 1),
                ADD CONSTRAINT attendance_rolls_roster_size_check
                    CHECK (roster_size >= 0 AND roster_size = cardinality(roster_enrollment_ids))
            SQL);

        // `RN-ACAD-163`, `-169`: clave natural del pase de sesión y del pase diario (solo filas vivas).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX attendance_rolls_tenant_session_date_unique
                ON attendance_rolls (tenant_id, timetable_session_id, roll_date)
                WHERE timetable_session_id IS NOT NULL AND deleted_at IS NULL
            SQL);
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX attendance_rolls_tenant_group_date_daily_unique
                ON attendance_rolls (tenant_id, group_id, roll_date)
                WHERE timetable_session_id IS NULL AND deleted_at IS NULL
            SQL);

        // Ámbito `clase` (pares grupo y asignatura).
        $owner->statement(<<<'SQL'
            CREATE INDEX attendance_rolls_tenant_group_subject_idx
                ON attendance_rolls (tenant_id, group_id, subject_id)
                WHERE subject_id IS NOT NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. En producción, con pases ya guardados, se revierte el código (expand/contract, `CLAUDE.md §9`), no el esquema. */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS attendance_rolls');
    }
};
