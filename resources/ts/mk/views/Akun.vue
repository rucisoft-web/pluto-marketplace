<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import { session } from '../session';

const route = useRoute();
const me = computed(() => session.me!.user!);
type L = { to: string; t: string; n?: number };
const groups = computed(() => {
  const g: { title: string; links: L[] }[] = [];
  g.push({ title: 'Akun', links: [{ to: '/akun', t: '🏠 Beranda' }, { to: '/akun/pustaka', t: '📚 Pustaka & unduhan' }, { to: '/akun/pesanan', t: '🧾 Pesanan' }, { to: '/akun/koleksi', t: '⭐ Favorit & kebutuhan' }, { to: '/akun/notifikasi', t: '🔔 Notifikasi', n: session.me?.unread || 0 }, { to: '/akun/profil', t: '👤 Profil' }] });
  if (me.value.is_creator) g.push({ title: 'Guru kreator', links: [{ to: '/akun/karya', t: '🎨 Karya saya' }, { to: '/akun/penjualan', t: '💰 Penjualan & saldo' }, { to: '/akun/profil-kreator', t: '🪪 Profil kreator & Studio' }] });
  if (me.value.is_school_buyer) g.push({ title: 'Sekolah', links: [{ to: '/akun/sekolah', t: '🏫 ' + (me.value.school?.name || 'Sekolah') }] });
  if (me.value.is_curator) g.push({ title: 'Kurasi', links: [{ to: '/akun/kurasi', t: '🔍 Antrean kurasi' }, { to: '/akun/aduan', t: '🚩 Aduan & moderasi' }] });
  if (me.value.is_admin) g.push({ title: 'Admin', links: [
    { to: '/akun/admin', t: '📊 Ringkasan' }, { to: '/akun/admin/produk', t: '📦 Produk' }, { to: '/akun/admin/taksonomi', t: '🗂️ Taksonomi' }, { to: '/akun/admin/pengguna', t: '👥 Pengguna & kreator' },
    { to: '/akun/admin/sekolah', t: '🏫 Sekolah' }, { to: '/akun/admin/transaksi', t: '💳 Transaksi' }, { to: '/akun/admin/pencairan', t: '🏦 Pencairan' }, { to: '/akun/admin/lisensi', t: '📜 Lisensi & biaya' }, { to: '/akun/admin/audit', t: '🛡️ Audit & unduhan' },
  ] });
  return g;
});
function on(to: string) { return to === '/akun' ? route.path === '/akun' : (route.path === to || route.path.startsWith(to + '/')) && !(to === '/akun/admin' && route.path !== '/akun/admin'); }
</script>
<template>
  <div class="acc-wrap">
    <aside class="acc-side">
      <div class="who-box"><b>{{ me.name }}</b><span class="muted small">{{ me.role_label }}<template v-if="me.school"> · {{ me.school.name }}</template></span></div>
      <template v-for="g in groups" :key="g.title">
        <div class="sec-t">{{ g.title }}</div>
        <router-link v-for="l in g.links" :key="l.to" :to="l.to" :class="{ on: on(l.to) }">{{ l.t }}<span v-if="l.n" class="n">{{ l.n }}</span></router-link>
      </template>
    </aside>
    <section><router-view /></section>
  </div>
</template>
