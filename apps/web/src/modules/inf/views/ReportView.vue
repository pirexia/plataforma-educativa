<script setup lang="ts">
/**
 * `/infantil/informes/:id` (`funcional.md §13.7.2` puntos 8, 9, 10, 13, 14 y 15, `REQ-INF-002`, `1.18-e2a`): lectura, redacción,
 * guardado, envío y eliminación de un borrador. El informe es una lectura auditada: se pide con «Consultar», salvo recién creado
 * (llega en memoria). Tras cada acción se pinta la respuesta, sin otra lectura. Solo viaja lo cambiado. Validar, devolver,
 * publicar, rectificar y las versiones son de `-e2b` (puntos 10, 11 y 12).
 */
import { computed, ref, shallowRef, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { TriangleAlert } from '@lucide/vue'
import { useAcademicYear, usePinAcademicYear } from '@/academic-year'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useConfirm } from '@/components/useConfirm'
import { Button } from '@/components/ui/button'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import { useT } from '@/i18n'
import EmptyState from '@/layouts/components/EmptyState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  deleteReport,
  getReport,
  publishReport,
  rectifyReport,
  returnReport,
  submitReport,
  updateReport,
  validateReport,
} from '../api'
import ActionMessage from '../components/ActionMessage.vue'
import ReportStatusBadge from '../components/ReportStatusBadge.vue'
import ValueButtons from '../components/ValueButtons.vue'
import { readErrorText } from '../composables/problem404'
import { handOffReport, takeReport } from '../composables/reportHandoff'
import { useAction } from '../composables/useAction'
import { useGroupOptions } from '../composables/useGroupOptions'
import { usePermissions } from '../composables/usePermissions'
import { useUnsaved } from '../composables/useUnsaved'
import type { DevelopmentArea, Report, ReportChanges } from '../types'

const NONE = '__none__'

const t = useT()
const route = useRoute()
const router = useRouter()
const { can } = usePermissions()
const { canPick } = useGroupOptions()
const { writable, readOnly } = useAcademicYear()

const publicId = computed(() => String(route.params.id))
const report = shallowRef<Report | null>(null)
const loading = ref(false)
const readError = ref('')
const ratings = ref<Record<string, string>>({})
const notes = ref<Record<string, string>>({})
const comment = ref('')
/** Quien valida ha aceptado el aviso de que, si escribe, no podrá validarlo (`RN-INF-47`). */
const unlocked = ref(false)
let sequence = 0

usePinAcademicYear(computed(() => report.value?.academic_year ?? null))

const save = useAction()
const submitting = useAction()
const removal = useAction()
/** Validar, devolver, publicar y rectificar. */
const review = useAction()
const confirm = useConfirm()
const returning = ref(false)
const reason = ref('')

const isApprover = computed(() => can('informe_desarrollo.aprobar'))
const canWrite = computed(
  () =>
    report.value?.status === 'borrador' && can('informe_desarrollo.actualizar') && writable.value,
)
const editable = computed(() => canWrite.value && (!isApprover.value || unlocked.value))
const canDelete = computed(
  () => report.value?.status === 'borrador' && can('informe_desarrollo.eliminar') && writable.value,
)

const inReview = computed(
  () => report.value?.status === 'pendiente_validacion' || report.value?.status === 'validado',
)
const canReturn = computed(
  () => inReview.value && can('informe_desarrollo.aprobar') && writable.value,
)
const canValidate = computed(
  () => report.value?.status === 'pendiente_validacion' && canReturn.value,
)
const canPublish = computed(
  () => report.value?.status === 'validado' && can('informe_desarrollo.publicar') && writable.value,
)
/** Solo el publicado vigente sin otra versión por encima (`§13.7.2` punto 12). */
const canRectify = computed(() => {
  const value = report.value

  return (
    value?.status === 'publicado' &&
    can('informe_desarrollo.crear') &&
    writable.value &&
    (value.versions?.every((v) => v.version <= value.version) ?? false)
  )
})
const current = computed(
  () =>
    report.value?.versions?.find((v) => v.status === 'publicado') ??
    report.value?.superseded_by ??
    null,
)

