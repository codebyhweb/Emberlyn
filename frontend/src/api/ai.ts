import { apiClient } from './client';
import {
  AIAnalytics,
  AIConversation,
  AIInsight,
  AIMemory,
  AIMessage,
  AIRecommendation,
  AIRouting,
  AIUsageSummary,
} from '../types/ai';

export const aiChatApi = {
  async send(payload: {
    message: string;
    assistant?: string;
    conversation_id?: number;
  }): Promise<{ reply: string; model_used: string; conversation_id: number; conversation: AIConversation }> {
    const { data } = await apiClient.post<{ data: { reply: string; model_used: string; conversation_id: number; conversation: AIConversation } }>(
      '/ai/chat',
      payload,
    );
    return data.data;
  },
  async conversations(): Promise<{ conversations: AIConversation[] }> {
    const { data } = await apiClient.get<{ data: { conversations: AIConversation[] } }>('/ai/conversations');
    return data.data;
  },
  async conversation(id: number): Promise<{ conversation: AIConversation; messages: AIMessage[] }> {
    const { data } = await apiClient.get<{ data: { conversation: AIConversation; messages: AIMessage[] } }>(
      `/ai/conversation/${id}`,
    );
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete(`/ai/conversation/${id}`);
  },
};

export const aiInsightsApi = {
  async list(params: { type?: string; limit?: number } = {}): Promise<{ insights: AIInsight[] }> {
    const { data } = await apiClient.get<{ data: { insights: AIInsight[] } }>('/ai/insights', { params });
    return data.data;
  },
  async recommendations(): Promise<{ recommendations: AIRecommendation[] }> {
    const { data } = await apiClient.get<{ data: { recommendations: AIRecommendation[] } }>('/ai/recommendations');
    return data.data;
  },
  async refresh(): Promise<{ insights: AIInsight[] }> {
    const { data } = await apiClient.post<{ data: { insights: AIInsight[] } }>('/ai/insights/refresh');
    return data.data;
  },
};

export const aiMemoryApi = {
  async list(params: { type?: string; q?: string; limit?: number } = {}): Promise<{
    memories: AIMemory[];
    types: string[];
  }> {
    const { data } = await apiClient.get<{ data: { memories: AIMemory[]; types: string[] } }>('/ai/memory', { params });
    return data.data;
  },
  async save(payload: { memory_type: string; content: string }): Promise<{ memory: AIMemory }> {
    const { data } = await apiClient.post<{ data: { memory: AIMemory } }>('/ai/memory/save', payload);
    return data.data;
  },
  async remove(id: number): Promise<void> {
    await apiClient.delete(`/ai/memory/${id}`);
  },
};

export const aiAnalyticsApi = {
  async analytics(): Promise<AIAnalytics> {
    const { data } = await apiClient.get<{ data: AIAnalytics }>('/ai/analytics');
    return data.data;
  },
  async models(): Promise<AIRouting> {
    const { data } = await apiClient.get<{ data: AIRouting }>('/ai/models');
    return data.data;
  },
  async usage(): Promise<AIUsageSummary> {
    const { data } = await apiClient.get<{ data: AIUsageSummary }>('/ai/usage');
    return data.data;
  },
};
