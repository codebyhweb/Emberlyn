export type TaskPriority = 'low' | 'medium' | 'high' | 'critical';
export type TaskStatus = 'pending' | 'in_progress' | 'completed' | 'archived';
export type TaskType = 'personal' | 'shared' | 'recurring' | 'event' | 'goal';

export interface TaskAttachment {
  id: number;
  uuid: string;
  task_id: number;
  file_url: string;
  file_name: string | null;
  file_size: number | null;
  media_type: string | null;
  created_at: string;
}

export interface Task {
  id: number;
  uuid: string;
  pair_id: number;
  task_type: TaskType;
  title: string;
  description: string | null;
  assigned_to: number | null;
  assignee_name: string | null;
  created_by: number;
  priority: TaskPriority;
  category: string | null;
  status: TaskStatus;
  due_date: string | null;
  due_time: string | null;
  reminder_time: string | null;
  recurrence_rule: string | null;
  completed_at: string | null;
  sort_order: number;
  created_at: string;
  updated_at: string;
  attachments: TaskAttachment[];
}

export type EventType = 'date_night' | 'anniversary' | 'birthday' | 'meeting' | 'travel' | 'personal' | 'custom';

export interface CalendarEvent {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  description: string | null;
  event_type: EventType;
  start_datetime: string;
  end_datetime: string | null;
  all_day: boolean;
  location: string | null;
  recurrence_rule: string | null;
  created_by: number;
  created_at: string;
  updated_at: string;
  base_id?: number;
  occurrence?: number;
}

export interface GoalMilestone {
  id: number;
  uuid: string;
  goal_id: number;
  title: string;
  target_value: number | null;
  completed: boolean;
  completed_at: string | null;
  sort_order: number;
  created_at: string;
}

export type GoalStatus = 'active' | 'achieved' | 'archived';

export interface Goal {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  description: string | null;
  category: string | null;
  target_value: number | null;
  current_value: number;
  target_date: string | null;
  status: GoalStatus;
  progress_percent: number;
  milestones: GoalMilestone[];
  created_by: number;
  created_at: string;
  updated_at: string;
}

export type BucketStatus = 'planned' | 'in_progress' | 'completed';

export interface BucketItem {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  description: string | null;
  status: BucketStatus;
  target_date: string | null;
  completed_at: string | null;
  completed_by: number | null;
  completed_by_name: string | null;
  completed_note: string | null;
  created_by: number;
  created_at: string;
  updated_at: string;
}

export type HabitFrequency = 'daily' | 'weekly' | 'weekdays' | 'weekends' | 'monthly';

export interface HabitStats {
  today_completed: boolean;
  current_streak: number;
  longest_streak: number;
  last_completed_date: string | null;
  total_completions: number;
}

export interface Habit {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  description: string | null;
  frequency: HabitFrequency;
  icon: string | null;
  color: string | null;
  created_by: number;
  active: boolean;
  created_at: string;
  updated_at: string;
  stats: HabitStats;
}

export interface CoupleStats {
  pair_id: number;
  tasks_completed: number;
  goals_achieved: number;
  events_created: number;
  bucket_completed: number;
  habits_logged: number;
  xp: number;
  level: number;
  updated_at: string;
  badges: { key: string; title: string; description: string }[];
}

export interface PlannerDashboard {
  today_tasks: Task[];
  overdue_tasks: Task[];
  upcoming_events: CalendarEvent[];
  goals: Goal[];
  habits: Habit[];
  stats: CoupleStats;
}
