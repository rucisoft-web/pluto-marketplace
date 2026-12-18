<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{ rows: any[]; k: string; fmt?: (n: number) => string }>();
const max = computed(() => Math.max(1, ...props.rows.map((r) => Number(r[props.k]) || 0)));
</script>
<template>
  <div class="bars">
    <div v-for="r in rows" :key="r.day" :style="{ height: ((Number(r[k]) || 0) / max) * 100 + '%' }" :data-tip="r.day.slice(5) + ': ' + (fmt ? fmt(r[k]) : r[k])" />
  </div>
</template>
