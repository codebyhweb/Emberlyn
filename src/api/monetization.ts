import { apiClient } from './client';
import {
  AnalyticsOverview,
  AnalyticsUsage,
  PaymentRecord,
  ReferralStatus,
  SubscriptionPlan,
  SubscriptionStatus,
} from '../types/monetization';

export const plansApi = {
  async list(): Promise<{ plans: SubscriptionPlan[] }> {
    const { data } = await apiClient.get<{ data: { plans: SubscriptionPlan[] } }>('/plans');
    return data.data;
  },
};

export const subscriptionApi = {
  async current(): Promise<SubscriptionStatus> {
    const { data } = await apiClient.get<{ data: SubscriptionStatus }>('/subscription');
    return data.data;
  },
  async features(): Promise<{ features: Record<string, boolean> }> {
    const { data } = await apiClient.get<{ data: { features: Record<string, boolean> } }>('/subscription/features');
    return data.data;
  },
  async subscribe(planCode: string, period: 'monthly' | 'yearly'): Promise<SubscriptionStatus> {
    const { data } = await apiClient.post<{ data: SubscriptionStatus }>('/subscription/subscribe', {
      plan_code: planCode,
      period,
    });
    return data.data;
  },
  async cancel(): Promise<{ cancelled: boolean }> {
    const { data } = await apiClient.post<{ data: { cancelled: boolean } }>('/subscription/cancel');
    return data.data;
  },
};

export const paymentApi = {
  async history(): Promise<{ payments: PaymentRecord[] }> {
    const { data } = await apiClient.get<{ data: { payments: PaymentRecord[] } }>('/payments/history');
    return data.data;
  },
  async checkout(planCode: string, period: 'monthly' | 'yearly'): Promise<Record<string, unknown>> {
    const { data } = await apiClient.post<{ data: Record<string, unknown> }>('/payments/checkout', {
      plan_code: planCode,
      period,
    });
    return data.data;
  },
};

export const referralApi = {
  async code(): Promise<{ code: string; reward_days: number }> {
    const { data } = await apiClient.get<{ data: { code: string; reward_days: number } }>('/referral/code');
    return data.data;
  },
  async status(): Promise<ReferralStatus> {
    const { data } = await apiClient.get<{ data: ReferralStatus }>('/referral/status');
    return data.data;
  },
  async apply(code: string): Promise<{ referral: Record<string, unknown> }> {
    const { data } = await apiClient.post<{ data: { referral: Record<string, unknown> } }>('/referral/apply', { code });
    return data.data;
  },
};

export const analyticsApi = {
  async usage(days = 14): Promise<AnalyticsUsage> {
    const { data } = await apiClient.get<{ data: AnalyticsUsage }>('/analytics/usage', { params: { days } });
    return data.data;
  },
  async overview(): Promise<AnalyticsOverview> {
    const { data } = await apiClient.get<{ data: AnalyticsOverview }>('/analytics/overview');
    return data.data;
  },
  async track(eventName: string, category = 'app', metadata?: Record<string, unknown>): Promise<void> {
    await apiClient.post('/analytics/track', { event_name: eventName, event_category: category, metadata });
  },
};
