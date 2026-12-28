<script setup lang="ts">
/**
 * `funcional.md §13.6.2` punto 9 (`RN-INF-03`, `-12`): tramo de edad de cada grupo de las etapas marcadas. Sin
 * `estructura_academica.leer` solo se ven los grupos que ya tienen tramo.
 */
import { computed, ref, watch } from 'vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { createInfantGroup, deleteInfantGroup, updateInfantGroup } from '../api'
import type { CycleState } from '../composables/useCycle'
import { useAction } from '../composables/useAction'
import { AGE_BANDS, type AgeBand } from '../types'
import ActionMessage from './ActionMessage.vue'

const NONE = '__none__'

const props = defineProps<{ canEdit: boolean; cycle: CycleState }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const action = useAction()
const confirm = useConfirm()
const chosen = ref<Record<string, string>>({})

interface Row {
  group: string
  name: string
  band: AgeBand | null
  id: string | null
}

const rows = computed<Row[]>(() => {
  const banded = new Map(
    props.cycle.infantGroups.value.flatMap((r) =>
      r.group ? [[r.group.public_id, r] as const] : [],
    ),
  )

  if (!props.cycle.canStructure.value) {
    return props.cycle.infantGroups.value.flatMap((r) =>
      r.group
        ? [{ group: r.group.public_id, name: r.group.name, band: r.age_band, id: r.public_id }]
        : [],
    )
  }

  const marked = new Set(props.cycle.levels.value.map((r) => r.education_level?.public_id))
  const courses = new Set(
    props.cycle.courses.value.filter((c) => marked.has(c.education_level)).map((c) => c.public_id),
  )

  return props.cycle.groups.value
    .filter((g) => courses.has(g.course))
    .map((g) => ({
      group: g.public_id,
      name: g.name,
      band: banded.get(g.public_id)?.age_band ?? null,
      id: banded.get(g.public_id)?.public_id ?? null,
    }))
})

watch(
  rows,
  (next) => {
    chosen.value = Object.fromEntries(next.map((r) => [r.group, r.band ?? NONE]))
  },
  { immediate: true },
)

async function save(row: Row): Promise<void> {
  const value = chosen.value[row.group] ?? NONE
  const call = () => {
    if (value === NONE) return row.id ? deleteInfantGroup(row.id) : Promise.resolve()
    if (row.id) return updateInfantGroup(row.id, value as AgeBand)

    return createInfantGroup({ group: row.group, age_band: value as AgeBand })
  }

  // #1156: quitar el tramo deja el grupo sin control de ratio.
  if (value === NONE && row.id) {
    const confirmed = await confirm.ask({
      title: t('inf.groups.removeTitle', { name: row.name }),
      description: t('inf.groups.removeText'),
      confirmLabel: t('inf.groups.removeTitle', { name: row.name }),
      destructive: true,
    })

    if (!confirmed) return
  }

  if (await action.run(call, t('inf.groups.saved', { name: row.name }))) emit('changed')
}
</script>

<template>
  <section aria-labelledby="inf-groups-title" class="flex flex-col gap-3">
    <h2 id="inf-groups-title" class="text-base font-semibold">{{ t('inf.groups.title') }}</h2>
    <p v-if="rows.length === 0" class="text-muted-foreground text-sm">
      {{ t('inf.groups.empty') }}
    </p>
    <ul v-else class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <li
        v-for="row in rows"
        :key="row.group"
        data-slot="inf-group"
        class="border-border flex flex-col gap-2 rounded-lg border p-3"
      >
        <template v-if="canEdit">
          <Label :for="`inf-band-${row.group}`" class="break-words">
            {{ t('inf.groups.bandOf', { name: row.name }) }}
          </Label>
          <div class="flex flex-wrap items-center gap-2">
            <Select v-model="chosen[row.group]">
              <SelectTrigger :id="`inf-band-${row.group}`">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem :value="NONE">{{ t('inf.groups.noBand') }}</SelectItem>
                <SelectItem v-for="band in AGE_BANDS" :key="band" :value="band">
                  {{ t(`inf.band.${band}`) }}
                </SelectItem>
              </SelectContent>
            </Select>
            <Button
              type="button"
              :disabled="action.busy.value || chosen[row.group] === (row.band ?? NONE)"
              @click="save(row)"
            >
              {{ t('inf.common.save') }}<span class="sr-only">: {{ row.name }}</span>
            </Button>
          </div>
        </template>
        <p v-else class="text-sm break-words">
          <span class="font-medium">{{ row.name }}</span>
          · {{ row.band ? t(`inf.band.${row.band}`) : t('inf.groups.noBand') }}
        </p>
      </li>
    </ul>
    <ActionMessage
      testid="inf-groups-message"
      :message="action.message.value"
      :failed="action.failed.value"
      :errors="action.errors.value"
    />
    <ConfirmDialog
      :open="confirm.open.value"
      :request="confirm.request.value"
      @confirm="confirm.confirm"
      @cancel="confirm.cancel"
    />
  </section>
</template>
