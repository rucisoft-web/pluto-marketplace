import { reactive } from 'vue';

export const ui = reactive({
  toasts: [] as { id: number; text: string; kind: 'ok' | 'err' | 'info' }[],
  confirm: null as null | { title: string; text: string; ok: string; danger?: boolean; resolve: (v: boolean) => void },
});

export function toast(text: string, kind: 'ok' | 'err' | 'info' = 'ok') {
  const id = Date.now() + Math.random();
  ui.toasts.push({ id, text, kind });
  setTimeout(() => (ui.toasts = ui.toasts.filter((t) => t.id !== id)), kind === 'err' ? 7000 : 4000);
}

export function confirmBox(title: string, text: string, ok = 'Ya, lanjutkan', danger = false): Promise<boolean> {
  return new Promise((resolve) => (ui.confirm = { title, text, ok, danger, resolve }));
}

export function errMsg(e: unknown): string {
  return (e as Error)?.message || 'Terjadi kesalahan.';
}
