export interface SubscriptionPlan {
  id: number;
  uuid: string;
  name: string;
  code: string;
  monthly_price: number;
  yearly_price: number;
  features: string[];
  is_active: boolean;
  sort_order: number;
}

export interface SubscriptionStatus {
  active: boolean;
  subscription: {
    id: number;
    plan_id: number;
    plan_code: string | null;
    plan_name: string | null;
    status: 'trialing' | 'active' | 'expired' | 'cancelled';
    started_at: string;
    expires_at: string;
  } | null;
  entitlements: string[];
}

export interface PaymentRecord {
  id: number;
  subscription_id: number;
  amount: number;
  currency: string;
  provider: string;
  transaction_reference: string;
  status: 'pending' | 'completed' | 'failed' | 'refunded';
  created_at: string;
}

export interface ReferralRecord {
  id: number;
  referred_user_id: number;
  referred_name: string | null;
  reward_type: string;
  reward_days: number;
  status: 'pending' | 'rewarded' | 'rejected';
  created_at: string;
}

export interface ReferralStatus {
  code: string;
  referrals: ReferralRecord[];
  rewarded: number;
}

export interface AnalyticsUsage {
  since: string;
  usage: Record<string, number>;
}

export interface AnalyticsOverview {
  period_days: number;
  messages: number;
  memories: number;
  moods: number;
  tasks: number;
  expenses: number;
  ai_messages: number;
  vault_items: number;
}

export const PLAN_COLORS: Record<string, string> = {
  free: '#64748B',
  premium: '#10B981',
  premium_plus: '#8B5CF6',
};

export function featureLabel(feature: string): string {
  return (
    {
      chat: '💬 Chat',
      moments: '📸 Moments',
      mood: '💚 Mood tracking',
      planner: '🗓️ Planner',
      ai: '🤖 AI Assistant',
      vault: '🔐 Vault',
      analytics: '📊 Advanced analytics',
      finance_reports: '📈 Finance reports',
      themes: '🎨 Premium themes',
      priority: '⚡ Priority features',
      family: '👨‍👩‍👧 Family accounts',
      ai_power: '🧠 AI power features',
      cloud_upgrade: '☁️ Cloud storage upgrade',
      premium: '✨ All Premium',
    }[feature] ?? feature
  );
}
