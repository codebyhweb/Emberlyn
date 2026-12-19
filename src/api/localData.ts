import AsyncStorage from '@react-native-async-storage/async-storage';

const STORAGE_KEY = '@emberlyn/local_data';

export type LocalData = {
  token: string | null;
  user: { id: number; uuid: string; name: string; email: string; status: 'active'; invite_code: string; created_at: string };
  spaces: Array<Record<string, any>>;
  data: Record<string, any>;
};

const now = () => new Date().toISOString();

const defaults: LocalData = {
  token: null,
  user: { id: 1, uuid: 'local-user', name: 'Local User', email: 'local@emberlyn.app', status: 'active', invite_code: 'LOCAL123', created_at: now() },
  spaces: [{ id: 1, uuid: 'space-1', name: 'Our Space', code: 'OURSPACE', pair_id: 1, created_by: 1, created_at: now(), anniversary_date: null, partner_id: 2, partner_name: 'Partner', partner_email: 'partner@emberlyn.app' }],
  data: {
    tasks: [], events: [], goals: [], bucket: [], habits: [], expenses: [], budgets: [], savings: [], bills: [],
    notifications: [], reminders: [], logs: [], moods: [], checkins: [], scores: [], insights: [], conversations: [], memories: [], vaultFolders: [], vaultItems: [], vaultLogs: [], moments: [], collections: [], momentComments: [], chatMessages: [],
    preferences: { categories: ['system', 'care'], channels: ['push', 'email'] },
    chat: { messages: [], lastEventId: 0 },
  },
};

let cache: LocalData | null = null;

export async function loadLocalData(): Promise<LocalData> {
  if (cache) return cache;
  try {
    const raw = await AsyncStorage.getItem(STORAGE_KEY);
    cache = raw ? { ...defaults, ...JSON.parse(raw), data: { ...defaults.data, ...(JSON.parse(raw).data ?? {}) } } : JSON.parse(JSON.stringify(defaults));
  } catch {
    cache = JSON.parse(JSON.stringify(defaults));
  }
  return cache as LocalData;
}

export async function saveLocalData(): Promise<void> {
  if (!cache) return;
  await AsyncStorage.setItem(STORAGE_KEY, JSON.stringify(cache));
}

export function nextId(list: any[]): number {
  return list.reduce((max, item) => Math.max(max, Number(item?.id ?? 0)), 0) + 1;
}

export function localUser(): LocalData['user'] { return defaults.user; }
export function localSpace(): LocalData['spaces'][number] { return defaults.spaces[0]; }
export { now };
