<script setup lang="ts">
/** The logo, painted in the theme's logo color (see .brand-logo). The caller gives the size (132:64). */
import logoUrl from '@/assets/figma/logo.svg'
</script>

<template>
  <span
    role="img"
    :aria-label="$t('app.name')"
    class="brand-logo shrink-0"
    :style="{ '--logo-url': `url(&quot;${logoUrl}&quot;)` }"
  />
</template>
