<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { get } from '@/api';
import { errMsg } from '../ui';
import { tgl } from '../fmt';
import ProductCard from '../components/ProductCard.vue';
import Stars from '../components/Stars.vue';
const route = useRoute();
const d = ref<any>(null);
const err = ref('');
onMounted(async () => { try { d.value = await get('creators/' + route.params.slug); } catch (e) { err.value = errMsg(e); } });
</script>
<template>
  <div v-if="err" class="empty">{{ err }}</div>
  <div v-else-if="!d" class="center-fill muted">Memuat…</div>
  <div v-else>
    <div class="hero-card" style="grid-template-columns:1fr auto">
      <div>
        <span class="pill">Guru kreator<span v-if="d.profile.verified"> · ✔️ terverifikasi</span></span>
        <h1>{{ d.profile.name }}</h1>
        <p>{{ d.profile.affiliation || d.profile.school }}</p>
        <p v-if="d.profile.bio">{{ d.profile.bio }}</p>
        <p class="small">Bergabung {{ tgl(d.profile.since) }}<template v-if="d.profile.portfolio_url"> · <a :href="d.profile.portfolio_url" target="_blank" rel="noopener" style="color:#FFD98A">Portofolio</a></template></p>
      </div>
      <div class="col" style="text-align:right;justify-content:center">
        <div><b style="font-size:28px">{{ d.stats.products }}</b> materi tayang</div>
        <div><b style="font-size:28px">{{ d.stats.acquisitions }}</b> kali diperoleh</div>
        <div v-if="d.stats.rating"><Stars :v="d.stats.rating" /></div>
      </div>
    </div>
    <div class="grid-cards"><ProductCard v-for="p in d.products" :key="p.id" :p="p" /></div>
  </div>
</template>
