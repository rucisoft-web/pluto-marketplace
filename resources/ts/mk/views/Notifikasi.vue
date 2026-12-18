<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { session } from '../session';
import { tgl } from '../fmt';
const rows = ref<any[] | null>(null);
onMounted(async () => {
  rows.value = await get('notifications');
  if (session.me?.unread) { await post('notifications/read'); session.me.unread = 0; }
});
</script>
<template>
  <div>
    <h1>Notifikasi</h1>
    <div v-if="!rows" class="muted">Memuat…</div>
    <div v-else-if="!rows.length" class="empty">Belum ada notifikasi.</div>
    <div v-for="n in rows || []" :key="n.id" class="list-row" :style="{ background: n.read_at ? '#fff' : '#F3F8FF' }">
      <div class="grow"><b>{{ n.title }}</b><div v-if="n.body" class="small">{{ n.body }}</div><div class="small muted">{{ tgl(n.created_at, true) }}</div></div>
      <router-link v-if="n.url" :to="n.url" class="btn sm">Buka</router-link>
    </div>
  </div>
</template>
