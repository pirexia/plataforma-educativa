<script setup lang="ts">
/**
 * `api.md §4`, `funcional.md §13.6.2` puntos 7, 10 y 11 (`REQ-INF-004`, `1.18-e1b`): calendario, evolución, publicación y
 * borrado de un plan ya consultado. Quitar un día con evolución muestra el `409` del servidor. Curso cerrado: solo lectura.
 */
import { computed, ref, watch } from 'vue'
import { CircleCheck, FilePen } from '@lucide/vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import {
  deleteAdaptationPlan,
  publishAdaptationPlan,
  recordEvolution,
  updateAdaptationPlan,
} from '../api'
import { formatCivilDate } from '../composables/civilDate'
import { today } from '../composables/today'
import { useAction } from '../composables/useAction'
import type { AdaptationPlan, PlanDay, PlanDayInput } from '../types'
import ActionMessage from './ActionMessage.vue'
import DaysEditor from './DaysEditor.vue'

const props = defineProps<{
  plan: AdaptationPlan
  canUpdate: boolean
  canPublish: boolean
  canDelete: boolean
}>()

const emit = defineEmits<{
  change: [plan: AdaptationPlan]
  deleted: []
  dirty: [value: boolean]
}>()

const t = useT()
const save = useAction()
const publish = useAction()
const removal = useAction()
const evolution = useAction()
const confirm = useConfirm()

const notes = ref('')
const days = ref<PlanDayInput[]>([])
const drafts = ref<Record<string, string>>({})
let initial = ''

const inputsOf = (plan: AdaptationPlan): PlanDayInput[] =>
  plan.days.map((d) => ({
    date: d.plan_date,
    planned_entry: d.planned_entry,
    planned_exit: d.planned_exit,
  }))

/** Los campos editables se rehacen solo cuando cambia el plan o su calendario guardado. */
watch(
  () => JSON.stringify([props.plan.public_id, props.plan.notes, inputsOf(props.plan)]),
  () => {
    notes.value = props.plan.notes ?? ''
    days.value = inputsOf(props.plan)
    initial = JSON.stringify([notes.value, days.value])
  },
  { immediate: true },
)
watch(
  () => props.plan.public_id,
  () => (drafts.value = {}),
)

const calendarDirty = computed(() => JSON.stringify([notes.value, days.value]) !== initial)
const evolutionDirty = computed(() =>
  props.plan.days.some(
    (d) => d.public_id in drafts.value && drafts.value[d.public_id] !== (d.evolution ?? ''),
  ),
)

watch(
  () => calendarDirty.value || evolutionDirty.value,
  (value) => emit('dirty', value),
)

const draftOf = (day: PlanDay): string => drafts.value[day.public_id] ?? day.evolution ?? ''

async function saveCalendar(): Promise<void> {
  let next: AdaptationPlan | undefined

  if (
    (await save.run(async () => {
      next = await updateAdaptationPlan(props.plan.public_id, {
        notes: notes.value.trim() || null,
        days: days.value,
      })
    }, t('inf.adaptation.saved'))) &&
    next
  ) {
    emit('change', next)
  }
}

async function saveEvolution(day: PlanDay): Promise<void> {
  const text = draftOf(day).trim()
  let next: PlanDay | undefined

  if (
    (await evolution.run(async () => {
      next = await recordEvolution(day.public_id, text || null)
    }, t('inf.adaptation.evolutionSaved'))) &&
    next
  ) {
    const saved = next
    drafts.value = Object.fromEntries(
      Object.entries(drafts.value).filter(([key]) => key !== day.public_id),
    )
    emit('change', {
      ...props.plan,
      days: props.plan.days.map((d) => (d.public_id === saved.public_id ? saved : d)),
    })
  }
}

async function publishPlan(): Promise<void> {
  const ok = await confirm.ask({
    title: t('inf.adaptation.publishTitle'),
    description: t('inf.adaptation.publishText'),
    confirmLabel: t('inf.adaptation.publishConfirm'),
  })

  if (!ok) return

  let next: AdaptationPlan | undefined

  if (
    (await publish.run(async () => {
      next = await publishAdaptationPlan(props.plan.public_id)
    }, t('inf.adaptation.published'))) &&
    next
  ) {
    emit('change', next)
  }
}

async function removePlan(): Promise<void> {
  const ok = await confirm.ask({
    title: t('inf.adaptation.deleteTitle', { name: props.plan.student?.display_name ?? '' }),
    description: t('inf.adaptation.deleteText'),
    confirmLabel: t('inf.adaptation.delete'),
    destructive: true,
  })

  if (!ok) return

  if (
    await removal.run(() => deleteAdaptationPlan(props.plan.public_id), t('inf.adaptation.deleted'))
  ) {
    emit('deleted')
  }
}
</script>

