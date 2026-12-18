<script setup lang="ts">
import { onMounted, ref, shallowRef } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get } from '@/api';
import PlayerShell from '@/renderer/PlayerShell.vue';
import { errMsg } from '../ui';

const route = useRoute();
const router = useRouter();
const data = shallowRef<any>(null);
const err = ref('');
const atEnd = ref(false);
const touches = ref(false);
onMounted(async () => {
  try {
    const d = await get('listings/' + route.params.slug + '/preview');
    data.value = { ...d, resolve: (r: string | null | undefined) => (r ? d.assets[r] ?? null : null) };
  } catch (e) { err.value = errMsg(e); }
});
function onPage(i: number) { atEnd.value = !!data.value && i === data.value.pages.length - 1; }
function close() { router.push('/materi/' + route.params.slug); }
</script>
<template>
  <div class="coba">
    <div class="vp-bar">
      <button class="btn ghost-light sm" @click="close">← Detail materi</button>
      <b>{{ data?.title || 'Coba materi' }}</b>
      <span class="badge" style="background:#FDB913;color:#0A3F7A">CONTOH · {{ data?.sample.pages }} dari {{ data?.sample.page_total }} halaman</span>
      <span class="spacer" />
      <label class="inline light"><input v-model="touches" type="checkbox" /> Tampilkan sentuhan</label>
      <router-link :to="'/materi/' + route.params.slug" class="btn teal sm">Beli versi lengkap</router-link>
    </div>
    <div v-if="err" class="center-fill" style="color:#fff">{{ err }}</div>
    <div v-else-if="!data" class="center-fill" style="color:#fff">Menyiapkan contoh…</div>
    <div v-else style="flex:1;min-height:0;display:flex;flex-direction:column;position:relative">
      <PlayerShell :title="data.title" :pages="data.pages" :resolve="data.resolve" :show-touches="touches" closable @close="close" @page="onPage" />
      <div v-if="atEnd" class="notice" style="position:absolute;right:16px;bottom:80px;z-index:20;max-width:360px">
        Ini halaman contoh terakhir. Materi lengkap berisi {{ data.sample.page_total }} halaman dan {{ data.sample.activity_total }} aktivitas.
        <div class="row gap-top"><router-link :to="'/materi/' + route.params.slug" class="btn teal sm">Lihat harga & lisensi</router-link><button class="btn sm" @click="atEnd = false">Tutup</button></div>
      </div>
    </div>
  </div>
</template>
