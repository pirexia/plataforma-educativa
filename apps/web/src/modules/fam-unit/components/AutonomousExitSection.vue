<script setup lang="ts">
/**
 * REQ-PRL-004 / REQ-FAM-UNIT-005 (`1.14c-b`, `REQ-PRL/funcional.md §8`, `CA-PRL-056`). Sección «Salida autónoma» de la
 * ficha de familia, **por alumno**: estado (vigente / retirada / sin autorización = ausencia de fila), tutor que
 * autorizó, vigencia y quién la registró (y quién la retiró). La monta `FamilyUnitDetailView` solo con
 * `salida_autonoma.leer` (`INV-002`); sin el permiso no existe en el DOM ni hace petición alguna.
 *
 * Una sola lectura `GET /autonomous-exit-authorizations?student_person=…` para todos los alumnos de la unidad: **no**
 * escribe auditoría de lectura (`RN-PRL-31`), por eso puede lanzarse al montar (`UI-2` solo limita las lecturas
 * auditadas). El estado `vigente`/`retirada` **no** dice si hoy puede salir (eso solo lo dice la puerta). Tras crear o
 * retirar se recarga la lectura, sin recargar la página. Estado con texto e icono, nunca solo color (WCAG 1.4.1).
 */
import { computed, onMounted, ref } from 'vue'
import { CircleCheck, CircleMinus, CircleX } from '@lucide/vue'
import { useT } from '@/i18n'
import { Button } from '@/components/ui/button'
import ConfirmDialog from '@/components/ConfirmDialog.vue'
import { useDataTableFormatters } from '@/data-table'
import {
  createAutonomousExitAuthorization,
  listAutonomousExitAuthorizations,
  withdrawAutonomousExitAuthorization,
} from '../api'
import { autonomousExitErrorText } from '../composables/autonomousExitErrors'
import { problemDetail } from '../composables/problem'
import { useActions } from '../composables/useActions'
import { usePermissions } from '../composables/usePermissions'
import type {
  AutonomousExitAuthorization,
  CreateAutonomousExitAuthorizationBody,
  FamilyUnitStudent,
  Guardian,
} from '../types'
import ActionNotices from './ActionNotices.vue'
import AutonomousExitFormDialog from './AutonomousExitFormDialog.vue'
import StatusBadge from './StatusBadge.vue'

const props = defineProps<{
  students: FamilyUnitStudent[]
  guardians: Guardian[]
}>()

const t = useT()
const { can } = usePermissions()
const { formatDate, formatDateTime } = useDataTableFormatters()
const actions = useActions()

const canCreate = computed(() => can('salida_autonoma.crear'))
const canUpdate = computed(() => can('salida_autonoma.actualizar'))
const canReadTerms = computed(() => can('texto_legal.leer'))

const rows = ref<AutonomousExitAuthorization[]>([])
const loading = ref(true)
const formOpen = ref(false)
const formStudent = ref<FamilyUnitStudent | null>(null)

async function load(): Promise<void> {
  if (props.students.length === 0) {
    rows.value = []
    loading.value = false

    return
  }

  try {
    const result = await listAutonomousExitAuthorizations({
      student_person: props.students.map((item) => item.student_person).join(','),
      per_page: 100,
    })

    rows.value = result.data
  } catch (err) {
    actions.fail(err)
  } finally {
    loading.value = false
  }
}

onMounted(load)

/** La autorización que cuenta de un alumno: la vigente si existe; si no, la última retirada (`created_at` desc). */
function current(student: FamilyUnitStudent): AutonomousExitAuthorization | null {
  const mine = rows.value.filter((row) => row.student_person === student.student_person)

  return mine.find((row) => row.status === 'vigente') ?? mine[0] ?? null
}

function status(row: AutonomousExitAuthorization | null): 'vigente' | 'retirada' | 'none' {
  return row === null ? 'none' : row.status
}

function statusIcon(value: 'vigente' | 'retirada' | 'none') {
  if (value === 'vigente') return CircleCheck

  return value === 'retirada' ? CircleX : CircleMinus
}

function statusVariant(
  value: 'vigente' | 'retirada' | 'none',
): 'default' | 'secondary' | 'outline' {
  if (value === 'vigente') return 'default'

  return value === 'retirada' ? 'secondary' : 'outline'
}

function personName(name: string | null): string {
  return name === null || name === '' ? t('famUnit.autonomousExit.fields.removedUser') : name
}

function validity(row: AutonomousExitAuthorization): string {
  const from = formatDate(row.valid_from) ?? row.valid_from

  return row.valid_until === null
    ? t('famUnit.autonomousExit.validity.noEnd', { from })
    : t('famUnit.autonomousExit.validity.range', {
        from,
        until: formatDate(row.valid_until) ?? row.valid_until,
      })
}

const newDisabledReason = computed<string | null>(() =>
  canReadTerms.value ? null : t('famUnit.autonomousExit.actions.newDisabledNoTermsRead'),
)

function startCreate(student: FamilyUnitStudent): void {
  actions.clear()
  formStudent.value = student
  formOpen.value = true
}

function save(body: CreateAutonomousExitAuthorizationBody): Promise<unknown> {
  return createAutonomousExitAuthorization(body)
}

async function afterCreate(): Promise<void> {
  actions.clear()
  actions.message.value = t('famUnit.autonomousExit.flash.created')
  await load()
}

