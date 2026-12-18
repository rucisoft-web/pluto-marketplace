import { createApp } from 'vue';
import { createRouter, createWebHistory } from 'vue-router';
import App from './mk/App.vue';
import { loadMe, session } from './mk/session';
import '../css/renderer.css';
import '../css/app.css';

const V = (n: string) => () => import(`./mk/views/${n}.vue`);
const router = createRouter({
  history: createWebHistory('/'),
  routes: [
    { path: '/katalog', component: V('Katalog') },
    { path: '/materi/:slug', component: V('Detail') },
    { path: '/coba/:slug', component: V('Coba'), meta: { full: true } },
    { path: '/kreator/:slug', component: V('Kreator') },
    { path: '/panduan/:sec?', component: V('Panduan') },
    { path: '/bayar/simulasi/:code', component: V('BayarSimulasi') },
    {
      path: '/akun', component: V('Akun'), meta: { auth: true },
      children: [
        { path: '', component: V('Beranda') },
        { path: 'pustaka', component: V('Pustaka') },
        { path: 'pesanan', component: V('Pesanan') },
        { path: 'pesanan/:code', component: V('PesananDetail') },
        { path: 'koleksi', component: V('Koleksi') },
        { path: 'notifikasi', component: V('Notifikasi') },
        { path: 'profil', component: V('Profil') },
        { path: 'karya', component: V('Karya') },
        { path: 'karya/:id', component: V('KaryaDetail') },
        { path: 'penjualan', component: V('Penjualan') },
        { path: 'profil-kreator', component: V('ProfilKreator') },
        { path: 'kurasi', component: V('Kurasi') },
        { path: 'kurasi/:id', component: V('KurasiDetail') },
        { path: 'aduan', component: V('Aduan') },
        { path: 'aduan/:id', component: V('AduanDetail') },
        { path: 'sekolah', component: V('Sekolah') },
        { path: 'admin', component: V('AdminRingkasan') },
        { path: 'admin/taksonomi', component: V('AdminTaksonomi') },
        { path: 'admin/pengguna', component: V('AdminPengguna') },
        { path: 'admin/sekolah', component: V('AdminSekolah') },
        { path: 'admin/produk', component: V('AdminProduk') },
        { path: 'admin/transaksi', component: V('AdminTransaksi') },
        { path: 'admin/pencairan', component: V('AdminPencairan') },
        { path: 'admin/lisensi', component: V('AdminLisensi') },
        { path: 'admin/audit', component: V('AdminAudit') },
      ],
    },
    { path: '/:pathMatch(.*)*', redirect: '/katalog' },
  ],
  scrollBehavior: (to, _from, saved) => saved || (to.hash ? { el: to.hash, top: 80 } : { top: 0 }),
});
router.beforeEach((to) => {
  if (to.matched.some((r) => r.meta.auth) && !session.me?.user) { window.location.href = '/masuk'; return false; }
});

loadMe().finally(() => createApp(App).use(router).mount('#app'));
