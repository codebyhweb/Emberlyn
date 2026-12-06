import { apiClient } from './client';
import {
  AppNotification,
  EngagementNudge,
  EngagementStreak,
  EngagementSummary,
  ScheduleReminder,
} from '../types/notifications';

export const notificationsApi = {
  async list(params: { category?: string; limit?: number; offset?: number } = {}): Promise<{
    notifications: AppNotification[];
    unread_count: number;
    categories: string[];
  }> {
    const { data } = await apiClient.get<{
      data: { notifications: AppNotification[]; unread_count: number; categories: string[] };
    }>('/notifications/list', { params });
    return data.data;
  },
  async unreadCount(): Promise<{ unread_count: number }> {
    const { data } = await apiClient.get<{ data: { unread_count: number } }>('/notifications/unread-count');
    return data.data;
  },
  async markRead(id?: number): Promise<void> {
    await apiClient.post('/notifications/mark-read', id ? { id } : {});
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete('/notifications/delete', { data: { id } });
  },
  async registerDevice(token: string, platform: 'ios' | 'android'): Promise<void> {
    await apiClient.post('/notifications/device/register', { token, platform });
  },
  async preferences(): Promise<{
    preferences: Record<string, Record<string, boolean>>;
    categories: string[];
    channels: string[];
  }> {
    const { data } = await apiClient.get<{
      data: { preferences: Record<string, Record<string, boolean>>; categories: string[]; channels: string[] };
    }>('/notifications/preferences');
    return data.data;
  },
  async updatePreference(category: string, channel: string, enabled: boolean): Promise<void> {
    await apiClient.put('/notifications/preferences', { category, channel, enabled: enabled ? 1 : 0 });
  },
};

export const engagementApi = {
  async streaks(): Promise<{ streaks: EngagementStreak[] }> {
    const { data } = await apiClient.get<{ data: { streaks: EngagementStreak[] } }>('/engagement/streaks');
    return data.data;
  },
  async summary(): Promise<EngagementSummary> {
    const { data } = await apiClient.get<{ data: EngagementSummary }>('/engagement/summary');
    return data.data;
  },
  async nudges(): Promise<{ nudges: EngagementNudge[] }> {
    const { data } = await apiClient.get<{ data: { nudges: EngagementNudge[] } }>('/engagement/nudges');
    return data.data;
  },
  async refresh(): Promise<{ streaks: EngagementStreak[] }> {
    const { data } = await apiClient.post<{ data: { streaks: EngagementStreak[] } }>('/engagement/refresh');
    return data.data;
  },
};

export const schedulerApi = {
  async list(): Promise<{ reminders: ScheduleReminder[] }> {
    const { data } = await apiClient.get<{ data: { reminders: ScheduleReminder[] } }>('/schedule/list');
    return data.data;
  },
  async create(payload: {
    reminder_type: string;
    title: string;
    message?: string;
    scheduled_at: string;
    recurrence?: string;
  }): Promise<{ reminder: ScheduleReminder }> {
    const { data } = await apiClient.post<{ data: { reminder: ScheduleReminder } }>('/schedule/create', payload);
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete('/schedule/delete', { data: { id } });
  },
};

export const eventsApi = {
  async logs(limit = 100): Promise<{ logs: Record<string, unknown>[] }> {
    const { data } = await apiClient.get<{ data: { logs: Record<string, unknown>[] } }>('/events/logs', {
      params: { limit },
    });
    return data.data;
  },
};
