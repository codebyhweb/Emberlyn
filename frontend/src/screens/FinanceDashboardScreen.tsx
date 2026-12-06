import React, { useEffect } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import type { NativeStackScreenProps } from '@react-navigation/native-stack';
import BarChart from '../components/charts/BarChart';
import Screen from '../components/Screen';
import { RootStackParamList } from '../navigation/types';
import { useAppDispatch, useAppSelector } from '../store/hooks';
import { fetchAnalytics, fetchTrends } from '../store/slices/financeSlice';
import { colors, radius, spacing, typography } from '../theme';

type Props = NativeStackScreenProps<RootStackParamList, 'Finance'>;

const INSIGHT_ICONS: Record<string, string> = {
  positive: '💚',
  warning: '⚠️',
  info: '💡',
};

const MODULES = [
  { title: 'Expenses', icon: '🧾', route: 'Expenses' as const },
  { title: 'Budgets', icon: '📊', route: 'Budgets' as const },
  { title: 'Savings', icon: '🏦', route: 'Savings' as const },
  { title: 'Bills', icon: '🧾', route: 'Bills' as const },
  { title: 'Reports', icon: '📈', route: 'FinanceReports' as const },
];

export default function FinanceDashboardScreen({ navigation }: Props) {
  const dispatch = useAppDispatch();
  const { analytics, trends } = useAppSelector((s) => s.finance);

  useEffect(() => {
    dispatch(fetchAnalytics());
    dispatch(fetchTrends({ period: 'monthly', months: 6 }));
  }, [dispatch]);

  const delta = analytics?.spend_delta_percent;

  return (
    <Screen scroll>
      <Text style={styles.title}>Finance</Text>
      <Text style={styles.subtitle}>Your money, together.</Text>

      {/* Quick nav */}
      <View style={styles.modules}>
        {MODULES.map((m) => (
          <Pressable key={m.route} onPress={() => navigation.navigate(m.route)} style={styles.module}>
            <Text style={styles.moduleIcon}>{m.icon}</Text>
            <Text style={styles.moduleTitle}>{m.title}</Text>
          </Pressable>
        ))}
      </View>

      {/* Total spent */}
      <View style={styles.spendCard}>
        <Text style={styles.spendLabel}>Spent this month</Text>
        <Text style={styles.spendValue}>{formatMoney(analytics?.total_spent ?? 0)}</Text>
        <View style={styles.spendRow}>
          <Text style={[styles.spendDelta, delta != null && delta > 0 ? styles.up : styles.down]}>
            {delta != null ? `${delta > 0 ? '▲' : '▼'} ${Math.abs(delta)}% vs last month` : 'vs last month —'}
          </Text>
          <Text style={styles.saved}>💚 {formatMoney(analytics?.total_saved_this_period ?? 0)} saved</Text>
        </View>
      </View>

      {/* Insights */}
      {analytics && analytics.insights.length > 0 ? (
        <>
          <Text style={styles.sectionTitle}>Insights</Text>
          {analytics.insights.map((insight, i) => (
            <View key={i} style={styles.insightRow}>
              <Text style={styles.insightIcon}>{INSIGHT_ICONS[insight.type] ?? '💡'}</Text>
              <Text style={styles.insightText}>{insight.message}</Text>
            </View>
          ))}
        </>
      ) : null}

      {/* Spending trend */}
      <Text style={styles.sectionTitle}>Spending trend</Text>
      <View style={styles.card}>
        <BarChart data={(trends?.series ?? []).map((s) => ({ label: s.label, value: s.amount }))} />
      </View>

      {/* Budgets preview */}
      <Text style={styles.sectionTitle}>Budgets</Text>
      {analytics && analytics.budget_status.length === 0 ? (
        <Text style={styles.empty}>No active budgets. Create one to track spending.</Text>
      ) : (
        analytics?.budget_status.slice(0, 3).map((budget) => (
          <View key={budget.id} style={styles.budgetRow}>
            <View style={styles.budgetTop}>
              <Text style={styles.budgetTitle} numberOfLines={1}>
                {budget.title}
              </Text>
              <Text style={[styles.budgetPct, budget.percent_used >= 100 && { color: colors.danger }]}>
                {budget.percent_used}%
              </Text>
            </View>
            <View style={styles.track}>
              <View
                style={[
                  styles.fill,
                  {
                    width: `${Math.min(100, budget.percent_used)}%`,
                    backgroundColor: budget.percent_used >= 100 ? colors.danger : budget.percent_used >= 80 ? colors.warning : colors.accent,
                  },
                ]}
              />
            </View>
          </View>
        ))
      )}

      {/* Savings preview */}
      <Text style={styles.sectionTitle}>Savings goals</Text>
      {analytics && analytics.savings.length === 0 ? (
        <Text style={styles.empty}>No savings goals yet.</Text>
      ) : (
        analytics?.savings.slice(0, 3).map((goal) => (
          <View key={goal.id} style={styles.budgetRow}>
            <View style={styles.budgetTop}>
              <Text style={styles.budgetTitle} numberOfLines={1}>
                {goal.goal_name}
              </Text>
              <Text style={styles.budgetPct}>{goal.progress_percent}%</Text>
            </View>
            <View style={styles.track}>
              <View style={[styles.fill, { width: `${goal.progress_percent}%` }]} />
            </View>
          </View>
        ))
      )}

      {/* Upcoming bills */}
      <Text style={styles.sectionTitle}>Upcoming bills</Text>
      {analytics && analytics.upcoming_bills.length === 0 ? (
        <Text style={styles.empty}>All bills are paid. 🎉</Text>
      ) : (
        analytics?.upcoming_bills.slice(0, 4).map((bill) => (
          <View key={bill.id} style={styles.billRow}>
            <Text style={styles.billName}>{bill.bill_name}</Text>
            <Text style={[styles.billMeta, bill.status === 'overdue' && { color: colors.danger }]}>
              {bill.status === 'overdue' ? 'Overdue · ' : 'Due '}
              {bill.due_date}
            </Text>
            <Text style={styles.billAmount}>{formatMoney(bill.amount)}</Text>
          </View>
        ))
      )}
    </Screen>
  );
}

