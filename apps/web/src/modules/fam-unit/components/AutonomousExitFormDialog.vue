<script setup lang="ts">
/**
 * REQ-PRL-004 / REQ-FAM-UNIT-005 (`1.14c-b`, `REQ-PRL/funcional.md §8`, `CA-PRL-056`). Alta de una autorización de salida
 * autónoma de un alumno: tutor (de los ya cargados en la ficha), texto legal **publicado** (`GET /terms-versions?kind=
 * autorizacion_salida_autonoma&status=publicada`, `texto_legal.leer`) y vigencia opcional; el canal es siempre
 * `presencial`. Los errores de `RN-PRL-21`/`-22`/`-25` se muestran traducidos por la SPA, nunca el código crudo. Operable
 * solo con teclado: el diálogo de shadcn-vue atrapa el foco y lo devuelve al botón que lo abrió.
 */
import { computed, ref, watch } from 'vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { listTermsVersions } from '../api'
import { autonomousExitErrorText } from '../composables/autonomousExitErrors'
import { problemDetail, problemFieldErrors } from '../composables/problem'
import type {
  CreateAutonomousExitAuthorizationBody,
  FamilyUnitStudent,
  Guardian,
  TermsVersion,
} from '../types'

const props = defineProps<{
  open: boolean
  student: FamilyUnitStudent | null
  guardians: Guardian[]
  save: (body: CreateAutonomousExitAuthorizationBody) => Promise<unknown>
}>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>()

const t = useT()

const guardian = ref('')
const termsVersion = ref('')
const validFrom = ref('')
const validUntil = ref('')
const versions = ref<TermsVersion[]>([])
const loadingTexts = ref(false)
const busy = ref(false)
const fieldErrors = ref<Record<string, string[]>>({})
const formError = ref<string | null>(null)

watch(
  () => props.open,
  async (open) => {
    if (!open) return

    guardian.value = ''
    termsVersion.value = ''
    validFrom.value = ''
    validUntil.value = ''
    fieldErrors.value = {}
    formError.value = null
    versions.value = []
    loadingTexts.value = true

    try {
      const result = await listTermsVersions({
        kind: 'autorizacion_salida_autonoma',
        status: 'publicada',
        per_page: 10,
      })

      versions.value = result.data
      termsVersion.value = result.data[0]?.public_id ?? ''
    } catch (err) {
      formError.value = problemDetail(err) ?? t('famUnit.errors.unexpected')
    } finally {
      loadingTexts.value = false
    }
  },
  { immediate: true },
)

const noText = computed(
  () => !loadingTexts.value && versions.value.length === 0 && formError.value === null,
)
const canSubmit = computed(
  () => !busy.value && guardian.value !== '' && termsVersion.value !== '' && props.student !== null,
)

const KNOWN_FIELDS = ['authorized_by', 'terms_version', 'valid_from', 'valid_until']
const otherErrors = computed(() =>
  Object.entries(fieldErrors.value)
    .filter(([field]) => !KNOWN_FIELDS.includes(field))
    .flatMap(([, messages]) => messages),
)

async function submit(): Promise<void> {
  if (props.student === null) return

  fieldErrors.value = {}
  formError.value = null
  busy.value = true

  try {
    await props.save({
      student_person: props.student.student_person,
      authorized_by: guardian.value,
      terms_version: termsVersion.value,
      channel: 'presencial',
      ...(validFrom.value !== '' ? { valid_from: validFrom.value } : {}),
      ...(validUntil.value !== '' ? { valid_until: validUntil.value } : {}),
    })
    emit('saved')
    emit('update:open', false)
  } catch (err) {
    const known = autonomousExitErrorText(err, t)

    if (known !== null) {
      formError.value = known
    } else {
      fieldErrors.value = problemFieldErrors(err)
      formError.value =
        problemDetail(err) ??
        (Object.keys(fieldErrors.value).length === 0 ? t('famUnit.errors.unexpected') : null)
    }
  } finally {
    busy.value = false
  }
}

