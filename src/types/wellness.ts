export type MoodType =
  | 'happy' | 'excited' | 'loved' | 'calm' | 'grateful'
  | 'tired' | 'stressed' | 'lonely' | 'sad' | 'angry' | 'frustrated' | 'anxious';

export interface MoodMeta {
  label: string;
  emoji: string;
  color: string;
  valence: number;
}

export type MoodCatalog = Record<MoodType, MoodMeta>;

/**
 * Client-side mirror of the backend catalog so the picker renders instantly.
 * The server remains the source of truth (validates mood_type).
 */
export const MOOD_CATALOG: MoodCatalog = {
  happy: { label: 'Happy', emoji: '😊', color: '#34D399', valence: 1 },
  excited: { label: 'Excited', emoji: '🤩', color: '#FBBF24', valence: 1 },
  loved: { label: 'Loved', emoji: '😍', color: '#F472B6', valence: 1 },
  calm: { label: 'Calm', emoji: '😌', color: '#60A5FA', valence: 0.5 },
  grateful: { label: 'Grateful', emoji: '🙏', color: '#A78BFA', valence: 0.5 },
  tired: { label: 'Tired', emoji: '😴', color: '#94A3B8', valence: -0.5 },
  stressed: { label: 'Stressed', emoji: '😣', color: '#F87171', valence: -1 },
  lonely: { label: 'Lonely', emoji: '🥺', color: '#818CF8', valence: -0.5 },
  sad: { label: 'Sad', emoji: '😢', color: '#60A5FA', valence: -1 },
  angry: { label: 'Angry', emoji: '😠', color: '#EF4444', valence: -1 },
  frustrated: { label: 'Frustrated', emoji: '😤', color: '#F97316', valence: -0.5 },
  anxious: { label: 'Anxious', emoji: '😰', color: '#F59E0B', valence: -1 },
};

export const MOOD_TYPES = Object.keys(MOOD_CATALOG) as MoodType[];

export interface Mood {
  id: number;
  user_id: number;
  mood_type: MoodType;
  intensity: number;
  note: string | null;
  is_private: boolean;
  mood_date: string;
  created_at: string;
  label: string;
  emoji: string;
  color: string;
  valence: number;
}

export interface Checkin {
  id: number;
  uuid: string;
  user_id: number;
  mood_id: number | null;
  connection_score: number | null;
  gratitude_note: string | null;
  support_request: string | null;
  is_private: boolean;
  checkin_date: string;
  created_at: string;
}

export interface MoodTodayResponse {
  mood: Mood | null;
  partner_mood: Mood | null;
  catalog: MoodCatalog;
}

export interface MoodHistoryResponse {
  moods: Mood[];
  partner_moods: Mood[];
  catalog: MoodCatalog;
  from: string;
  to: string;
}

export interface StreakInfo {
  id: number;
  pair_id: number;
  streak_type: 'checkin' | 'communication' | 'memory' | 'task';
  current_streak: number;
  longest_streak: number;
  last_activity_date: string | null;
  updated_at: string;
}

export interface ScoreFactors {
  positivity: number;
  consistency: number;
  chat: number;
  memory: number;
  streaks: number;
  engagement: number;
  raw: { messages: number; memories: number; connection_avg: number | null };
}

export interface ScoreResponse {
  date: string;
  score: number;
  factors: ScoreFactors;
  week_avg: number | null;
  month_avg: number | null;
  streaks: Record<string, StreakInfo>;
}

export interface ScoreHistoryResponse {
  scores: { date: string; score: number }[];
}

export type InsightType = 'positive' | 'engagement' | 'communication' | 'support' | 'warning' | 'trend';

export interface RelationshipInsight {
  id: number;
  pair_id: number;
  insight_type: InsightType;
  insight_title: string;
  insight_description: string | null;
  insight_date: string;
  generated_at: string;
  seen: boolean;
}
