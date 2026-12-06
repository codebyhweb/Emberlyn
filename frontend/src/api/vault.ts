import { apiClient } from './client';
import { API_BASE_URL } from '../config/env';
import TokenStorage from '../services/TokenStorage';
import VaultTokenStorage from '../services/VaultTokenStorage';
import {
  VaultFolder,
  VaultItem,
  VaultListResponse,
  VaultLog,
  VaultUnlockResponse,
} from '../types/vault';

/**
 * Attach the vault unlock token (X-Vault-Token) to a request when present.
 */
async function vaultHeaders(): Promise<Record<string, string>> {
  const token = await VaultTokenStorage.getToken();
  return token ? { 'X-Vault-Token': token } : {};
}

export const vaultApi = {
  async list(params: { folder_id?: number; type?: string } = {}): Promise<VaultListResponse> {
    const { data } = await apiClient.get<{ data: VaultListResponse }>('/vault/list', { params });
    return data.data;
  },
  async item(id: number): Promise<{ item: VaultItem }> {
    const headers = await vaultHeaders();
    const { data } = await apiClient.get<{ data: { item: VaultItem } }>(`/vault/item/${id}`, { headers });
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ item: VaultItem }> {
    const { data } = await apiClient.put<{ data: { item: VaultItem } }>(`/vault/item/update/${id}`, payload);
    return data.data;
  },
  async remove(id: number): Promise<void> {
    const headers = await vaultHeaders();
    await apiClient.delete(`/vault/item/${id}`, { headers });
  },
  async logs(limit = 100): Promise<{ logs: VaultLog[] }> {
    const { data } = await apiClient.get<{ data: { logs: VaultLog[] } }>('/vault/logs', { params: { limit } });
    return data.data;
  },
  /**
   * Multipart upload. FormData: file, title, description?, folder_id?, is_locked?
   */
  async upload(form: FormData): Promise<{ item: VaultItem }> {
    const headers = await vaultHeaders();
    const { data } = await apiClient.post<{ data: { item: VaultItem } }>('/vault/upload', form, {
      headers: { ...headers, 'Content-Type': 'multipart/form-data' },
    });
    return data.data;
  },
};

export const folderApi = {
  async list(): Promise<{ folders: VaultFolder[] }> {
    const { data } = await apiClient.get<{ data: { folders: VaultFolder[] } }>('/vault/folders');
    return data.data;
  },
  async create(payload: { name: string; description?: string; is_locked?: boolean }): Promise<{ folder: VaultFolder }> {
    const { data } = await apiClient.post<{ data: { folder: VaultFolder } }>('/vault/folder/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ folder: VaultFolder }> {
    const { data } = await apiClient.put<{ data: { folder: VaultFolder } }>('/vault/folder/update', { id, ...payload });
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete('/vault/folder/delete', { data: { id } });
  },
};

export const vaultSecurityApi = {
  async setPin(pin: string): Promise<{ has_pin: boolean }> {
    const { data } = await apiClient.post<{ data: { has_pin: boolean } }>('/vault/pin/set', { pin });
    return data.data;
  },
  async pinStatus(): Promise<{ has_pin: boolean }> {
    const { data } = await apiClient.get<{ data: { has_pin: boolean } }>('/vault/pin/status');
    return data.data;
  },
  async unlock(pin: string): Promise<VaultUnlockResponse> {
    const { data } = await apiClient.post<{ data: VaultUnlockResponse }>('/vault/unlock', { pin });
    return data.data;
  },
  async lock(): Promise<void> {
    await apiClient.post('/vault/lock');
  },
};

/**
 * Secure endpoints used directly (blob download for the viewer).
 * Locked items need the vault token as a header.
 */
export function vaultThumbnailUrl(id: number): string {
  return `${API_BASE_URL}/vault/thumbnail/${id}`;
}

export function vaultDownloadUrl(id: number): string {
  return `${API_BASE_URL}/vault/download/${id}`;
}

/**
 * Fetch a decrypted vault file as a blob (used by the item viewer).
 */
export async function fetchVaultBlob(
  id: number,
  kind: 'download' | 'thumbnail',
): Promise<{ blob: Blob; mime: string } | null> {
  const headers: Record<string, string> = { Accept: 'application/octet-stream' };
  const [jwt, vaultToken] = await Promise.all([TokenStorage.getAccessToken(), VaultTokenStorage.getToken()]);
  if (jwt) {
    headers.Authorization = `Bearer ${jwt}`;
  }
  if (vaultToken) {
    headers['X-Vault-Token'] = vaultToken;
  }
  try {
    const response = await fetch(`${API_BASE_URL}/vault/${kind}/${id}`, { headers });
    if (!response.ok) {
      return null;
    }
    const blob = await response.blob();
    const mime = response.headers.get('Content-Type') ?? 'application/octet-stream';
    return { blob, mime };
  } catch {
    return null;
  }
}
