<script setup lang="ts">
import { computed, onMounted, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { get, post } from '@/api';
import PlayerShell from '@/renderer/PlayerShell.vue';
import { session } from '../session';
import { errMsg, toast } from '../ui';
import { menit, rp, size, tgl } from '../fmt';
import Stars from '../components/Stars.vue';

const route = useRoute();
const router = useRouter();
const d = ref<any>(null);
const err = ref('');
const pick = ref<number | null>(null);
const busy = ref(false);
const preview = shallowRef<any>(null);
const loadingPrev = ref(false);
const ratings = ref<any>(null);
const zoom = ref<string | null>(null);
const myRate = ref({ stars: 5, body: '' });
const report = ref({ open: false, kind: 'hak_cipta', description: '', evidence_url: '', name: '', email: '' });
const needNote = ref('');
const me = computed(() => session.me?.user);
const p = computed(() => d.value?.product);
const opt = computed(() => d.value?.prices.find((x: any) => x.id === pick.value));
const minPlayer = computed(() => p.value?.min_player_version);
const oldDevices = computed(() => (d.value?.viewer?.devices || []).filter((x: any) => cmpVer(x.player_version, minPlayer.value) < 0));
function cmpVer(a: string, b: string) { const x = (a || '0').split('.').map(Number), y = (b || '0').split('.').map(Number); return (x[0] - y[0]) || ((x[1] || 0) - (y[1] || 0)); }

async function load() {
  err.value = ''; preview.value = null;
  try {
    d.value = await get('listings/' + route.params.slug);
    const prices = d.value.prices;
    const pref = me.value?.is_school_buyer ? prices.find((x: any) => x.license.scope === 'sekolah') : prices.find((x: any) => x.license.scope === 'individu');
    pick.value = (pref || prices[0])?.id ?? null;
    ratings.value = await get('listings/' + route.params.slug + '/ratings');
  } catch (e) { err.value = errMsg(e); }
}
onMounted(load);
watch(() => route.params.slug, (s) => { if (s) load(); });

async function startPreview() {
  loadingPrev.value = true;
  try {
    const data = await get('listings/' + route.params.slug + '/preview');
    preview.value = { ...data, resolve: (r: string | null | undefined) => (r ? data.assets[r] ?? null : null) };
  } catch (e) { toast(errMsg(e), 'err'); } finally { loadingPrev.value = false; }
}

async function buy() {
  if (!me.value) { window.location.href = '/masuk'; return; }
  if (!opt.value) return;
  busy.value = true;
  try {
    const r = await post('orders', { price_option_id: opt.value.id }, { 'Idempotency-Key': 'p' + p.value.id + '-' + opt.value.id + '-' + Math.floor(Date.now() / 60000) });
    if (r.order.status === 'lunas') { toast('Materi gratis ditambahkan ke Pustaka Anda.'); router.push('/akun/pustaka'); }
    else router.push(r.order.pay_url || '/akun/pesanan/' + r.order.code);
  } catch (e) { toast(errMsg(e), 'err'); } finally { busy.value = false; }
}
async function toggle(kind: 'favorit' | 'kebutuhan') {
  if (!me.value) { window.location.href = '/masuk'; return; }
  try {
    if ((kind === 'favorit' && d.value.viewer.favorite) || (kind === 'kebutuhan' && d.value.viewer.needed)) {
      const list = await get('collections');
      const it = list.find((c: any) => c.kind === kind && c.product.id === p.value.id);
      if (it) await api_del(it.id);
    } else {
      await post('collections', { product_id: p.value.id, kind, note: kind === 'kebutuhan' ? needNote.value : null });
      toast(kind === 'favorit' ? 'Disimpan ke favorit.' : 'Diusulkan ke pengelola sekolah.');
    }
    d.value.viewer[kind === 'favorit' ? 'favorite' : 'needed'] = !d.value.viewer[kind === 'favorit' ? 'favorite' : 'needed'];
  } catch (e) { toast(errMsg(e), 'err'); }
}
async function api_del(id: number) { const { del } = await import('@/api'); await del('collections/' + id); }
async function rate() {
  try { await post('listings/' + route.params.slug + '/ratings', myRate.value); toast('Terima kasih atas ulasan Anda.'); await load(); } catch (e) { toast(errMsg(e), 'err'); }
}
async function sendReport() {
  try { const r = await post('listings/' + route.params.slug + '/report', report.value); toast('Aduan terkirim dengan nomor ' + r.code + '. Kurator akan menindaklanjuti.'); report.value.open = false; report.value.description = ''; }
  catch (e) { toast(errMsg(e), 'err'); }
}
const scopeLabel: Record<string, string> = { sekolah: '1 sekolah', individu: '1 guru (perorangan)', perangkat: 'per perangkat', internal: 'bebas di kelas' };
</script>

<template>
  <div v-if="err" class="empty"><p><b>{{ err }}</b></p><router-link to="/katalog" class="btn">← Kembali ke katalog</router-link></div>
  <div v-else-if="!d" class="center-fill muted">Memuat materi…</div>
  <div v-else>
    <div v-if="d.notice" class="notice warn">{{ d.notice }}</div>
    <div class="detail-head">
      <b>PLUTO MARKETPLACE</b>
      <nav class="crumb-path">
        <router-link :to="{ path: '/katalog', query: { jenjang: p.level?.code.toLowerCase() } }">{{ p.level?.code }}</router-link>
        <template v-if="p.grade"><span class="sep">›</span><router-link :to="{ path: '/katalog', query: { jenjang: p.level?.code.toLowerCase(), kelas: p.grade.number } }">{{ p.grade.name }}</router-link></template>
        <template v-if="p.subject"><span class="sep">›</span><router-link :to="{ path: '/katalog', query: { jenjang: p.level?.code.toLowerCase(), kelas: p.grade?.number, mapel: p.subject.code } }">{{ p.subject.name }}</router-link></template>
      </nav>
    </div>
    <div class="detail">
      <div class="col" style="gap:14px">
        <div class="try-box">
          <div class="row between"><h2>Coba materi interaktif</h2><span v-if="preview" class="badge" style="background:#FDB913;color:#0A3F7A">CONTOH · {{ preview.sample.pages }} dari {{ preview.sample.page_total }} halaman</span></div>
          <div class="try-stage">
            <template v-if="preview">
              <PlayerShell :title="preview.title + ' (contoh)'" :pages="preview.pages" :resolve="preview.resolve" />
            </template>
            <div v-else class="try-cover" :style="p.cover ? { backgroundImage: `url('${p.cover}')` } : { background: '#0A3F7A' }">
              <button v-if="p.preview" class="btn primary xl" :disabled="loadingPrev" @click="startPreview">{{ loadingPrev ? 'Menyiapkan…' : '▶ Coba di sini' }}</button>
              <span v-else class="btn" style="cursor:default">Pratinjau belum tersedia</span>
            </div>
          </div>
          <div class="row between wrap">
            <span class="muted small" v-if="p.preview">Pratinjau: {{ p.preview.activity_sample }} dari {{ p.preview.activity_total }} aktivitas · {{ p.preview.pages }} halaman contoh<template v-if="p.preview.note"> · {{ p.preview.note }}</template></span>
            <router-link v-if="p.preview" :to="'/coba/' + p.slug" class="btn sm">⛶ Layar penuh</router-link>
          </div>
        </div>
        <div>
          <p class="lead" style="margin:0 0 6px"><b>Keterangan:</b> {{ p.short_description }}</p>
          <p class="muted small">Tujuan belajar, isi materi, sumber, versi, ulasan, dan kebijakan penggunaan tampil di bawah.</p>
        </div>
      </div>

      <div class="buy">
        <h1>{{ p.title }}</h1>
        <div class="by">Oleh <router-link :to="'/kreator/' + p.creator_profile.slug">{{ p.creator_profile.name }}</router-link><span v-if="p.creator_profile.verified" title="Kreator terverifikasi"> ✔️</span> • {{ p.level?.code }} {{ p.grade?.name }}</div>
        <div class="path">{{ p.subject?.name }}<template v-if="p.topic"> / {{ p.topic.name }}</template><template v-if="p.vocational"> · 🛠️ {{ p.vocational.name }}</template></div>
        <Stars v-if="p.rating_count" :v="p.rating_avg" :n="p.rating_count" />
        <div class="big-price" :class="{ free: opt && opt.amount === 0 }">{{ opt ? (opt.amount === 0 ? 'Gratis' : rp(opt.amount)) : '-' }}</div>
        <div class="facts">{{ p.activity_count }} aktivitas • {{ p.page_count }} halaman<template v-if="p.video_count"> • video {{ menit(p.video_seconds) }}</template> • offline IFP</div>

        <div class="gap-top">
          <button v-for="o in d.prices" :key="o.id" class="lic-opt" :class="{ on: pick === o.id }" @click="pick = o.id">
            <input type="radio" :checked="pick === o.id" tabindex="-1" />
            <span class="col" style="gap:2px"><b>{{ o.license.name }}</b><span class="small muted">{{ o.license.summary }}</span></span>
            <span class="amt">{{ o.amount ? rp(o.amount) : 'Gratis' }}</span>
          </button>
        </div>

        <template v-if="d.viewer?.owned">
          <div class="notice ok">✅ Anda sudah memiliki hak atas materi ini<template v-if="d.viewer.school_owned"> melalui lisensi sekolah</template>.</div>
          <router-link to="/akun/pustaka" class="btn buy-btn">Buka Pustaka & unduh</router-link>
        </template>
        <template v-else-if="d.viewer?.is_creator">
          <div class="notice">Ini karya Anda. <router-link to="/akun/karya">Kelola di Karya saya</router-link>.</div>
        </template>
        <template v-else>
          <div v-if="opt?.license.scope === 'sekolah' && me && !me.is_school_buyer" class="notice warn small">Lisensi sekolah dibeli oleh pengelola sekolah. <template v-if="me.school">Gunakan <b>Usulkan ke sekolah</b> di bawah agar pengelola {{ me.school.name }} membelinya.</template></div>
          <div v-if="d.viewer?.pending_order" class="notice warn small">Anda punya pesanan yang belum dibayar. <router-link :to="'/bayar/simulasi/' + d.viewer.pending_order">Lanjutkan pembayaran</router-link></div>
          <button class="btn buy-btn" :disabled="busy || !opt || (opt.license.scope === 'sekolah' && !!me && !me.is_school_buyer)" @click="buy">{{ busy ? 'Memproses…' : opt?.amount === 0 ? 'Dapatkan gratis' : 'Beli dan unduh' }}</button>
          <p v-if="!me" class="hint" style="text-align:center">Masuk terlebih dahulu untuk membeli. <a href="/masuk">Masuk</a></p>
        </template>
        <div class="right-box">Hak pakai: <b>{{ scopeLabel[opt?.license.scope] || opt?.license.name }}</b><template v-if="opt?.license.device_limit"> · hingga {{ opt.license.device_limit }} perangkat</template><template v-if="opt?.license.duration_days"> · {{ opt.license.duration_days }} hari</template><template v-else> · tanpa batas waktu</template></div>
        <div v-if="oldDevices.length" class="notice warn small">⚠️ {{ oldDevices.length }} IFP sekolah Anda memakai Pluto Player versi lama ({{ oldDevices.map((x: any) => x.name + ' v' + x.player_version).join(', ') }}). Materi ini membutuhkan Player {{ minPlayer }} atau lebih baru.</div>
        <div v-if="me" class="row wrap gap-top">
          <button class="btn sm" @click="toggle('favorit')">{{ d.viewer?.favorite ? '★ Favorit' : '☆ Simpan favorit' }}</button>
          <template v-if="me.school && !me.is_school_buyer && !d.viewer?.school_owned">
            <input v-if="!d.viewer?.needed" v-model="needNote" placeholder="Catatan untuk pengelola (opsional)" style="flex:1;min-width:160px" />
            <button class="btn sm" @click="toggle('kebutuhan')">{{ d.viewer?.needed ? '✓ Sudah diusulkan' : '📋 Usulkan ke sekolah' }}</button>
          </template>
        </div>
        <dl class="kv gap-top">
          <dt>Versi</dt><dd>{{ p.version }} · diperbarui {{ tgl(p.updated_at) }}</dd>
          <dt>Ukuran paket</dt><dd>{{ size(p.size) }}</dd>
          <dt>Pluto Player</dt><dd>versi {{ p.min_player_version }} atau lebih baru</dd>
          <dt>Durasi</dt><dd>± {{ p.duration_minutes || '-' }} menit</dd>
          <dt>Jenis interaksi</dt><dd>{{ (p.interaction_types || []).join(', ') || '-' }}</dd>
          <dt v-if="p.extra_classifications?.length">Juga cocok untuk</dt><dd v-if="p.extra_classifications?.length">{{ p.extra_classifications.join('; ') }}</dd>
          <dt>Dipakai</dt><dd>{{ p.acquisitions }} kali diperoleh</dd>
        </dl>
      </div>
    </div>

    <div class="grid2 gap-top" style="align-items:start">
      <div>
        <div class="card">
          <h2 style="margin-top:0">Tentang materi</h2>
          <p style="white-space:pre-line">{{ p.description }}</p>
          <h3>Tujuan pembelajaran</h3>
          <ol><li v-for="(o, i) in p.objectives" :key="i">{{ typeof o === 'string' ? o : o.text }}</li></ol>
          <p v-if="p.school_role" class="small"><b>Peran sekolah/guru:</b> {{ p.school_role }}</p>
        </div>
        <div class="card">
          <h2 style="margin-top:0">Isi materi ({{ p.page_count }} halaman)</h2>
          <div class="page-list">
            <div v-for="(pg, i) in p.page_index" :key="pg.id"><span class="no">{{ Number(i) + 1 }}</span><span class="grow">{{ pg.title }}<span v-if="pg.activities?.length" class="muted small"> · {{ pg.activities.join(', ') }}</span></span><span v-if="pg.sample" class="pill ok">contoh</span><span v-else class="pill">🔒</span></div>
          </div>
        </div>
        <div v-if="p.images?.length" class="card">
          <h2 style="margin-top:0">Tangkapan layar</h2>
          <div class="gallery"><img v-for="im in p.images" :key="im.url" :src="im.url" :alt="im.alt" loading="lazy" @click="zoom = im.url" /></div>
        </div>
      </div>
      <div>
        <div class="card">
          <h2 style="margin-top:0">Sumber & hak cipta</h2>
          <p v-if="p.rights_note" class="small">{{ p.rights_note }}</p>
          <ul class="small"><li v-for="(s, i) in p.sources" :key="i">{{ typeof s === 'string' ? s : (s.title || s.name) + (s.license ? ' — ' + s.license : '') }}</li></ul>
          <p class="small muted" v-if="p.third_party_assets?.length">{{ p.third_party_assets.length }} aset pihak ketiga tercatat beserta atribusinya.</p>
          <p class="small muted">Penyusun di paket: {{ p.author_in_package?.name || p.author_in_package || '-' }}<template v-if="p.school_in_package"> · {{ p.school_in_package?.name || p.school_in_package }}</template></p>
          <button class="link small" @click="report.open = !report.open">🚩 Laporkan pelanggaran hak cipta atau masalah</button>
          <div v-if="report.open" class="form sub">
            <label class="field"><span>Jenis</span><select v-model="report.kind"><option value="hak_cipta">Hak cipta</option><option value="mutu">Mutu/isi keliru</option><option value="paket_rusak">Paket rusak</option><option value="lainnya">Lainnya</option></select></label>
            <label class="field"><span>Uraian</span><textarea v-model="report.description" rows="3" placeholder="Jelaskan masalahnya (min. 15 karakter)" /></label>
            <label class="field"><span>Tautan bukti (opsional)</span><input v-model="report.evidence_url" placeholder="https://…" /></label>
            <template v-if="!me"><label class="field"><span>Nama</span><input v-model="report.name" /></label><label class="field"><span>Email</span><input v-model="report.email" type="email" /></label></template>
            <button class="btn primary sm" @click="sendReport">Kirim aduan</button>
          </div>
        </div>
        <div class="card">
          <h2 style="margin-top:0">Riwayat versi</h2>
          <div v-for="h in p.history" :key="h.label" class="version" :class="{ ok: h.current }">
            <b>v{{ h.label }}</b><span class="muted small">{{ tgl(h.published_at) }}</span><span v-if="h.current" class="pill ok">terbaru</span>
            <div class="small" style="flex-basis:100%">{{ h.changelog || 'Rilis pertama.' }}</div>
          </div>
        </div>
        <div class="card" id="ulasan">
          <h2 style="margin-top:0">Ulasan pembeli</h2>
          <div v-if="ratings?.data.length" class="dist">
            <div v-for="s in [5, 4, 3, 2, 1]" :key="s"><span>{{ s }}★</span><i><b :style="{ width: ((ratings.distribution[s] || 0) / Math.max(1, ratings.data.length)) * 100 + '%' }" /></i><span>{{ ratings.distribution[s] || 0 }}</span></div>
          </div>
          <div v-if="d.viewer?.can_rate" class="form sub">
            <b>Beri ulasan</b>
            <div class="row"><button v-for="s in 5" :key="s" class="btn sm" :class="{ warn: myRate.stars >= s }" @click="myRate.stars = s">★</button></div>
            <textarea v-model="myRate.body" rows="2" placeholder="Bagaimana materi ini di kelas Anda?" />
            <button class="btn primary sm" style="margin-top:6px" @click="rate">Kirim ulasan</button>
          </div>
          <p v-if="!ratings?.data.length" class="muted">Belum ada ulasan. Hanya pemilik hak yang dapat mengulas.</p>
          <div v-for="r in ratings?.data || []" :key="r.id" class="rating" :class="{ dim: r.status !== 'tayang' }">
            <div class="row between"><b>{{ r.author }}</b><Stars :v="r.stars" /></div>
            <div class="muted small">{{ r.school || 'Pembeli perorangan' }} · v{{ r.version_label }} · {{ tgl(r.created_at) }}<span v-if="r.verified"> · ✔️ pembeli terverifikasi</span><span v-if="r.status !== 'tayang'"> · disembunyikan</span></div>
            <p style="margin:6px 0">{{ r.body }}</p>
            <div v-if="r.creator_reply" class="reply"><b>Tanggapan kreator:</b> {{ r.creator_reply }}</div>
          </div>
        </div>
      </div>
    </div>
    <div v-if="zoom" class="modal zoom" @click="zoom = null"><img :src="zoom" alt="" /></div>
  </div>
</template>
