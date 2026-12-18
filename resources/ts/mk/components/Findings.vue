<script setup lang="ts">
import { computed } from 'vue';
const props = defineProps<{ v: any }>();
const f = computed(() => props.v?.findings || []);
const errs = computed(() => f.value.filter((x: any) => x.level === 'error').length);
const warns = computed(() => f.value.filter((x: any) => x.level === 'peringatan').length);
</script>
<template>
  <div v-if="v" class="findings">
    <div class="find-sum">
      <span class="pill" :class="v.passed ? 'ok' : 'err'">{{ v.passed ? '✅ Validasi otomatis lulus' : '❌ Validasi otomatis gagal' }}</span>
      <span v-if="errs" class="pill err">{{ errs }} galat</span><span v-if="warns" class="pill warn">{{ warns }} peringatan</span>
    </div>
    <div v-for="(x, i) in f" :key="i" class="finding" :class="x.level">
      <span>{{ x.level === 'error' ? '⛔' : x.level === 'peringatan' ? '⚠️' : 'ℹ️' }}</span>
      <span class="grow">{{ x.message }}<span v-if="x.path" class="small muted mono"> · {{ x.path }}</span></span>
      <span class="small muted mono">{{ x.code }}</span>
    </div>
  </div>
</template>
