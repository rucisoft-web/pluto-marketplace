<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { tgl } from '../fmt';
import St from '../components/St.vue';
const tab = ref('audit');
const audit = ref<any[]>([]);
const dl = ref<any[]>([]);
const action = ref('');
async function load() { audit.value = await get('admin/audit' + (action.value ? '?action=' + action.value : '')); }
onMounted(async () => { load(); dl.value = await get('admin/downloads'); });
</script>
<template>
  <div>
    <h1>Audit & unduhan</h1>
    <div class="tabs"><button :class="{ on: tab === 'audit' }" @click="tab = 'audit'">Jejak audit</button><button :class="{ on: tab === 'unduh' }" @click="tab = 'unduh'">Log unduhan</button></div>
    <template v-if="tab === 'audit'">
      <div class="row"><input v-model="action" class="search" placeholder="Filter aksi (mis. kurasi, unduh, akses_ditolak)" @keyup.enter="load" /><button class="btn" @click="load">Filter</button></div>
      <table class="tbl gap-top"><thead><tr><th>Waktu</th><th>Aksi</th><th>Pelaku</th><th>Objek</th><th>Data</th><th>IP</th></tr></thead>
        <tbody><tr v-for="a in audit" :key="a.id"><td class="small nowrap">{{ tgl(a.at, true) }}</td><td><code>{{ a.action }}</code></td><td class="small">{{ a.actor }}</td><td class="small">{{ a.subject }}</td>
          <td class="small mono" style="max-width:380px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" :title="JSON.stringify(a.data)">{{ a.data ? JSON.stringify(a.data) : '' }}</td><td class="small">{{ a.ip }}</td></tr></tbody></table>
    </template>
    <table v-else class="tbl"><thead><tr><th>Waktu</th><th>Pengguna</th><th>Materi</th><th>Jenis</th><th>Hasil</th><th>IP</th></tr></thead>
      <tbody><tr v-for="x in dl" :key="x.id"><td class="small">{{ tgl(x.at, true) }}</td><td>{{ x.user }}</td><td>{{ x.product }}</td><td>{{ x.kind }}</td><td><St :s="x.result" /><div v-if="x.reason" class="small muted">{{ x.reason }}</div></td><td class="small">{{ x.ip }}</td></tr></tbody></table>
  </div>
</template>
