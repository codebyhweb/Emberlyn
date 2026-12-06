import { apiClient } from './client';
import { API_BASE_URL } from '../config/env';
import {
  HighlightsResponse,
  Moment,
  MomentCollection,
  MomentComment,
  MomentDetailsResponse,
  MomentMedia,
  MomentPayload,
  MomentsListResponse,
} from '../types/moments';

export interface UploadFileInput {
  uri: string;
  name: string;
  type: string;
}

/**
 * Authenticated URLs for moment media. Files are private to the couple and
 * streamed through /moments/media|thumbnail/{id} with the JWT in the header.
 */
export function momentMediaUrl(media: MomentMedia): string {
  return `${API_BASE_URL}/moments/media/${media.id}`;
}

export function momentThumbnailUrl(media: MomentMedia): string {
  return `${API_BASE_URL}/moments/thumbnail/${media.id}`;
}

export const momentsApi = {
  async create(payload: MomentPayload): Promise<{ moment: Moment }> {
    const { data } = await apiClient.post<{ data: { moment: Moment } }>('/moments/create', payload);
    return data.data;
  },

  async list(params: Record<string, unknown>): Promise<MomentsListResponse> {
    const { data } = await apiClient.get<{ data: MomentsListResponse }>('/moments/list', { params });
    return data.data;
  },

  async highlights(): Promise<HighlightsResponse> {
    const { data } = await apiClient.get<{ data: HighlightsResponse }>('/moments/highlights');
    return data.data;
  },

  async details(id: number): Promise<MomentDetailsResponse> {
    const { data } = await apiClient.get<{ data: MomentDetailsResponse }>(`/moments/details/${id}`);
    return data.data;
  },

  async update(id: number, payload: MomentPayload): Promise<{ moment: Moment }> {
    const { data } = await apiClient.put<{ data: { moment: Moment } }>(`/moments/update/${id}`, payload);
    return data.data;
  },

  async remove(id: number): Promise<void> {
    await apiClient.delete(`/moments/delete/${id}`);
  },

  async upload(file: UploadFileInput, momentId: number, sortOrder: number): Promise<{ media: MomentMedia }> {
    const form = new FormData();
    form.append('file', { uri: file.uri, name: file.name, type: file.type } as unknown as Blob);
    form.append('moment_id', String(momentId));
    form.append('sort_order', String(sortOrder));
    const { data } = await apiClient.post<{ data: { media: MomentMedia } }>('/moments/upload', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    return data.data;
  },

  async deleteMedia(id: number): Promise<void> {
    await apiClient.delete(`/moments/media/${id}`);
  },

  async react(momentId: number, reactionType: string): Promise<{ reaction_count: number; my_reaction: string | null }> {
    const { data } = await apiClient.post<{ data: { reaction_count: number; my_reaction: string | null } }>(
      '/moments/react',
      { moment_id: momentId, reaction_type: reactionType },
    );
    return data.data;
  },

  async unreact(momentId: number): Promise<void> {
    await apiClient.delete('/moments/react', { data: { moment_id: momentId } });
  },

  async comment(momentId: number, comment: string): Promise<{ comment: MomentComment }> {
    const { data } = await apiClient.post<{ data: { comment: MomentComment } }>('/moments/comment', {
      moment_id: momentId,
      comment,
    });
    return data.data;
  },

  async comments(momentId: number): Promise<{ comments: MomentComment[] }> {
    const { data } = await apiClient.get<{ data: { comments: MomentComment[] } }>(`/moments/comments/${momentId}`);
    return data.data;
  },

  async deleteComment(commentId: number): Promise<void> {
    await apiClient.delete(`/moments/comment/${commentId}`);
  },
};

export const collectionsApi = {
  async create(payload: { title: string; description?: string }): Promise<{ collection: MomentCollection }> {
    const { data } = await apiClient.post<{ data: { collection: MomentCollection } }>('/collections/create', payload);
    return data.data;
  },

  async list(): Promise<{ collections: MomentCollection[] }> {
    const { data } = await apiClient.get<{ data: { collections: MomentCollection[] } }>('/collections/list');
    return data.data;
  },

  async details(id: number): Promise<{ collection: MomentCollection; moments: Moment[] }> {
    const { data } = await apiClient.get<{ data: { collection: MomentCollection; moments: Moment[] } }>(
      `/collections/details/${id}`,
    );
    return data.data;
  },

  async addMoment(collectionId: number, momentId: number): Promise<void> {
    await apiClient.post('/collections/add-moment', { collection_id: collectionId, moment_id: momentId });
  },

  async removeMoment(collectionId: number, momentId: number): Promise<void> {
    await apiClient.delete('/collections/remove-moment', {
      data: { collection_id: collectionId, moment_id: momentId },
    });
  },

  async remove(collectionId: number): Promise<void> {
    await apiClient.delete(`/collections/delete/${collectionId}`);
  },
};
