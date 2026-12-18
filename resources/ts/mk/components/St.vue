<script setup lang="ts">
defineProps<{ s: string; t?: string }>();
</script>
<template><span class="badge" :class="'s-' + s">{{ t || s }}</span></template>
