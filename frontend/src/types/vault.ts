export type VaultFileType = 'image' | 'video' | 'audio' | 'document' | 'note';

export interface VaultFolder {
  id: number;
  uuid: string;
  pair_id: number;
  name: string;
  description: string | null;
  is_locked: boolean;
  item_count: number;
  created_by: number;
  created_at: string;
  updated_at: string;
}

export interface VaultItem {
  id: number;
  uuid: string;
  pair_id: number;
  user_id: number;
  user_name: string | null;
  folder_id: number | null;
  folder_name: string | null;
  title: string;
  description: string | null;
  file_type: VaultFileType;
  encrypted_file_path: string;
  thumbnail_path: string | null;
  file_size: number;
  mime_type: string;
  is_locked: boolean;
  has_thumbnail: boolean;
  created_at: string;
  updated_at: string;
}

export interface VaultStats {
  total_items: number;
  locked_items: number;
}

export interface VaultLog {
  id: number;
  user_name: string | null;
  item_title: string | null;
  action: 'view' | 'download' | 'upload' | 'update' | 'delete' | 'unlock' | 'lock' | 'denied';
  ip_address: string | null;
  created_at: string;
}

export interface VaultListResponse {
  folders: VaultFolder[];
  items: VaultItem[];
  stats: VaultStats;
}

export interface VaultUnlockResponse {
  token: string;
  expires_in: number;
}

export const VAULT_TYPE_ICONS: Record<VaultFileType, string> = {
  image: '🖼️',
  video: '🎬',
  audio: '🎵',
  document: '📄',
  note: '📝',
};

export function formatBytes(bytes: number): string {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}
