import { apiClient } from './client';
import {
  BucketItem,
  CalendarEvent,
  CoupleStats,
  Goal,
  Habit,
  PlannerDashboard,
  Task,
} from '../types/planner';

export const tasksApi = {
  async list(params: Record<string, unknown> = {}): Promise<{ tasks: Task[] }> {
    const { data } = await apiClient.get<{ data: { tasks: Task[] } }>('/tasks/list', { params });
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ task: Task }> {
    const { data } = await apiClient.post<{ data: { task: Task } }>('/tasks/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ task: Task }> {
    const { data } = await apiClient.put<{ data: { task: Task } }>(`/tasks/update/${id}`, payload);
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete(`/tasks/delete/${id}`);
  },
  async complete(id: number): Promise<{ task: Task; completed: boolean; xp_awarded: number }> {
    const { data } = await apiClient.post<{ data: { task: Task; completed: boolean; xp_awarded: number } }>(
      '/tasks/complete',
      { id },
    );
    return data.data;
  },
};

export const eventsApi = {
  async list(params: { from?: string; to?: string } = {}): Promise<{ events: CalendarEvent[] }> {
    const { data } = await apiClient.get<{ data: { events: CalendarEvent[] } }>('/events/list', { params });
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ event: CalendarEvent }> {
    const { data } = await apiClient.post<{ data: { event: CalendarEvent } }>('/events/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ event: CalendarEvent }> {
    const { data } = await apiClient.put<{ data: { event: CalendarEvent } }>(`/events/update/${id}`, payload);
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete(`/events/delete/${id}`);
  },
};

export const goalsApi = {
  async list(status = 'all'): Promise<{ goals: Goal[] }> {
    const { data } = await apiClient.get<{ data: { goals: Goal[] } }>('/goals/list', { params: { status } });
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ goal: Goal }> {
    const { data } = await apiClient.post<{ data: { goal: Goal } }>('/goals/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ goal: Goal }> {
    const { data } = await apiClient.put<{ data: { goal: Goal } }>(`/goals/update/${id}`, payload);
    return data.data;
  },
  async progress(id: number, currentValue: number): Promise<{ goal: Goal; newly_achieved: boolean }> {
    const { data } = await apiClient.post<{ data: { goal: Goal; newly_achieved: boolean } }>('/goals/progress', {
      id,
      current_value: currentValue,
    });
    return data.data;
  },
};

export const bucketApi = {
  async list(): Promise<{ items: BucketItem[] }> {
    const { data } = await apiClient.get<{ data: { items: BucketItem[] } }>('/bucket-list/list');
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ item: BucketItem }> {
    const { data } = await apiClient.post<{ data: { item: BucketItem } }>('/bucket-list/create', payload);
    return data.data;
  },
  async update(id: number, payload: Record<string, unknown>): Promise<{ item: BucketItem }> {
    const { data } = await apiClient.put<{ data: { item: BucketItem } }>(`/bucket-list/update/${id}`, payload);
    return data.data;
  },
  async complete(id: number, completedNote?: string): Promise<{ item: BucketItem }> {
    const { data } = await apiClient.post<{ data: { item: BucketItem } }>('/bucket-list/complete', {
      id,
      completed_note: completedNote,
    });
    return data.data;
  },
};

export const habitsApi = {
  async list(): Promise<{ habits: Habit[] }> {
    const { data } = await apiClient.get<{ data: { habits: Habit[] } }>('/habits/list');
    return data.data;
  },
  async create(payload: Record<string, unknown>): Promise<{ habit: Habit }> {
    const { data } = await apiClient.post<{ data: { habit: Habit } }>('/habits/create', payload);
    return data.data;
  },
  async log(id: number, completed: boolean): Promise<{ habit: Habit; completed: boolean }> {
    const { data } = await apiClient.post<{ data: { habit: Habit; completed: boolean } }>('/habits/log', {
      id,
      completed,
    });
    return data.data;
  },
};

export const plannerApi = {
  async dashboard(): Promise<PlannerDashboard> {
    const { data } = await apiClient.get<{ data: PlannerDashboard }>('/planner/dashboard');
    return data.data;
  },
};

export type { CoupleStats };
