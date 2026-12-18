<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post } from '@/api';
import { errMsg, toast } from '../ui';
import { rp, tgl } from '../fmt';
import St from '../components/St.vue';

const route = useRoute();
const router = useRouter();
const o = ref<any>(null);
const busy = ref(false);
const lastEvent = ref('');
const log = ref<{ t: string; text: string; ok: boolean }[]>([]);
const code = String(route.params.code);
async function load() { try { o.value = (await get('orders/' + code)).order; } catch (e) { toast(errMsg(e), 'err'); } }
onMounted(load);
async function send(status: 'paid' | 'failed' | 'expired', resend = false) {
  busy.value = true;
  try {
    const r = await post('bayar/simulasi/' + code, { status, event_id: resend ? lastEvent.value : undefined });
    lastEvent.value = r.event_id;
    o.value = r.order;
    log.value.unshift({ t: new Date().toLocaleTimeString('id-ID'), text: `Webhook ${r.event_id.slice(0, 16)}… → ${r.webhook.message}${r.webhook.result ? " (" + r.webhook.result + ")" : ""}`, ok: r.webhook.status < 300 });
    if (r.order.status === 'lunas' && !resend) toast('Pembayaran berhasil. Materi sudah ada di Pustaka.');
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
async function cancel() { await post('orders/' + code + '/cancel'); load(); }
</script>
<template>
  <div v-if="!o" class="center-fill muted">Memuat pesanan…</div>
  <div v-else class="pay-sim">
    <header><b>💳 Gerbang Pembayaran (Simulasi)</b><span class="small">Mode uji coba · tidak ada uang sungguhan</span></header>
    <div class="in">
      <div class="row between"><span class="muted">Pesanan</span><b class="mono">{{ o.code }}</b></div>
      <div class="row between"><span class="muted">Status</span><St :s="o.status" :t="o.status_label" /></div>
      <div v-for="it in o.items" :key="it.title" class="version" style="margin-top:12px">
        <div class="grow"><b>{{ it.title }}</b><div class="small muted">v{{ it.version }} · {{ it.license.name }}</div></div><b>{{ rp(it.amount) }}</b>
      </div>
      <div v-if="o.admin_fee" class="row between small"><span>Biaya layanan</span><span>{{ rp(o.admin_fee) }}</span></div>
      <div class="row between" style="font-size:22px;margin:10px 0"><b>Total</b><b>{{ rp(o.total) }}</b></div>
      <p v-if="o.status === 'menunggu'" class="hint">Bayar sebelum {{ tgl(o.expires_at, true) }}. Pada versi produksi halaman ini diganti gerbang pembayaran sungguhan (virtual account, QRIS, e-wallet) melalui adaptor yang sama.</p>
      <div v-if="o.status === 'menunggu'" class="col">
        <button class="btn teal lg" :disabled="busy" @click="send('paid')">✅ Simulasikan pembayaran berhasil</button>
        <div class="row"><button class="btn grow" :disabled="busy" @click="send('failed')">❌ Pembayaran gagal</button><button class="btn grow" :disabled="busy" @click="send('expired')">⌛ Kedaluwarsa</button></div>
        <button class="link small" @click="cancel">Batalkan pesanan</button>
      </div>
      <div v-else-if="o.status === 'lunas'" class="col">
        <div class="notice ok">Pembayaran diterima {{ tgl(o.paid_at, true) }}. Hak unduh sudah aktif.</div>
        <button class="btn primary lg" @click="router.push('/akun/pustaka')">Buka Pustaka & unduh</button>
        <button v-if="lastEvent" class="btn sm" :disabled="busy" @click="send('paid', true)">🔁 Kirim ulang notifikasi yang sama (uji idempotensi)</button>
        <router-link :to="'/akun/pesanan/' + o.code" class="link small">Lihat bukti pembayaran</router-link>
      </div>
      <div v-else class="notice warn">Pesanan berstatus {{ o.status_label }}. Silakan buat pesanan baru dari halaman materi.</div>
      <div v-if="log.length" class="gap-top">
        <b class="small">Log notifikasi gateway</b>
        <div v-for="(l, i) in log" :key="i" class="small mono" :style="{ color: l.ok ? '#12683B' : '#9B2121' }">{{ l.t }} · {{ l.text }}</div>
      </div>
    </div>
  </div>
</template>
