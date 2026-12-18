<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { confirmBox, errMsg, toast } from '../ui';
import { rp, tgl } from '../fmt';
import { session } from '../session';
import St from '../components/St.vue';
const tab = ref('pesanan');
const rows = ref<any[]>([]);
const events = ref<any[]>([]);
const status = ref('');
const q = ref('');
const sel = ref<any>(null);
const reason = ref('');
async function load() { rows.value = await get('admin/orders?' + new URLSearchParams({ status: status.value, q: q.value })); }
onMounted(async () => { load(); events.value = await get('admin/payment-events'); });
async function open(code: string) { sel.value = await get('admin/orders/' + code); reason.value = ''; }
async function refund() {
  if (!(await confirmBox('Refund pesanan?', 'Hak unduh dicabut dan saldo kreator dikoreksi. Tindakan ini tercatat di audit.', 'Refund', true))) return;
  try { await post('admin/orders/' + sel.value.order.code + '/refund', { reason: reason.value }); toast('Refund diproses.'); sel.value = null; load(); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div>
    <h1>Transaksi</h1>
    <div class="tabs"><button :class="{ on: tab === 'pesanan' }" @click="tab = 'pesanan'">Pesanan</button><button :class="{ on: tab === 'webhook' }" @click="tab = 'webhook'">Notifikasi gateway (webhook)</button></div>
    <template v-if="tab === 'pesanan'">
      <div class="row wrap"><input v-model="q" class="search" placeholder="Kode pesanan" @keyup.enter="load" />
        <select v-model="status" style="width:auto" @change="load"><option value="">Semua</option><option v-for="(l, k) in session.me?.labels.order_status" :key="k" :value="k">{{ l }}</option></select></div>
      <table class="tbl gap-top"><thead><tr><th>Kode</th><th>Pembeli</th><th>Item</th><th>Total</th><th>Status</th><th>Tanggal</th></tr></thead>
        <tbody><tr v-for="o in rows" :key="o.code" style="cursor:pointer" @click="open(o.code)"><td class="mono">{{ o.code }}</td><td>{{ o.buyer }}<div v-if="o.school" class="small muted">{{ o.school }}</div></td><td class="small">{{ o.items }}</td>
          <td>{{ rp(o.total) }}</td><td><St :s="o.status" :t="session.me?.labels.order_status[o.status]" /></td><td class="small">{{ tgl(o.paid_at || o.created_at, true) }}</td></tr></tbody></table>
    </template>
    <template v-else>
      <p class="hint">Setiap notifikasi gateway dicatat dengan <i>event_id</i> unik. Notifikasi berulang ditandai “duplikat” dan tidak memproses pesanan dua kali.</p>
      <table class="tbl"><thead><tr><th>Waktu</th><th>Event</th><th>Pesanan</th><th>Jenis</th><th>Tanda tangan</th><th>Hasil</th></tr></thead>
        <tbody><tr v-for="e in events" :key="e.id"><td class="small">{{ tgl(e.created_at, true) }}</td><td class="mono small">{{ e.event_id }}</td><td class="mono small">{{ e.order?.code }}</td><td>{{ e.type }}</td>
          <td><span class="pill" :class="e.signature_valid ? 'ok' : 'err'">{{ e.signature_valid ? 'sah' : 'tidak sah' }}</span></td><td>{{ e.result }}</td></tr></tbody></table>
    </template>
    <div v-if="sel" class="modal" @click.self="sel = null">
      <div class="modal-box wide">
        <div class="row between"><h3>Pesanan {{ sel.order.code }}</h3><St :s="sel.order.status" /></div>
        <dl class="kv"><dt>Pembeli</dt><dd>{{ sel.order.buyer.name }} · {{ sel.order.buyer.email }}</dd><dt>Sekolah</dt><dd>{{ sel.order.school?.name || '-' }}</dd>
          <dt>Total</dt><dd>{{ rp(sel.order.total) }} (admin {{ rp(sel.order.admin_fee) }})</dd><dt>Gateway</dt><dd>{{ sel.order.gateway }} · {{ sel.order.gateway_ref }}</dd><dt>Dibayar</dt><dd>{{ tgl(sel.order.paid_at, true) }}</dd></dl>
        <h3>Item (snapshot)</h3>
        <div v-for="i in sel.order.items" :key="i.id" class="version"><b>{{ i.title }}</b> v{{ i.version_label }} · {{ i.license_snapshot.name }} (v{{ i.license_snapshot.version }}) · {{ rp(i.amount) }} · komisi {{ i.commission_rate }}%<span v-if="i.entitlement" class="pill">hak {{ i.entitlement.code }} · {{ i.entitlement.status }}</span></div>
        <h3>Webhook</h3>
        <div v-for="e in sel.order.events" :key="e.id" class="small mono">{{ tgl(e.created_at, true) }} · {{ e.event_id }} · {{ e.type }} · {{ e.result }}</div>
        <h3>Audit</h3>
        <div v-for="a in sel.audit" :key="a.id" class="small">{{ tgl(a.created_at, true) }} · {{ a.action }} · {{ a.actor?.name || 'Sistem' }}</div>
        <div v-if="sel.order.status === 'lunas' && sel.order.total > 0" class="form sub gap-top">
          <b>Refund</b><input v-model="reason" placeholder="Alasan refund (wajib)" style="margin:6px 0" /><button class="btn danger sm" @click="refund">Proses refund</button>
        </div>
        <div class="row end gap-top"><button class="btn" @click="sel = null">Tutup</button></div>
      </div>
    </div>
  </div>
</template>
