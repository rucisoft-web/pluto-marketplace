<script setup lang="ts">
import { rp } from '../fmt';
import Stars from './Stars.vue';
defineProps<{ p: any; to?: string }>();
</script>
<template>
  <router-link :to="to || '/materi/' + p.slug" class="mcard">
    <div class="cover" :style="p.cover ? { backgroundImage: `url('${p.cover}')` } : {}">
      <span class="lv">{{ p.level?.code }}{{ p.grade ? ' · ' + p.grade.name : '' }}</span>
      <span v-if="p.has_video" class="vid">▶ video</span>
    </div>
    <div class="body">
      <h3>{{ p.title }}</h3>
      <div class="tax">{{ p.subject?.name }}<template v-if="p.topic"> / {{ p.topic.name }}</template></div>
      <div v-if="p.vocational" class="tax">🛠️ {{ p.vocational.name }}</div>
      <div class="by">oleh {{ p.creator?.name }}</div>
      <div class="meta">
        <span v-if="p.activity_count">{{ p.activity_count }} aktivitas</span>
        <span v-if="p.page_count">{{ p.page_count }} halaman</span>
        <span v-for="t in (p.interaction_types || []).slice(0, 2)" :key="t">{{ t }}</span>
      </div>
      <slot />
    </div>
    <div class="foot2">
      <span class="price" :class="{ free: p.is_free }">{{ p.is_free ? 'Gratis' : rp(p.price_min) }}</span>
      <Stars v-if="p.rating_count" :v="p.rating_avg" :n="p.rating_count" />
      <span v-else class="muted small">Baru</span>
    </div>
  </router-link>
</template>
