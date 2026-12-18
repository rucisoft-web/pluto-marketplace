<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { rp } from '../fmt';
import { session } from '../session';
import St from '../components/St.vue';
const rows = ref<any[] | null>(null);
const status = ref('');
async function load() { rows.value = await get('admin/products' + (status.value ? '?status=' + status.value : '')); }
onMounted(load);
</script>
<template>
  <div>
    <div class="row between wrap"><h1>Produk</h1>
      <select v-model="status" style="width:auto" @change="load"><option value="">Semua status</option><option v-for="(l, k) in session.me?.labels.product_status" :key="k" :value="k">{{ l }}</option></select></div>
    <table class="tbl"><thead><tr><th>Judul</th><th>Kreator</th><th>Klasifikasi</th><th>Status</th><th>Harga</th><th>Diperoleh</th><th></th></tr></thead>
      <tbody><tr v-for="p in rows || []" :key="p.id"><td>{{ p.title }}</td><td class="small">{{ p.creator }}</td><td class="small">{{ p.tax }}</td><td><St :s="p.status" :t="session.me?.labels.product_status[p.status]" /></td>
        <td>{{ p.published_version_id ? (p.is_free ? 'Gratis' : rp(p.price_min)) : '-' }}</td><td>{{ p.acquisitions }}</td>
        <td class="nowrap"><router-link v-if="p.published_version_id" :to="'/materi/' + p.slug" class="btn xs">Lihat</router-link> <router-link v-if="p.latest_version_id" :to="'/akun/kurasi/' + p.latest_version_id" class="btn xs">Kurasi/moderasi</router-link></td></tr></tbody></table>
  </div>
</template>
