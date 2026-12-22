<script setup lang="ts">
/** `REQ-BO-007` (`1.6f-a`): raíz mínima del backoffice; el marco (P-07) y las pantallas cuelgan del *router*. */
</script>

<template>
  <div class="bg-background text-foreground min-h-svh">
    <main id="main-content" class="mx-auto max-w-5xl px-4 py-8">
      <RouterView />
    </main>
  </div>
</template>
