import { reactive } from 'vue';
import { get } from '@/api';

export interface MeUser {
  id: number; name: string; email: string; role: string; role_label: string; phone: string | null;
  school: { id: number; name: string; jenjang: string; npsn: string } | null; school_role: string | null;
  is_school_buyer: boolean; is_curator: boolean; is_admin: boolean; is_creator: boolean; creator_slug: string | null; studio_token_hint: string | null;
}
export interface Me {
  user: MeUser | null;
  unread: number;
  settings: { paid_enabled: boolean; admin_fee: number; tax_note: string | null; player_url: string; studio_url: string; latest_player_version: string; preview_max_pages: number };
  labels: { product_status: Record<string, string>; version_status: Record<string, string>; order_status: Record<string, string>; groups: Record<string, string> };
}

export const session = reactive({ me: null as Me | null, tax: null as any });

export async function loadMe() {
  session.me = await get<Me>('me');
  return session.me;
}
export async function loadTax() {
  if (!session.tax) session.tax = await get('taxonomy');
  return session.tax;
}
export const user = () => session.me?.user || null;
export const label = (kind: keyof Me['labels'], k: string) => session.me?.labels[kind]?.[k] || k;
