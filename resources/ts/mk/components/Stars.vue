<script setup lang="ts">
defineProps<{ v: number; n?: number }>();
</script>
<template>
  <span class="stars" :title="v + ' dari 5'">{{ '★'.repeat(Math.round(v)) }}{{ '☆'.repeat(5 - Math.round(v)) }}<small>{{ Number(v).toFixed(1).replace('.', ',') }}<template v-if="n !== undefined"> ({{ n }})</template></small></span>
</template>
