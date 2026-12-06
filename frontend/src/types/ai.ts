export type AIAssistant = 'general' | 'coach' | 'memory' | 'planner' | 'finance' | 'conversation';

export type AIMemoryType =
  | 'anniversary'
  | 'preference'
  | 'routine'
  | 'goal'
  | 'memory'
  | 'finance'
  | 'other';

export type AIInsightType =
  | 'emotion'
  | 'communication'
  | 'memory'
  | 'planner'
  | 'finance'
  | 'general';

export interface AIConversation {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  assistant: AIAssistant;
  model_used: string | null;
  user_messages: number;
  total_messages: number;
  last_reply: string | null;
  created_at: string;
  updated_at: string;
}

export interface AIMessage {
  id: number;
  uuid: string;
  conversation_id: number;
  role: 'system' | 'user' | 'assistant';
  content: string;
  token_count: number;
  model_used: string | null;
  latency_ms: number | null;
  created_at: string;
}

export interface AIMemory {
  id: number;
  uuid: string;
  pair_id: number;
  memory_type: AIMemoryType;
  content: string;
  source_module: string | null;
  confidence: number;
  created_at: string;
  updated_at: string;
}

export interface AIInsight {
  id: number;
  uuid: string;
  pair_id: number;
  insight_type: AIInsightType;
  content: string;
  confidence_score: number;
  source: 'auto' | 'ai';
  created_at: string;
}

export interface AIRecommendation {
  type: 'action' | 'suggestion' | 'warning';
  title: string;
  description: string;
  icon: string;
  module: string;
}

export interface AIUsageSummary {
  total_requests: number;
  total_tokens: number;
  today_requests: number;
  today_tokens: number;
  by_model: { model_name: string; requests: number; tokens: number }[];
}

export interface AIRouting {
  provider: string;
  models: string[];
  tiers: Record<string, string>;
  tasks: Record<string, string>;
}

export interface AIAnalytics {
  insights: AIInsight[];
  recommendations: AIRecommendation[];
  usage: AIUsageSummary;
  couple: { level: number; xp: number; ai_interactions: number; context_updated_at: string | null };
  routing: AIRouting;
  ai_enabled: boolean;
}

export const AI_ASSISTANTS: { key: AIAssistant; title: string; icon: string; tagline: string; prompt: string }[] = [
  { key: 'general', title: 'General', icon: '🤖', tagline: 'Anything, together', prompt: 'Help me with anything' },
  { key: 'coach', title: 'Coach', icon: '💞', tagline: 'Relationship advice', prompt: 'Can you help with relationship advice?' },
  { key: 'memory', title: 'Memory', icon: '🕰️', tagline: 'Captions & summaries', prompt: 'Write a caption for our latest memory' },
  { key: 'planner', title: 'Planner', icon: '🗓️', tagline: 'Tasks & date ideas', prompt: 'Suggest a fun date idea this weekend' },
  { key: 'finance', title: 'Finance', icon: '💰', tagline: 'Budget & savings', prompt: 'How can we save more this month?' },
  { key: 'conversation', title: 'Conversation', icon: '💬', tagline: 'Messages & drafts', prompt: 'Draft a sweet good-morning message' },
];

export const AI_MEMORY_TYPES: { key: AIMemoryType; label: string; icon: string }[] = [
  { key: 'anniversary', label: 'Anniversary', icon: '💍' },
  { key: 'preference', label: 'Preference', icon: '❤️' },
  { key: 'routine', label: 'Routine', icon: '🔄' },
  { key: 'goal', label: 'Goal', icon: '🎯' },
  { key: 'memory', label: 'Memory', icon: '📸' },
  { key: 'finance', label: 'Finance', icon: '💰' },
  { key: 'other', label: 'Other', icon: '📝' },
];

export const AI_INSIGHT_ICONS: Record<AIInsightType, string> = {
  emotion: '💞',
  communication: '💬',
  memory: '🕰️',
  planner: '🎯',
  finance: '💰',
  general: '💡',
};
