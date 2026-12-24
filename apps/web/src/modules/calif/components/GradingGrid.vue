<script setup lang="ts">
/**
 * `interfaz-1.16-d.md §6.6`, `§6.7` (`RN-CORE-53`, `OPEN-CALIF-50` = A): **la** rejilla de edición de `calif`, para las
 * calificaciones y para las notas por elemento (mismo componente, distintas columnas). Es una tabla de controles de
 * formulario, no un `role="grid"`: `Tab` sigue el orden de lectura. En un campo con `data-grid-row`, `Enter` y flecha
 * abajo pasan a la fila siguiente, `Mayús+Enter` y flecha arriba a la anterior, y `Esc` pide restaurar el valor; en un
 * `select` las flechas conservan su función.
 *
 * Por debajo de `md` cada fila es una tarjeta (una sola presentación en el DOM: girar el dispositivo no pierde nada).
 * Con `activeColumn` solo se ve esa columna en móvil (notas por elemento, «un elemento cada vez»).
 */
import { ref } from 'vue'
import {
  Table,
  TableBody,
  TableCaption,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

export interface GradingColumn {
  id: string
  label: string
}

export interface GradingRow {
  id: string
  name: string
}

const props = defineProps<{
  caption: string
  rowLabel: string
  columns: GradingColumn[]
  rows: GradingRow[]
  activeColumn?: string
}>()

const emit = defineEmits<{ restore: [row: string, column: string] }>()

const root = ref<HTMLElement>()

function onKeydown(event: KeyboardEvent): void {
  const target = event.target as HTMLElement
  const row = target.dataset.gridRow
  const column = target.dataset.gridColumn

  if (row === undefined || column === undefined) return

  if (event.key === 'Escape') {
    event.preventDefault()
    emit('restore', row, column)

    return
  }

  if (target.tagName === 'SELECT') return

  const step =
    event.key === 'ArrowDown' || (event.key === 'Enter' && !event.shiftKey)
      ? 1
      : event.key === 'ArrowUp' || (event.key === 'Enter' && event.shiftKey)
        ? -1
        : 0

  if (step === 0) return

  event.preventDefault()

  const fields = [...(root.value?.querySelectorAll<HTMLElement>('[data-grid-row]') ?? [])].filter(
    (field) => field.dataset.gridColumn === column,
  )

  fields[fields.indexOf(target) + step]?.focus()
}

const hiddenOnMobile = (column: string): boolean =>
  props.activeColumn !== undefined && column !== props.activeColumn
</script>

<template>
  <div ref="root" data-slot="calif-grading-grid" @keydown="onKeydown">
    <Table role="table" class="max-md:block">
      <TableCaption class="sr-only">{{ caption }}</TableCaption>
      <TableHeader class="max-md:sr-only">
        <TableRow role="row">
          <TableHead scope="col" role="columnheader">{{ rowLabel }}</TableHead>
          <TableHead v-for="column in columns" :key="column.id" scope="col" role="columnheader">
            {{ column.label }}
          </TableHead>
        </TableRow>
      </TableHeader>
      <TableBody class="max-md:flex max-md:flex-col max-md:gap-3">
        <TableRow
          v-for="row in rows"
          :key="row.id"
          role="row"
          :data-row="row.id"
          class="max-md:border-border max-md:block max-md:rounded-lg max-md:border max-md:p-2"
        >
          <th scope="row" role="rowheader" class="p-2 text-left align-top font-medium max-md:block">
            {{ row.name }}
          </th>
          <TableCell
            v-for="column in columns"
            :key="column.id"
            role="cell"
            :data-column="column.id"
            class="align-top max-md:block max-md:whitespace-normal"
            :class="{ 'max-md:hidden': hiddenOnMobile(column.id) }"
          >
            <span aria-hidden="true" class="text-muted-foreground block text-xs md:hidden">
              {{ column.label }}
            </span>
            <slot name="cell" :row="row" :column="column" />
          </TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