function savedRatings(value: Report): Record<string, string> {
  return Object.fromEntries(
    value.areas.flatMap((area) =>
      area.ratings.map((r) => [r.indicator.public_id, r.scale_value?.public_id ?? NONE]),
    ),
  )
}

function show(value: Report): void {
  report.value = value
  ratings.value = savedRatings(value)
  notes.value = Object.fromEntries(value.areas.map((a) => [a.area, a.observation ?? '']))
  comment.value = value.global_comment ?? ''
}

const changes = computed<ReportChanges>(() => {
  const value = report.value
  const result: ReportChanges = {}

  if (!value) return result

  const before = savedRatings(value)
  const changedRatings = Object.entries(ratings.value)
    .filter(([indicator, next]) => next !== before[indicator])
    .map(([indicator, next]) => ({ indicator, scale_value: next === NONE ? null : next }))
  const changedNotes = value.areas
    .filter((a) => (notes.value[a.area] ?? '') !== (a.observation ?? ''))
    .map((a) => ({ area: a.area as DevelopmentArea, observation: notes.value[a.area] ?? '' }))

  if (comment.value !== (value.global_comment ?? '')) result.global_comment = comment.value
  if (changedRatings.length > 0) result.ratings = changedRatings
  if (changedNotes.length > 0) result.area_notes = changedNotes

  return result
})

const dirty = computed(() => Object.keys(changes.value).length > 0)
const leaving = useUnsaved(() => dirty.value || (returning.value && reason.value !== ''))

const unrated = computed(() => Object.values(ratings.value).filter((v) => v === NONE).length)

const options = computed(() => [
  ...(report.value?.scale?.values ?? []).map((v) => ({ value: v.public_id, label: v.label })),
  { value: NONE, label: t('inf.report.unrated') },
])

/** `CA-INF-155`: otro informe descarta lo anterior, aunque su respuesta llegue tarde. */
watch(
  publicId,
  (value) => {
    sequence++
    report.value = null
    unlocked.value = false
    loading.value = false
    readError.value = ''
    save.reset()
    submitting.reset()
    removal.reset()
    review.reset()
    returning.value = false
    reason.value = ''
    confirm.cancel()

    const handed = canPick.value ? takeReport(value) : null

    if (handed) show(handed)
  },
  { immediate: true },
)

async function consult(): Promise<void> {
  const current = ++sequence

  loading.value = true
  readError.value = ''

  try {
    const next = await getReport(publicId.value)

    if (current === sequence) show(next)
  } catch (err) {
    if (current === sequence) readError.value = readErrorText(err, t, 'inf.report.notFound')
  } finally {
    if (current === sequence) loading.value = false
  }
}

/** La confirmación nombra un informe: si cambia la ruta entre tanto, no se actúa (#1159). */
async function unlock(): Promise<void> {
  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.report.approver.title'),
    description: t('inf.report.approver.text'),
    confirmLabel: t('inf.report.approver.confirm'),
  })

  if (ok && at === sequence) unlocked.value = true
}

async function saveContent(): Promise<void> {
  const value = report.value

  if (!value || !dirty.value) return

  const at = sequence
  const body = changes.value
  let next: Report | undefined

  submitting.reset()

  if (
    (await save.run(async () => {
      next = await updateReport(value.public_id, body)
    }, t('inf.report.saved'))) &&
    next &&
    at === sequence
  ) {
    show(next)
  }
}

async function submit(): Promise<void> {
  const value = report.value

  if (!value || dirty.value) return

  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.report.submit.title', { name: value.student?.display_name ?? '' }),
    description: t('inf.report.submit.text', { count: unrated.value }),
    details: isApprover.value ? [t('inf.report.approver.text')] : undefined,
    confirmLabel: t('inf.report.submit.confirm'),
  })

  if (!ok || at !== sequence || dirty.value) return

  let next: Report | undefined

  save.reset()

  if (
    (await submitting.run(async () => {
      next = await submitReport(value.public_id)
    }, t('inf.report.submit.done'))) &&
    next &&
    at === sequence
  ) {
    show(next)
  }
}

/** Una acción sobre el informe: pinta la respuesta, sin otra lectura (`CA-INF-151`). */
async function transition(
  action: (publicId: string) => Promise<Report>,
  success: string,
): Promise<Report | null> {
  const value = report.value

  if (!value) return null

  const at = sequence
  let next: Report | undefined

  save.reset()
  submitting.reset()

  const ok = await review.run(async () => {
    next = await action(value.public_id)
  }, success)

  return ok && next && at === sequence ? next : null
}