async function withdraw(row: AutonomousExitAuthorization): Promise<void> {
  const student = row.student_display_name

  actions.clear()

  const confirmed = await actions.confirmation.ask({
    title: t('famUnit.autonomousExit.confirmWithdraw.title', { student }),
    description: t('famUnit.autonomousExit.confirmWithdraw.description', { student }),
    confirmLabel: t('famUnit.autonomousExit.confirmWithdraw.confirm'),
    destructive: true,
  })

  if (!confirmed) return

  actions.busy.value = true

  try {
    await withdrawAutonomousExitAuthorization(row.public_id)
    actions.message.value = t('famUnit.autonomousExit.flash.withdrawn')
  } catch (err) {
    // Errores de `RN-PRL-23` traducidos por la SPA; el resto, el mensaje del servidor.
    actions.actionError.value =
      autonomousExitErrorText(err, t) ?? problemDetail(err) ?? t('famUnit.errors.unexpected')
  } finally {
    actions.busy.value = false
  }

  await load()
}
</script>

<template>
  <section aria-labelledby="fam-unit-autonomous-exit" class="flex flex-col gap-4">
    <div>
      <h2 id="fam-unit-autonomous-exit" class="text-sm font-semibold">
        {{ t('famUnit.autonomousExit.section.title') }}
      </h2>
      <p class="text-muted-foreground text-sm">{{ t('famUnit.autonomousExit.section.intro') }}</p>
    </div>

    <ActionNotices :message="actions.message.value" :action-error="actions.actionError.value" />

    <p v-if="loading" class="text-muted-foreground text-sm" role="status">
      {{ t('famUnit.autonomousExit.section.loading') }}
    </p>
    <p v-else-if="students.length === 0" class="text-muted-foreground text-sm">
      {{ t('famUnit.autonomousExit.section.noStudents') }}
    </p>

    <ul v-else class="flex flex-col gap-3">
      <li
        v-for="item in students"
        :key="item.public_id"
        class="border-border flex flex-col gap-3 rounded-lg border p-4"
        :data-student="item.student_person"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-sm font-medium">{{ item.display_name }}</h3>
          <StatusBadge
            :text="t(`famUnit.autonomousExit.status.${status(current(item))}`)"
            :icon="statusIcon(status(current(item)))"
            :variant="statusVariant(status(current(item)))"
          />
        </div>

        <dl v-if="current(item)" class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
          <div>
            <dt class="text-muted-foreground">
              {{ t('famUnit.autonomousExit.fields.authorizedBy') }}
            </dt>
            <dd>{{ personName(current(item)!.authorized_by_display_name) }}</dd>
          </div>
          <div>
            <dt class="text-muted-foreground">{{ t('famUnit.autonomousExit.fields.validity') }}</dt>
            <dd>{{ validity(current(item)!) }}</dd>
          </div>
          <div>
            <dt class="text-muted-foreground">
              {{ t('famUnit.autonomousExit.fields.recordedBy') }}
            </dt>
            <dd>{{ personName(current(item)!.recorded_by_display_name) }}</dd>
          </div>
          <template v-if="current(item)!.status === 'retirada'">
            <div>
              <dt class="text-muted-foreground">
                {{ t('famUnit.autonomousExit.fields.withdrawnBy') }}
              </dt>
              <dd>{{ personName(current(item)!.withdrawn_by_display_name) }}</dd>
            </div>
            <div>
              <dt class="text-muted-foreground">
                {{ t('famUnit.autonomousExit.fields.withdrawnAt') }}
              </dt>
              <dd>{{ formatDateTime(current(item)!.withdrawn_at) }}</dd>
            </div>
          </template>
        </dl>

        <div class="flex flex-wrap items-center gap-2">
          <Button
            v-if="canUpdate && current(item)?.status === 'vigente'"
            type="button"
            variant="outline"
            size="sm"
            :disabled="actions.busy.value"
            :aria-label="
              t('famUnit.autonomousExit.actions.withdrawFor', { student: item.display_name })
            "
            @click="withdraw(current(item)!)"
          >
            {{ t('famUnit.autonomousExit.actions.withdraw') }}
          </Button>
          <Button
            v-if="canCreate && current(item)?.status !== 'vigente'"
            type="button"
            size="sm"
            :disabled="newDisabledReason !== null"
            :aria-describedby="newDisabledReason !== null ? 'fam-unit-ae-new-disabled' : undefined"
            :aria-label="t('famUnit.autonomousExit.actions.newFor', { student: item.display_name })"
            @click="startCreate(item)"
          >
            {{ t('famUnit.autonomousExit.actions.new') }}
          </Button>
        </div>
      </li>
    </ul>
    <p
      v-if="canCreate && newDisabledReason !== null"
      id="fam-unit-ae-new-disabled"
      class="text-muted-foreground text-xs"
    >
      {{ newDisabledReason }}
    </p>

    <AutonomousExitFormDialog
      v-if="canCreate && canReadTerms"
      v-model:open="formOpen"
      :student="formStudent"
      :guardians="guardians"
      :save="save"
      @saved="afterCreate"
    />
    <ConfirmDialog
      :open="actions.confirmation.open.value"
      :request="actions.confirmation.request.value"
      @confirm="actions.confirmation.confirm"
      @cancel="actions.confirmation.cancel"
    />
  </section>
</template>
