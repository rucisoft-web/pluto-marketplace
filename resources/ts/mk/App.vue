<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { session } from './session';
import { ui } from './ui';
import { PLUTO_EDUKASI_URL } from '@/pluto-edukasi';

const route = useRoute();
const router = useRouter();
const full = computed(() => !!route.meta.full);
const me = computed(() => session.me?.user);
const q = ref('');
function csrf() { const m = document.querySelector('meta[name=csrf-token]') as HTMLMetaElement | null; return m?.content || ''; }
function answer(v: boolean) { ui.confirm?.resolve(v); ui.confirm = null; }
function search() { router.push({ path: '/katalog', query: q.value ? { q: q.value } : {} }); }
</script>

<template>
  <div class="app" :class="{ full }">
    <header v-if="!full" class="topnav">
      <a href="/" class="brand"><img src="/pluto-icon.svg" alt="" width="28" height="28" /><span class="bt">PLUTO MARKETPLACE<small>Perangkat LUnak Tutorial Online</small></span></a>
      <nav>
        <router-link to="/katalog" active-class="on">Katalog</router-link>
        <router-link v-if="me" to="/akun" :class="{ on: route.path.startsWith('/akun') }">Akun saya</router-link>
        <router-link to="/panduan" active-class="on">📘 Panduan</router-link>
      </nav>
      <form class="qsearch" @submit.prevent="search"><input v-model="q" type="search" placeholder="Cari materi, mapel, topik, guru…" aria-label="Cari materi" /></form>
      <div class="spacer" />
      <template v-if="me">
        <router-link to="/akun/notifikasi" class="bell" title="Notifikasi">🔔<i v-if="session.me?.unread">{{ session.me.unread }}</i></router-link>
        <router-link to="/akun/profil" class="who">👤 {{ me.name.split(',')[0] }}</router-link>
        <form method="post" action="/keluar"><input type="hidden" name="_token" :value="csrf()" /><button class="btn ghost-light sm">Keluar</button></form>
      </template>
      <template v-else>
        <a href="/masuk" class="btn ghost-light sm">Masuk</a>
        <a href="/daftar" class="btn teal sm">Daftar</a>
      </template>
    </header>
    <main :class="{ page: !full }"><router-view /></main>
    <footer v-if="!full" class="foot">Pluto Marketplace · Ekosistem <a :href="PLUTO_EDUKASI_URL" target="_blank" rel="noopener">Pluto Edukasi</a> (<b>P</b>erangkat <b>LU</b>nak <b>T</b>utorial <b>O</b>nline) · <a href="/">Tentang</a> · <a :href="session.me?.settings.player_url" target="_blank" rel="noopener">Pluto Player</a> · powered by rucisoft.id</footer>

    <div class="toasts">
      <div v-for="t in ui.toasts" :key="t.id" class="toast" :class="t.kind" role="status">{{ t.text }}</div>
    </div>
    <div v-if="ui.confirm" class="modal">
      <div class="modal-box">
        <h3>{{ ui.confirm.title }}</h3>
        <p>{{ ui.confirm.text }}</p>
        <div class="row end"><button class="btn" @click="answer(false)">Batal</button><button class="btn" :class="ui.confirm.danger ? 'danger' : 'primary'" @click="answer(true)">{{ ui.confirm.ok }}</button></div>
      </div>
    </div>
  </div>
</template>
