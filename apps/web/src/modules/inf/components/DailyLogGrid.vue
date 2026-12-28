<script setup lang="ts">
/**
 * `funcional.md §13.6.2` punto 5 (`OPEN-INF-22` = A, `RN-CORE-53`): rejilla alumno × anotación, con el patrón de la rejilla de
 * calificaciones: tabla de controles y, por debajo de `md`, tarjetas; una sola presentación en el DOM.
 */
import {
  Table,
  TableBody,
  TableCaption,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'

export interface DailyLogColumn {
  id: string
  label: string
}

export interface DailyLogRow {
  id: string
  name: string
}

defineProps<{
  caption: string
  rowLabel: string
  columns: DailyLogColumn[]
  rows: DailyLogRow[]
}>()
</script>

<template>
  <div data-slot="inf-daily-grid">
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
            <slot name="header" :row="row">{{ row.name }}</slot>
          </th>
          <TableCell
            v-for="column in columns"
            :key="column.id"
            role="cell"
            :data-column="column.id"
            class="align-top whitespace-normal max-md:block"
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
