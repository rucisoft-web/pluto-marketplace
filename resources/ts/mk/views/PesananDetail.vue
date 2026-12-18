<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get } from '@/api';
import { rp, tgl } from '../fmt';
import { session } from '../session';
import St from '../components/St.vue';
const route = useRoute();
const o = ref<any>(null);
onMounted(async () => { o.value = (await get('orders/' + route.params.code)).order; });
</script>
<template>
  <div v-if="!o" class="muted">Memuat…</div>
  <div v-else class="invoice">
    <div class="row between wrap"><router-link to="/akun/pesanan" class="back">← Pesanan</router-link><button class="btn sm" onclick="window.print()">🖨 Cetak bukti</button></div>
    <div class="card">
      <div class="row between wrap">
        <div><h1 style="margin:0">{{ o.status === 'lunas' ? 'Bukti pembayaran' : 'Rincian pesanan' }}</h1><span class="mono">{{ o.code }}</span></div>
        <St :s="o.status" :t="o.status_label" />
      </div>
      <dl class="kv gap-top">
        <dt>Dibuat</dt><dd>{{ tgl(o.created_at, true) }}</dd>
        <dt v-if="o.paid_at">Dibayar</dt><dd v-if="o.paid_at">{{ tgl(o.paid_at, true) }}</dd>
        <dt>Pembeli</dt><dd>{{ o.billing?.name }}<template v-if="o.billing?.email"> · {{ o.billing.email }}</template></dd>
        <dt v-if="o.school">Atas nama sekolah</dt><dd v-if="o.school">{{ o.school }}<template v-if="o.billing?.npsn"> (NPSN {{ o.billing.npsn }})</template></dd>
        <dt>Metode</dt><dd>{{ o.gateway === 'gratis' ? 'Gratis' : o.gateway === 'simulasi' ? 'Gerbang simulasi' : o.gateway }}<template v-if="o.gateway_ref"> · ref {{ o.gateway_ref }}</template></dd>
      </dl>
      <table class="tbl gap-top">
        <thead><tr><th>Materi</th><th>Versi</th><th>Lisensi (snapshot saat beli)</th><th style="text-align:right">Harga</th></tr></thead>
        <tbody>
          <tr v-for="(i, k) in o.items" :key="k"><td><router-link v-if="i.slug" :to="'/materi/' + i.slug">{{ i.title }}</router-link><span v-else>{{ i.title }}</span></td><td>v{{ i.version }}</td>
            <td class="small"><b>{{ i.license.name }}</b> (versi ketentuan {{ i.license.version }})<br />{{ i.license.summary }}</td><td style="text-align:right">{{ rp(i.amount) }}</td></tr>
          <tr v-if="o.admin_fee"><td colspan="3">Biaya layanan</td><td style="text-align:right">{{ rp(o.admin_fee) }}</td></tr>
          <tr><td colspan="3"><b>Total</b></td><td style="text-align:right"><b>{{ rp(o.total) }}</b></td></tr>
        </tbody>
      </table>
      <p v-if="session.me?.settings.tax_note" class="hint">{{ session.me.settings.tax_note }}</p>
      <div v-if="o.pay_url" class="row gap-top"><router-link :to="o.pay_url" class="btn teal">Lanjutkan pembayaran</router-link></div>
      <template v-if="o.events?.length">
        <h3>Riwayat notifikasi pembayaran</h3>
        <div v-for="e in o.events" :key="e.event_id + e.at" class="small mono">{{ tgl(e.at, true) }} · {{ e.type }} · {{ e.result }}</div>
      </template>
    </div>
  </div>
</template>