async function validate(): Promise<void> {
  const next = await transition(validateReport, t('inf.report.validate.done'))

  if (next) show(next)
}

function askReturn(): void {
  review.reset()
  reason.value = ''
  returning.value = true
}

async function giveBack(): Promise<void> {
  const next = await transition(
    (id) => returnReport(id, reason.value),
    t('inf.report.giveBack.done'),
  )

  if (!next) return

  returning.value = false
  reason.value = ''
  unlocked.value = false
  show(next)
}

async function publish(): Promise<void> {
  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.report.publish.title', { name: report.value?.student?.display_name ?? '' }),
    description: t('inf.report.publish.text'),
    confirmLabel: t('inf.report.publish.confirm'),
  })

  if (!ok || at !== sequence) return

  const next = await transition(publishReport, t('inf.report.publish.done'))

  if (next) show(next)
}

/** La versión nueva viaja en memoria, nunca en la dirección ni en el historial (`§13.7.2` punto 12). */
async function rectify(): Promise<void> {
  const next = await transition(rectifyReport, '')

  if (!next) return

  handOffReport(next)
  await router.push({ name: 'infant-report', params: { id: next.public_id } })
}

async function remove(): Promise<void> {
  const value = report.value

  if (!value) return

  const at = sequence
  const ok = await confirm.ask({
    title: t('inf.report.delete.title', { name: value.student?.display_name ?? '' }),
    description: t('inf.report.delete.text'),
    confirmLabel: t('inf.report.delete.confirm'),
    destructive: true,
  })

  if (!ok || at !== sequence) return

  if (await removal.run(() => deleteReport(value.public_id), t('inf.report.delete.done'))) {
    if (at !== sequence) return

    report.value = null
    await router.push({ name: 'infant-reports' })
  }
}
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-6 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('inf.report.title') }}</h1>

    <EmptyState
      v-if="!canPick"
      :icon="TriangleAlert"
      :title="t('inf.noGroupAccess.title')"
      :text="t('inf.noGroupAccess.text')"
    />
    <template v-else>
      <div v-if="!report">
        <Button type="button" :disabled="loading" @click="consult">
          {{ t('inf.report.consult') }}
        </Button>
      </div>
      <LoadingState v-if="loading" />
      <p
        v-if="readError"
        role="alert"
        data-testid="inf-report-error"
        class="text-destructive text-sm"
      >
        {{ readError }}
      </p>

      <template v-if="report">
        <p
          v-if="readOnly"
          role="note"
          data-slot="inf-read-only"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
        >
          {{ t('inf.readOnly') }}
        </p>
        <header class="flex flex-col gap-1 text-sm">
          <h2 class="text-base font-semibold break-words">{{ report.student?.display_name }}</h2>
          <p>
            <template v-if="report.group">{{ report.group.name }} · </template>
            {{ report.period?.name ?? t(`inf.reportKind.${report.kind}`) }} ·
            {{ t('inf.report.version', { version: report.version }) }}
          </p>
          <div><ReportStatusBadge :status="report.status" /></div>
          <p v-if="report.authored_by">
            {{ t('inf.report.authoredBy', { name: report.authored_by.display_name }) }}
          </p>
          <p v-if="report.validated_by">
            {{ t('inf.report.validatedBy', { name: report.validated_by.display_name }) }}
          </p>
          <p v-if="report.published_by">
            {{ t('inf.report.publishedBy', { name: report.published_by.display_name }) }}
          </p>
        </header>
        <div
          v-if="report.status === 'sustituido'"
          role="note"
          data-slot="inf-superseded"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
        >
          <p>{{ t('inf.report.superseded.text') }}</p>
          <RouterLink
            v-if="current"
            class="inline-flex min-h-6 items-center underline"
            :to="{ name: 'infant-report', params: { id: current.public_id } }"
          >
            {{ t('inf.report.superseded.link') }}
          </RouterLink>
        </div>
        <p
          v-if="report.status === 'borrador' && report.return_reason"
          role="note"
          data-slot="inf-return-reason"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm break-words whitespace-pre-line"
        >
          {{ t('inf.report.returnReason', { reason: report.return_reason }) }}
        </p>

        <div v-if="canWrite && !editable">
          <Button type="button" variant="outline" @click="unlock">{{
            t('inf.report.edit')
          }}</Button>
        </div>

        <form class="flex flex-col gap-6" @submit.prevent="saveContent">
          <p v-if="editable" id="inf-report-warning" class="text-muted-foreground text-sm">
            {{ t('inf.freeTextWarning') }}
          </p>
          <fieldset :disabled="save.busy.value || submitting.busy.value" class="contents">
            <section
              v-for="area in report.areas"
              :key="area.area"
              :aria-labelledby="`inf-area-${area.area}`"
              class="border-border flex flex-col gap-3 rounded-lg border p-3"
            >
              <h2 :id="`inf-area-${area.area}`" class="text-base font-semibold">
                {{ area.label }}
              </h2>
              <p v-if="area.ratings.length === 0" class="text-muted-foreground text-sm">
                {{ t('inf.report.noRatings') }}
              </p>
              <template v-if="editable">
                <ValueButtons
                  v-for="row in area.ratings"
                  :id="`inf-rating-${row.indicator.public_id}`"
                  :key="row.indicator.public_id"
                  :label="row.indicator.text"
                  :options="options"
                  :model-value="ratings[row.indicator.public_id] ?? NONE"
                  :disabled="save.busy.value"
                  @update:model-value="ratings[row.indicator.public_id] = $event"
                />
                <div class="flex flex-col gap-1">
                  <Label :for="`inf-note-${area.area}`">
                    {{ t('inf.report.observation', { area: area.label }) }}
                  </Label>
                  <Textarea
                    :id="`inf-note-${area.area}`"
                    v-model="notes[area.area]"
                    maxlength="4000"
                    aria-describedby="inf-report-warning"
                  />
                </div>
              </template>
              <template v-else>
                <dl class="flex flex-col gap-1 text-sm">
                  <template v-for="row in area.ratings" :key="row.indicator.public_id">
                    <dt class="font-medium break-words">{{ row.indicator.text }}</dt>
                    <dd>{{ row.scale_value?.label ?? t('inf.report.unrated') }}</dd>
                  </template>
                </dl>
                <h3 class="text-sm font-medium">
                  {{ t('inf.report.observation', { area: area.label }) }}
                </h3>
                <p class="text-sm break-words whitespace-pre-line">{{ area.observation || '—' }}</p>
              </template>
            </section>

            <div v-if="editable" class="flex flex-col gap-1">
              <Label for="inf-report-comment">{{ t('inf.report.comment') }}</Label>
              <Textarea
                id="inf-report-comment"
                v-model="comment"
                maxlength="4000"
                aria-describedby="inf-report-warning"
              />
            </div>
            <div v-else class="flex flex-col gap-1 text-sm">
              <h2 class="font-medium">{{ t('inf.report.comment') }}</h2>
              <p class="break-words whitespace-pre-line">{{ report.global_comment || '—' }}</p>
            </div>
          </fieldset>

          <div class="flex flex-wrap gap-2">
            <Button v-if="editable" type="submit" :disabled="save.busy.value || !dirty">
              {{ t('inf.common.save') }}
            </Button>
            <Button
              v-if="canWrite"
              type="button"
              variant="outline"
              :disabled="submitting.busy.value || dirty"
              :aria-describedby="dirty ? 'inf-report-save-first' : undefined"
              @click="submit"
            >
              {{ t('inf.report.submit.action') }}
            </Button>
            <Button v-if="canDelete" type="button" variant="destructive" @click="remove">
              {{ t('inf.report.delete.action') }}
            </Button>
          </div>
          <p v-if="canWrite && dirty" id="inf-report-save-first" class="text-sm">
            {{ t('inf.report.saveFirst') }}
          </p>
        </form>
        <p
          v-if="canValidate && report.validation_excluded"
          role="note"
          data-slot="inf-validation-excluded"
          class="border-border bg-muted rounded-lg border px-3 py-2 text-sm"
        >
          {{ t('inf.report.validationExcluded') }}
        </p>
        <div v-if="canReturn || canPublish || canRectify" class="flex flex-wrap gap-2">
          <Button
            v-if="canValidate && !report.validation_excluded"
            type="button"
            :disabled="review.busy.value"
            @click="validate"
          >
            {{ t('inf.report.validate.action') }}
          </Button>
          <Button v-if="canPublish" type="button" :disabled="review.busy.value" @click="publish">
            {{ t('inf.report.publish.action') }}
          </Button>
          <Button
            v-if="canReturn"
            type="button"
            variant="outline"
            :disabled="review.busy.value"
            @click="askReturn"
          >
            {{ t('inf.report.giveBack.action') }}
          </Button>
          <Button
            v-if="canRectify"
            type="button"
            variant="outline"
            :disabled="review.busy.value"
            @click="rectify"
          >
            {{ t('inf.report.rectify.action') }}
          </Button>
        </div>
        <ActionMessage
          testid="inf-report-message"
          :message="
            save.message.value ||
            submitting.message.value ||
            removal.message.value ||
            (returning ? '' : review.message.value)
          "
          :failed="
            save.failed.value ||
            submitting.failed.value ||
            removal.failed.value ||
            (!returning && review.failed.value)
          "
          :errors="{
            ...save.errors.value,
            ...submitting.errors.value,
            ...(returning ? {} : review.errors.value),
          }"
        />
        <section
          v-if="report.versions && report.versions.length > 1"
          aria-labelledby="inf-versions"
          data-slot="inf-versions"
          class="flex flex-col gap-2"
        >
          <h2 id="inf-versions" class="text-base font-semibold">
            {{ t('inf.report.versions.title') }}
          </h2>
          <ul class="flex flex-col gap-2 text-sm">
            <li
              v-for="v in report.versions"
              :key="v.public_id"
              class="flex flex-wrap items-center gap-2"
            >
              <span>{{ t('inf.report.version', { version: v.version }) }}</span>
              <ReportStatusBadge :status="v.status" />
              <span v-if="v.public_id === report.public_id">
                {{ t('inf.report.versions.current') }}
              </span>
              <RouterLink
                v-else
                class="inline-flex min-h-6 items-center underline"
                :to="{ name: 'infant-report', params: { id: v.public_id } }"
              >
                {{ t('inf.report.versions.open', { version: v.version }) }}
              </RouterLink>
            </li>
          </ul>
        </section>
      </template>
    </template>

    <Dialog :open="returning" @update:open="returning = $event">
      <DialogContent :close-label="t('inf.common.close')" class="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>
            {{ t('inf.report.giveBack.title', { name: report?.student?.display_name ?? '' }) }}
          </DialogTitle>
          <DialogDescription>{{ t('inf.report.giveBack.text') }}</DialogDescription>
        </DialogHeader>
        <form class="flex flex-col gap-3" @submit.prevent="giveBack">
          <div class="flex flex-col gap-1">
            <Label for="inf-return-reason">{{ t('inf.report.giveBack.reason') }}</Label>
            <p id="inf-return-warning" class="text-muted-foreground text-sm">
              {{ t('inf.exceptions.privacyWarning') }}
            </p>
            <Textarea
              id="inf-return-reason"
              v-model="reason"
              maxlength="1000"
              required
              aria-describedby="inf-return-warning"
              :aria-invalid="review.errors.value.reason ? 'true' : undefined"
            />
          </div>
          <ActionMessage
            testid="inf-return-message"
            :message="review.failed.value ? review.message.value : ''"
            :failed="review.failed.value"
            :errors="review.errors.value"
          />
          <DialogFooter>
            <Button type="button" variant="outline" @click="returning = false">
              {{ t('inf.common.cancel') }}
            </Button>
            <Button type="submit" :disabled="review.busy.value || reason.trim() === ''">
              {{ t('inf.report.giveBack.confirm') }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>

    <ConfirmDialog
      :open="confirm.open.value"
      :request="confirm.request.value"
      @confirm="confirm.confirm"
      @cancel="confirm.cancel"
    />
    <ConfirmDialog
      :open="leaving.confirm.open.value"
      :request="leaving.confirm.request.value"
      @confirm="leaving.confirm.confirm"
      @cancel="leaving.confirm.cancel"
    />
  </div>
</template>
