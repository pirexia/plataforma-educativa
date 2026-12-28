<script setup lang="ts">
/**
 * Campos de una anotación (`api.md §2`, `REQ-INF-003`): valores cerrados como botones; solo el detalle pide teclado. La
 * advertencia de privacidad es la de `RN-INF-23`. No envía nada: entrega el modelo al padre.
 */
import { computed } from 'vue'
import { useT } from '@/i18n'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import {
  ENTRY_KINDS,
  HYGIENE_KINDS,
  MEAL_AMOUNTS,
  MEAL_SERVICES,
  SLEEP_QUALITIES,
  SUPPLY_ITEMS,
  type EntryKind,
} from '../types'
import type { EntryModel } from '../composables/entryModel'
import ValueButtons from './ValueButtons.vue'

const props = defineProps<{
  prefix: string
  modelValue: EntryModel
  /** El tipo de una anotación ya creada no cambia. */
  fixedKind?: boolean
  errors?: Record<string, string[]>
}>()

const emit = defineEmits<{ 'update:modelValue': [value: EntryModel] }>()

const t = useT()

const set = (patch: Partial<EntryModel>): void =>
  emit('update:modelValue', { ...props.modelValue, ...patch })

const options = (values: readonly string[], prefix: string) =>
  values.map((value) => ({ value, label: t(`${prefix}.${value}`) }))

const kinds = computed(() => options(ENTRY_KINDS, 'inf.kind'))
const invalid = (field: string): boolean => Boolean(props.errors?.[field])
</script>

<template>
  <div class="flex flex-col gap-3">
    <ValueButtons
      v-if="!fixedKind"
      :id="`${prefix}-kind`"
      :label="t('inf.daily.fields.kind')"
      :options="kinds"
      :model-value="modelValue.kind"
      :invalid="invalid('kind')"
      @update:model-value="(value) => set({ kind: value as EntryKind })"
    />
    <template v-if="modelValue.kind === 'comida'">
      <ValueButtons
        :id="`${prefix}-service`"
        :label="t('inf.daily.fields.meal_service')"
        :options="options(MEAL_SERVICES, 'inf.mealService')"
        :model-value="modelValue.meal_service"
        :invalid="invalid('meal_service')"
        @update:model-value="(value) => set({ meal_service: value })"
      />
      <ValueButtons
        :id="`${prefix}-amount`"
        :label="t('inf.daily.fields.meal_amount')"
        :options="options(MEAL_AMOUNTS, 'inf.mealAmount')"
        :model-value="modelValue.meal_amount"
        :invalid="invalid('meal_amount')"
        @update:model-value="(value) => set({ meal_amount: value })"
      />
    </template>
    <template v-else-if="modelValue.kind === 'descanso'">
      <div class="flex flex-col gap-1">
        <Label :for="`${prefix}-minutes`">{{ t('inf.daily.fields.sleep_minutes') }}</Label>
        <Input
          :id="`${prefix}-minutes`"
          type="number"
          inputmode="numeric"
          min="0"
          max="1440"
          class="max-w-40"
          :model-value="modelValue.sleep_minutes"
          :aria-invalid="invalid('sleep_minutes') ? 'true' : undefined"
          @update:model-value="(value) => set({ sleep_minutes: String(value) })"
        />
      </div>
      <ValueButtons
        :id="`${prefix}-quality`"
        :label="t('inf.daily.fields.sleep_quality')"
        :options="options(SLEEP_QUALITIES, 'inf.sleepQuality')"
        :model-value="modelValue.sleep_quality"
        :invalid="invalid('sleep_quality')"
        @update:model-value="(value) => set({ sleep_quality: value })"
      />
    </template>
    <ValueButtons
      v-else-if="modelValue.kind === 'higiene'"
      :id="`${prefix}-hygiene`"
      :label="t('inf.daily.fields.hygiene_kind')"
      :options="options(HYGIENE_KINDS, 'inf.hygieneKind')"
      :model-value="modelValue.hygiene_kind"
      :invalid="invalid('hygiene_kind')"
      @update:model-value="(value) => set({ hygiene_kind: value })"
    />
    <ValueButtons
      v-else-if="modelValue.kind === 'reposicion'"
      :id="`${prefix}-supply`"
      :label="t('inf.daily.fields.supply_item')"
      :options="options(SUPPLY_ITEMS, 'inf.supplyItem')"
      :model-value="modelValue.supply_item"
      :invalid="invalid('supply_item')"
      @update:model-value="(value) => set({ supply_item: value })"
    />
    <div class="flex flex-col gap-1">
      <Label :for="`${prefix}-time`">{{ t('inf.daily.fields.occurred_at') }}</Label>
      <Input
        :id="`${prefix}-time`"
        type="time"
        class="max-w-40"
        :model-value="modelValue.occurred_at"
        @update:model-value="(value) => set({ occurred_at: String(value) })"
      />
    </div>
    <div class="flex flex-col gap-1">
      <Label :for="`${prefix}-detail`">
        {{
          modelValue.kind === 'hito'
            ? t('inf.daily.fields.detailRequired')
            : t('inf.daily.fields.detail')
        }}
      </Label>
      <Textarea
        :id="`${prefix}-detail`"
        maxlength="500"
        :model-value="modelValue.detail"
        :aria-invalid="invalid('detail') ? 'true' : undefined"
        :aria-describedby="`${prefix}-warning`"
        @update:model-value="(value) => set({ detail: String(value) })"
      />
      <p :id="`${prefix}-warning`" class="text-muted-foreground text-sm">
        {{ t('inf.freeTextWarning') }}
      </p>
    </div>
  </div>
</template>
