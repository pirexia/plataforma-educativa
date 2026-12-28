<script setup lang="ts">
/** Resultado de una acción en una región viva: el motivo se ve junto a la acción (`CA-INF-138`). */
defineProps<{
  message: string
  failed: boolean
  errors?: Record<string, string[]>
  testid: string
}>()
</script>

<template>
  <div :data-testid="testid" class="min-h-5 text-sm" :role="failed ? 'alert' : 'status'">
    <p :class="failed ? 'text-destructive' : ''">{{ message }}</p>
    <ul v-if="errors && Object.keys(errors).length > 0" class="text-destructive list-disc pl-5">
      <template v-for="(list, field) in errors" :key="field">
        <li v-for="text in list" :key="text">{{ text }}</li>
      </template>
    </ul>
  </div>
</template>
