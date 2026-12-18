<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { get } from '@/api';
import { tgl } from '../fmt';
import St from '../components/St.vue';
const router = useRouter();
const rows = ref<any[] | null>(null);
const status = ref('');
async function load() { rows.value = await get('cases' + (status.value ? '?status=' + status.value : '')); }
onMounted(load);
const KINDS: Record<string, string> = { hak_cipta: 'Hak cipta', mutu: 'Mutu/isi', paket_rusak: 'Paket rusak', ulasan: 'Ulasan', transaksi: 'Transaksi', lainnya: 'Lainnya' };
</script>
<template>
  <div>
    <div class="row between wrap"><h1>Aduan & moderasi</h1>
      <select v-model="status" style="width:auto" @change="load"><option value="">Semua status</option><option value="baru">Baru</option><option value="diproses">Diproses</option><option value="selesai">Selesai</option><option value="ditolak">Ditolak</option></select></div>
    <div v-if="rows && !rows.length" class="empty">Tidak ada aduan.</div>
    <table v-if="rows?.length" class="tbl">
      <thead><tr><th>Kode</th><th>Jenis</th><th>Materi</th><th>Pelapor</th><th>Status</th><th>Ditangani</th><th>Masuk</th></tr></thead>
      <tbody><tr v-for="c in rows" :key="c.id" style="cursor:pointer" @click="router.push('/akun/aduan/' + c.id)">
        <td class="mono">{{ c.code }}</td><td>{{ KINDS[c.kind] || c.kind }}</td><td>{{ c.product?.title }} <St v-if="c.product" :s="c.product.status" /></td>
        <td class="small">{{ c.reporter }}</td><td><St :s="c.status" /></td><td class="small">{{ c.handler || '-' }}</td><td class="small">{{ tgl(c.created_at) }}</td></tr></tbody>
    </table>
  </div>
</template>
