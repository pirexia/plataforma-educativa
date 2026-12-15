<script setup lang="ts">
/**
 * `/asistencia` (`asistencia.md §9.1`, §2.3 F1/F2; `REQ-ACAD-003`, `CA-ACAD-177`): hoja del día. Las sesiones del horario del
 * usuario en la fecha elegida (no futura) y, con un grupo, su pase diario (solo si el servidor lo alcanza: si no, `404`). La
 * fecha y el grupo viven en la URL (`?date=&group=`: ids públicos, nunca nombres). La siguiente sesión del día de hoy se
 * destaca con texto («Siguiente»), no solo con color. Una lectura al montar y al cambiar fecha o grupo; sin sondeo.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { CalendarDays, ChevronRight } from '@lucide/vue'
import { useT } from '@/i18n'
import { Badge } from '@/components/ui/badge'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { listGroups } from '@/modules/acad/api'
import ErrorState from '@/layouts/components/ErrorState.vue'
import LoadingState from '@/layouts/components/LoadingState.vue'
import EmptyState from '@/layouts/components/EmptyState.vue'
import { getDaySheet } from '../api'
import { localCivilDay, localTime } from '../composables/civilDay'
import { useLoad } from '../composables/useLoad'
import { usePermissions } from '../composables/usePermissions'
import type { DaySheet, DaySheetEntry } from '../types'

const t = useT()
const route = useRoute()
const router = useRouter()
const { can } = usePermissions()

const today = localCivilDay()
const date = ref(
  typeof route.query.date === 'string' && route.query.date ? route.query.date : today,
)
const group = ref(typeof route.query.group === 'string' ? route.query.group : '')

const {
  data: sheet,
  loading,
  error,
  load,
} = useLoad<DaySheet>(() => getDaySheet({ date: date.value, group: group.value || undefined }))

/** Grupos conocidos: los de las sesiones del usuario y, con permiso de estructura, los del curso activo. */
const knownGroups = ref<Map<string, string>>(new Map())

function remember(entries: DaySheetEntry[]): void {
  const next = new Map(knownGroups.value)

  for (const entry of entries) {
    if (entry.group) next.set(entry.group.public_id, entry.group.name)
  }

  knownGroups.value = next
}

watch(sheet, (value) => {
  if (value) remember(value.entries)
})

async function loadStructureGroups(): Promise<void> {
  if (!can('estructura_academica.leer')) return

  try {
    const page = await listGroups({ per_page: 100 })
    const next = new Map(knownGroups.value)

    for (const item of page.data) next.set(item.public_id, item.name)

    knownGroups.value = next
  } catch {
    // Es solo una ayuda para elegir grupo: el servidor decide el ámbito.
  }
}

const groupOptions = computed(() =>
  [...knownGroups.value.entries()]
    .map(([id, name]) => ({ id, name }))
    .sort((a, b) => a.name.localeCompare(b.name)),
)

async function apply(): Promise<void> {
  await router.replace({
    query: { date: date.value, ...(group.value ? { group: group.value } : {}) },
  })
  await load()
}

/** `startsAt` de la primera sesión que aún no ha empezado, solo si la fecha es hoy. */
const nextSessionId = computed<string | null>(() => {
  if (date.value !== today || !sheet.value) return null

  const now = localTime()
  const upcoming = sheet.value.entries.find(
    (entry) =>
      entry.kind === 'sesion' && entry.timetable_session && entry.timetable_session.ends_at > now,
  )

  return upcoming?.timetable_session?.public_id ?? null
})

function isNext(entry: DaySheetEntry): boolean {
  return (
    entry.timetable_session !== null && entry.timetable_session.public_id === nextSessionId.value
  )
}

function title(entry: DaySheetEntry): string {
  if (entry.kind === 'diaria') return `${t('asistencia.day.daily')} · ${entry.group?.name ?? ''}`

  const time = entry.timetable_session
    ? `${entry.timetable_session.starts_at}–${entry.timetable_session.ends_at}`
    : ''

  return `${time} · ${entry.subject?.code ?? ''} · ${entry.group?.name ?? ''}`
}

function rollQuery(entry: DaySheetEntry): Record<string, string> {
  return {
    group: entry.group?.public_id ?? '',
    date: date.value,
    ...(entry.timetable_session ? { session: entry.timetable_session.public_id } : {}),
  }
}

function summary(entry: DaySheetEntry): string {
  if (entry.roll === null) return t('asistencia.day.noRoll')

  const absences = entry.roll.marks.filter((m) => m.type === 'falta').length
  const lates = entry.roll.marks.filter((m) => m.type === 'retraso').length

  return `${t('asistencia.day.hasRoll')}. ${t('asistencia.roll.counter', { absences, lates })}`
}

onMounted(() => {
  void load()
  void loadStructureGroups()
})
</script>

<template>
  <div class="mx-auto flex max-w-3xl flex-col gap-4 px-4 py-6">
    <h1 class="text-lg font-semibold">{{ t('asistencia.day.title') }}</h1>

    <div class="flex flex-wrap items-end gap-3">
      <div class="flex flex-col gap-1">
        <Label for="asistencia-date">{{ t('asistencia.day.date') }}</Label>
        <Input
          id="asistencia-date"
          v-model="date"
          type="date"
          :max="today"
          class="w-44"
          @change="apply"
        />
      </div>
      <div class="flex min-w-0 flex-1 flex-col gap-1">
        <Label for="asistencia-group">{{ t('asistencia.day.group') }}</Label>
        <select
          id="asistencia-group"
          v-model="group"
          class="border-input bg-background flex h-8 w-full min-w-0 rounded-lg border px-2.5 py-1 text-sm outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-3 [@media(any-pointer:coarse)]:min-h-11"
          @change="apply"
        >
          <option value="">{{ t('asistencia.day.groupNone') }}</option>
          <option v-for="option in groupOptions" :key="option.id" :value="option.id">
            {{ option.name }}
          </option>
        </select>
      </div>
    </div>

    <LoadingState v-if="loading" />
    <ErrorState v-else-if="error" :state="error" @retry="load" />
    <EmptyState
      v-else-if="sheet && sheet.entries.length === 0"
      :icon="CalendarDays"
      :title="t('asistencia.day.empty')"
      text=""
    />
    <ul v-else-if="sheet" class="flex flex-col gap-2">
      <li
        v-for="(entry, index) in sheet.entries"
        :key="entry.timetable_session?.public_id ?? `${entry.kind}-${index}`"
      >
        <RouterLink
          :to="{ name: 'attendance-roll', query: rollQuery(entry) }"
          class="border-border hover:bg-muted flex min-h-11 items-center justify-between gap-3 rounded-md border p-3"
          :aria-current="isNext(entry) ? 'true' : undefined"
        >
          <span class="flex min-w-0 flex-col gap-1">
            <span class="font-semibold">{{ title(entry) }}</span>
            <span class="text-muted-foreground text-sm">{{ summary(entry) }}</span>
          </span>
          <span class="flex shrink-0 items-center gap-2">
            <Badge v-if="isNext(entry)" variant="secondary">{{ t('asistencia.day.next') }}</Badge>
            <span class="sr-only">{{ t('asistencia.day.open') }}</span>
            <ChevronRight class="size-4" aria-hidden="true" />
          </span>
        </RouterLink>
      </li>
    </ul>
  </div>
</template>
