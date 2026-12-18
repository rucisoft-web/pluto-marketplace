<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { errMsg, toast } from '../ui';
import { rp, tgl } from '../fmt';
import Bars from '../components/Bars.vue';
import St from '../components/St.vue';

const days = ref(30);
const s = ref<any>(null);
const l = ref<any>(null);
const amount = ref(0);
async function load() {
  [s.value, l.value] = await Promise.all([get('creator/sales?days=' + days.value), get('creator/ledger')]);
  amount.value = Math.floor((l.value.balance.available || 0) / 1000) * 1000;
}
onMounted(load);
async function payout() {
  try { await post('creator/payouts', { amount: amount.value }); toast('Pencairan diajukan. Admin akan memproses transfer.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
const KIND: Record<string, string> = { penjualan: 'Penjualan', komisi: 'Komisi platform', biaya_bayar: 'Biaya pembayaran', refund: 'Pengembalian dana', pencairan: 'Pencairan', koreksi: 'Koreksi' };
</script>
<template>
  <div v-if="!s" class="muted">Memuat…</div>
  <div v-else>
    <div class="row between wrap"><h1>Penjualan & saldo</h1>
      <select v-model.number="days" style="width:auto" @change="load"><option :value="7">7 hari</option><option :value="30">30 hari</option><option :value="90">90 hari</option><option :value="365">1 tahun</option></select></div>
    <div class="stat-row">
      <div class="stat"><b>{{ s.totals.views }}</b><span>dilihat</span></div>
      <div class="stat"><b>{{ s.totals.previews }}</b><span>dicoba (pratinjau)</span></div>
      <div class="stat"><b>{{ s.totals.acquisitions }}</b><span>diperoleh</span></div>
      <div class="stat"><b>{{ s.totals.refunds }}</b><span>refund</span></div>
      <div class="stat"><b>{{ rp(s.totals.revenue) }}</b><span>penjualan kotor</span></div>
    </div>
    <div class="card"><b>Penjualan harian</b><Bars :rows="s.series" k="revenue" :fmt="rp" /><b class="small">Dicoba per hari</b><Bars :rows="s.series" k="previews" /></div>

    <h2>Saldo</h2>
    <div class="stat-row">
      <div class="stat"><b>{{ rp(l.balance.available) }}</b><span>dapat dicairkan</span></div>
      <div class="stat"><b>{{ rp(l.balance.pending) }}</b><span>tertahan {{ s.settings.hold_days }} hari</span></div>
      <div class="stat"><b>{{ rp(l.balance.commission) }}</b><span>komisi platform ({{ s.settings.commission_percent }}%)</span></div>
      <div class="stat"><b>{{ rp(l.balance.paid_out) }}</b><span>sudah dicairkan</span></div>
      <div class="stat"><b>{{ rp(l.balance.in_process) }}</b><span>sedang diproses</span></div>
    </div>
    <div class="card row wrap">
      <span>Ajukan pencairan (minimal {{ rp(s.settings.payout_minimum) }}):</span>
      <input v-model.number="amount" type="number" step="1000" style="width:180px" />
      <button class="btn teal" :disabled="amount < s.settings.payout_minimum || amount > l.balance.available" @click="payout">Ajukan pencairan</button>
      <router-link to="/akun/profil-kreator" class="small">Atur rekening</router-link>
    </div>

    <h2>Per materi</h2>
    <table class="tbl">
      <thead><tr><th>Materi</th><th>Dilihat</th><th>Dicoba</th><th>Diperoleh</th><th>Berbayar</th><th>Refund</th><th>Pendapatan</th></tr></thead>
      <tbody><tr v-for="p in s.products" :key="p.id"><td><router-link :to="'/akun/karya/' + p.id">{{ p.title }}</router-link></td><td>{{ p.views }}</td><td>{{ p.previews }}</td><td>{{ p.acquisitions }}</td><td>{{ p.paid }}</td><td>{{ p.refunds }}</td><td>{{ rp(p.revenue) }}</td></tr></tbody>
    </table>

    <h2>Pencairan</h2>
    <div v-if="!l.payouts.length" class="empty">Belum ada pencairan.</div>
    <table v-else class="tbl"><thead><tr><th>Kode</th><th>Jumlah</th><th>Rekening</th><th>Status</th><th>Referensi</th><th>Tanggal</th></tr></thead>
      <tbody><tr v-for="p in l.payouts" :key="p.id"><td class="mono">{{ p.code }}</td><td>{{ rp(p.amount) }}</td><td class="small">{{ p.bank?.bank }} {{ p.bank?.account }}</td><td><St :s="p.status" /></td><td class="small">{{ p.reference || p.note || '-' }}</td><td class="small">{{ tgl(p.created_at) }}<template v-if="p.processed_at"> → {{ tgl(p.processed_at) }}</template></td></tr></tbody></table>

    <h2>Buku besar</h2>
    <table class="tbl"><thead><tr><th>Tanggal</th><th>Jenis</th><th>Keterangan</th><th style="text-align:right">Jumlah</th><th>Tersedia</th></tr></thead>
      <tbody><tr v-for="x in l.ledger" :key="x.id"><td class="small">{{ tgl(x.created_at, true) }}</td><td>{{ KIND[x.kind] || x.kind }}</td><td class="small">{{ x.note }}</td><td style="text-align:right" :style="{ color: x.amount < 0 ? '#9B2121' : '#12683B' }">{{ rp(x.amount) }}</td><td class="small">{{ x.available_at ? tgl(x.available_at) : '-' }}</td></tr></tbody></table>
  </div>
</template>