function describedBy(field: string, extra?: string): string | undefined {
  const ids = [extra, fieldErrors.value[field] ? `fam-unit-ae-${field}-errors` : undefined].filter(
    (id): id is string => id !== undefined,
  )

  return ids.length > 0 ? ids.join(' ') : undefined
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent :close-label="t('famUnit.form.close')" data-slot="fam-unit-autonomous-exit-form">
      <DialogHeader>
        <DialogTitle>
          {{ t('famUnit.autonomousExit.dialog.title', { student: student?.display_name ?? '' }) }}
        </DialogTitle>
        <DialogDescription>{{ t('famUnit.autonomousExit.dialog.description') }}</DialogDescription>
      </DialogHeader>

      <form class="flex flex-col gap-4" @submit.prevent="submit">
        <div class="flex flex-col gap-1.5">
          <Label for="fam-unit-ae-guardian">{{
            t('famUnit.autonomousExit.dialog.guardian')
          }}</Label>
          <Select v-model="guardian" required>
            <SelectTrigger
              id="fam-unit-ae-guardian"
              :aria-invalid="fieldErrors.authorized_by ? 'true' : undefined"
              :aria-describedby="describedBy('authorized_by')"
            >
              <SelectValue :placeholder="t('famUnit.form.choose')" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="item in guardians" :key="item.public_id" :value="item.public_id">
                {{ item.display_name || t('famUnit.guardians.removedUser') }}
              </SelectItem>
            </SelectContent>
          </Select>
          <ul
            v-if="fieldErrors.authorized_by"
            id="fam-unit-ae-authorized_by-errors"
            role="alert"
            class="text-destructive text-xs"
          >
            <li v-for="message in fieldErrors.authorized_by" :key="message">{{ message }}</li>
          </ul>
        </div>

        <div class="flex flex-col gap-1.5">
          <Label for="fam-unit-ae-text">{{ t('famUnit.autonomousExit.dialog.text') }}</Label>
          <Select v-model="termsVersion" required :disabled="versions.length === 0">
            <SelectTrigger
              id="fam-unit-ae-text"
              :aria-invalid="fieldErrors.terms_version ? 'true' : undefined"
              :aria-describedby="
                describedBy('terms_version', noText ? 'fam-unit-ae-no-text' : undefined)
              "
            >
              <SelectValue :placeholder="t('famUnit.form.choose')" />
            </SelectTrigger>
            <SelectContent>
              <SelectItem v-for="item in versions" :key="item.public_id" :value="item.public_id">
                {{
                  t('famUnit.autonomousExit.dialog.textOption', {
                    version: item.version_number,
                    title: item.title,
                  })
                }}
              </SelectItem>
            </SelectContent>
          </Select>
          <p v-if="noText" id="fam-unit-ae-no-text" role="alert" class="text-destructive text-xs">
            {{ t('famUnit.autonomousExit.dialog.noText') }}
          </p>
          <ul
            v-if="fieldErrors.terms_version"
            id="fam-unit-ae-terms_version-errors"
            role="alert"
            class="text-destructive text-xs"
          >
            <li v-for="message in fieldErrors.terms_version" :key="message">{{ message }}</li>
          </ul>
        </div>

        <div class="flex flex-col gap-1.5">
          <Label for="fam-unit-ae-valid-from">{{
            t('famUnit.autonomousExit.dialog.validFrom')
          }}</Label>
          <Input
            id="fam-unit-ae-valid-from"
            v-model="validFrom"
            type="date"
            :aria-invalid="fieldErrors.valid_from ? 'true' : undefined"
            :aria-describedby="describedBy('valid_from', 'fam-unit-ae-valid-from-help')"
          />
          <p id="fam-unit-ae-valid-from-help" class="text-muted-foreground text-xs">
            {{ t('famUnit.autonomousExit.dialog.validFromHelp') }}
          </p>
          <ul
            v-if="fieldErrors.valid_from"
            id="fam-unit-ae-valid_from-errors"
            role="alert"
            class="text-destructive text-xs"
          >
            <li v-for="message in fieldErrors.valid_from" :key="message">{{ message }}</li>
          </ul>
        </div>

        <div class="flex flex-col gap-1.5">
          <Label for="fam-unit-ae-valid-until">{{
            t('famUnit.autonomousExit.dialog.validUntil')
          }}</Label>
          <Input
            id="fam-unit-ae-valid-until"
            v-model="validUntil"
            type="date"
            :aria-invalid="fieldErrors.valid_until ? 'true' : undefined"
            :aria-describedby="describedBy('valid_until', 'fam-unit-ae-valid-until-help')"
          />
          <p id="fam-unit-ae-valid-until-help" class="text-muted-foreground text-xs">
            {{ t('famUnit.autonomousExit.dialog.validUntilHelp') }}
          </p>
          <ul
            v-if="fieldErrors.valid_until"
            id="fam-unit-ae-valid_until-errors"
            role="alert"
            class="text-destructive text-xs"
          >
            <li v-for="message in fieldErrors.valid_until" :key="message">{{ message }}</li>
          </ul>
        </div>

        <ul v-if="otherErrors.length > 0" role="alert" class="text-destructive text-xs">
          <li v-for="message in otherErrors" :key="message">{{ message }}</li>
        </ul>
        <p v-if="formError" role="alert" class="text-destructive text-sm">{{ formError }}</p>

        <DialogFooter>
          <Button type="button" variant="outline" @click="emit('update:open', false)">
            {{ t('famUnit.form.cancel') }}
          </Button>
          <Button type="submit" :disabled="!canSubmit">
            {{ t('famUnit.autonomousExit.dialog.submit') }}
          </Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
