import { apiClient } from './client';
import { API_BASE_URL } from '../config/env';
import {
  ChatMessage,
  ChatSyncResponse,
  MediaMeta,
  MessagesResponse,
  SendMessagePayload,
} from '../types/chat';

/**
 * Authenticated URL for a message's media. The backend serves media
 * through GET /chat/media/{id} so access stays private to the couple.
 */
export function mediaUrlFor(message: { id: number; media_url: string | null }): string | null {
  return message.media_url ? `${API_BASE_URL}/chat/media/${message.id}` : null;
}

export interface UploadInput {
  uri: string;
  name: string;
  type: string;
}

export interface UploadResult {
  media_url: string;
  media_type: string;
  media_meta: MediaMeta;
}

export const chatApi = {
  async messages(params: { before_id?: number; limit?: number }): Promise<MessagesResponse> {
    const { data } = await apiClient.get<{ data: MessagesResponse }>('/chat/messages', { params });
    return data.data;
  },

  async sync(sinceEventId: number): Promise<ChatSyncResponse> {
    const { data } = await apiClient.get<{ data: ChatSyncResponse }>('/chat/sync', {
      params: { since_event: sinceEventId },
    });
    return data.data;
  },

  async send(payload: SendMessagePayload): Promise<{ message: ChatMessage; duplicate: boolean }> {
    const { data } = await apiClient.post<{ data: { message: ChatMessage; duplicate: boolean } }>(
      '/chat/send',
      payload,
    );
    return data.data;
  },

  async markRead(upToId: number): Promise<{ updated: number }> {
    const { data } = await apiClient.post<{ data: { updated: number } }>('/chat/mark-read', {
      up_to_id: upToId,
    });
    return data.data;
  },

  async typing(isTyping: boolean): Promise<void> {
    await apiClient.post('/chat/typing', { is_typing: isTyping });
  },

  async upload(file: UploadInput, kind: 'image' | 'video' | 'audio' | 'file'): Promise<UploadResult> {
    const form = new FormData();
    form.append('file', {
      uri: file.uri,
      name: file.name,
      type: file.type,
    } as unknown as Blob);

    const { data } = await apiClient.post<{ data: UploadResult }>('/chat/upload', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data.data;
  },
};
