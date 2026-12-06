import React, { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import {
  cancelSubscription,
  fetchPlans,
  fetchSubscription,
  subscribe,
} from '../store/slices/monetizationSlice';
import { colors, radius, spacing, typography } from '../theme';
import { featureLabel, PLAN_COLORS } from '../types/monetization';

type Props = NativeStackScreenProps<RootStackParamList, 'Subscription'>;

export default function SubscriptionScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { plans, subscription, subscribing, error } = useAppSelector((s) => s.monetization);
  const [period, setPeriod] = useState<'monthly' | 'yearly'>('monthly');

  useEffect(() => {
    dispatch(fetchPlans());
    dispatch(fetchSubscription());
  }, [dispatch]);

  const handleSubscribe = (code: string) => {
    dispatch(subscribe({ planCode: code, period }));
  };

  const activeCode = subscription?.subscription?.plan_code ?? null;
  const premium = subscription?.active ?? false;

  return (
    <Screen scroll>
      <Text style={styles.title}>Emberlyn Premium</Text>
      <Text style={styles.subtitle}>Unlock the full intelligence layer.</Text>

      {premium ? (
        <View style={styles.activeCard}>
          <Text style={styles.activeTitle}>✨ {subscription?.subscription?.plan_name} active</Text>
          <Text style={styles.activeMeta}>
            Until {subscription?.subscription?.expires_at ?? '—'}
          </Text>
          <Pressable style={styles.cancelBtn} onPress={() => dispatch(cancelSubscription())}>
            <Text style={styles.cancelText}>Cancel subscription</Text>
          </Pressable>
        </View>
      ) : null}

      {/* Billing period toggle */}
      <View style={styles.periodRow}>
        {(['monthly', 'yearly'] as const).map((p) => (
          <Pressable
            key={p}
            style={[styles.periodChip, period === p && styles.periodChipActive]}
            onPress={() => setPeriod(p)}
          >
            <Text style={[styles.periodText, period === p && styles.periodTextActive]}>
              {p === 'monthly' ? 'Monthly' : 'Yearly (save 33%)'}
            </Text>
          </Pressable>
        ))}
      </View>

      {error ? <Text style={styles.error}>{error}</Text> : null}

      {plans.map((plan) => {
        if (plan.code === 'free') {
          return null;
        }
        const price = period === 'yearly' ? plan.yearly_price : plan.monthly_price;
        const isCurrent = activeCode === plan.code;
        const featured = plan.code === 'premium';
        return (
          <View key={plan.code} style={[styles.planCard, featured && styles.planFeatured]}>
            <View style={styles.planHeader}>
              <Text style={[styles.planName, { color: PLAN_COLORS[plan.code] ?? colors.textPrimary }]}>
                {plan.name}
              </Text>
              <Text style={styles.planPrice}>
                ${price.toFixed(2)}
                <Text style={styles.planPer}>/{period === 'yearly' ? 'yr' : 'mo'}</Text>
              </Text>
            </View>
            <Text style={styles.planFeatures}>
              {plan.features.map((f) => `· ${featureLabel(f)}`).join('\n')}
            </Text>
            {isCurrent ? (
              <View style={styles.currentBadge}>
                <Text style={styles.currentText}>Current plan</Text>
              </View>
            ) : (
              <Pressable
                style={[styles.subscribeBtn, { backgroundColor: PLAN_COLORS[plan.code] ?? colors.accent }]}
                onPress={() => handleSubscribe(plan.code)}
                disabled={subscribing}
              >
                <Text style={styles.subscribeText}>
                  {subscribing ? 'Processing…' : `Get ${plan.name}`}
                </Text>
              </Pressable>
            )}
          </View>
        );
      })}

      <Text style={styles.footnote}>
        💳 Payments are provider-agnostic (Paystack / Stripe / Apple / Google ready).
        Mock checkout completes instantly in demo mode.
      </Text>
    </Screen>
  );
}

const styles = StyleSheet.create({
  title: {
    color: colors.textPrimary,
    fontSize: typography.title,
    fontWeight: '700',
    marginTop: spacing.lg,
  },
  subtitle: {
    color: colors.textSecondary,
    fontSize: typography.body,
    marginTop: spacing.xs,
  },
  activeCard: {
    backgroundColor: colors.accentSoft,
    borderRadius: radius.md,
    padding: spacing.md,
    marginTop: spacing.lg,
  },
  activeTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
  },
  activeMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.xs,
  },
  cancelBtn: {
    marginTop: spacing.md,
    alignSelf: 'flex-start',
  },
  cancelText: {
    color: colors.danger,
    fontWeight: '600',
  },
  periodRow: {
    flexDirection: 'row',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  periodChip: {
    flex: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.pill,
    paddingVertical: spacing.sm,
    alignItems: 'center',
    marginHorizontal: 4,
    borderWidth: 1,
    borderColor: colors.border,
  },
  periodChipActive: {
    backgroundColor: colors.accentSoft,
    borderColor: colors.accent,
  },
  periodText: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  periodTextActive: {
    color: colors.accent,
    fontWeight: '700',
  },
  error: {
    color: colors.danger,
    fontSize: typography.caption,
    marginTop: spacing.sm,
  },
  planCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    padding: spacing.lg,
    marginTop: spacing.md,
    borderWidth: 1,
    borderColor: colors.border,
  },
  planFeatured: {
    borderColor: colors.accent,
  },
  planHeader: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  planName: {
    fontSize: typography.heading,
    fontWeight: '800',
  },
  planPrice: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '800',
  },
  planPer: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    fontWeight: '400',
  },
  planFeatures: {
    color: colors.textSecondary,
    fontSize: typography.body,
    lineHeight: 24,
    marginTop: spacing.md,
  },
  subscribeBtn: {
    borderRadius: radius.md,
    paddingVertical: spacing.md,
    alignItems: 'center',
    marginTop: spacing.lg,
  },
  subscribeText: {
    color: '#06251D',
    fontWeight: '800',
  },
  currentBadge: {
    backgroundColor: colors.surfaceAlt,
    borderRadius: radius.pill,
    paddingVertical: spacing.sm,
    alignItems: 'center',
    marginTop: spacing.lg,
  },
  currentText: {
    color: colors.textSecondary,
    fontWeight: '600',
  },
  footnote: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginTop: spacing.lg,
    lineHeight: 20,
    marginBottom: spacing.xl,
  },
});