function formatMoney(value: number): string {
  return value.toLocaleString(undefined, { maximumFractionDigits: 0 });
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
    marginBottom: spacing.md,
  },
  modules: {
    flexDirection: 'row',
    flexWrap: 'wrap',
    gap: spacing.sm,
    marginBottom: spacing.md,
  },
  module: {
    width: '18%',
    flexGrow: 1,
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    paddingVertical: spacing.md,
    alignItems: 'center',
  },
  moduleIcon: {
    fontSize: 22,
  },
  moduleTitle: {
    color: colors.textPrimary,
    fontSize: 11,
    fontWeight: '600',
    marginTop: 4,
  },
  spendCard: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.lg,
    marginBottom: spacing.md,
  },
  spendLabel: {
    color: colors.textSecondary,
    fontSize: typography.caption,
  },
  spendValue: {
    color: colors.textPrimary,
    fontSize: 36,
    fontWeight: '800',
    marginTop: 4,
    fontVariant: ['tabular-nums'],
  },
  spendRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    marginTop: spacing.sm,
  },
  spendDelta: {
    fontSize: typography.caption,
    fontWeight: '700',
  },
  up: {
    color: colors.danger,
  },
  down: {
    color: colors.success,
  },
  saved: {
    color: colors.success,
    fontSize: typography.caption,
    fontWeight: '600',
  },
  sectionTitle: {
    color: colors.textPrimary,
    fontSize: typography.heading,
    fontWeight: '700',
    marginTop: spacing.lg,
    marginBottom: spacing.sm,
  },
  card: {
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
  },
  empty: {
    color: colors.textSecondary,
    fontSize: typography.body,
  },
  insightRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
    gap: spacing.md,
  },
  insightIcon: {
    fontSize: 18,
  },
  insightText: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.caption,
    lineHeight: 17,
  },
  budgetRow: {
    marginBottom: spacing.sm,
  },
  budgetTop: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
  },
  budgetTitle: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  budgetPct: {
    color: colors.accent,
    fontSize: typography.caption,
    fontWeight: '700',
  },
  track: {
    height: 8,
    borderRadius: 4,
    backgroundColor: colors.surfaceAlt,
    marginTop: 4,
    overflow: 'hidden',
  },
  fill: {
    height: '100%',
    borderRadius: 4,
    backgroundColor: colors.accent,
  },
  billRow: {
    flexDirection: 'row',
    alignItems: 'center',
    backgroundColor: colors.surface,
    borderRadius: radius.md,
    borderWidth: 1,
    borderColor: colors.border,
    padding: spacing.md,
    marginBottom: spacing.sm,
  },
  billName: {
    flex: 1,
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '600',
  },
  billMeta: {
    color: colors.textSecondary,
    fontSize: typography.caption,
    marginRight: spacing.sm,
  },
  billAmount: {
    color: colors.textPrimary,
    fontSize: typography.body,
    fontWeight: '700',
  },
});
