<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { del, get } from '@/api';
import { session } from '../session';
import ProductCard from '../components/ProductCard.vue';
import St from '../components/St.vue';
const rows = ref<any[]>([]);
async function load() { rows.value = await get('collections'); }
onMounted(load);
const fav = computed(() => rows.value.filter((r) => r.kind === 'favorit'));
const need = computed(() => rows.value.filter((r) => r.kind === 'kebutuhan'));
async function remove(id: number) { await del('collections/' + id); load(); }
</script>
<template>
  <div>
    <h1>Favorit & daftar kebutuhan</h1>
    <h2>⭐ Favorit</h2>
    <div v-if="!fav.length" class="empty">Belum ada favorit. Tekan “Simpan favorit” di halaman materi.</div>
    <div class="grid-cards">
      <div v-for="r in fav" :key="r.id" class="col"><ProductCard :p="r.product" /><button class="link small" @click="remove(r.id)">Hapus dari favorit</button></div>
    </div>
    <template v-if="session.me?.user?.school">
      <h2>📋 Usulan ke sekolah</h2>
      <p class="muted">Materi yang Anda usulkan agar dibeli {{ session.me.user.school.name }} dengan lisensi sekolah.</p>
      <div v-if="!need.length" class="empty">Belum ada usulan.</div>
      <div v-for="r in need" :key="r.id" class="list-row">
        <div class="grow"><router-link :to="'/materi/' + r.product.slug"><b>{{ r.product.title }}</b></router-link><div class="small muted">{{ r.note || 'Tanpa catatan' }}</div></div>
        <St :s="r.status" :t="{ baru: 'Menunggu pengelola', dibeli: 'Sudah dibeli', ditolak: 'Tidak disetujui' }[r.status as string]" />
        <button v-if="r.status === 'baru'" class="btn sm" @click="remove(r.id)">Batalkan</button>
      </div>
    </template>
  </div>
</template>
