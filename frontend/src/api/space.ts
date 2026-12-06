import { apiClient } from './client';

export interface SpaceSettingsPayload {
  space_id: number;
  name?: string;
  anniversary_date?: string;
}

export interface SpaceSettings {
  id: number;
  uuid: string;
  name: string;
  code: string;
  pair_id: number | null;
  created_by: number;
  anniversary_date: string | null;
  created_at: string;
  is_creator: boolean;
}

export const spaceApi = {
  async settings(spaceId: number): Promise<{ space: SpaceSettings }> {
    const { data } = await apiClient.get<{ data: { space: SpaceSettings } }>('/space/settings', {
      params: { space_id: spaceId },
    });
    return data.data;
  },
  async updateSettings(payload: SpaceSettingsPayload): Promise<{ space: SpaceSettings }> {
    const { data } = await apiClient.put<{ data: { space: SpaceSettings } }>('/space/settings', payload);
    return data.data;
  },
};
