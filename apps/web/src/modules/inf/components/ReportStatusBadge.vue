<script setup lang="ts">
/** Estado de un informe: texto e icono, nunca solo color (`funcional.md §13.7.2` punto 15). */
import { Archive, CheckCheck, CircleCheck, Clock, FilePen } from '@lucide/vue'
import { Badge } from '@/components/ui/badge'
import { useT } from '@/i18n'
import type { ReportStatus } from '../types'

defineProps<{ status: ReportStatus }>()

const t = useT()

const ICONS = {
  borrador: FilePen,
  pendiente_validacion: Clock,
  validado: CheckCheck,
  publicado: CircleCheck,
  sustituido: Archive,
} as const
</script>

<template>
  <Badge :variant="status === 'publicado' ? 'default' : 'secondary'">
    <component :is="ICONS[status]" aria-hidden="true" />
    {{ t(`inf.reportStatus.${status}`) }}
  </Badge>
</template>
