<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { get } from '@/api';
import { session } from '../session';
import { rp } from '../fmt';

const me = computed(() => session.me!.user!);
const d = ref<any>({});
onMounted(async () => {
  const tasks: Promise<any>[] = [get('me/entitlements').then((r) => (d.value.ents = r)), get('orders').then((r) => (d.value.orders = r))];
  if (me.value.is_creator) tasks.push(get('creator/products').then((r) => (d.value.products = r)), get('creator/sales?days=30').then((r) => (d.value.sales = r)));
  if (me.value.is_curator) tasks.push(get('curation').then((r) => (d.value.cur = r)));
  if (me.value.is_admin) tasks.push(get('admin/overview').then((r) => (d.value.admin = r)));
  if (me.value.is_school_buyer) tasks.push(get('school').then((r) => (d.value.school = r)));
  await Promise.allSettled(tasks);
});
const pending = computed(() => (d.value.orders || []).filter((o: any) => o.status === 'menunggu'));
</script>
<template>
  <div>
    <h1>Halo, {{ me.name.split(',')[0] }} 👋</h1>
    <p class="muted">{{ me.role_label }}<template v-if="me.school"> · {{ me.school.name }}</template></p>
    <div v-for="o in pending" :key="o.code" class="notice warn">Pesanan <b>{{ o.code }}</b> ({{ rp(o.total) }}) menunggu pembayaran. <router-link :to="'/bayar/simulasi/' + o.code">Bayar sekarang</router-link></div>

    <template v-if="me.is_admin && d.admin">
      <h2>Marketplace (30 hari)</h2>
      <div class="stat-row">
        <router-link to="/akun/admin/produk" class="stat link-card"><b>{{ d.admin.counts.products_live }}</b><span>materi tayang</span></router-link>
        <router-link to="/akun/kurasi" class="stat link-card"><b>{{ d.admin.counts.in_curation }}</b><span>menunggu kurasi</span></router-link>
        <div class="stat"><b>{{ rp(d.admin.counts.revenue_30) }}</b><span>transaksi lunas</span></div>
        <router-link to="/akun/admin/pencairan" class="stat link-card"><b>{{ d.admin.counts.payouts_pending }}</b><span>pencairan diminta</span></router-link>
        <router-link to="/akun/aduan" class="stat link-card"><b>{{ d.admin.counts.cases_open }}</b><span>aduan terbuka</span></router-link>
        <router-link to="/akun/admin/pengguna" class="stat link-card"><b>{{ d.admin.counts.creators_pending }}</b><span>kreator menunggu verifikasi</span></router-link>
      </div>
    </template>

    <template v-if="me.is_curator && d.cur && !me.is_admin">
      <h2>Kurasi</h2>
      <div class="stat-row">
        <router-link to="/akun/kurasi" class="stat link-card"><b>{{ d.cur.counts.kurasi }}</b><span>menunggu kurasi</span></router-link>
        <router-link to="/akun/aduan" class="stat link-card"><b>{{ d.cur.counts.cases_open }}</b><span>aduan terbuka</span></router-link>
        <div class="stat"><b>{{ d.cur.counts.live }}</b><span>materi tayang</span></div>
        <div class="stat"><b>{{ d.cur.counts.suspended }}</b><span>ditangguhkan/ditarik</span></div>
      </div>
    </template>

    <template v-if="me.is_creator && d.products">
      <div class="section-t"><h2>Karya saya</h2><router-link to="/akun/karya" class="btn teal sm">＋ Unggah karya</router-link></div>
      <div class="stat-row">
        <div class="stat"><b>{{ d.products.filter((p: any) => p.status === 'tayang').length }}</b><span>tayang</span></div>
        <div class="stat"><b>{{ d.products.filter((p: any) => ['kurasi'].includes(p.status) || p.latest?.status === 'kurasi').length }}</b><span>dalam kurasi</span></div>
        <div class="stat"><b>{{ d.products.filter((p: any) => ['draf', 'revisi'].includes(p.status)).length }}</b><span>draf / revisi</span></div>
        <router-link v-if="d.sales" to="/akun/penjualan" class="stat link-card"><b>{{ rp(d.sales.totals.revenue) }}</b><span>penjualan 30 hari</span></router-link>
        <router-link v-if="d.sales" to="/akun/penjualan" class="stat link-card"><b>{{ rp(d.sales.balance.available) }}</b><span>saldo dapat dicairkan</span></router-link>
      </div>
      <div v-for="p in d.products.filter((x: any) => x.status === 'revisi' || x.latest?.status === 'revisi' || x.latest?.status === 'validasi_gagal')" :key="p.id" class="notice warn">
        <b>{{ p.title }}</b> perlu perbaikan ({{ p.latest?.status_label }}). <router-link :to="'/akun/karya/' + p.id">Buka</router-link>
      </div>
    </template>

    <template v-if="me.is_school_buyer && d.school">
      <div class="section-t"><h2>{{ d.school.school.name }}</h2><router-link to="/akun/sekolah" class="btn sm">Kelola sekolah</router-link></div>
      <div class="stat-row">
        <div class="stat"><b>{{ d.school.licenses.length }}</b><span>lisensi sekolah</span></div>
        <div class="stat"><b>{{ d.school.devices.length }}</b><span>IFP tercatat</span></div>
        <div class="stat"><b>{{ d.school.teachers.length }}</b><span>guru</span></div>
        <router-link to="/akun/sekolah" class="stat link-card"><b>{{ d.school.needs.filter((n: any) => n.status === 'baru').length }}</b><span>usulan guru baru</span></router-link>
      </div>
    </template>

    <h2>Pustaka</h2>
    <div class="stat-row">
      <router-link to="/akun/pustaka" class="stat link-card"><b>{{ d.ents?.length ?? '…' }}</b><span>materi dapat diunduh</span></router-link>
      <router-link to="/akun/pesanan" class="stat link-card"><b>{{ d.orders?.length ?? '…' }}</b><span>pesanan</span></router-link>
      <router-link to="/katalog" class="stat link-card"><b>🔎</b><span>Cari materi di katalog</span></router-link>
    </div>
    <div class="notice">Baru di Pluto Marketplace? Baca <router-link to="/panduan">Panduan bergambar</router-link> untuk peran Anda.</div>
  </div>
</template>
