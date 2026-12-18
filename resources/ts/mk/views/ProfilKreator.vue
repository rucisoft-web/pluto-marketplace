<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { get, post, put } from '@/api';
import { confirmBox, errMsg, toast } from '../ui';
import St from '../components/St.vue';

const d = ref<any>(null);
const f = ref<any>({});
const token = ref<string | null>(null);
async function load() { d.value = await get('creator/profile'); f.value = { ...d.value.profile, bank_account_no: '', npwp: '' }; }
onMounted(load);
async function save(req = false) {
  try { d.value = await put('creator/profile', { ...f.value, request_verification: req }); f.value = { ...d.value.profile, bank_account_no: '', npwp: '' }; toast(req ? 'Permintaan verifikasi dikirim ke admin.' : 'Profil disimpan.'); } catch (e) { toast(errMsg(e), 'err'); }
}
async function makeToken() {
  if (d.value.studio_token_hint && !(await confirmBox('Buat token baru?', 'Token lama langsung tidak berlaku. Perbarui token di Pluto Studio.', 'Buat token baru'))) return;
  const r = await post('creator/studio-token'); token.value = r.token; d.value.studio_token_hint = r.hint;
}
async function revoke() {
  if (!(await confirmBox('Cabut token?', 'Pluto Studio tidak dapat lagi mengirim karya ke akun ini sampai token baru dibuat.', 'Cabut', true))) return;
  await post('creator/studio-token', { revoke: true }); token.value = null; d.value.studio_token_hint = null;
}
function copy() { navigator.clipboard?.writeText(token.value || ''); toast('Token disalin.'); }
</script>
<template>
  <div v-if="!d" class="muted">Memuat…</div>
  <div v-else class="grid2" style="align-items:start">
    <div class="card form">
      <h1>Profil kreator</h1>
      <p class="small">Status verifikasi: <St :s="d.profile.verification" /> <template v-if="d.profile.slug">· <router-link :to="'/kreator/' + d.profile.slug">Lihat halaman publik</router-link></template></p>
      <label class="field"><span>Nama tampilan</span><input v-model="f.display_name" /></label>
      <label class="field"><span>Afiliasi (sekolah/komunitas)</span><input v-model="f.affiliation" /></label>
      <label class="field"><span>Bio singkat</span><textarea v-model="f.bio" rows="3" /></label>
      <label class="field"><span>Tautan portofolio</span><input v-model="f.portfolio_url" placeholder="https://…" /></label>
      <h3>Identitas pembayaran</h3>
      <p class="hint">Dipakai untuk pencairan saldo. Nomor rekening disimpan terlindung dan hanya ditampilkan tersamar. Mengganti rekening memerlukan verifikasi ulang.</p>
      <div class="grid2">
        <label class="field"><span>Bank</span><input v-model="f.bank_name" /></label>
        <label class="field"><span>Nama pemilik rekening</span><input v-model="f.bank_account_name" /></label>
        <label class="field"><span>Nomor rekening <template v-if="d.profile.bank_account_masked">(saat ini {{ d.profile.bank_account_masked }})</template></span><input v-model="f.bank_account_no" placeholder="Kosongkan bila tidak diubah" inputmode="numeric" /></label>
        <label class="field"><span>NPWP (opsional) <template v-if="d.profile.has_npwp">· tersimpan</template></span><input v-model="f.npwp" placeholder="Kosongkan bila tidak diubah" /></label>
      </div>
      <div class="row"><button class="btn primary" @click="save(false)">Simpan</button><button v-if="['belum', 'ditolak'].includes(d.profile.verification)" class="btn" @click="save(true)">Simpan & minta verifikasi</button></div>
    </div>
    <div class="card">
      <h2 style="margin-top:0">🔑 Token Pluto Studio</h2>
      <p class="small">Token menghubungkan Pluto Studio dengan akun Marketplace Anda sehingga tombol <b>Kirim ke Marketplace</b> di Studio dapat mengirim berkas .pluto langsung ke <b>Karya saya</b> (sebagai draf atau versi baru).</p>
      <ol class="small"><li>Tekan <b>Buat token</b>, lalu salin token (hanya tampil sekali).</li><li>Di Pluto Studio buka <b>Profil → Pluto Marketplace</b>, tempel alamat dan token, lalu <b>Simpan</b>.</li><li>Di proyek, pada versi yang sudah diekspor, tekan <b>Kirim ke Marketplace</b>.</li></ol>
      <dl class="kv small"><dt>Alamat Marketplace</dt><dd class="mono">{{ d.marketplace_url }}</dd><dt>Token aktif</dt><dd>{{ d.studio_token_hint ? '••••' + d.studio_token_hint : 'belum ada' }}</dd></dl>
      <div v-if="token" class="gap-top"><div class="token-box">{{ token }}</div><button class="btn sm gap-top" @click="copy">Salin token</button><p class="hint">Simpan sekarang. Token tidak dapat ditampilkan lagi.</p></div>
      <div class="row gap-top"><button class="btn teal" @click="makeToken">{{ d.studio_token_hint ? 'Buat token baru' : 'Buat token' }}</button><button v-if="d.studio_token_hint" class="btn danger" @click="revoke">Cabut</button></div>
    </div>
  </div>
</template>
