export type ExpenseCategory =
  | 'food' | 'rent' | 'utilities' | 'transportation' | 'entertainment' | 'gifts'
  | 'travel' | 'shopping' | 'health' | 'education' | 'subscription' | 'savings' | 'other';

export type SplitType = 'equal' | 'percentage' | 'fixed' | 'single';

export const EXPENSE_CATEGORIES: ExpenseCategory[] = [
  'food', 'rent', 'utilities', 'transportation', 'entertainment', 'gifts',
  'travel', 'shopping', 'health', 'education', 'subscription', 'savings', 'other',
];

export const EXPENSE_CATEGORY_COLORS: Record<string, string> = {
  food: '#F59E0B',
  rent: '#8B5CF6',
  utilities: '#60A5FA',
  transportation: '#34D399',
  entertainment: '#F472B6',
  gifts: '#EC4899',
  travel: '#06B6D4',
  shopping: '#A78BFA',
  health: '#F87171',
  education: '#38BDF8',
  subscription: '#94A3B8',
  savings: '#10B981',
  other: '#64748B',
};

export interface ExpenseSplit {
  id: number;
  expense_id: number;
  user_id: number;
  user_name: string | null;
  percentage: number | null;
  amount: number | null;
}

export interface Expense {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  description: string | null;
  amount: number;
  currency: string;
  category: ExpenseCategory;
  paid_by: number;
  paid_by_name: string | null;
  split_type: SplitType;
  expense_date: string;
  receipt_url: string | null;
  tags: string[];
  splits: ExpenseSplit[];
  my_share: number | null;
  created_at: string;
  updated_at: string;
}

export interface Budget {
  id: number;
  uuid: string;
  pair_id: number;
  title: string;
  category: ExpenseCategory | null;
  budget_amount: number;
  spent_amount: number;
  period: 'weekly' | 'monthly' | 'yearly' | 'custom';
  start_date: string;
  end_date: string | null;
  status: 'active' | 'archived';
  percent_used: number;
  created_by: number;
  created_at: string;
  updated_at: string;
}

export interface SavingsContribution {
  id: number;
  uuid: string;
  goal_id: number;
  user_id: number;
  user_name: string | null;
  amount: number;
  contribution_date: string;
  note: string | null;
  created_at: string;
}

export interface SavingsGoal {
  id: number;
  uuid: string;
  pair_id: number;
  goal_name: string;
  description: string | null;
  target_amount: number;
  current_amount: number;
  target_date: string | null;
  status: 'active' | 'achieved' | 'archived';
  progress_percent: number;
  contributions: SavingsContribution[];
  created_by: number;
  created_at: string;
  updated_at: string;
}

export interface BillPayment {
  id: number;
  uuid: string;
  bill_id: number;
  amount: number;
  payment_date: string;
  paid_by: number;
  paid_by_name: string | null;
  created_at: string;
}

export interface Bill {
  id: number;
  uuid: string;
  pair_id: number;
  bill_name: string;
  amount: number;
  frequency: 'weekly' | 'monthly' | 'yearly';
  due_date: string;
  reminder_days: number;
  status: 'paid' | 'due' | 'overdue';
  last_payment: BillPayment | null;
  payments: BillPayment[];
  created_by: number;
  created_at: string;
  updated_at: string;
}

export interface CategorySlice {
  category: string;
  amount: number;
  percent: number;
}

export interface FinanceInsight {
  type: 'positive' | 'warning' | 'info';
  message: string;
}

export interface FinanceAnalytics {
  period: string;
  total_spent: number;
  last_total_spent: number;
  spend_delta_percent: number | null;
  by_category: CategorySlice[];
  budget_status: Budget[];
  savings: SavingsGoal[];
  total_saved_this_period: number;
  upcoming_bills: Bill[];
  insights: FinanceInsight[];
}

export interface TrendPoint {
  label: string;
  amount: number;
}

export interface FinanceTrends {
  period: string;
  series: TrendPoint[];
}

export interface FinanceReportData {
  report_type: string;
  report_period: string;
  data: Record<string, unknown>;
  generated_at: string;
}
