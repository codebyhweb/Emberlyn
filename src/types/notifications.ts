export type NotificationCategory = 'system' | 'emotional' | 'activity' | 'ai' | 'engagement';

export interface AppNotification {
  id: number;
  uuid: string;
  user_id: number;
  couple_id: number;
  category: NotificationCategory;
  type: string;
  title: string;
  message: string;
  data_payload: Record<string, unknown> | null;
  is_read: boolean;
  created_at: string;
}

export interface EngagementStreak {
  couple_id: number;
  streak_type: 'chat' | 'mood' | 'memory' | 'task' | 'engagement';
  current_streak: number;
  longest_streak: number;
  last_activity_date: string | null;
  last_milestone: number;
}

export interface EngagementSummary {
  streaks: EngagementStreak[];
  activity: {
    today_events: number;
    week_events: number;
    today_messages: number;
    week_messages: number;
  };
  engagement_score: number;
  members: number[];
}

export interface EngagementNudge {
  type: string;
  template_id: string;
  message: string;
}

export interface ScheduleReminder {
  id: number;
  uuid: string;
  couple_id: number;
  created_by: number;
  reminder_type: 'checkin' | 'memory' | 'task' | 'bill' | 'anniversary' | 'custom';
  title: string;
  message: string | null;
  scheduled_at: string;
  recurrence: string | null;
  is_active: boolean;
  created_at: string;
}

export const NOTIFICATION_CATEGORIES: { key: NotificationCategory; label: string; icon: string }[] = [
  { key: 'all', label: 'All', icon: '📥' },
  { key: 'emotional', label: 'Emotional', icon: '💞' },
  { key: 'activity', label: 'Activity', icon: '⚡' },
  { key: 'ai', label: 'AI', icon: '🤖' },
  { key: 'engagement', label: 'Engagement', icon: '🔥' },
  { key: 'system', label: 'System', icon: '🛡️' },
];

export const STREAK_LABELS: Record<string, { label: string; icon: string }> = {
  chat: { label: 'Chat', icon: '💬' },
  mood: { label: 'Mood', icon: '💚' },
  memory: { label: 'Memory', icon: '🕰️' },
  task: { label: 'Tasks', icon: '✅' },
  engagement: { label: 'Engagement', icon: '🔥' },
};
