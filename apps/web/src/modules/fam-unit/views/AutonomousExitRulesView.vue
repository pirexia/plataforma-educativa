<script setup lang="ts">
/**
 * REQ-PRL-004 (`1.14c-b`, `REQ-PRL/funcional.md §8`, `CA-PRL-057`, `OPEN-PRL-06` A). «Salida autónoma: edades mínimas»:
 * una fila por etapa (`GET /autonomous-exit-age-rules`, `regla_salida_autonoma.leer`). El servidor solo devuelve las
 * etapas que tienen regla: las demás etapas admitidas se muestran «sin edad fijada» para poder fijarla, y la fila de
 * **Infantil** la pinta la interfaz como «no admitida», sin edición (nunca admite salida autónoma). Fijar, cambiar y
 * borrar requieren `regla_salida_autonoma.actualizar`; el borrado pide confirmación. Estado con texto e icono (WCAG 1.4.1).
 */
import { computed, ref } from 'vue'
import { Ban, CircleCheck, CircleMinus } from '@lucide/vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import {
  DataTable,
  useDataTableFormatters,
  type DataTableColumn,
  type DataTableFetcher,
} from '@/data-table'
import {
  deleteAutonomousExitAgeRule,
  listAutonomousExitAgeRules,
  putAutonomousExitAgeRule,
} from '../api'
import { problemDetail } from '../composables/problem'
import { useActions } from '../composables/useActions'
import { useLabels } from '../composables/useLabels'
import { usePermissions } from '../composables/usePermissions'
import type { AutonomousExitAgeRule } from '../types'
import ActionNotices from '../components/ActionNotices.vue'
import AutonomousExitRuleDialog from '../components/AutonomousExitRuleDialog.vue'

interface StageRow {
  stage: string
  /** `false` solo en Infantil. */
  allowed: boolean
  rule: AutonomousExitAgeRule | null
}

const ADMITTED_STAGES = ['primaria', 'eso', 'bachillerato', 'fp', 'universidad']

const t = useT()
const { can } = usePermissions()
const { formatDateTime } = useDataTableFormatters()
const labels = useLabels()
const actions = useActions()

const canUpdate = computed(() => can('regla_salida_autonoma.actualizar'))

const table = ref<{ refresh: () => Promise<void> } | null>(null)
const editing = ref<StageRow | null>(null)
const formOpen = ref(false)

const columns = computed<DataTableColumn<StageRow>[]>(() => [
  {
    id: 'stage',
    headerKey: 'famUnit.autonomousExitRules.columns.stage',
    value: (row) => labels.stageLabel(row.stage),
    rowHeader: true,
    hideable: false,
    card: 'title',
  },
  { id: 'min_age', headerKey: 'famUnit.autonomousExitRules.columns.minAge', card: 'field' },
  {
    id: 'updated_at',
    headerKey: 'famUnit.autonomousExitRules.columns.updatedAt',
    value: (row) => (row.rule === null ? '' : formatDateTime(row.rule.updated_at)),
    card: 'field',
  },
  ...(canUpdate.value
    ? [
        {
          id: 'actions',
          headerKey: 'famUnit.autonomousExitRules.columns.actions',
          hideable: false,
          card: 'actions',
        } satisfies DataTableColumn<StageRow>,
      ]
    : []),
])

/** El servidor da solo las etapas con regla; se completan las admitidas sin regla y se añade Infantil (no admitida). */
const fetchRows: DataTableFetcher<StageRow> = async () => {
  const { data } = await listAutonomousExitAgeRules()
  const byStage = new Map(data.map((rule) => [rule.stage, rule]))
  const rows: StageRow[] = [
    { stage: 'infantil', allowed: false, rule: null },
    ...ADMITTED_STAGES.map((stage) => ({ stage, allowed: true, rule: byStage.get(stage) ?? null })),
  ]

  return {
    data: rows,
    meta: { current_page: 1, per_page: rows.length, total: rows.length, last_page: 1 },
  }
}

function startEdit(row: StageRow): void {
  actions.clear()
  editing.value = row
  formOpen.value = true
}

function save(minAgeYears: number): Promise<unknown> {
  return putAutonomousExitAgeRule(editing.value!.stage, minAgeYears)
}

