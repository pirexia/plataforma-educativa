<script setup lang="ts">
/**
 * `api.md §2`, `RN-INF-26`, `-27` (`CA-INF-136`, `-144`): registro masivo. Todos los alumnos vienen marcados y se desmarca al
 * excluido. La `Idempotency-Key` se conserva al reintentar el mismo contenido.
 */
import { computed, ref, watch } from 'vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { bulkEntries } from '../api'
import { emptyEntry, inputOf } from '../composables/entryModel'
import { useAction } from '../composables/useAction'
import { useAttempt } from '../composables/useAttempt'
import type { DayRow } from '../types'
import ActionMessage from './ActionMessage.vue'
import EntryForm from './EntryForm.vue'

const props = defineProps<{ group: string; date: string; rows: DayRow[] }>()
const emit = defineEmits<{ done: []; dirty: [value: boolean] }>()

const t = useT()
const action = useAction()
const attempt = useAttempt()

const model = ref(emptyEntry())
const excluded = ref<Set<string>>(new Set())
const touched = ref(false)

watch(model, () => (touched.value = true))
watch(touched, (value) => emit('dirty', value))

const included = computed(
  () => props.rows.filter((r) => !excluded.value.has(r.enrollment.public_id)).length,
)

function toggle(enrollment: string, checked: boolean): void {
  const next = new Set(excluded.value)

  if (checked) next.delete(enrollment)
  else next.add(enrollment)

  excluded.value = next
  touched.value = true
}

async function submit(): Promise<void> {
  const body = {
    group: props.group,
    date: props.date,
    entries: [inputOf(model.value)],
    excluded_enrollments: props.rows
      .map((r) => r.enrollment.public_id)
      .filter((id) => excluded.value.has(id)),
  }
  const key = attempt.keyFor(body)
  let affected = 0

  const ok = await action.run(async () => {
    affected = (await bulkEntries(body, key)).affected
  }, '')

  if (!ok) return

  action.message.value = t('inf.daily.bulk.done', { count: affected })
  attempt.reset()
  model.value = emptyEntry(model.value.kind)
  excluded.value = new Set()
  queueMicrotask(() => (touched.value = false))
  emit('done')
}
</script>

<template>
  <section
    aria-labelledby="inf-bulk-title"
    data-slot="inf-bulk"
    class="border-border flex flex-col gap-3 rounded-lg border p-3"
  >
    <h2 id="inf-bulk-title" class="text-base font-semibold">{{ t('inf.daily.bulk.title') }}</h2>
    <form class="flex flex-col gap-3" @submit.prevent="submit">
      <!-- Los errores del masivo llegan con posición (`entries.0.meal_amount`). -->
      <EntryForm
        v-model="model"
        prefix="inf-bulk"
        :errors="
          Object.fromEntries(
            Object.entries(action.errors.value).map(([k, v]) => [
              k.replace(/^entries\.\d+\./, ''),
              v,
            ]),
          )
        "
      />
      <fieldset class="flex flex-col gap-1">
        <legend class="mb-1 text-sm font-medium">{{ t('inf.daily.bulk.students') }}</legend>
        <ul class="grid gap-1 sm:grid-cols-2">
          <li v-for="row in rows" :key="row.enrollment.public_id">
            <label
              class="flex min-h-9 items-center gap-2 text-sm [@media(any-pointer:coarse)]:min-h-11"
            >
              <Checkbox
                :model-value="!excluded.has(row.enrollment.public_id)"
                @update:model-value="(v) => toggle(row.enrollment.public_id, v === true)"
              />
              <span class="break-words">{{ row.student.display_name }}</span>
            </label>
          </li>
        </ul>
      </fieldset>
      <div>
        <Button type="submit" :disabled="action.busy.value || included === 0">
          {{ t('inf.daily.bulk.submit', { count: included }) }}
        </Button>
      </div>
    </form>
    <ActionMessage
      testid="inf-bulk-message"
      :message="action.message.value"
      :failed="action.failed.value"
      :errors="action.errors.value"
    />
  </section>
</template>
