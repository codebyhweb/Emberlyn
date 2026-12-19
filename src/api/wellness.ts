import { apiClient } from './client';
import {
  Checkin,
  Mood,
  MoodHistoryResponse,
  MoodTodayResponse,
  RelationshipInsight,
  ScoreHistoryResponse,
  ScoreResponse,
  StreakInfo,
} from '../types/wellness';

export const wellnessApi = {
  async checkin(payload: {
    mood_type: string;
    intensity: number;
    note?: string;
    is_private?: boolean;
  }): Promise<{ mood: Mood; score: number; streaks: Record<string, StreakInfo> }> {
    const { data } = await apiClient.post<{ data: { mood: Mood; score: number; streaks: Record<string, StreakInfo> } }>(
      '/mood/checkin',
      payload,
    );
    return data.data;
  },

  async today(): Promise<MoodTodayResponse> {
    const { data } = await apiClient.get<{ data: MoodTodayResponse }>('/mood/today');
    return data.data;
  },

  async moodHistory(params: { days?: number; include_partner?: boolean } = {}): Promise<MoodHistoryResponse> {
    const { data } = await apiClient.get<{ data: MoodHistoryResponse }>('/mood/history', { params });
    return data.data;
  },

  async createCheckin(payload: {
    connection_score?: number;
    gratitude_note?: string;
    support_request?: string;
    is_private?: boolean;
  }): Promise<{ checkin: Checkin }> {
    const { data } = await apiClient.post<{ data: { checkin: Checkin } }>('/checkins/create', payload);
    return data.data;
  },

  async checkinHistory(days = 30): Promise<{ checkins: Checkin[] }> {
    const { data } = await apiClient.get<{ data: { checkins: Checkin[] } }>('/checkins/history', {
      params: { days },
    });
    return data.data;
  },

  async score(): Promise<ScoreResponse> {
    const { data } = await apiClient.get<{ data: ScoreResponse }>('/relationship/score');
    return data.data;
  },

  async scoreHistory(days = 30): Promise<ScoreHistoryResponse> {
    const { data } = await apiClient.get<{ data: ScoreHistoryResponse }>('/relationship/history', {
      params: { days },
    });
    return data.data;
  },

  async insightsLatest(): Promise<{ insights: RelationshipInsight[] }> {
    const { data } = await apiClient.get<{ data: { insights: RelationshipInsight[] } }>('/insights/latest');
    return data.data;
  },

  async insightsHistory(): Promise<{ insights: RelationshipInsight[] }> {
    const { data } = await apiClient.get<{ data: { insights: RelationshipInsight[] } }>('/insights/history');
    return data.data;
  },
};
