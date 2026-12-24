<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §4`, `CA-CALIF-081`/`082`: abrir las evaluaciones de un período, para todos los grupos de la etapa
 * (`all: true`) o para los marcados. Avisa de que una evaluación abierta no se puede borrar. Sin
 * `estructura_academica.leer` no se piden grupos y solo queda «todos».
 */
import { ref, watch } from 'vue'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import { useT } from '@/i18n'
import { listGroups } from '@/modules/acad/api'
import type { Group } from '@/modules/acad/types'
import { openGroupEvaluations } from '../api'
import { allPages } from '../composables/allPages'
import { actionErrorText, conflictCode, fieldErrors } from '../composables/problem'
import type { EvaluationPeriod } from '../types'

const props = defineProps<{
  open: boolean
  period: EvaluationPeriod | null
  year: string
  canListGroups: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
  opened: [created: number]
  'go-to-scales': []
}>()

const t = useT()
const mode = ref<'all' | 'some'>('all')
const groups = ref<Group[]>([])
const selected = ref<string[]>([])
/** Lista enviada: el servidor numera los errores por posición (`groups.<n>`). */
const sent = ref<string[]>([])
const groupErrors = ref<Record<string, string[]>>({})
const busy = ref(false)
const error = ref('')
const needsScale = ref(false)

watch(
  () => [props.open, props.period?.public_id],
  async () => {
    if (!props.open || !props.period) return

    mode.value = 'all'
    groups.value = []
    selected.value = []
    sent.value = []
    groupErrors.value = {}
    error.value = ''
    needsScale.value = false

    const level = props.period.education_level

    if (props.canListGroups && level !== null) {
      try {
        groups.value = await allPages((page) =>
          listGroups({
            academic_year: props.year,
            education_level: [level],
            per_page: 100,
            page,
          }),
        )
      } catch (err) {
        error.value = actionErrorText(err, t)
      }
    }
  },
  { immediate: true },
)

function toggle(id: string, checked: boolean): void {
  selected.value = checked ? [...selected.value, id] : selected.value.filter((item) => item !== id)
}

async function submit(): Promise<void> {
  if (!props.period) return

  error.value = ''
  needsScale.value = false
  groupErrors.value = {}
  sent.value = [...selected.value]
  busy.value = true

  try {
    const result = await openGroupEvaluations(
      props.period.public_id,
      mode.value === 'all' ? { all: true } : { groups: sent.value },
    )

    emit('opened', result.meta.created)
    emit('update:open', false)
  } catch (err) {
    needsScale.value = conflictCode(err) === 'calif.conflict.scale_not_assigned'

    for (const [field, messages] of Object.entries(fieldErrors(err))) {
      const match = /^groups\.(\d+)$/.exec(field)
      const id = match ? sent.value[Number(match[1])] : undefined

      if (id) groupErrors.value[id] = messages
    }

    if (Object.keys(groupErrors.value).length === 0) error.value = actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('calif.form.close')" data-slot="calif-open-form">
      <DialogHeader>
        <DialogTitle>{{ t('calif.open.title', { name: period?.name ?? '' }) }}</DialogTitle>
        <DialogDescription>{{ t('calif.open.warning') }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <RadioGroup
          v-if="canListGroups"
          v-model="mode"
          :aria-label="t('calif.open.scope')"
          class="gap-1"
        >
          <div class="flex min-h-11 items-center gap-2">
            <RadioGroupItem id="calif-open-all" value="all" />
            <Label for="calif-open-all">{{ t('calif.open.all') }}</Label>
          </div>
          <div class="flex min-h-11 items-center gap-2">
            <RadioGroupItem id="calif-open-some" value="some" />
            <Label for="calif-open-some">{{ t('calif.open.some') }}</Label>
          </div>
        </RadioGroup>
        <p v-else class="text-sm">{{ t('calif.open.all') }}</p>

        <ul v-if="mode === 'some'" class="flex max-h-60 flex-col gap-1 overflow-y-auto">
          <li v-for="group in groups" :key="group.public_id">
            <div class="flex min-h-11 items-center gap-2">
              <Checkbox
                :id="`calif-open-group-${group.public_id}`"
                :model-value="selected.includes(group.public_id)"
                :aria-describedby="
                  groupErrors[group.public_id] ? `calif-open-error-${group.public_id}` : undefined
                "
                @update:model-value="toggle(group.public_id, $event === true)"
              />
              <Label :for="`calif-open-group-${group.public_id}`">{{ group.name }}</Label>
            </div>
            <p
              v-if="groupErrors[group.public_id]"
              :id="`calif-open-error-${group.public_id}`"
              role="alert"
              class="text-destructive text-xs"
            >
              {{ groupErrors[group.public_id]!.join(' ') }}
            </p>
          </li>
        </ul>

        <div v-if="error" role="alert" class="text-destructive text-sm">
          <p>{{ error }}</p>
          <Button
            v-if="needsScale"
            type="button"
            variant="link"
            class="min-h-11 px-0"
            @click="emit('go-to-scales')"
          >
            {{ t('calif.open.goToScales') }}
          </Button>
        </div>

        <DialogFooter>
          <Button
            type="button"
            variant="outline"
            :disabled="busy"
            @click="emit('update:open', false)"
          >
            {{ t('calif.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="busy || (mode === 'some' && selected.length === 0)">
            {{ t('calif.open.submit') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