async function afterSave(): Promise<void> {
  actions.clear()
  actions.message.value = t('famUnit.autonomousExitRules.flash.saved')
  await table.value?.refresh()
}

async function remove(row: StageRow): Promise<void> {
  const stage = labels.stageLabel(row.stage)

  actions.clear()

  const confirmed = await actions.confirmation.ask({
    title: t('famUnit.autonomousExitRules.confirmDelete.title', { stage }),
    description: t('famUnit.autonomousExitRules.confirmDelete.description'),
    confirmLabel: t('famUnit.autonomousExitRules.confirmDelete.confirm'),
    destructive: true,
  })

  if (!confirmed || row.rule === null) return

  actions.busy.value = true

  try {
    await deleteAutonomousExitAgeRule(row.rule.public_id)
    actions.message.value = t('famUnit.autonomousExitRules.flash.deleted')
  } catch (err) {
    actions.actionError.value = problemDetail(err) ?? t('famUnit.errors.unexpected')
  } finally {
    actions.busy.value = false
  }

  await table.value?.refresh()
}
</script>

<template>
  <div class="mx-auto flex max-w-6xl flex-col gap-6 px-4 py-6">
    <div>
      <h1 class="text-lg font-semibold">{{ t('famUnit.autonomousExitRules.title') }}</h1>
      <p class="text-muted-foreground text-sm">{{ t('famUnit.autonomousExitRules.intro') }}</p>
    </div>

    <ActionNotices :message="actions.message.value" :action-error="actions.actionError.value" />

    <DataTable
      ref="table"
      table-id="fam_unit.autonomous_exit_age_rules"
      :caption="t('famUnit.autonomousExitRules.caption')"
      :columns="columns"
      mode="page"
      :fetcher="fetchRows"
      :empty-title="t('famUnit.autonomousExitRules.unset')"
      :card-heading-level="2"
    >
      <template #cell-min_age="{ row }">
        <span v-if="!row.allowed" class="inline-flex items-center gap-1">
          <Ban class="size-4" aria-hidden="true" />
          <span>{{ t('famUnit.autonomousExitRules.notAllowed') }}</span>
        </span>
        <span v-else-if="row.rule !== null" class="inline-flex items-center gap-1">
          <CircleCheck class="size-4" aria-hidden="true" />
          <span>{{ row.rule.min_age_years }}</span>
        </span>
        <span v-else class="inline-flex items-center gap-1">
          <CircleMinus class="size-4" aria-hidden="true" />
          <span>{{ t('famUnit.autonomousExitRules.unset') }}</span>
        </span>
      </template>
      <template #cell-actions="{ row }">
        <div v-if="row.allowed" class="flex flex-wrap justify-end gap-2">
          <Button
            type="button"
            variant="outline"
            size="sm"
            :aria-label="
              t(
                row.rule === null
                  ? 'famUnit.autonomousExitRules.actions.setFor'
                  : 'famUnit.autonomousExitRules.actions.editFor',
                { stage: labels.stageLabel(row.stage) },
              )
            "
            @click="startEdit(row)"
          >
            {{
              t(
                row.rule === null
                  ? 'famUnit.autonomousExitRules.actions.set'
                  : 'famUnit.autonomousExitRules.actions.edit',
              )
            }}
          </Button>
          <Button
            v-if="row.rule !== null"
            type="button"
            variant="outline"
            size="sm"
            :disabled="actions.busy.value"
            :aria-label="
              t('famUnit.autonomousExitRules.actions.deleteFor', {
                stage: labels.stageLabel(row.stage),
              })
            "
            @click="remove(row)"
          >
            {{ t('famUnit.autonomousExitRules.actions.delete') }}
          </Button>
        </div>
      </template>
    </DataTable>

    <AutonomousExitRuleDialog
      v-if="canUpdate"
      v-model:open="formOpen"
      :stage-label="editing ? labels.stageLabel(editing.stage) : ''"
      :current-age="editing?.rule?.min_age_years ?? null"
      :save="save"
      @saved="afterSave"
    />
    <ConfirmDialog
      :open="actions.confirmation.open.value"
      :request="actions.confirmation.request.value"
      @confirm="actions.confirmation.confirm"
      @cancel="actions.confirmation.cancel"
    />
  </div>
</template>
