<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get } from '@/api';
import { rp, tgl } from '../fmt';
import St from '../components/St.vue';
const rows = ref<any[] | null>(null);
onMounted(async () => { rows.value = await get('orders'); });
</script>
<template>
  <div>
    <h1>Pesanan</h1>
    <div v-if="!rows" class="muted">Memuat…</div>
    <div v-else-if="!rows.length" class="empty">Belum ada pesanan.</div>
    <table v-else class="tbl">
      <thead><tr><th>Kode</th><th>Materi</th><th>Lisensi</th><th>Total</th><th>Status</th><th>Tanggal</th><th></th></tr></thead>
      <tbody>
        <tr v-for="o in rows" :key="o.code">
          <td class="mono">{{ o.code }}</td>
          <td>{{ o.items.map((i: any) => i.title).join(', ') }}<div v-if="o.school" class="small muted">{{ o.school }}</div></td>
          <td class="small">{{ o.items.map((i: any) => i.license.name).join(', ') }}</td>
          <td><b>{{ o.total ? rp(o.total) : 'Gratis' }}</b></td>
          <td><St :s="o.status" :t="o.status_label" /></td>
          <td class="small">{{ tgl(o.created_at, true) }}</td>
          <td class="nowrap"><router-link v-if="o.pay_url" :to="o.pay_url" class="btn teal sm">Bayar</router-link> <router-link :to="'/akun/pesanan/' + o.code" class="btn sm">Detail</router-link></td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
