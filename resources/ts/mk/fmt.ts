export function rp(n: number | null | undefined): string {
  return 'Rp' + Math.round(Number(n || 0)).toLocaleString('id-ID');
}
export function tgl(s: string | null | undefined, withTime = false): string {
  if (!s) return '-';
  const d = new Date(s);
  return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) + (withTime ? ' ' + d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) : '');
}
export function size(b: number | null | undefined): string {
  const n = Number(b || 0);
  if (n > 1024 * 1024) return (n / 1024 / 1024).toFixed(1).replace('.', ',') + ' MB';
  if (n > 1024) return Math.round(n / 1024) + ' KB';
  return n + ' B';
}
export function menit(sec: number | null | undefined): string {
  const s = Number(sec || 0);
  return s < 60 ? s + ' detik' : Math.round(s / 60) + ' menit';
}
export function taxLine(c: any): string {
  return [c.level?.code, c.grade?.name, c.subject?.name].filter(Boolean).join(' · ');
}
export const INTERAKSI = ['Kuis', 'Seret-lepas', 'Pasangkan', 'Urutkan', 'Label gambar', 'Pecahan interaktif', 'Simulasi', 'Tantangan kelompok'];
export function since(s: string | null | undefined): string {
  if (!s) return '';
  const m = Math.round((Date.now() - new Date(s).getTime()) / 60000);
  if (m < 60) return m + ' menit lalu';
  if (m < 1440) return Math.round(m / 60) + ' jam lalu';
  return Math.round(m / 1440) + ' hari lalu';
}
