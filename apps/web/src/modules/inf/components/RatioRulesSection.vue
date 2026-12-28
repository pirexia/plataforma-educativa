<script setup lang="ts">
/**
 * `funcional.md §13.6.2` punto 9 (`RN-INF-04`, `-08`): máximo de alumnos por grupo y referencia normativa de cada tramo. El centro
 * los escribe: no hay valores por defecto (`OPEN-INF-07`). La validación es del servidor (`INV-010`).
 */
import { computed, ref, watch } from 'vue'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { createRatioRule, deleteRatioRule, updateRatioRule } from '../api'
import type { CycleState } from '../composables/useCycle'
import { useAction } from '../composables/useAction'
import { AGE_BANDS, type AgeBand } from '../types'
import ActionMessage from './ActionMessage.vue'

const props = defineProps<{ year: string; canEdit: boolean; cycle: CycleState }>()
const emit = defineEmits<{ changed: [] }>()

const t = useT()
const action = useAction()
const confirm = useConfirm()
const forms = ref<Record<string, { max: string; reference: string }>>({})
const failedBand = ref<AgeBand | null>(null)

const ruleOf = (band: AgeBand) => props.cycle.rules.value.find((r) => r.age_band === band)
const entries = computed(() => AGE_BANDS.map((band) => ({ band, rule: ruleOf(band) })))

watch(
  () => props.cycle.rules.value,
  () => {
    forms.value = Object.fromEntries(
      AGE_BANDS.map((band) => {
        const rule = ruleOf(band)

        return [
          band,
          {
            max: rule ? String(rule.max_students_per_group) : '',
            reference: rule?.legal_reference ?? '',
          },
        ]
      }),
    )
  },
  { immediate: true },
)

async function save(band: AgeBand): Promise<void> {
  const form = forms.value[band]!
  const max = form.max.trim()
  const body = {
    max_students_per_group: /^\d+$/.test(max) ? Number(max) : 0,
    legal_reference: form.reference,
  }
  const rule = ruleOf(band)
  const ok = await action.run(
    () =>
      rule
        ? updateRatioRule(rule.public_id, body)
        : createRatioRule({ academic_year: props.year, age_band: band, ...body }),
    t('inf.rules.saved', { band: t(`inf.band.${band}`) }),
  )

  failedBand.value = ok ? null : band
  if (ok) emit('changed')
}

async function remove(band: AgeBand): Promise<void> {
  const rule = ruleOf(band)

  if (!rule) return

  // #1156: sin máximo, los grupos del tramo se quedan sin control de ratio.
  const confirmed = await confirm.ask({
    title: t('inf.rules.removeTitle', { band: t(`inf.band.${band}`) }),
    description: t('inf.rules.removeText'),
    confirmLabel: t('inf.rules.removeTitle', { band: t(`inf.band.${band}`) }),
    destructive: true,
  })

  if (!confirmed) return

  failedBand.value = null

  if (
    await action.run(
      () => deleteRatioRule(rule.public_id),
      t('inf.rules.removed', { band: t(`inf.band.${band}`) }),
    )
  ) {
    emit('changed')
  }
}

const invalid = (band: AgeBand, field: string): 'true' | undefined =>
  failedBand.value === band && action.errors.value[field] ? 'true' : undefined
</script>

<template>
  <section aria-labelledby="inf-rules-title" class="flex flex-col gap-3">
    <h2 id="inf-rules-title" class="text-base font-semibold">{{ t('inf.rules.title') }}</h2>
    <ul class="flex flex-col gap-3">
      <li
        v-for="entry in entries"
        :key="entry.band"
        data-slot="inf-rule"
        class="border-border flex flex-col gap-2 rounded-lg border p-3"
      >
        <h3 class="font-medium">{{ t(`inf.band.${entry.band}`) }}</h3>
        <form
          v-if="canEdit"
          class="flex flex-wrap items-end gap-3"
          @submit.prevent="save(entry.band)"
        >
          <div class="flex flex-col gap-1">
            <Label :for="`inf-max-${entry.band}`">{{ t('inf.rules.max') }}</Label>
            <Input
              :id="`inf-max-${entry.band}`"
              v-model="forms[entry.band]!.max"
              type="text"
              inputmode="numeric"
              class="w-24"
              :aria-invalid="invalid(entry.band, 'max_students_per_group')"
              aria-describedby="inf-rules-message"
            />
          </div>
          <div class="flex min-w-0 flex-1 flex-col gap-1">
            <Label :for="`inf-reference-${entry.band}`">{{ t('inf.rules.reference') }}</Label>
            <Input
              :id="`inf-reference-${entry.band}`"
              v-model="forms[entry.band]!.reference"
              type="text"
              maxlength="500"
              :aria-invalid="invalid(entry.band, 'legal_reference')"
              aria-describedby="inf-rules-message"
            />
          </div>
          <Button type="submit" :disabled="action.busy.value">
            {{ t('inf.common.save')
            }}<span class="sr-only">: {{ t(`inf.band.${entry.band}`) }}</span>
          </Button>
          <Button
            v-if="entry.rule"
            type="button"
            variant="outline"
            :disabled="action.busy.value"
            @click="remove(entry.band)"
          >
            {{ t('inf.common.delete')
            }}<span class="sr-only">: {{ t(`inf.band.${entry.band}`) }}</span>
          </Button>
        </form>
        <p v-else class="text-sm break-words">
          <template v-if="entry.rule">
            {{ t('inf.rules.summary', { max: entry.rule.max_students_per_group }) }} ·
            {{ entry.rule.legal_reference }}
          </template>
          <template v-else>{{ t('inf.rules.none') }}</template>
        </p>
      </li>
    </ul>
    <div id="inf-rules-message">
      <ActionMessage
        testid="inf-rules-message"
        :message="action.message.value"
        :failed="action.failed.value"
        :errors="action.errors.value"
      />
    </div>
    <ConfirmDialog
      :open="confirm.open.value"
      :request="confirm.request.value"
      @confirm="confirm.confirm"
      @cancel="confirm.cancel"
    />
  </section>
</template>
