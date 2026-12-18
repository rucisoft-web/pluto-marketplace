<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post } from '@/api';
import { errMsg, toast } from '../ui';
import { rp, tgl } from '../fmt';
import St from '../components/St.vue';
const rows = ref<any[]>([]);
const ref_ = ref<Record<number, string>>({});
async function load() { rows.value = await get('admin/payouts'); }
onMounted(load);
async function act(p: any, status: string) {
  try { await post('admin/payouts/' + p.id, { status, reference: ref_.value[p.id], note: status === 'gagal' ? 'Rekening tidak valid / transfer gagal.' : null }); toast('Pencairan diperbarui.'); load(); } catch (e) { toast(errMsg(e), 'err'); }
}
</script>
<template>
  <div>
    <h1>Pencairan dana kreator</h1>
    <div v-if="!rows.length" class="empty">Belum ada permintaan pencairan.</div>
    <table v-else class="tbl"><thead><tr><th>Kode</th><th>Kreator</th><th>Jumlah</th><th>Rekening</th><th>Saldo tersedia</th><th>Status</th><th>Tindakan</th></tr></thead>
      <tbody><tr v-for="p in rows" :key="p.id"><td class="mono">{{ p.code }}<div class="small muted">{{ tgl(p.created_at) }}</div></td><td>{{ p.creator_name }}</td><td><b>{{ rp(p.amount) }}</b></td>
        <td class="small">{{ p.bank_snapshot?.bank }} · {{ p.bank_snapshot?.name }} · {{ p.bank_snapshot?.account }}</td><td class="small">{{ rp(p.balance.available) }}</td><td><St :s="p.status" /><div v-if="p.reference" class="small mono">{{ p.reference }}</div></td>
        <td><template v-if="['diminta', 'diproses'].includes(p.status)">
          <button v-if="p.status === 'diminta'" class="btn xs" @click="act(p, 'diproses')">Proses</button>
          <input v-model="ref_[p.id]" placeholder="No. referensi transfer" style="min-height:30px;margin:4px 0" />
          <button class="btn xs teal" @click="act(p, 'ditransfer')">Tandai ditransfer</button> <button class="btn xs danger" @click="act(p, 'gagal')">Gagal</button></template></td></tr></tbody></table>
  </div>
</template>
