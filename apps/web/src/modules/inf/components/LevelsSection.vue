<script setup lang="ts">
/**
 * `funcional.md §13.6.2` punto 9 (`REQ-INF-001`, `RN-INF-01`, `-02`): etapas marcadas como primer ciclo, fecha de corte y escala de los
 * informes. La escala solo se elige con `configuracion_academica.leer`; sin permiso de escritura, todo en lectura.
 */
import { computed, ref, watch } from 'vue'
import { useT } from '@/i18n'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { createCycleLevel, deleteCycleLevel, updateCycleLevel } from '../api'
import { formatCivilDate } from '../composables/civilDate'
import type { CycleState } from '../composables/useCycle'
import { useAction } from '../composables/useAction'
import type { CycleLevel } from '../types'
import ActionMessage from './ActionMessage.vue'

const NONE = '__none__'

const props = defineProps<{ year: string; canEdit: boolean; cycle: CycleState }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const action = useAction()
const confirm = useConfirm()

const stage = ref('')
const cutoff = ref('')
const cutoffs = ref<Record<string, string>>({})
const scales = ref<Record<string, string>>({})

const unmarked = computed(() =>
  props.cycle.stages.value.filter(
    (item) =>
      !props.cycle.levels.value.some((row) => row.education_level?.public_id === item.public_id),
  ),
)

watch(
  () => props.cycle.levels.value,
  (rows) => {
    cutoffs.value = Object.fromEntries(rows.map((r) => [r.public_id, r.age_cutoff_date]))
    scales.value = Object.fromEntries(
      rows.map((r) => [r.public_id, r.development_scale?.public_id ?? NONE]),
    )
  },
  { immediate: true },
)

const nameOf = (row: CycleLevel): string => row.education_level?.name ?? ''

async function mark(): Promise<void> {
  const ok = await action.run(
    () =>
      createCycleLevel({
        academic_year: props.year,
        education_level: stage.value,
        age_cutoff_date: cutoff.value,
      }),
    t('inf.levels.marked'),
  )

  if (ok) {
    stage.value = ''
    cutoff.value = ''
    emit('changed')
  }
}

async function save(row: CycleLevel): Promise<void> {
  const body: { age_cutoff_date: string; development_scale?: string | null } = {
    age_cutoff_date: cutoffs.value[row.public_id] ?? '',
  }

  if (props.cycle.canScales.value) {
    const chosen = scales.value[row.public_id]
    body.development_scale = chosen === NONE ? null : chosen
  }

  if (await action.run(() => updateCycleLevel(row.public_id, body), t('inf.levels.saved'))) {
    emit('changed')
  }
}

async function unmark(row: CycleLevel): Promise<void> {
  const confirmed = await confirm.ask({
    title: t('inf.levels.unmarkTitle', { name: nameOf(row) }),
    description: t('inf.levels.unmarkText'),
    confirmLabel: t('inf.levels.unmark', { name: nameOf(row) }),
    destructive: true,
  })

  if (!confirmed) return

  if (await action.run(() => deleteCycleLevel(row.public_id), t('inf.levels.unmarked'))) {
    emit('changed')
  }
}
</script>

<template>
  <section aria-labelledby="inf-levels-title" class="flex flex-col gap-3">
    <h2 id="inf-levels-title" class="text-base font-semibold">{{ t('inf.levels.title') }}</h2>
    <p v-if="cycle.levels.value.length === 0" class="text-muted-foreground text-sm">
      {{ t('inf.levels.empty') }}
    </p>
    <ul v-else class="flex flex-col gap-3">
      <li
        v-for="row in cycle.levels.value"
        :key="row.public_id"
        data-slot="inf-level"
        class="border-border flex flex-col gap-3 rounded-lg border p-3"
      >
        <h3 class="font-medium break-words">{{ nameOf(row) }}</h3>
        <form v-if="canEdit" class="flex flex-wrap items-end gap-3" @submit.prevent="save(row)">
          <div class="flex min-w-0 flex-col gap-1">
            <Label :for="`inf-cutoff-${row.public_id}`">{{ t('inf.levels.cutoff') }}</Label>
            <Input
              :id="`inf-cutoff-${row.public_id}`"
              v-model="cutoffs[row.public_id]"
              type="date"
            />
          </div>
          <div v-if="cycle.canScales.value" class="flex min-w-0 flex-col gap-1">
            <Label :for="`inf-scale-${row.public_id}`">{{ t('inf.levels.scale') }}</Label>
            <Select v-model="scales[row.public_id]">
              <SelectTrigger :id="`inf-scale-${row.public_id}`" class="max-w-full">
                <SelectValue />
              </SelectTrigger>
              <SelectContent>
                <SelectItem :value="NONE">{{ t('inf.levels.noScale') }}</SelectItem>
                <SelectItem
                  v-for="scale in cycle.scales.value"
                  :key="scale.public_id"
                  :value="scale.public_id"
                >
                  {{ scale.name }}
                </SelectItem>
              </SelectContent>
            </Select>
          </div>
          <Button type="submit" :disabled="action.busy.value">
            {{ t('inf.common.save') }}<span class="sr-only">: {{ nameOf(row) }}</span>
          </Button>
          <Button
            type="button"
            variant="outline"
            :disabled="action.busy.value"
            @click="unmark(row)"
          >
            {{ t('inf.levels.unmarkShort') }}<span class="sr-only">: {{ nameOf(row) }}</span>
          </Button>
        </form>
        <dl v-else class="text-sm">
          <dt class="text-muted-foreground">{{ t('inf.levels.cutoff') }}</dt>
          <dd>{{ formatCivilDate(row.age_cutoff_date) }}</dd>
          <dt class="text-muted-foreground">{{ t('inf.levels.scale') }}</dt>
          <dd>{{ row.development_scale?.name ?? t('inf.levels.noScale') }}</dd>
        </dl>
      </li>
    </ul>

    <p v-if="canEdit && !cycle.canStructure.value" class="text-sm">
      {{ t('inf.levels.needStructure') }}
    </p>
    <form v-else-if="canEdit" class="flex flex-wrap items-end gap-3" @submit.prevent="mark">
      <div class="flex min-w-0 flex-col gap-1">
        <Label for="inf-new-stage">{{ t('inf.levels.stage') }}</Label>
        <Select v-model="stage" :disabled="unmarked.length === 0">
          <SelectTrigger id="inf-new-stage" class="max-w-full">
            <SelectValue :placeholder="t('inf.levels.stagePlaceholder')" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem v-for="item in unmarked" :key="item.public_id" :value="item.public_id">
              {{ item.name }}
            </SelectItem>
          </SelectContent>
        </Select>
      </div>
      <div class="flex min-w-0 flex-col gap-1">
        <Label for="inf-new-cutoff">{{ t('inf.levels.newCutoff') }}</Label>
        <Input id="inf-new-cutoff" v-model="cutoff" type="date" />
      </div>
      <Button type="submit" :disabled="action.busy.value || stage === '' || cutoff === ''">
        {{ t('inf.levels.mark') }}
      </Button>
    </form>
    <ActionMessage
      testid="inf-levels-message"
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