<template>
  <section aria-labelledby="inf-plan-title" data-slot="inf-plan" class="flex flex-col gap-4">
    <header class="flex flex-col gap-1">
      <h2 id="inf-plan-title" class="text-base font-semibold break-words">
        {{ t('inf.adaptation.planOf', { name: plan.student?.display_name ?? '' }) }}
      </h2>
      <p v-if="plan.group" class="text-sm">{{ plan.group.name }}</p>
      <div>
        <Badge :variant="plan.status === 'publicado' ? 'default' : 'secondary'">
          <component :is="plan.status === 'publicado' ? CircleCheck : FilePen" aria-hidden="true" />
          {{ t(`inf.publication.${plan.status}`) }}
        </Badge>
      </div>
    </header>
    <p
      v-if="plan.status === 'publicado'"
      role="note"
      data-slot="inf-published-note"
      class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
    >
      {{ t('inf.adaptation.publishedNote') }}
    </p>

    <form v-if="canUpdate" class="flex flex-col gap-3" @submit.prevent="saveCalendar">
      <div class="flex flex-col gap-1">
        <Label for="inf-plan-notes">{{ t('inf.adaptation.notes') }}</Label>
        <Textarea
          id="inf-plan-notes"
          v-model="notes"
          maxlength="2000"
          aria-describedby="inf-plan-notes-warning"
        />
        <p id="inf-plan-notes-warning" class="text-muted-foreground text-sm">
          {{ t('inf.freeTextWarning') }}
        </p>
      </div>
      <DaysEditor v-model="days" prefix="inf-plan" :errors="save.errors.value" />
      <div>
        <Button type="submit" :disabled="save.busy.value || !calendarDirty">
          {{ t('inf.adaptation.saveCalendar') }}
        </Button>
      </div>
    </form>
    <p v-else-if="plan.notes" class="text-sm break-words whitespace-pre-line">{{ plan.notes }}</p>
    <ActionMessage
      testid="inf-plan-message"
      :message="save.message.value"
      :failed="save.failed.value"
      :errors="save.errors.value"
    />

    <section aria-labelledby="inf-days-title" class="flex flex-col gap-3">
      <h3 id="inf-days-title" class="font-semibold">{{ t('inf.adaptation.evolutionTitle') }}</h3>
      <ul class="flex flex-col gap-3">
        <li
          v-for="day in plan.days"
          :key="day.public_id"
          data-slot="inf-plan-day"
          :data-date="day.plan_date"
          class="border-border flex flex-col gap-2 rounded-lg border p-3"
        >
          <p class="text-sm font-medium">
            {{ formatCivilDate(day.plan_date) }} · {{ day.planned_entry }}–{{ day.planned_exit }}
          </p>
          <form
            v-if="canUpdate && day.plan_date <= today()"
            class="flex flex-col gap-1"
            @submit.prevent="saveEvolution(day)"
          >
            <Label :for="`inf-evolution-${day.public_id}`">
              {{ t('inf.adaptation.evolution', { date: formatCivilDate(day.plan_date) }) }}
            </Label>
            <Textarea
              :id="`inf-evolution-${day.public_id}`"
              maxlength="2000"
              :model-value="draftOf(day)"
              :aria-describedby="`inf-evolution-warning-${day.public_id}`"
              @update:model-value="(v) => (drafts = { ...drafts, [day.public_id]: String(v) })"
            />
            <p :id="`inf-evolution-warning-${day.public_id}`" class="text-muted-foreground text-sm">
              {{ t('inf.freeTextWarning') }}
            </p>
            <div>
              <Button type="submit" size="sm" variant="outline" :disabled="evolution.busy.value">
                {{ t('inf.adaptation.saveEvolution')
                }}<span class="sr-only">: {{ formatCivilDate(day.plan_date) }}</span>
              </Button>
            </div>
          </form>
          <p v-else-if="day.evolution" class="text-sm break-words whitespace-pre-line">
            {{ day.evolution }}
          </p>
        </li>
      </ul>
      <ActionMessage
        testid="inf-evolution-message"
        :message="evolution.message.value"
        :failed="evolution.failed.value"
        :errors="evolution.errors.value"
      />
    </section>

    <div class="flex flex-wrap gap-2">
      <Button
        v-if="canPublish && plan.status === 'borrador'"
        type="button"
        :disabled="publish.busy.value"
        @click="publishPlan"
      >
        {{ t('inf.adaptation.publish') }}
      </Button>
      <Button v-if="canDelete" type="button" variant="destructive" @click="removePlan">
        {{ t('inf.adaptation.delete') }}
      </Button>
    </div>
    <ActionMessage
      testid="inf-plan-publish-message"
      :message="publish.message.value || removal.message.value"
      :failed="publish.failed.value || removal.failed.value"
    />

    <ConfirmDialog
      :open="confirm.open.value"
      :request="confirm.request.value"
      @confirm="confirm.confirm"
      @cancel="confirm.cancel"
    />
  </section>
</template>
