<script setup lang="ts">
/**
 * `interfaz-competencias-1.16.md §4.3` (`CA-CALIF-141`, `-142`, `-143`): consulta la plantilla de la etapa, la importa y
 * enseña el resultado hasta que se cierra. No haber plantilla no es un error.
 */
import { ref, shallowRef, watch } from 'vue'
import { ChevronDown, ChevronRight } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { useDataTableFormatters } from '@/data-table'
import { useT } from '@/i18n'
import LoadingState from '@/layouts/components/LoadingState.vue'
import { importCompetencyTemplate, listCompetencyTemplates } from '../api'
import { actionErrorText, fieldErrors } from '../composables/problem'
import type { CompetencyTemplate, TemplateImportResult } from '../types'

const props = defineProps<{ open: boolean; catalog: string; stage: string; canAdd: boolean }>()

const emit = defineEmits<{ 'update:open': [value: boolean]; imported: []; add: [] }>()

const t = useT()
const { formatDate } = useDataTableFormatters()

const template = shallowRef<CompetencyTemplate | null>(null)
const result = shallowRef<TemplateImportResult | null>(null)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const listed = ref(false)

const CODE_LISTS = [
  ['skipped_deleted', 'calif.competencies.template.skippedDeleted'],
  ['code_conflicts', 'calif.competencies.template.codeConflicts'],
  ['changed_in_template', 'calif.competencies.template.changed'],
] as const

watch(
  () => props.open,
  async (open) => {
    if (!open) return

    template.value = null
    result.value = null
    error.value = ''
    listed.value = false
    loading.value = true

    try {
      template.value = (await listCompetencyTemplates(props.stage)).data[0] ?? null
    } catch (err) {
      error.value = actionErrorText(err, t)
    } finally {
      loading.value = false
    }
  },
  { immediate: true },
)

async function run(): Promise<void> {
  error.value = ''
  busy.value = true

  try {
    result.value = await importCompetencyTemplate(props.catalog)
    emit('imported')
  } catch (err) {
    error.value = Object.values(fieldErrors(err)).flat().join(' ') || actionErrorText(err, t)
  } finally {
    busy.value = false
  }
}

function addManually(): void {
  emit('update:open', false)
  emit('add')
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent
      :close-label="t('calif.form.close')"
      data-slot="calif-template-import"
      class="max-h-[90vh] overflow-y-auto wrap-anywhere"
    >
      <DialogHeader>
        <DialogTitle>{{ t('calif.competencies.template.title') }}</DialogTitle>
        <DialogDescription>{{ t('calif.competencies.template.description') }}</DialogDescription>
      </DialogHeader>

      <LoadingState v-if="loading" />
      <p v-if="error" role="alert" class="text-destructive text-sm">{{ error }}</p>

      <div
        v-if="result"
        role="status"
        data-testid="calif-import-result"
        class="flex flex-col gap-2 text-sm"
      >
        <p>
          {{
            t('calif.competencies.template.counts', {
              added: result.added,
              unchanged: result.unchanged,
            })
          }}
        </p>
        <template v-for="[field, key] in CODE_LISTS" :key="field">
          <p v-if="result[field].length > 0" :data-testid="`calif-import-${field}`">
            {{ t(key, { codes: result[field].join(', ') }) }}
          </p>
        </template>
      </div>

      <div v-else-if="template" class="flex flex-col gap-2 text-sm">
        <p>{{ template.norm }} · {{ template.annex }}</p>
        <p>
          {{
            t('calif.competencies.template.version', {
              version: template.version,
              date: formatDate(template.version_date),
            })
          }}
        </p>
        <p>
          <a :href="template.url" target="_blank" rel="noopener noreferrer" class="underline">
            {{ t('calif.competencies.template.link') }}
          </a>
        </p>
        <p v-for="notice in template.notices" :key="notice" role="note">{{ notice }}</p>
        <Button
          type="button"
          variant="ghost"
          class="justify-start"
          :aria-expanded="listed"
          @click="listed = !listed"
        >
          <ChevronDown v-if="listed" class="size-4" aria-hidden="true" />
          <ChevronRight v-else class="size-4" aria-hidden="true" />
          {{
            t('calif.competencies.template.competencies', { count: template.competencies.length })
          }}
        </Button>
        <ul v-if="listed" class="flex flex-col gap-1 pl-4">
          <li v-for="item in template.competencies" :key="item.key">
            {{ item.code }} · <span :lang="item.name_locale ?? undefined">{{ item.name }}</span>
          </li>
        </ul>
        <p class="text-muted-foreground">{{ t('calif.competencies.template.onlyMissing') }}</p>
      </div>

      <p v-else-if="!loading && !error" data-testid="calif-no-template" class="text-sm">
        {{ t('calif.competencies.template.none') }}
      </p>

      <DialogFooter>
        <Button
          type="button"
          variant="outline"
          :disabled="busy"
          @click="emit('update:open', false)"
        >
          {{ t(result ? 'calif.competencies.template.done' : 'calif.form.cancel') }}
        </Button>
        <Button v-if="template && !result" type="button" :disabled="busy" @click="run">
          {{ t('calif.competencies.template.import') }}
        </Button>
        <Button
          v-else-if="!template && !loading && !error && canAdd"
          type="button"
          @click="addManually"
        >
          {{ t('calif.competencies.add') }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
